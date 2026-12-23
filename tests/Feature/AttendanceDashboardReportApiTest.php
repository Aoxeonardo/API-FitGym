<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\ClassBooking;
use App\Models\GymClass;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceDashboardReportApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private MembershipPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->plan = MembershipPlan::create([
            'name' => 'Paket Bulanan',
            'duration_days' => 30,
            'price' => 150000,
            'is_active' => true,
        ]);
    }

    public function test_checkin_only_allows_active_member_with_running_membership_once_per_day(): void
    {
        $runningMember = User::factory()->create(['name' => 'Member Aktif']);
        $upcomingOnlyMember = User::factory()->create(['name' => 'Member Belum Mulai']);
        $inactiveMember = User::factory()->inactive()->create(['name' => 'Member Nonaktif']);

        $runningPayment = Payment::create([
            'user_id' => $runningMember->id,
            'plan_id' => $this->plan->id,
            'amount' => 150000,
            'total' => 150000,
            'status' => 'approved',
        ]);
        $runningMembership = Membership::create([
            'user_id' => $runningMember->id,
            'plan_id' => $this->plan->id,
            'payment_id' => $runningPayment->id,
            'start_date' => today()->subDays(3),
            'end_date' => today()->addDays(26),
            'status' => 'active',
        ]);

        // Upcoming membership (starts tomorrow) must NOT count as active/running
        $upcomingPayment = Payment::create([
            'user_id' => $upcomingOnlyMember->id,
            'plan_id' => $this->plan->id,
            'amount' => 150000,
            'total' => 150000,
            'status' => 'approved',
        ]);
        Membership::create([
            'user_id' => $upcomingOnlyMember->id,
            'plan_id' => $this->plan->id,
            'payment_id' => $upcomingPayment->id,
            'start_date' => today()->addDay(),
            'end_date' => today()->addDays(30),
            'status' => 'active',
        ]);

        // Inactive user with running membership must still be excluded
        $inactivePayment = Payment::create([
            'user_id' => $inactiveMember->id,
            'plan_id' => $this->plan->id,
            'amount' => 150000,
            'total' => 150000,
            'status' => 'approved',
        ]);
        Membership::create([
            'user_id' => $inactiveMember->id,
            'plan_id' => $this->plan->id,
            'payment_id' => $inactivePayment->id,
            'start_date' => today(),
            'end_date' => today()->addDays(29),
            'status' => 'active',
        ]);

        Sanctum::actingAs($this->admin);

        // Active members endpoint returns ONLY runningMember
        $this->getJson('/api/admin/members/active')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $runningMember->id);

        // Upcoming-only & inactive members cannot check in
        $this->postJson('/api/admin/attendances', ['user_id' => $upcomingOnlyMember->id])
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['user_id']]);

        $this->postJson('/api/admin/attendances', ['user_id' => $inactiveMember->id])
            ->assertStatus(422);

        // Valid check-in succeeds
        $checkin = $this->postJson('/api/admin/attendances', ['user_id' => $runningMember->id]);
        $checkin->assertStatus(201)
            ->assertJsonPath('data.user_id', $runningMember->id)
            ->assertJsonPath('data.membership_id', $runningMembership->id);

        // Duplicate check-in today is blocked
        $this->postJson('/api/admin/attendances', ['user_id' => $runningMember->id])
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['user_id']]);

        // Delete attendance succeeds
        $attendanceId = $checkin->json('data.id');
        $this->deleteJson("/api/admin/attendances/{$attendanceId}")->assertStatus(200);
        $this->assertDatabaseMissing('attendances', ['id' => $attendanceId]);
    }

    public function test_member_can_only_view_own_attendances(): void
    {
        $member1 = User::factory()->create();
        $member2 = User::factory()->create();

        $p1 = Payment::create(['user_id' => $member1->id, 'plan_id' => $this->plan->id, 'amount' => 150000, 'total' => 150000, 'status' => 'approved']);
        $m1 = Membership::create(['user_id' => $member1->id, 'plan_id' => $this->plan->id, 'payment_id' => $p1->id, 'start_date' => today(), 'end_date' => today()->addDays(29), 'status' => 'active']);

        $p2 = Payment::create(['user_id' => $member2->id, 'plan_id' => $this->plan->id, 'amount' => 150000, 'total' => 150000, 'status' => 'approved']);
        $m2 = Membership::create(['user_id' => $member2->id, 'plan_id' => $this->plan->id, 'payment_id' => $p2->id, 'start_date' => today(), 'end_date' => today()->addDays(29), 'status' => 'active']);

        Attendance::create(['user_id' => $member1->id, 'membership_id' => $m1->id, 'checkin_at' => now()->subDay(), 'recorded_by' => $this->admin->id]);
        Attendance::create(['user_id' => $member1->id, 'membership_id' => $m1->id, 'checkin_at' => now(), 'recorded_by' => $this->admin->id]);
        Attendance::create(['user_id' => $member2->id, 'membership_id' => $m2->id, 'checkin_at' => now(), 'recorded_by' => $this->admin->id]);

        Sanctum::actingAs($member1);

        $this->getJson('/api/my/attendances')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total_visits', 2);
    }

    public function test_dashboard_returns_role_specific_stats_charts_and_upcoming_bookings(): void
    {
        $member = User::factory()->create();

        $approved = Payment::create([
            'user_id' => $member->id,
            'plan_id' => $this->plan->id,
            'amount' => 150000,
            'discount' => 0,
            'total' => 150000,
            'status' => 'approved',
            'created_at' => now(),
        ]);

        Payment::create([
            'user_id' => $member->id,
            'plan_id' => $this->plan->id,
            'amount' => 150000,
            'discount' => 0,
            'total' => 150000,
            'status' => 'pending',
        ]);

        $membership = Membership::create([
            'user_id' => $member->id,
            'plan_id' => $this->plan->id,
            'payment_id' => $approved->id,
            'start_date' => today(),
            'end_date' => today()->addDays(29),
            'status' => 'active',
        ]);

        Attendance::create([
            'user_id' => $member->id,
            'membership_id' => $membership->id,
            'checkin_at' => now(),
            'recorded_by' => $this->admin->id,
        ]);

        $class = GymClass::create([
            'name' => 'Boxing Fit',
            'trainer_name' => 'Coach Eko',
            'starts_at' => now()->addDays(2),
            'duration_minutes' => 60,
            'capacity' => 10,
            'is_active' => true,
        ]);
        ClassBooking::create([
            'user_id' => $member->id,
            'gym_class_id' => $class->id,
            'status' => ClassBooking::STATUS_BOOKED,
        ]);

        // Admin dashboard
        Sanctum::actingAs($this->admin);
        $adminDashboard = $this->getJson('/api/dashboard');
        $adminDashboard->assertStatus(200)
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonPath('data.stats.active_members', 1)
            ->assertJsonPath('data.stats.visits_today', 1)
            ->assertJsonPath('data.stats.transactions_month', 150000)
            ->assertJsonCount(6, 'data.revenue_chart')
            ->assertJsonCount(7, 'data.visits_chart')
            ->assertJsonPath('data.revenue_chart.5.total', 150000)
            ->assertJsonPath('data.visits_chart.6.total', 1);

        // Member dashboard
        Sanctum::actingAs($member);
        $memberDashboard = $this->getJson('/api/dashboard');
        $memberDashboard->assertStatus(200)
            ->assertJsonPath('data.role', 'member')
            ->assertJsonPath('data.stats.visits', 1)
            ->assertJsonPath('data.active_membership.id', $membership->id)
            ->assertJsonCount(1, 'data.recent_attendances')
            ->assertJsonPath('data.pending_payment.status', 'pending')
            ->assertJsonCount(1, 'data.upcoming_bookings')
            ->assertJsonPath('data.upcoming_bookings.0.gym_class.name', 'Boxing Fit');
    }

    public function test_admin_reports_aggregates_approved_payments_with_filters(): void
    {
        $member = User::factory()->create();
        $planVip = MembershipPlan::create([
            'name' => 'Paket VIP',
            'duration_days' => 90,
            'price' => 400000,
            'is_active' => true,
        ]);

        Payment::create([
            'user_id' => $member->id,
            'plan_id' => $this->plan->id,
            'amount' => 150000,
            'discount' => 25000,
            'total' => 125000,
            'status' => 'approved',
            'created_at' => now(),
        ]);

        Payment::create([
            'user_id' => $member->id,
            'plan_id' => $planVip->id,
            'amount' => 400000,
            'discount' => 0,
            'total' => 400000,
            'status' => 'approved',
            'created_at' => now(),
        ]);

        // Pending payment must NOT be counted
        Payment::create([
            'user_id' => $member->id,
            'plan_id' => $this->plan->id,
            'amount' => 150000,
            'discount' => 0,
            'total' => 150000,
            'status' => 'pending',
            'created_at' => now(),
        ]);

        Sanctum::actingAs($this->admin);

        // Invalid date range fails 422
        $this->getJson('/api/admin/reports?start_date='.today()->addDay()->toDateString().'&end_date='.today()->toDateString())
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['end_date']]);

        // All approved payments today
        $this->getJson('/api/admin/reports?start_date='.today()->toDateString().'&end_date='.today()->toDateString())
            ->assertStatus(200)
            ->assertJsonPath('data.metrics.total_transactions', 2)
            ->assertJsonPath('data.metrics.gross_amount', 550000)
            ->assertJsonPath('data.metrics.total_discount', 25000)
            ->assertJsonPath('data.metrics.total_revenue', 525000)
            ->assertJsonCount(2, 'data.plan_breakdown')
            ->assertJsonCount(2, 'data.payments');

        // Filter by plan_id
        $this->getJson('/api/admin/reports?start_date='.today()->toDateString().'&end_date='.today()->toDateString()."&plan_id={$this->plan->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.metrics.total_transactions', 1)
            ->assertJsonPath('data.metrics.total_revenue', 125000)
            ->assertJsonCount(1, 'data.payments');
    }
}

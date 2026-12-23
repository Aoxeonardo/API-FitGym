<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\ClassBooking;
use App\Models\GymClass;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StageOneSchemaAndSeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_required_tables_and_timezone_are_configured(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));

        foreach ([
            'users',
            'personal_access_tokens',
            'membership_plans',
            'vouchers',
            'payments',
            'memberships',
            'attendances',
            'gym_classes',
            'class_bookings',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} seharusnya ada.");
        }
    }

    public function test_seeder_populates_demo_accounts_plans_vouchers_classes_and_bookings(): void
    {
        $this->seed();

        $this->assertDatabaseHas('users', ['email' => 'admin@gym.com', 'role' => 'admin', 'is_active' => true]);
        $this->assertDatabaseHas('users', ['email' => 'member@gym.com', 'role' => 'member', 'is_active' => true]);
        $this->assertDatabaseHas('users', ['email' => 'budi@gym.com', 'role' => 'member', 'is_active' => true]);
        $this->assertDatabaseHas('users', ['email' => 'siti@gym.com', 'role' => 'member', 'is_active' => true]);

        $this->assertSame(4, MembershipPlan::count());
        $this->assertSame(3, Voucher::count());
        $this->assertSame(3, Payment::count());
        $this->assertSame(1, Membership::count());
        $this->assertSame(3, Attendance::count());
        $this->assertSame(4, GymClass::count());
        $this->assertSame(2, ClassBooking::count());

        $member = User::where('email', 'member@gym.com')->firstOrFail();
        $this->assertNotNull($member->activeMembership);
        $this->assertSame(Membership::PHASE_RUNNING, $member->activeMembership->phase);
    }

    public function test_membership_end_date_phase_and_active_membership_resolution(): void
    {
        $member = User::factory()->create();
        $plan = MembershipPlan::create([
            'name' => 'Paket 30 Hari',
            'duration_days' => 30,
            'price' => 150000,
            'is_active' => true,
        ]);

        // Formula: end_date = start_date + duration_days - 1
        $start = today();
        $expectedEnd = $start->copy()->addDays(29);
        $this->assertTrue(Membership::calculateEndDate($start, 30)->isSameDay($expectedEnd));
        $this->assertTrue(Membership::calculateEndDate($start, 1)->isSameDay($start));

        $endedPayment = Payment::create([
            'user_id' => $member->id,
            'plan_id' => $plan->id,
            'amount' => 150000,
            'discount' => 0,
            'total' => 150000,
            'status' => 'approved',
        ]);
        $runningPayment = Payment::create([
            'user_id' => $member->id,
            'plan_id' => $plan->id,
            'amount' => 150000,
            'discount' => 0,
            'total' => 150000,
            'status' => 'approved',
        ]);
        $upcomingPayment = Payment::create([
            'user_id' => $member->id,
            'plan_id' => $plan->id,
            'amount' => 150000,
            'discount' => 0,
            'total' => 150000,
            'status' => 'approved',
        ]);

        $endedMembership = Membership::create([
            'user_id' => $member->id,
            'plan_id' => $plan->id,
            'payment_id' => $endedPayment->id,
            'start_date' => today()->subDays(31),
            'end_date' => today()->subDay(),
            'status' => Membership::STATUS_ACTIVE,
        ]);

        $runningMembership = Membership::create([
            'user_id' => $member->id,
            'plan_id' => $plan->id,
            'payment_id' => $runningPayment->id,
            'start_date' => today(),
            'end_date' => today()->addDays(29),
            'status' => Membership::STATUS_ACTIVE,
        ]);

        $upcomingMembership = Membership::create([
            'user_id' => $member->id,
            'plan_id' => $plan->id,
            'payment_id' => $upcomingPayment->id,
            'start_date' => today()->addDays(30),
            'end_date' => today()->addDays(59),
            'status' => Membership::STATUS_ACTIVE,
        ]);

        $this->assertSame(Membership::PHASE_ENDED, $endedMembership->phase);
        $this->assertSame(Membership::PHASE_RUNNING, $runningMembership->phase);
        $this->assertSame(Membership::PHASE_UPCOMING, $upcomingMembership->phase);

        // User::activeMembership must resolve to running membership, ignoring upcoming and ended
        $member->refresh();
        $this->assertNotNull($member->activeMembership);
        $this->assertSame($runningMembership->id, $member->activeMembership->id);

        // Scheduled expiration command should only expire ended memberships
        $this->artisan('memberships:expire')->assertExitCode(0);

        $this->assertSame(Membership::STATUS_EXPIRED, $endedMembership->fresh()->status);
        $this->assertSame(Membership::STATUS_ACTIVE, $runningMembership->fresh()->status);
        $this->assertSame(Membership::STATUS_ACTIVE, $upcomingMembership->fresh()->status);
    }

    public function test_voucher_discount_calculation_and_class_booking_quota_constraints(): void
    {
        $voucherPercent = Voucher::create([
            'code' => '  hemat10 ',
            'type' => Voucher::TYPE_PERCENT,
            'value' => 10,
            'quota' => 5,
            'used_count' => 0,
            'valid_from' => today()->subDay(),
            'valid_until' => today()->addDay(),
            'is_active' => true,
        ]);
        $this->assertSame('HEMAT10', $voucherPercent->code);
        $this->assertSame(15000.0, $voucherPercent->calculateDiscount(150000));

        $voucherFixed = Voucher::create([
            'code' => 'POTONG300K',
            'type' => Voucher::TYPE_FIXED,
            'value' => 300000,
            'quota' => 5,
            'used_count' => 0,
            'valid_from' => today()->subDay(),
            'valid_until' => today()->addDay(),
            'is_active' => true,
        ]);
        $this->assertSame(150000.0, $voucherFixed->calculateDiscount(150000));

        $member1 = User::factory()->create();
        $member2 = User::factory()->create();
        $member3 = User::factory()->create();

        $gymClass = GymClass::create([
            'name' => 'Pilates Sore',
            'trainer_name' => 'Coach Ani',
            'starts_at' => now()->addDays(2),
            'duration_minutes' => 60,
            'capacity' => 5,
            'is_active' => true,
        ]);

        ClassBooking::create(['user_id' => $member1->id, 'gym_class_id' => $gymClass->id, 'status' => ClassBooking::STATUS_BOOKED]);
        ClassBooking::create(['user_id' => $member2->id, 'gym_class_id' => $gymClass->id, 'status' => ClassBooking::STATUS_ATTENDED]);
        ClassBooking::create(['user_id' => $member3->id, 'gym_class_id' => $gymClass->id, 'status' => ClassBooking::STATUS_CANCELLED]);

        $this->assertSame(2, $gymClass->occupiedQuota());
        $this->assertSame(3, $gymClass->remainingQuota());

        $this->expectException(QueryException::class);
        ClassBooking::create(['user_id' => $member1->id, 'gym_class_id' => $gymClass->id, 'status' => ClassBooking::STATUS_BOOKED]);
    }
}

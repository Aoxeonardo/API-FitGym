<?php

namespace Tests\Feature;

use App\Models\ClassBooking;
use App\Models\GymClass;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GymClassAndBookingApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    private User $otherMember;

    private MembershipPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->admin = User::factory()->admin()->create();
        $this->member = User::factory()->create(['role' => 'member']);
        $this->otherMember = User::factory()->create(['role' => 'member']);

        $this->plan = MembershipPlan::create([
            'name' => 'Paket Bulanan',
            'duration_days' => 30,
            'price' => 150000,
            'is_active' => true,
        ]);
    }

    private function giveActiveMembership(User $user, int $startOffsetDays = 0, int $durationDays = 30): Membership
    {
        $payment = Payment::create([
            'user_id' => $user->id,
            'plan_id' => $this->plan->id,
            'amount' => 150000,
            'discount' => 0,
            'total' => 150000,
            'status' => 'approved',
        ]);

        $startDate = today()->addDays($startOffsetDays);

        return Membership::create([
            'user_id' => $user->id,
            'plan_id' => $this->plan->id,
            'payment_id' => $payment->id,
            'start_date' => $startDate,
            'end_date' => Membership::calculateEndDate($startDate, $durationDays),
            'status' => 'active',
        ]);
    }

    public function test_admin_can_crud_classes_with_public_image_and_cannot_delete_class_with_participants(): void
    {
        Sanctum::actingAs($this->admin);

        // Reject invalid file format (pdf) and > 2 MB
        $this->postJson('/api/admin/classes', [
            'name' => 'Yoga Pagi',
            'trainer_name' => 'Coach Rina',
            'starts_at' => now()->addDays(2)->toDateTimeString(),
            'duration_minutes' => 60,
            'capacity' => 10,
            'is_active' => true,
            'image_file' => UploadedFile::fake()->create('kelas.pdf', 100, 'application/pdf'),
        ])->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['image_file']]);

        $this->postJson('/api/admin/classes', [
            'name' => 'Yoga Pagi',
            'trainer_name' => 'Coach Rina',
            'starts_at' => now()->addDays(2)->toDateTimeString(),
            'duration_minutes' => 60,
            'capacity' => 10,
            'is_active' => true,
            'image_file' => UploadedFile::fake()->image('besar.webp')->size(2500),
        ])->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['image_file']]);

        // Create valid class with image (webp allowed)
        $created = $this->post('/api/admin/classes', [
            'name' => 'Yoga Pagi',
            'trainer_name' => 'Coach Rina',
            'description' => 'Yoga santai untuk pemula.',
            'starts_at' => now()->addDays(2)->toDateTimeString(),
            'duration_minutes' => 60,
            'capacity' => 2,
            'is_active' => true,
            'image_file' => UploadedFile::fake()->image('yoga.webp'),
        ], ['Accept' => 'application/json']);

        $created->assertStatus(201)
            ->assertJsonPath('data.name', 'Yoga Pagi')
            ->assertJsonPath('data.remaining_quota', 2);

        $class = GymClass::findOrFail($created->json('data.id'));
        Storage::disk('public')->assertExists($class->image_path);
        $oldImagePath = $class->image_path;

        // Replace image on update
        $this->post("/api/admin/classes/{$class->id}", [
            '_method' => 'PUT',
            'name' => 'Yoga Pagi Updated',
            'trainer_name' => 'Coach Rina',
            'starts_at' => $class->starts_at->toDateTimeString(),
            'duration_minutes' => 75,
            'capacity' => 2,
            'is_active' => true,
            'image_file' => UploadedFile::fake()->image('yoga-baru.png'),
        ], ['Accept' => 'application/json'])->assertStatus(200)
            ->assertJsonPath('data.name', 'Yoga Pagi Updated');

        Storage::disk('public')->assertMissing($oldImagePath);
        Storage::disk('public')->assertExists($class->fresh()->image_path);

        // Add participant -> cannot delete class anymore, nor shrink capacity below participants
        ClassBooking::create([
            'user_id' => $this->member->id,
            'gym_class_id' => $class->id,
            'status' => ClassBooking::STATUS_BOOKED,
        ]);
        ClassBooking::create([
            'user_id' => $this->otherMember->id,
            'gym_class_id' => $class->id,
            'status' => ClassBooking::STATUS_BOOKED,
        ]);

        $this->patchJson("/api/admin/classes/{$class->id}", ['capacity' => 1])
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['capacity']]);

        $this->deleteJson("/api/admin/classes/{$class->id}")
            ->assertStatus(409);

        // Unused class CAN be deleted (and cleans up image)
        $unused = GymClass::create([
            'name' => 'Kelas Kosong',
            'trainer_name' => 'Coach B',
            'starts_at' => now()->addDays(3),
            'duration_minutes' => 45,
            'capacity' => 10,
            'image_path' => UploadedFile::fake()->image('kosong.jpg')->store('classes', 'public'),
            'is_active' => true,
        ]);

        $this->deleteJson("/api/admin/classes/{$unused->id}")->assertStatus(200);
        $this->assertDatabaseMissing('gym_classes', ['id' => $unused->id]);
        Storage::disk('public')->assertMissing($unused->image_path);
    }

    public function test_member_booking_checks_membership_on_class_date_capacity_and_prevents_rebooking_after_cancel(): void
    {
        // Member's membership is valid ONLY for today .. today+3
        $this->giveActiveMembership($this->member, 0, 4);
        // Other member has full 30-day membership
        $this->giveActiveMembership($this->otherMember, 0, 30);

        $classInTwoDays = GymClass::create([
            'name' => 'HIIT Class',
            'trainer_name' => 'Coach Dimas',
            'starts_at' => now()->addDays(2),
            'duration_minutes' => 45,
            'capacity' => 1,
            'is_active' => true,
        ]);

        $classSameNameDifferentDay = GymClass::create([
            'name' => 'HIIT Class',
            'trainer_name' => 'Coach Dimas',
            'starts_at' => now()->addDays(3),
            'duration_minutes' => 45,
            'capacity' => 5,
            'is_active' => true,
        ]);

        $classAfterMembershipEnds = GymClass::create([
            'name' => 'HIIT Minggu Depan',
            'trainer_name' => 'Coach Dimas',
            'starts_at' => now()->addDays(10),
            'duration_minutes' => 45,
            'capacity' => 5,
            'is_active' => true,
        ]);

        $startedClass = GymClass::create([
            'name' => 'Kelas Sudah Mulai',
            'trainer_name' => 'Coach Dimas',
            'starts_at' => now()->subHour(),
            'duration_minutes' => 45,
            'capacity' => 5,
            'is_active' => true,
        ]);

        Sanctum::actingAs($this->member);

        // Cannot book class whose date falls outside membership end_date
        $this->postJson("/api/classes/{$classAfterMembershipEnds->id}/book")
            ->assertStatus(422);

        // Cannot book class that already started
        $this->postJson("/api/classes/{$startedClass->id}/book")
            ->assertStatus(422);

        // Book classInTwoDays succeeds (capacity 1 -> now full)
        $bookingResp = $this->postJson("/api/classes/{$classInTwoDays->id}/book");
        $bookingResp->assertStatus(201)->assertJsonPath('data.status', 'booked');
        $bookingId = $bookingResp->json('data.id');

        // Duplicate booking on same class fails
        $this->postJson("/api/classes/{$classInTwoDays->id}/book")->assertStatus(409);

        // Other member cannot book full class
        Sanctum::actingAs($this->otherMember);
        $this->postJson("/api/classes/{$classInTwoDays->id}/book")->assertStatus(409);

        // Original member cancels booking (> 2 hours before start) -> quota opens for otherMember!
        Sanctum::actingAs($this->member);
        $this->patchJson("/api/my/bookings/{$bookingId}/cancel")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'cancelled');

        // Per user rule: member CANNOT re-book the same cancelled class session
        $this->postJson("/api/classes/{$classInTwoDays->id}/book")->assertStatus(409);

        // Member CAN book the same class name on a DIFFERENT day (different gym_class_id)
        $this->postJson("/api/classes/{$classSameNameDifferentDay->id}/book")
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'booked');

        // Other member CAN now book the freed spot on classInTwoDays
        Sanctum::actingAs($this->otherMember);
        $this->postJson("/api/classes/{$classInTwoDays->id}/book")
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'booked');
    }

    public function test_cancel_deadline_two_hours_ownership_and_admin_attend(): void
    {
        $this->giveActiveMembership($this->member, 0, 30);

        $soonClass = GymClass::create([
            'name' => 'Spinning Express',
            'trainer_name' => 'Coach Raka',
            'starts_at' => now()->addMinutes(90), // < 2 hours from now
            'duration_minutes' => 45,
            'capacity' => 10,
            'is_active' => true,
        ]);

        $laterClass = GymClass::create([
            'name' => 'Spinning Malam',
            'trainer_name' => 'Coach Raka',
            'starts_at' => now()->addHours(5),
            'duration_minutes' => 45,
            'capacity' => 10,
            'is_active' => true,
        ]);

        Sanctum::actingAs($this->member);

        $soonBookingId = $this->postJson("/api/classes/{$soonClass->id}/book")
            ->assertStatus(201)
            ->json('data.id');

        $laterBookingId = $this->postJson("/api/classes/{$laterClass->id}/book")
            ->assertStatus(201)
            ->json('data.id');

        // Cancel within 2 hours of class start is rejected
        $this->patchJson("/api/my/bookings/{$soonBookingId}/cancel")->assertStatus(422);

        // Member listing shows remaining_quota and my_booking
        $this->getJson('/api/classes')
            ->assertStatus(200)
            ->assertJsonPath('data.0.remaining_quota', 9)
            ->assertJsonPath('data.0.my_booking.status', 'booked');

        $this->getJson('/api/my/bookings')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');

        // Other member cannot cancel another member's booking
        Sanctum::actingAs($this->otherMember);
        $this->patchJson("/api/my/bookings/{$laterBookingId}/cancel")->assertStatus(403);

        // Admin views participants and marks attendance
        Sanctum::actingAs($this->admin);
        $this->getJson("/api/admin/classes/{$laterClass->id}/bookings")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.gym_class.occupied_quota', 1)
            ->assertJsonPath('meta.gym_class.remaining_quota', 9);

        $this->patchJson("/api/admin/bookings/{$laterBookingId}/attend")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'attended');

        // Marking attended again fails 409
        $this->patchJson("/api/admin/bookings/{$laterBookingId}/attend")->assertStatus(409);

        // Cancelled booking cannot be marked attended
        Sanctum::actingAs($this->member);
        $laterClass2 = GymClass::create([
            'name' => 'Pilates Pagi',
            'trainer_name' => 'Coach Rina',
            'starts_at' => now()->addHours(6),
            'duration_minutes' => 60,
            'capacity' => 10,
            'is_active' => true,
        ]);
        $cancelledBookingId = $this->postJson("/api/classes/{$laterClass2->id}/book")->json('data.id');
        $this->patchJson("/api/my/bookings/{$cancelledBookingId}/cancel")->assertStatus(200);

        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/admin/bookings/{$cancelledBookingId}/attend")->assertStatus(409);
    }
}

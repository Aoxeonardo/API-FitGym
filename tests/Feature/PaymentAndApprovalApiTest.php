<?php

namespace Tests\Feature;

use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PaymentAndApprovalApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    private User $otherMember;

    private MembershipPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');

        $this->admin = User::factory()->admin()->create();
        $this->member = User::factory()->create(['role' => 'member']);
        $this->otherMember = User::factory()->create(['role' => 'member']);

        $this->plan = MembershipPlan::create([
            'name' => 'Paket Bulanan Pro',
            'duration_days' => 30,
            'price' => 200000,
            'is_active' => true,
        ]);
    }

    public function test_checkout_validates_file_type_size_and_stores_proof_on_private_disk(): void
    {
        Sanctum::actingAs($this->member);

        // Reject PDF & WEBP per user requirement
        $this->postJson('/api/my/payments', [
            'plan_id' => $this->plan->id,
            'proof_file' => UploadedFile::fake()->create('bukti.pdf', 200, 'application/pdf'),
        ])->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['proof_file']]);

        $this->postJson('/api/my/payments', [
            'plan_id' => $this->plan->id,
            'proof_file' => UploadedFile::fake()->create('bukti.webp', 200, 'image/webp'),
        ])->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['proof_file']]);

        // Reject oversized (> 3072 KB)
        $this->postJson('/api/my/payments', [
            'plan_id' => $this->plan->id,
            'proof_file' => UploadedFile::fake()->image('besar.jpg')->size(4000),
        ])->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['proof_file']]);

        $voucher = Voucher::create([
            'code' => 'HEMAT50',
            'type' => 'fixed',
            'value' => 50000,
            'quota' => 5,
            'used_count' => 0,
            'valid_from' => today()->subDay(),
            'valid_until' => today()->addDays(5),
            'is_active' => true,
        ]);

        // Valid JPG checkout (attempts to tamper total/amount are ignored)
        $response = $this->post('/api/my/payments', [
            'plan_id' => $this->plan->id,
            'voucher_code' => 'hemat50',
            'amount' => 100,
            'total' => 100,
            'proof_file' => UploadedFile::fake()->image('bukti.jpg'),
        ], ['Accept' => 'application/json']);

        $response->assertStatus(201)
            ->assertJsonPath('data.amount', 200000)
            ->assertJsonPath('data.discount', 50000)
            ->assertJsonPath('data.total', 150000)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.has_proof', true);

        $payment = Payment::firstOrFail();
        Storage::disk('local')->assertExists($payment->proof_path);
        Storage::disk('public')->assertMissing($payment->proof_path);

        // Voucher used_count is NOT incremented until approved
        $this->assertSame(0, $voucher->fresh()->used_count);
    }

    public function test_private_proof_is_accessible_only_by_owner_and_admin(): void
    {
        $path = UploadedFile::fake()->image('transfer.png')->store('proofs', 'local');

        $payment = Payment::create([
            'user_id' => $this->member->id,
            'plan_id' => $this->plan->id,
            'amount' => 200000,
            'discount' => 0,
            'total' => 200000,
            'proof_path' => $path,
            'status' => 'pending',
        ]);

        // Guest -> 401
        $this->getJson("/api/payments/{$payment->id}/proof")->assertStatus(401);

        // Other member -> 403 on detail & proof
        Sanctum::actingAs($this->otherMember);
        $this->getJson("/api/my/payments/{$payment->id}")->assertStatus(403);
        $this->getJson("/api/payments/{$payment->id}/proof")->assertStatus(403);

        // Owner -> 200
        Sanctum::actingAs($this->member);
        $this->getJson("/api/my/payments/{$payment->id}")->assertStatus(200);
        $this->get("/api/payments/{$payment->id}/proof")->assertStatus(200);

        // Admin -> 200
        Sanctum::actingAs($this->admin);
        $this->get("/api/payments/{$payment->id}/proof")->assertStatus(200);
    }

    public function test_admin_approve_creates_membership_with_exact_end_date_and_stacks_extension(): void
    {
        $voucher = Voucher::create([
            'code' => 'POTONG20',
            'type' => 'percent',
            'value' => 20,
            'quota' => 2,
            'used_count' => 0,
            'valid_from' => today()->subDay(),
            'valid_until' => today()->addDays(10),
            'is_active' => true,
        ]);

        $payment1 = Payment::create([
            'user_id' => $this->member->id,
            'plan_id' => $this->plan->id,
            'voucher_id' => $voucher->id,
            'amount' => 200000,
            'discount' => 40000,
            'total' => 160000,
            'status' => 'pending',
        ]);

        $payment2 = Payment::create([
            'user_id' => $this->member->id,
            'plan_id' => $this->plan->id,
            'amount' => 200000,
            'discount' => 0,
            'total' => 200000,
            'status' => 'pending',
        ]);

        Sanctum::actingAs($this->admin);

        // Approve first payment -> starts today, ends today + 29
        $approve1 = $this->postJson("/api/admin/payments/{$payment1->id}/approve");
        $approve1->assertStatus(200)
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.membership.start_date', today()->toDateString())
            ->assertJsonPath('data.membership.end_date', today()->addDays(29)->toDateString())
            ->assertJsonPath('data.membership.phase', 'running');

        $this->assertSame(1, $voucher->fresh()->used_count);

        // Approve second payment -> stacks cleanly starting today + 30, ends today + 59 (phase: upcoming)
        $approve2 = $this->postJson("/api/admin/payments/{$payment2->id}/approve");
        $approve2->assertStatus(200)
            ->assertJsonPath('data.membership.start_date', today()->addDays(30)->toDateString())
            ->assertJsonPath('data.membership.end_date', today()->addDays(59)->toDateString())
            ->assertJsonPath('data.membership.phase', 'upcoming');

        // Re-approving an already approved payment fails with 409
        $this->postJson("/api/admin/payments/{$payment1->id}/approve")->assertStatus(409);

        // Active running membership on User still points to first membership
        $this->assertSame(
            today()->addDays(29)->toDateString(),
            $this->member->fresh()->activeMembership->end_date->toDateString()
        );
    }

    public function test_approve_rechecks_voucher_quota_and_reject_requires_reason(): void
    {
        $voucher = Voucher::create([
            'code' => 'TERBATAS',
            'type' => 'fixed',
            'value' => 25000,
            'quota' => 1,
            'used_count' => 1, // Exhausted after checkout
            'valid_from' => today()->subDay(),
            'valid_until' => today()->addDays(5),
            'is_active' => true,
        ]);

        $paymentPendingQuota = Payment::create([
            'user_id' => $this->member->id,
            'plan_id' => $this->plan->id,
            'voucher_id' => $voucher->id,
            'amount' => 200000,
            'discount' => 25000,
            'total' => 175000,
            'status' => 'pending',
        ]);

        $paymentToReject = Payment::create([
            'user_id' => $this->otherMember->id,
            'plan_id' => $this->plan->id,
            'amount' => 200000,
            'discount' => 0,
            'total' => 200000,
            'status' => 'pending',
        ]);

        Sanctum::actingAs($this->admin);

        // Approve fails because voucher quota is exhausted on re-check
        $this->postJson("/api/admin/payments/{$paymentPendingQuota->id}/approve")
            ->assertStatus(409);
        $this->assertSame('pending', $paymentPendingQuota->fresh()->status);
        $this->assertDatabaseMissing('memberships', ['payment_id' => $paymentPendingQuota->id]);

        // Reject without reason fails 422
        $this->postJson("/api/admin/payments/{$paymentToReject->id}/reject", [])
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['reject_reason']]);

        // Reject with reason succeeds
        $this->postJson("/api/admin/payments/{$paymentToReject->id}/reject", [
            'reject_reason' => 'Nominal transfer tidak sesuai.',
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.reject_reason', 'Nominal transfer tidak sesuai.');

        // Cannot reject again
        $this->postJson("/api/admin/payments/{$paymentToReject->id}/reject", [
            'reject_reason' => 'Ulang.',
        ])->assertStatus(409);
    }
}

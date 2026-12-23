<?php

namespace Tests\Feature;

use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlanVoucherUserApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->member = User::factory()->create(['role' => 'member']);
    }

    public function test_admin_can_crud_plans_and_filter_sort_paginate(): void
    {
        Sanctum::actingAs($this->admin);

        // Validation error 422
        $this->postJson('/api/admin/plans', [])
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['name', 'duration_days', 'price', 'is_active']]);

        // Create plans
        $created = $this->postJson('/api/admin/plans', [
            'name' => 'Paket Platinum',
            'duration_days' => 60,
            'price' => 300000,
            'description' => 'Akses 2 bulan penuh.',
            'is_active' => true,
        ]);

        $created->assertStatus(201)
            ->assertJsonPath('data.name', 'Paket Platinum')
            ->assertJsonPath('data.price', 300000);

        $planId = $created->json('data.id');

        MembershipPlan::create([
            'name' => 'Paket Hemat Nonaktif',
            'duration_days' => 14,
            'price' => 75000,
            'is_active' => false,
        ]);

        // List with q, status, sort, per_page
        $list = $this->getJson('/api/admin/plans?q=Platinum&status=active&sort=price&dir=asc&per_page=5');
        $list->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.sort', 'price')
            ->assertJsonPath('meta.dir', 'asc');

        // Detail & update (PATCH partial)
        $this->getJson("/api/admin/plans/{$planId}")->assertStatus(200);
        $this->patchJson("/api/admin/plans/{$planId}", [
            'price' => 350000,
        ])->assertStatus(200)
            ->assertJsonPath('data.price', 350000)
            ->assertJsonPath('data.is_active', true);

        // Delete unused plan succeeds
        $this->deleteJson("/api/admin/plans/{$planId}")->assertStatus(200);
        $this->assertDatabaseMissing('membership_plans', ['id' => $planId]);
    }

    public function test_plan_used_in_transaction_cannot_be_deleted(): void
    {
        Sanctum::actingAs($this->admin);

        $plan = MembershipPlan::create([
            'name' => 'Paket Terpakai',
            'duration_days' => 30,
            'price' => 150000,
            'is_active' => true,
        ]);

        Payment::create([
            'user_id' => $this->member->id,
            'plan_id' => $plan->id,
            'amount' => 150000,
            'discount' => 0,
            'total' => 150000,
            'status' => 'pending',
        ]);

        $this->deleteJson("/api/admin/plans/{$plan->id}")
            ->assertStatus(409)
            ->assertJsonStructure(['message', 'data', 'meta']);

        $this->assertDatabaseHas('membership_plans', ['id' => $plan->id]);
    }

    public function test_admin_can_crud_vouchers_with_business_rules(): void
    {
        Sanctum::actingAs($this->admin);

        // Percent > 100 & valid_until < valid_from fail validation
        $this->postJson('/api/admin/vouchers', [
            'code' => 'diskonbesar',
            'type' => 'percent',
            'value' => 120,
            'quota' => 5,
            'valid_from' => today()->addDays(5)->toDateString(),
            'valid_until' => today()->toDateString(),
            'is_active' => true,
        ])->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['value', 'valid_until']]);

        // Valid creation uppercases code
        $created = $this->postJson('/api/admin/vouchers', [
            'code' => 'promo2026',
            'type' => 'percent',
            'value' => 25,
            'quota' => 10,
            'valid_from' => today()->toDateString(),
            'valid_until' => today()->addDays(10)->toDateString(),
            'is_active' => true,
        ]);

        $created->assertStatus(201)
            ->assertJsonPath('data.code', 'PROMO2026')
            ->assertJsonPath('data.used_count', 0);

        $voucher = Voucher::findOrFail($created->json('data.id'));
        $voucher->update(['used_count' => 4]);

        // Cannot lower quota below used_count
        $this->patchJson("/api/admin/vouchers/{$voucher->id}", [
            'quota' => 3,
        ])->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['quota']]);

        // Filter active
        $this->getJson('/api/admin/vouchers?status=active&type=percent')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        // Delete used voucher blocked if attached to payment
        $plan = MembershipPlan::create([
            'name' => 'Paket Basic',
            'duration_days' => 30,
            'price' => 100000,
            'is_active' => true,
        ]);
        Payment::create([
            'user_id' => $this->member->id,
            'plan_id' => $plan->id,
            'voucher_id' => $voucher->id,
            'amount' => 100000,
            'discount' => 25000,
            'total' => 75000,
            'status' => 'approved',
        ]);

        $this->deleteJson("/api/admin/vouchers/{$voucher->id}")
            ->assertStatus(409);
    }

    public function test_admin_can_manage_users_without_delete_and_cannot_demote_or_deactivate_self(): void
    {
        $memberToken = $this->member->createToken('auth-token')->plainTextToken;

        Sanctum::actingAs($this->admin);

        // Create user
        $create = $this->postJson('/api/admin/users', [
            'name' => 'Member Baru',
            'email' => 'baru@gym.com',
            'phone' => '081234567800',
            'role' => 'member',
            'is_active' => true,
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);
        $create->assertStatus(201)->assertJsonPath('data.email', 'baru@gym.com');

        // Admin cannot deactivate or demote self
        $this->patchJson("/api/admin/users/{$this->admin->id}", [
            'is_active' => false,
            'role' => 'member',
        ])->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['is_active', 'role']]);

        // Deactivating another user revokes all their tokens
        $this->patchJson("/api/admin/users/{$this->member->id}", [
            'is_active' => false,
        ])->assertStatus(200)
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->app['auth']->forgetGuards();
        $this->withToken($memberToken)->getJson('/api/me')->assertStatus(401);

        // No DELETE endpoint for users
        Sanctum::actingAs($this->admin);
        $this->deleteJson("/api/admin/users/{$this->member->id}")
            ->assertStatus(405)
            ->assertJsonStructure(['message', 'data', 'meta']);
    }

    public function test_member_can_view_active_plans_check_voucher_and_respects_role_boundaries(): void
    {
        $activePlan = MembershipPlan::create([
            'name' => 'Paket Aktif',
            'duration_days' => 30,
            'price' => 200000,
            'is_active' => true,
        ]);

        $inactivePlan = MembershipPlan::create([
            'name' => 'Paket Nonaktif',
            'duration_days' => 30,
            'price' => 100000,
            'is_active' => false,
        ]);

        Voucher::create([
            'code' => 'HEMAT20',
            'type' => 'percent',
            'value' => 20,
            'quota' => 10,
            'used_count' => 0,
            'valid_from' => today()->subDay(),
            'valid_until' => today()->addDays(5),
            'is_active' => true,
        ]);

        Sanctum::actingAs($this->member);

        // Only active plans returned
        $this->getJson('/api/plans')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Paket Aktif');

        $this->getJson("/api/plans/{$activePlan->id}")->assertStatus(200);
        $this->getJson("/api/plans/{$inactivePlan->id}")->assertStatus(404);

        // Check valid voucher
        $this->postJson('/api/vouchers/check', [
            'code' => 'hemat20',
            'plan_id' => $activePlan->id,
        ])->assertStatus(200)
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.amount', 200000)
            ->assertJsonPath('data.discount', 40000)
            ->assertJsonPath('data.total', 160000);

        // Check invalid voucher
        $this->postJson('/api/vouchers/check', [
            'code' => 'TIDAKADA',
            'plan_id' => $activePlan->id,
        ])->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['code']]);

        // Member cannot access admin routes
        $this->getJson('/api/admin/plans')->assertStatus(403);

        // Admin cannot access member routes
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/plans')->assertStatus(403);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthAndRoleApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_always_creates_active_member_and_returns_standard_format(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Andi Wijaya',
            'email' => '  ANDI@GYM.COM ',
            'phone' => '081234567899',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'role' => 'admin',
            'is_active' => false,
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'message',
                'data' => [
                    'token',
                    'token_type',
                    'user' => ['id', 'name', 'email', 'phone', 'role', 'is_active'],
                ],
                'meta',
            ])
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.email', 'andi@gym.com')
            ->assertJsonPath('data.user.role', 'member')
            ->assertJsonPath('data.user.is_active', true)
            ->assertJsonPath('meta', null);

        $this->assertDatabaseHas('users', [
            'email' => 'andi@gym.com',
            'role' => 'member',
            'is_active' => true,
        ]);
    }

    public function test_register_validation_returns_422_with_indonesian_errors(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => '',
            'email' => 'bukan-email',
            'password' => '123',
            'password_confirmation' => '456',
        ]);

        $response->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['name', 'email', 'password']])
            ->assertJsonMissingPath('data');
    }

    public function test_login_returns_token_and_active_membership_for_valid_user(): void
    {
        $member = User::factory()->create([
            'email' => 'member@gym.com',
            'password' => 'password123',
            'role' => 'member',
            'is_active' => true,
        ]);

        $plan = MembershipPlan::create([
            'name' => 'Paket Bulanan',
            'duration_days' => 30,
            'price' => 150000,
            'is_active' => true,
        ]);

        $payment = Payment::create([
            'user_id' => $member->id,
            'plan_id' => $plan->id,
            'amount' => 150000,
            'discount' => 0,
            'total' => 150000,
            'status' => 'approved',
        ]);

        Membership::create([
            'user_id' => $member->id,
            'plan_id' => $plan->id,
            'payment_id' => $payment->id,
            'start_date' => today(),
            'end_date' => Membership::calculateEndDate(today(), 30),
            'status' => Membership::STATUS_ACTIVE,
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'member@gym.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.user.email', 'member@gym.com')
            ->assertJsonPath('data.user.active_membership.plan.name', 'Paket Bulanan')
            ->assertJsonPath('data.user.active_membership.phase', 'running');
    }

    public function test_inactive_user_cannot_login_and_existing_token_is_revoked(): void
    {
        $inactive = User::factory()->inactive()->create([
            'email' => 'nonaktif@gym.com',
            'password' => 'password123',
        ]);

        $loginResponse = $this->postJson('/api/login', [
            'email' => 'nonaktif@gym.com',
            'password' => 'password123',
        ]);

        $loginResponse->assertStatus(403)
            ->assertJsonStructure(['message', 'data', 'meta']);

        // Simulate user having an older active token before being deactivated
        $activeUser = User::factory()->create(['is_active' => true]);
        $token = $activeUser->createToken('auth-token')->plainTextToken;
        $activeUser->update(['is_active' => false]);

        $meResponse = $this->withToken($token)->getJson('/api/me');
        $meResponse->assertStatus(403);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_is_throttled_after_five_attempts(): void
    {
        User::factory()->create([
            'email' => 'throttle@gym.com',
            'password' => 'password123',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', [
                'email' => 'throttle@gym.com',
                'password' => 'salah',
            ])->assertStatus(422);
        }

        $throttled = $this->postJson('/api/login', [
            'email' => 'throttle@gym.com',
            'password' => 'salah',
        ]);

        $throttled->assertStatus(429)
            ->assertJsonStructure(['message', 'data', 'meta']);
    }

    public function test_me_and_logout_invalidate_bearer_token(): void
    {
        $this->getJson('/api/me')
            ->assertStatus(401)
            ->assertJsonStructure(['message', 'data', 'meta']);

        $user = User::factory()->create([
            'email' => 'aktif@gym.com',
            'password' => 'password123',
        ]);

        $token = $this->postJson('/api/login', [
            'email' => 'aktif@gym.com',
            'password' => 'password123',
        ])->json('data.token');

        $this->withToken($token)->getJson('/api/me')
            ->assertStatus(200)
            ->assertJsonPath('data.email', 'aktif@gym.com');

        $this->withToken($token)->postJson('/api/logout')
            ->assertStatus(200)
            ->assertJsonPath('data', null);

        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/me')
            ->assertStatus(401);
    }

    public function test_role_middleware_and_404_return_standard_json(): void
    {
        Route::middleware(['auth:sanctum', 'active', 'role:admin'])->get('/api/_test-admin-only', fn () => response()->json(['ok' => true]));
        Route::middleware(['auth:sanctum', 'active', 'role:member'])->get('/api/_test-member-only', fn () => response()->json(['ok' => true]));

        $member = User::factory()->create(['role' => 'member']);
        $admin = User::factory()->admin()->create();

        Sanctum::actingAs($member);
        $this->getJson('/api/_test-admin-only')
            ->assertStatus(403)
            ->assertJsonStructure(['message', 'data', 'meta']);
        $this->getJson('/api/_test-member-only')->assertStatus(200);

        Sanctum::actingAs($admin);
        $this->getJson('/api/_test-member-only')
            ->assertStatus(403)
            ->assertJsonStructure(['message', 'data', 'meta']);
        $this->getJson('/api/_test-admin-only')->assertStatus(200);

        $this->getJson('/api/endpoint-tidak-ada')
            ->assertStatus(404)
            ->assertJsonStructure(['message', 'data', 'meta']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SecurityAndCorsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_requests_to_protected_endpoints_return_401_json(): void
    {
        $endpoints = [
            ['POST', '/api/logout'],
            ['GET', '/api/me'],
            ['GET', '/api/dashboard'],
            ['GET', '/api/payments/1/proof'],
            ['GET', '/api/plans'],
            ['GET', '/api/plans/1'],
            ['POST', '/api/vouchers/check'],
            ['GET', '/api/my/payments'],
            ['POST', '/api/my/payments'],
            ['GET', '/api/my/payments/1'],
            ['GET', '/api/my/attendances'],
            ['GET', '/api/classes'],
            ['POST', '/api/classes/1/book'],
            ['GET', '/api/my/bookings'],
            ['PATCH', '/api/my/bookings/1/cancel'],
            ['GET', '/api/admin/plans'],
            ['GET', '/api/admin/vouchers'],
            ['GET', '/api/admin/users'],
            ['GET', '/api/admin/classes'],
            ['GET', '/api/admin/classes/1/bookings'],
            ['PATCH', '/api/admin/bookings/1/attend'],
            ['GET', '/api/admin/payments'],
            ['POST', '/api/admin/payments/1/approve'],
            ['POST', '/api/admin/payments/1/reject'],
            ['GET', '/api/admin/attendances'],
            ['POST', '/api/admin/attendances'],
            ['GET', '/api/admin/members/active'],
            ['GET', '/api/admin/reports'],
        ];

        foreach ($endpoints as [$method, $uri]) {
            $this->json($method, $uri)
                ->assertStatus(401)
                ->assertJsonStructure(['message', 'data', 'meta']);
        }
    }

    public function test_cross_role_access_returns_403_json(): void
    {
        $admin = User::factory()->admin()->create();
        $member = User::factory()->create(['role' => 'member']);

        Sanctum::actingAs($member);
        foreach ([
            ['GET', '/api/admin/plans'],
            ['GET', '/api/admin/vouchers'],
            ['GET', '/api/admin/users'],
            ['GET', '/api/admin/classes'],
            ['GET', '/api/admin/payments'],
            ['GET', '/api/admin/attendances'],
            ['GET', '/api/admin/members/active'],
            ['GET', '/api/admin/reports'],
        ] as [$method, $uri]) {
            $this->json($method, $uri)
                ->assertStatus(403)
                ->assertJsonStructure(['message', 'data', 'meta']);
        }

        Sanctum::actingAs($admin);
        foreach ([
            ['GET', '/api/plans'],
            ['POST', '/api/vouchers/check'],
            ['GET', '/api/my/payments'],
            ['GET', '/api/my/attendances'],
            ['GET', '/api/classes'],
            ['GET', '/api/my/bookings'],
        ] as [$method, $uri]) {
            $this->json($method, $uri)
                ->assertStatus(403)
                ->assertJsonStructure(['message', 'data', 'meta']);
        }
    }

    public function test_cors_allows_configured_frontend_origin_and_blocks_unknown_origins(): void
    {
        $allowedOrigin = 'http://localhost:5173';

        $allowedResponse = $this->withHeaders([
            'Origin' => $allowedOrigin,
        ])->postJson('/api/login', [
            'email' => 'none@gym.com',
            'password' => 'wrong',
        ]);

        $allowedResponse->assertHeader('Access-Control-Allow-Origin', $allowedOrigin);

        $blockedOrigin = 'https://unauthorized.example';
        $blockedResponse = $this->withHeaders([
            'Origin' => $blockedOrigin,
        ])->postJson('/api/login', [
            'email' => 'none@gym.com',
            'password' => 'wrong',
        ]);

        $allowOriginHeader = $blockedResponse->headers->get('Access-Control-Allow-Origin');
        $this->assertNotSame('*', $allowOriginHeader);
        $this->assertNotSame($blockedOrigin, $allowOriginHeader);
    }

    public function test_seed_if_empty_command_seeds_once_and_skips_when_users_exist(): void
    {
        $this->assertSame(0, User::count());

        $this->artisan('db:seed-if-empty')->assertExitCode(0);
        $firstCount = User::count();
        $this->assertGreaterThan(0, $firstCount);

        // Running again must safely skip without duplicate key error
        $this->artisan('db:seed-if-empty')->assertExitCode(0);
        $this->assertSame($firstCount, User::count());
    }

    public function test_trusted_proxy_generates_https_asset_urls_behind_railway(): void
    {
        $admin = User::factory()->admin()->create();
        $member = User::factory()->create(['role' => 'member']);
        $plan = MembershipPlan::create([
            'name' => 'Paket Proxy Test',
            'duration_days' => 30,
            'price' => 100000,
            'is_active' => true,
        ]);
        $payment = Payment::create([
            'user_id' => $member->id,
            'plan_id' => $plan->id,
            'amount' => 100000,
            'discount' => 0,
            'total' => 100000,
            'proof_path' => 'proofs/sample.jpg',
            'status' => 'pending',
        ]);

        Sanctum::actingAs($admin);

        $response = $this->withHeaders([
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'api-fitgym.up.railway.app',
            'X-Forwarded-Port' => '443',
        ])->getJson("/api/admin/payments/{$payment->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.proof_url', "https://api-fitgym.up.railway.app/api/payments/{$payment->id}/proof");
    }
}

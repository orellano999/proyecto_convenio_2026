<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class TokenPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_issues_an_eight_hour_token_with_an_explicit_expiration(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        $response = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password']);
        $response->assertOk()->assertJsonPath('expires_at', now()->addHours(8)->startOfSecond()->toIso8601String());
        $token = PersonalAccessToken::findToken($response->json('token'));
        $this->assertTrue($token->expires_at->equalTo(now()->addHours(8)->startOfSecond()));
        $this->assertNotSame($response->json('token'), $token->token);
    }

    public function test_tokens_expire_even_if_they_have_been_used(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        $token = $user->createToken('test', ['*'], now()->addHours(8))->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();
        $this->travel(8)->hours();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_legacy_tokens_without_expires_at_also_expire_after_eight_hours(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('legacy');
        $token->accessToken->forceFill(['created_at' => now()->subHours(9)])->save();
        $this->withToken($token->plainTextToken)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $first = $user->createToken('first');
        $second = $user->createToken('second');
        $this->withToken($first->plainTextToken)->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $first->accessToken->id]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $second->accessToken->id]);
    }

    public function test_bulk_deactivation_immediately_revokes_tokens_and_sessions(): void
    {
        $user = User::factory()->create();
        $first = $user->createToken('first')->plainTextToken;
        $user->createToken('second');
        DB::table('sessions')->insert([
            'id' => 'session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time(),
        ]);
        DB::table('users')->where('id', $user->id)->update(['active' => false]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('sessions', 0);
        $this->withToken($first)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_disabled_account_cannot_use_a_token_created_outside_login(): void
    {
        $user = User::factory()->create(['active' => false]);
        $token = $user->createToken('test')->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertUnauthorized();
    }

    public function test_pruning_retains_recently_expired_tokens_but_removes_older_ones(): void
    {
        $user = User::factory()->create();
        $expired = $user->createToken('expired', ['*'], now()->subHours(25))->accessToken;
        $recent = $user->createToken('recent', ['*'], now()->subHour())->accessToken;
        $valid = $user->createToken('valid', ['*'], now()->addHour())->accessToken;
        $this->artisan('sanctum:prune-expired', ['--hours' => 24])->assertSuccessful();
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $expired->id]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $recent->id]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $valid->id]);
    }
}

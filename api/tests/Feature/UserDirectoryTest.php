<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_creates_scoped_accounts_and_can_explicitly_assign_global_review(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin, 'active' => true]);
        $unit = Unit::create(['name' => 'Ingeniería', 'code' => 'FING', 'type' => 'facultad']);
        foreach ([['gestor', $unit->id], ['consulta', $unit->id], ['revisor', $unit->id], ['revisor', null]] as [$role, $unitId]) {
            $email = $role.($unitId ?? 'global').'@example.test';
            $payload = ['name' => 'Prueba', 'email' => $email, 'password' => 'Password123!',
                'password_confirmation' => 'Password123!', 'role' => $role, 'unit_id' => $unitId];
            $response = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/users', $payload)
                ->assertCreated()->assertJsonPath('data.role', $role)
                ->assertJsonPath('data.has_global_scope', $unitId === null)->assertJsonMissingPath('data.password');
            $this->assertDatabaseHas('audit_logs', ['user_id' => $admin->id, 'model_id' => $response->json('data.id'), 'model_type' => User::class]);
            $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'Password123!'])
                ->assertOk()->assertJsonStructure(['token']);
            $this->postJson('/api/v1/users', $payload)->assertUnprocessable()->assertJsonValidationErrors('email');
        }
    }

    public function test_creation_enforces_admin_permission_and_rejects_invalid_scopes(): void
    {
        $payload = ['name' => 'Prueba', 'email' => 'test@example.test', 'password' => 'Password123!',
            'password_confirmation' => 'Password123!', 'role' => 'gestor', 'unit_id' => null];
        $this->postJson('/api/v1/users', $payload)->assertUnauthorized();
        foreach ([Role::Gestor, Role::Revisor, Role::Consulta] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'active' => true]), 'sanctum')
                ->postJson('/api/v1/users', $payload)->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['role' => Role::Admin, 'active' => true]), 'sanctum');
        foreach (['gestor', 'consulta'] as $role) {
            $this->postJson('/api/v1/users', [...$payload, 'role' => $role])->assertJsonValidationErrors('unit_id');
        }
        $this->postJson('/api/v1/users', [...$payload, 'role' => 'admin'])->assertJsonValidationErrors('role');
        $inactive = Unit::create(['name' => 'Baja', 'code' => 'BAJA', 'type' => 'facultad', 'active' => false]);
        $this->postJson('/api/v1/users', [...$payload, 'unit_id' => $inactive->id])->assertJsonValidationErrors('unit_id');
        $this->assertDatabaseMissing('users', ['email' => $payload['email']]);
    }

    public function test_directory_requires_authentication_and_administration(): void
    {
        $this->getJson('/api/v1/users')->assertUnauthorized();
        $unit = Unit::create(['name' => 'Ingeniería', 'code' => 'FING', 'type' => 'facultad']);
        foreach ([Role::Gestor, Role::Revisor, Role::Consulta] as $role) {
            $user = User::factory()->create(['role' => $role, 'unit_id' => $unit->id, 'active' => true]);
            $this->actingAs($user, 'sanctum')->getJson('/api/v1/users')->assertForbidden();
        }
    }

    public function test_admin_can_filter_users_without_exposing_credentials(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin, 'active' => true]);
        $unit = Unit::create(['name' => 'Ingeniería', 'code' => 'FING', 'type' => 'facultad']);
        $gestor = User::factory()->create(['role' => Role::Gestor, 'unit_id' => $unit->id, 'active' => false]);
        User::factory()->create(['role' => Role::Gestor, 'unit_id' => $unit->id, 'active' => true]);
        $gestor->createToken('test');

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/users?role=gestor&active=0&unit_id='.$unit->id)
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $gestor->id)
            ->assertJsonPath('data.0.role', 'gestor')
            ->assertJsonPath('data.0.active', false)
            ->assertJsonPath('data.0.unit.code', 'FING')
            ->assertJsonPath('data.0.has_global_scope', false);
        $this->assertSame(['id', 'name', 'email', 'role', 'active', 'has_global_scope', 'unit'], array_keys($response->json('data.0')));
    }

    public function test_directory_is_paginated_and_validates_filters(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin, 'active' => true]);
        User::factory()->count(26)->create(['role' => Role::Revisor, 'active' => true]);
        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/users?role=revisor&page=2')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 26)->assertJsonPath('meta.current_page', 2);
        $this->getJson('/api/v1/users?role=invalid&active=invalid&page=0&unit_id=99999')
            ->assertUnprocessable()->assertJsonValidationErrors(['role', 'active', 'page', 'unit_id']);
    }

    public function test_inactive_administrator_cannot_consult_directory(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin, 'active' => false]);
        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/users')->assertUnauthorized();
    }
}

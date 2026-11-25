<?php

namespace Tests\Feature;

use App\Models\Agreement;
use App\Models\AgreementType;
use App\Models\StatusTransition;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AlertTest extends TestCase
{
    use RefreshDatabase;

    public function test_alerts_respect_scope_roles_dates_and_status_history(): void
    {
        $this->getJson('/api/v1/alerts')->assertUnauthorized();
        $unit = Unit::create(['name' => 'Ingeniería', 'code' => 'FING', 'type' => 'facultad']);
        $other = Unit::create(['name' => 'Otra', 'code' => 'OTRA', 'type' => 'facultad']);
        $reviewer = User::factory()->create(['role' => 'revisor', 'unit_id' => $unit->id, 'active' => true]);
        $type = AgreementType::create(['name' => 'Marco', 'code' => 'marco_colaboracion', 'category' => 'colaboracion']);
        $base = ['title' => 'Prueba', 'type_id' => $type->id, 'unit_id' => $unit->id, 'created_by' => $reviewer->id];
        $review = Agreement::create($base + ['code' => 'REV', 'status' => 'review']);
        StatusTransition::create(['agreement_id' => $review->id, 'from_status' => 'draft', 'to_status' => 'review', 'user_id' => $reviewer->id, 'reason' => 'Revisar']);
        $this->travelTo(now()->setDate(2026, 11, 17)->setTime(12, 0));
        Agreement::create($base + ['code' => 'HOY', 'status' => 'signed', 'expires_at' => '2026-11-17']);
        Agreement::create($base + ['code' => 'PRE', 'status' => 'signed', 'expires_at' => '2026-11-20', 'notice_at' => '2026-11-17']);
        Agreement::create($base + ['code' => 'FUT', 'status' => 'signed', 'expires_at' => '2026-12-20', 'notice_at' => '2026-12-17']);
        Agreement::create(array_replace($base, ['code' => 'OCULTO', 'unit_id' => $other->id, 'status' => 'review']));
        $data = $this->actingAs($reviewer, 'sanctum')->getJson('/api/v1/alerts')->assertOk()->assertJsonCount(4, 'data')->json('data');
        $this->assertNotContains('OCULTO', array_column($data, 'code'));
        $this->assertNotContains('FUT', array_column($data, 'code'));
        $this->assertContains('Vence hoy; todavía está vigente.', array_column($data, 'message'));
        $reader = User::factory()->create(['role' => 'consulta', 'unit_id' => $unit->id, 'active' => true]);
        $this->actingAs($reader, 'sanctum')->getJson('/api/v1/alerts')->assertOk()->assertJsonCount(3, 'data');
    }
}

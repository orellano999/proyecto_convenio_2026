<?php

namespace Tests\Feature;

use App\Models\Agreement;
use App\Models\AgreementType;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StatusTransitionReasonTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{?string}> */
    public static function invalidReasons(): array
    {
        return ['null' => [null], 'empty' => [''], 'spaces' => ['   '], 'whitespace' => ["\t\r\n"]];
    }

    #[DataProvider('invalidReasons')]
    public function test_database_rejects_invalid_reasons_on_insert(?string $reason): void
    {
        $row = $this->transitionRow();
        $this->expectException(QueryException::class);
        DB::table('status_transitions')->insert([...$row, 'reason' => $reason]);
    }

    #[DataProvider('invalidReasons')]
    public function test_database_rejects_erasing_an_existing_reason(?string $reason): void
    {
        $id = DB::table('status_transitions')->insertGetId($this->transitionRow());
        try {
            DB::table('status_transitions')->where('id', $id)->update(['reason' => $reason]);
            $this->fail('La base aceptó un fundamento vacío.');
        } catch (QueryException) {
            $this->assertDatabaseHas('status_transitions', ['id' => $id, 'reason' => 'Enviar a revisión']);
        }
    }

    /** @return array{agreement_id: int, user_id: int, from_status: string, to_status: string, reason: string} */
    private function transitionRow(): array
    {
        $unit = Unit::create(['name' => 'Ingeniería', 'code' => 'FING', 'type' => 'facultad']);
        $user = User::factory()->create(['unit_id' => $unit->id]);
        $type = AgreementType::create(['name' => 'Marco', 'code' => 'marco_colaboracion', 'category' => 'colaboracion']);
        $agreement = Agreement::create([
            'code' => 'R-1', 'title' => 'Prueba de fundamento', 'unit_id' => $unit->id,
            'type_id' => $type->id, 'created_by' => $user->id,
        ]);

        return ['agreement_id' => $agreement->id, 'user_id' => $user->id,
            'from_status' => 'draft', 'to_status' => 'review', 'reason' => 'Enviar a revisión'];
    }
}

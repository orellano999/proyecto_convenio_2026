<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            throw new RuntimeException('Esta migración requiere SQLite.');
        }

        if (DB::table('agreement_links')->where('link_type', '<>', 'relacionado_con')
            ->groupBy('agreement_id')->havingRaw('count(*) > 1')->exists()) {
            throw new RuntimeException('Existen convenios con varios antecedentes. Deben revisarse antes de aplicar el recorte; no se eliminarán vínculos automáticamente.');
        }

        DB::statement("CREATE UNIQUE INDEX agreement_single_antecedent ON agreement_links (agreement_id) WHERE link_type <> 'relacionado_con'");

        foreach (['INSERT', 'UPDATE'] as $event) {
            $name = 'agreement_association_disabled_'.strtolower($event);
            DB::unprepared(<<<SQL
                CREATE TRIGGER {$name} BEFORE {$event} ON agreement_links
                WHEN NEW.link_type = 'relacionado_con'
                BEGIN
                    SELECT RAISE(ABORT, 'Las asociaciones generales están fuera del alcance de esta entrega.');
                END
                SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS agreement_association_disabled_insert');
        DB::unprepared('DROP TRIGGER IF EXISTS agreement_association_disabled_update');
        DB::statement('DROP INDEX IF EXISTS agreement_single_antecedent');
    }
};

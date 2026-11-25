<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            throw new RuntimeException('Esta migración requiere SQLite.');
        }

        if (DB::table('status_transitions')->whereNull('reason')
            ->orWhereRaw('length(trim(reason, char(9, 10, 11, 12, 13, 32))) = 0')->exists()) {
            throw new RuntimeException('Hay transiciones sin fundamento. Revisá esos registros antes de migrar; no se inventarán fundamentos históricos.');
        }

        Schema::table('status_transitions', function (Blueprint $table) {
            $table->text('reason')->nullable(false)->change();
        });

        foreach (['INSERT', 'UPDATE'] as $event) {
            $name = 'status_transition_reason_'.strtolower($event);
            DB::unprepared(<<<SQL
                CREATE TRIGGER {$name} BEFORE {$event} ON status_transitions
                WHEN NEW.reason IS NULL OR length(trim(NEW.reason, char(9, 10, 11, 12, 13, 32))) = 0
                BEGIN
                    SELECT RAISE(ABORT, 'El fundamento de la transición es obligatorio.');
                END
                SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS status_transition_reason_insert');
        DB::unprepared('DROP TRIGGER IF EXISTS status_transition_reason_update');
        Schema::table('status_transitions', function (Blueprint $table) {
            $table->text('reason')->nullable()->change();
        });
    }
};

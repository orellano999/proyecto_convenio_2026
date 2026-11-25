<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agreements', function (Blueprint $table): void {
            $table->date('ended_at')->nullable();
        });
        Schema::table('status_transitions', function (Blueprint $table): void {
            $table->date('effective_at')->nullable();
        });
        if (DB::getDriverName() === 'sqlite') {
            foreach (['INSERT', 'UPDATE'] as $event) {
                $suffix = strtolower($event);
                DB::unprepared("CREATE TRIGGER agreement_completion_{$suffix} BEFORE {$event} ON agreements WHEN NEW.status IN ('completed', 'abandoned') AND (NEW.ended_at IS NULL OR trim(NEW.ended_at) = '') BEGIN SELECT RAISE(ABORT, 'Completion requires an effective date'); END");
                DB::unprepared("CREATE TRIGGER transition_completion_{$suffix} BEFORE {$event} ON status_transitions WHEN NEW.to_status IN ('completed', 'abandoned') AND (NEW.effective_at IS NULL OR trim(NEW.effective_at) = '') BEGIN SELECT RAISE(ABORT, 'Completion transition requires an effective date'); END");
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            foreach (['insert', 'update'] as $event) {
                DB::unprepared("DROP TRIGGER IF EXISTS agreement_completion_{$event}");
                DB::unprepared("DROP TRIGGER IF EXISTS transition_completion_{$event}");
            }
        }
        Schema::table('status_transitions', fn (Blueprint $table) => $table->dropColumn('effective_at'));
        Schema::table('agreements', fn (Blueprint $table) => $table->dropColumn('ended_at'));
    }
};

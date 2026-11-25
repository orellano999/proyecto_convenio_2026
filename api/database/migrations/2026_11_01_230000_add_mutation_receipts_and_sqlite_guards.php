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

        $invalid = DB::table('agreement_links')->whereColumn('agreement_id', 'linked_agreement_id')
            ->orWhereNotIn('link_type', ['especifico_de', 'adenda_de', 'renovacion_de', 'sustituye_a', 'relacionado_con'])->exists();
        $cycle = DB::selectOne(<<<'SQL'
            WITH RECURSIVE paths(origin, destination) AS (
                SELECT agreement_id, linked_agreement_id FROM agreement_links WHERE link_type <> 'relacionado_con'
                UNION
                SELECT p.origin, l.linked_agreement_id FROM paths p
                JOIN agreement_links l ON l.agreement_id = p.destination
                WHERE l.link_type <> 'relacionado_con'
            ) SELECT origin FROM paths WHERE origin = destination LIMIT 1
            SQL);
        if ($invalid || $cycle !== null) {
            throw new RuntimeException('Revisá los vínculos existentes: hay autorrelaciones, tipos inválidos o ciclos de antecedentes.');
        }

        Schema::create('mutation_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->uuid('operation_id');
            $table->foreignId('agreement_id')->constrained('agreements')->restrictOnDelete();
            $table->string('request_hash', 64);
            $table->json('result');
            $table->timestamp('created_at');
            $table->unique(['user_id', 'operation_id']);
        });

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX agreement_links_association_unique
            ON agreement_links (
                min(agreement_id, linked_agreement_id),
                max(agreement_id, linked_agreement_id)
            ) WHERE link_type = 'relacionado_con'
            SQL);

        foreach (['INSERT', 'UPDATE'] as $event) {
            $name = 'agreement_links_guard_'.strtolower($event);
            DB::unprepared(<<<SQL
                CREATE TRIGGER {$name} BEFORE {$event} ON agreement_links
                BEGIN
                    SELECT RAISE(ABORT, 'Un instrumento no puede vincularse consigo mismo.')
                    WHERE NEW.agreement_id = NEW.linked_agreement_id;
                    SELECT RAISE(ABORT, 'Tipo de vínculo inválido.')
                    WHERE NEW.link_type NOT IN ('especifico_de', 'adenda_de', 'renovacion_de', 'sustituye_a', 'relacionado_con');
                    SELECT RAISE(ABORT, 'El vínculo produciría un ciclo de antecedentes.')
                    WHERE NEW.link_type <> 'relacionado_con' AND EXISTS (
                        WITH RECURSIVE ancestors(id) AS (
                            SELECT NEW.linked_agreement_id
                            UNION
                            SELECT l.linked_agreement_id
                            FROM agreement_links l JOIN ancestors a ON l.agreement_id = a.id
                            WHERE l.link_type <> 'relacionado_con' AND l.id <> NEW.id
                        )
                        SELECT 1 FROM ancestors WHERE id = NEW.agreement_id
                    );
                END
                SQL);
        }

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER revoke_disabled_user_credentials AFTER UPDATE OF active ON users
            WHEN NEW.active = 0
            BEGIN
                DELETE FROM personal_access_tokens
                WHERE tokenable_id = NEW.id AND tokenable_type = 'App\Models\User';
                DELETE FROM sessions WHERE user_id = NEW.id;
            END
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS revoke_disabled_user_credentials');
        DB::unprepared('DROP TRIGGER IF EXISTS agreement_links_guard_insert');
        DB::unprepared('DROP TRIGGER IF EXISTS agreement_links_guard_update');
        DB::statement('DROP INDEX IF EXISTS agreement_links_association_unique');
        Schema::dropIfExists('mutation_receipts');
    }
};

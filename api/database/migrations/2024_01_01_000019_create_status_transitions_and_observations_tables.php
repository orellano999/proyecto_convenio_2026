<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Registro de cada cambio de estado
        Schema::create('status_transitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agreement_id')->constrained('agreements')->cascadeOnDelete();
            $table->string('from_status', 20);
            $table->string('to_status', 20);
            $table->foreignId('user_id')->constrained('users');
            $table->text('reason')->nullable();  // Fundamento de la transición
            $table->timestamps();

            $table->index('agreement_id');
        });

        // Observaciones de revisión
        Schema::create('observations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agreement_id')->constrained('agreements')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users'); // Quién creó la observación
            $table->text('content');
            $table->string('status', 20)->default('pending'); // pending, resolved
            $table->foreignId('resolved_by')->nullable()->constrained('users');
            $table->text('resolution_response')->nullable(); // Respuesta del equipo gestor
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['agreement_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('observations');
        Schema::dropIfExists('status_transitions');
    }
};

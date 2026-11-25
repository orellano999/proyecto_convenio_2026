<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agreements', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();    // Código único del convenio
            $table->string('title');
            $table->foreignId('type_id')->constrained('agreement_types');
            $table->foreignId('unit_id')->constrained('units');

            // Contenido de la ficha
            $table->text('object')->nullable();                // Objeto del convenio
            $table->text('scope')->nullable();                 // Alcance
            $table->text('obligations')->nullable();           // Obligaciones
            $table->text('rescission_conditions')->nullable(); // Condiciones de rescisión
            $table->text('legal_framework')->nullable();       // Marco legal
            $table->string('resolution')->nullable();          // Resolución
            $table->string('file_reference')->nullable();      // Expediente o referencia
            $table->text('renewal_conditions')->nullable();    // Condiciones de renovación
            $table->text('confidentiality')->nullable();       // Cláusula de confidencialidad
            $table->text('notes')->nullable();                 // Notas adicionales

            // Fechas
            $table->date('signed_at')->nullable();     // Fecha de firma
            $table->date('started_at')->nullable();    // Fecha de inicio
            $table->date('expires_at')->nullable();    // Fecha de vencimiento (null = sin vencimiento)
            $table->date('notice_at')->nullable();     // Fecha de preaviso

            // Estado y versionado
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('version')->default(1); // Optimistic locking

            // Relaciones
            $table->foreignId('created_by')->constrained('users');

            $table->timestamps();
            $table->softDeletes();

            // Índices para búsquedas frecuentes
            $table->index('status');
            $table->index('expires_at');
            $table->index(['unit_id', 'status']);
            if (\Illuminate\Support\Facades\Schema::getConnection()->getDriverName() === 'mysql') {
                $table->fullText(['title', 'object', 'scope']);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agreements');
    }
};

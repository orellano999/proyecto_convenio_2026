<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Relación personas-convenios con datos específicos de pasantía
        Schema::create('agreement_people', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agreement_id')->constrained('agreements')->cascadeOnDelete();
            $table->foreignId('person_id')->constrained('people');
            $table->string('role', 50);         // pasante, tutor_academico, tutor_empresa, coordinador
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();

            // Datos complementarios de pasantía (solo se usan si aplica)
            $table->string('career')->nullable();            // Carrera del pasante
            $table->string('academic_tutor')->nullable();    // Nombre del tutor académico
            $table->string('company_tutor')->nullable();     // Nombre del tutor de empresa
            $table->unsignedSmallInteger('weekly_hours')->nullable(); // Carga horaria semanal
            $table->decimal('stipend', 10, 2)->nullable();   // Asignación estímulo
            $table->string('insurance')->nullable();         // Seguro (ART)
            $table->text('tasks')->nullable();               // Tareas asignadas

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agreement_people');
    }
};

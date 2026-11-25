<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Instituciones firmantes del convenio
        Schema::create('parties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agreement_id')->constrained('agreements')->cascadeOnDelete();
            $table->string('institution_name');
            $table->boolean('is_unlpam')->default(false); // Identifica a UNLPam o unidad académica
            $table->string('cuit', 20)->nullable();
            $table->string('address')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->timestamps();
        });

        // Representantes de cada parte firmante
        Schema::create('representatives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('party_id')->constrained('parties')->cascadeOnDelete();
            $table->foreignId('person_id')->constrained('people');
            $table->string('role_title');  // Rector, Decano, Director, etc.
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('representatives');
        Schema::dropIfExists('parties');
    }
};

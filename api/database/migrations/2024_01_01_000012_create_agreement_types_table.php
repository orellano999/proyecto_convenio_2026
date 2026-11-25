<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agreement_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');       // "Convenio Marco de Colaboración"
            $table->string('code', 30)->unique(); // "marco_colaboracion"
            $table->string('category', 30); // colaboracion, pasantia, adenda
            $table->text('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agreement_types');
    }
};

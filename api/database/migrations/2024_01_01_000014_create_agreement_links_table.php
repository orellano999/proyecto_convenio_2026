<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agreement_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agreement_id')->constrained('agreements')->cascadeOnDelete();
            $table->foreignId('linked_agreement_id')->constrained('agreements')->cascadeOnDelete();
            $table->string('link_type', 30); // especifico_de, adenda_de, renovacion_de, sustituye_a
            $table->timestamps();

            // Evitar duplicados exactos
            $table->unique(['agreement_id', 'linked_agreement_id', 'link_type'], 'agreement_link_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agreement_links');
    }
};

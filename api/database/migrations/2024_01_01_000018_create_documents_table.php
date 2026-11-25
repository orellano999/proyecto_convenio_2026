<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agreement_id')->constrained('agreements')->cascadeOnDelete();
            $table->string('type', 20);          // principal, anexo, dictamen, resolucion, otro
            $table->string('original_name');      // Nombre original del archivo
            $table->string('stored_path');        // Ruta en storage (fuera de public)
            $table->string('mime_type', 50);
            $table->unsignedBigInteger('size_bytes');
            $table->string('sha256_hash', 64);   // Integridad del archivo
            $table->foreignId('uploaded_by')->constrained('users');
            $table->timestamps();

            $table->index('agreement_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};

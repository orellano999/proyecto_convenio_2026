<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->string('review_status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->foreignId('supersedes_id')->nullable()->constrained('documents')->restrictOnDelete();
            $table->timestamp('file_deleted_at')->nullable();
            $table->index(['agreement_id', 'review_status']);
        });

        Schema::create('mutation_conflicts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agreement_id')->constrained('agreements')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->uuid('operation_id');
            $table->string('request_hash', 64);
            $table->unsignedInteger('base_version');
            $table->string('action', 30);
            $table->json('payload');
            $table->json('server_snapshot');
            $table->string('status', 20)->default('pending');
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('file_deleted_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'operation_id']);
            $table->index(['agreement_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mutation_conflicts');
        Schema::table('documents', function (Blueprint $table) {
            $table->dropForeign(['reviewed_by']);
            $table->dropForeign(['supersedes_id']);
            $table->dropIndex(['agreement_id', 'review_status']);
            $table->dropColumn(['review_status', 'reviewed_by', 'reviewed_at', 'review_reason', 'supersedes_id', 'file_deleted_at']);
        });
    }
};

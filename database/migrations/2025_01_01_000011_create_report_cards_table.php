<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_session_id')->constrained('exam_sessions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();

            $table->enum('state', ['draft', 'generated', 'locked', 'published', 'revoked'])
                  ->default('generated')->index();

            // Immutable snapshot
            $table->json('snapshot');
            $table->string('content_hash', 64)->index()
                  ->comment('SHA-256 of snapshot content for integrity verification');

            // Versioning
            $table->unsignedSmallInteger('version')->default(1);

            // Timestamps per state
            $table->timestamp('generated_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamp('published_at')->nullable()->index();

            // Delivery
            $table->string('pdf_path')->nullable();
            $table->text('signed_url')->nullable();
            $table->timestamp('signed_url_expires_at')->nullable();

            $table->timestamps();

            // One report card per student per session
            $table->unique(['exam_session_id', 'student_id'], 'rc_session_student_unique');
            $table->index(['student_id', 'state']);
            $table->index(['exam_session_id', 'state']);
        });

        Schema::create('report_card_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_card_id')->constrained('report_cards')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('action', 100)->index();
            $table->string('from_state', 20)->nullable();
            $table->string('to_state', 20)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->json('metadata')->nullable();

            // Append-only: no updated_at
            $table->timestamp('created_at')->useCurrent();

            $table->index(['report_card_id', 'created_at']);
            $table->index('action');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_card_audit_logs');
        Schema::dropIfExists('report_cards');
    }
};

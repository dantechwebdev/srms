<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Document management foundation (mandate Section 26).
 *
 * Deliberately generic rather than one table per document type: a document
 * belongs to an "owner" (polymorphic — a student, a teacher, or null for a
 * school-level document such as a policy PDF), carries a `category` for
 * filtering, and a `visibility` scope that DocumentPolicy enforces at
 * request time. Files are never served by a guessable/sequential path
 * directly from public storage — DocumentController resolves access through
 * the policy before streaming, exactly the "not exposed merely because a
 * URL is known" requirement in the mandate. Report cards and receipts,
 * which already have their own protected access mechanisms (report card
 * PIN/token, invoice ownership), are not duplicated into this table — this
 * is for the general documents a school needs to attach (admission letters,
 * testimonials, staff certificates, notices) that had no home before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('title', 255);
            $table->enum('category', [
                'admission', 'testimonial', 'staff_credential', 'notice',
                'policy', 'certificate', 'other',
            ])->default('other')->index();

            // Polymorphic owner: nullable owner_type/owner_id means a
            // school-level document with no specific owner.
            $table->nullableMorphs('owner');

            $table->string('file_path');
            $table->string('original_filename', 255)->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();

            $table->enum('visibility', ['owner_only', 'staff', 'public'])->default('owner_only')->index();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();

            $table->softDeletes();
            $table->timestamps();

            $table->index(['category', 'visibility']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};

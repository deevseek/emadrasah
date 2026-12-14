<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('pmbm_documents')) {
            return;
        }

        Schema::create('pmbm_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pmbm_applicant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pmbm_document_requirement_id')->constrained()->restrictOnDelete();
            $table->string('path');
            $table->string('mime_type', 100);
            $table->string('status', 30)->default('uploaded');
            $table->text('verification_note')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // Dokumen produksi tidak dihapus saat migrasi di-rollback.
    }
};

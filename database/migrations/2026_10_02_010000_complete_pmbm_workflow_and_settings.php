<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pmbm_settings', function (Blueprint $table): void {
            if (! Schema::hasColumn('pmbm_settings', 'registration_instructions')) {
                $table->text('registration_instructions')->nullable();
            }
            if (! Schema::hasColumn('pmbm_settings', 'allowed_payment_methods')) {
                $table->json('allowed_payment_methods')->nullable();
            }
            if (! Schema::hasColumn('pmbm_settings', 'bank_name')) {
                $table->string('bank_name', 100)->nullable();
            }
            if (! Schema::hasColumn('pmbm_settings', 'bank_account_number')) {
                $table->string('bank_account_number', 100)->nullable();
            }
            if (! Schema::hasColumn('pmbm_settings', 'bank_account_name')) {
                $table->string('bank_account_name', 150)->nullable();
            }
            if (! Schema::hasColumn('pmbm_settings', 'payment_instructions')) {
                $table->text('payment_instructions')->nullable();
            }
            if (! Schema::hasColumn('pmbm_settings', 'payment_proof_required')) {
                $table->boolean('payment_proof_required')->default(true);
            }
            if (! Schema::hasColumn('pmbm_settings', 'require_child_interview')) {
                $table->boolean('require_child_interview')->default(true);
            }
            if (! Schema::hasColumn('pmbm_settings', 'announcement_at')) {
                $table->timestamp('announcement_at')->nullable();
            }
        });

        // Skema pmbm_document_requirements berbeda antar riwayat migrasi; ubah
        // hanya bila kolom setting_id sudah ada.
        if (Schema::hasColumn('pmbm_document_requirements', 'setting_id') && ! Schema::hasColumn('pmbm_document_requirements', 'channel')) {
            Schema::table('pmbm_document_requirements', function (Blueprint $table): void {
                $table->string('channel', 10)->default('both');
            });
        }

        if (Schema::hasTable('pmbm_applicant_documents')) {
            Schema::table('pmbm_applicant_documents', function (Blueprint $table): void {
                if (! Schema::hasColumn('pmbm_applicant_documents', 'version')) {
                    $table->unsignedInteger('version')->default(1);
                }
                if (! Schema::hasColumn('pmbm_applicant_documents', 'is_current')) {
                    $table->boolean('is_current')->default(true)->index();
                }
                if (! Schema::hasColumn('pmbm_applicant_documents', 'replaces_document_id')) {
                    $table->foreignId('replaces_document_id')->nullable()->constrained('pmbm_applicant_documents')->nullOnDelete();
                }
            });
        }

        if (! Schema::hasTable('pmbm_child_interviews')) {
            Schema::create('pmbm_child_interviews', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('applicant_id')->unique()->constrained('pmbm_applicants')->cascadeOnDelete();
                $table->timestamp('scheduled_at')->nullable();
                $table->foreignId('interviewer_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->text('summary')->nullable();
                $table->text('public_note')->nullable();
                $table->text('internal_note')->nullable();
                $table->timestamps();
            });
        }

        Schema::table('pmbm_decisions', function (Blueprint $table): void {
            foreach ([
                'finalized_at' => fn (Blueprint $t) => $t->timestamp('finalized_at')->nullable(),
                'finalized_by' => fn (Blueprint $t) => $t->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete(),
                'published_at' => fn (Blueprint $t) => $t->timestamp('published_at')->nullable(),
                'published_by' => fn (Blueprint $t) => $t->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete(),
                'result_emailed_at' => fn (Blueprint $t) => $t->timestamp('result_emailed_at')->nullable(),
            ] as $column => $definition) {
                if (! Schema::hasColumn('pmbm_decisions', $column)) {
                    $definition($table);
                }
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('pmbm_decisions')) {
            Schema::table('pmbm_decisions', function (Blueprint $table): void {
                foreach (['finalized_by', 'published_by'] as $column) {
                    if (Schema::hasColumn('pmbm_decisions', $column)) {
                        $table->dropConstrainedForeignId($column);
                    }
                }
                foreach (['finalized_at', 'published_at', 'result_emailed_at'] as $column) {
                    if (Schema::hasColumn('pmbm_decisions', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        Schema::dropIfExists('pmbm_child_interviews');

        if (Schema::hasTable('pmbm_applicant_documents')) {
            Schema::table('pmbm_applicant_documents', function (Blueprint $table): void {
                if (Schema::hasColumn('pmbm_applicant_documents', 'replaces_document_id')) {
                    $table->dropConstrainedForeignId('replaces_document_id');
                }
                foreach (['version', 'is_current'] as $column) {
                    if (Schema::hasColumn('pmbm_applicant_documents', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('pmbm_settings')) {
            Schema::table('pmbm_settings', function (Blueprint $table): void {
                foreach ([
                    'registration_instructions', 'allowed_payment_methods', 'bank_name', 'bank_account_number',
                    'bank_account_name', 'payment_instructions', 'payment_proof_required', 'require_child_interview',
                    'announcement_at',
                ] as $column) {
                    if (Schema::hasColumn('pmbm_settings', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
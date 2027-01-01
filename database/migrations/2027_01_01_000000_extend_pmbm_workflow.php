<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {

        if (! Schema::hasColumn('pmbm_applicants', 'academic_year_id')) {
            Schema::table('pmbm_applicants', function (Blueprint $table): void {
                $table->foreignId('academic_year_id')->nullable()->after('id')->constrained('academic_years')->nullOnDelete();
            });
        }
        if (Schema::hasColumn('pmbm_applicants', 'academic_year_id') && Schema::hasColumn('pmbm_applicants', 'pmbm_period_id')) {
            DB::table('pmbm_applicants')
                ->whereNull('academic_year_id')
                ->whereNotNull('pmbm_period_id')
                ->update(['academic_year_id' => DB::raw('(SELECT academic_year_id FROM pmbm_periods WHERE pmbm_periods.id = pmbm_applicants.pmbm_period_id)')]);
        }

        Schema::table('pmbm_payments', function (Blueprint $table): void {
            if (! Schema::hasColumn('pmbm_payments', 'payment_stage')) {
                $table->string('payment_stage', 24)->nullable()->after('id');
            }
            if (! Schema::hasColumn('pmbm_payments', 'payment_method')) {
                $table->string('payment_method', 40)->nullable()->after('payment_stage');
            }
            if (! Schema::hasColumn('pmbm_payments', 'reference_number')) {
                $table->string('reference_number', 100)->nullable()->after('payment_method');
            }
            if (! Schema::hasColumn('pmbm_payments', 'verification_note')) {
                $table->text('verification_note')->nullable()->after('verified_at');
            }
            if (! Schema::hasColumn('pmbm_payments', 'received_by')) {
                $table->foreignId('received_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            }
        });

        Schema::table('pmbm_document_requirements', function (Blueprint $table): void {
            if (! Schema::hasColumn('pmbm_document_requirements', 'setting_id')) {
                $table->foreignId('setting_id')->nullable()->after('id')->constrained('pmbm_settings')->nullOnDelete();
            }
            if (! Schema::hasColumn('pmbm_document_requirements', 'channel')) {
                $table->string('channel', 10)->default('both');
            }
            if (! Schema::hasColumn('pmbm_document_requirements', 'name')) {
                $table->string('name', 150)->nullable();
            }
        });

        Schema::table('pmbm_applicants', function (Blueprint $table): void {
            if (! Schema::hasColumn('pmbm_applicants', 'parent_phone')) {
                $table->string('parent_phone', 30)->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicants', 'parent_email')) {
                $table->string('parent_email')->nullable()->after('parent_phone');
            }
        });

        Schema::table('pmbm_applicants', function (Blueprint $table): void {
            if (! Schema::hasColumn('pmbm_applicants', 'public_token')) {
                $table->string('public_token', 64)->nullable()->unique();
            }
        });

        Schema::table('pmbm_applicants', function (Blueprint $table): void {
            if (! Schema::hasColumn('pmbm_applicants', 'data')) {
                $table->longText('data')->nullable();
            }
        });

        Schema::table('pmbm_applicant_documents', function (Blueprint $table): void {
            if (! Schema::hasColumn('pmbm_applicant_documents', 'mime_type')) {
                $table->string('mime_type', 100)->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicant_documents', 'file_hash')) {
                $table->string('file_hash', 64)->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicant_documents', 'checksum')) {
                $table->string('checksum', 64)->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicant_documents', 'size_bytes')) {
                $table->unsignedBigInteger('size_bytes')->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicant_documents', 'verified_at')) {
                $table->timestamp('verified_at')->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicant_documents', 'verified_by')) {
                $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('pmbm_applicant_documents', 'revision_of_id')) {
                $table->foreignId('revision_of_id')->nullable()->constrained('pmbm_applicant_documents')->nullOnDelete();
            }
            if (! Schema::hasColumn('pmbm_applicant_documents', 'replaces_document_id')) {
                $table->foreignId('replaces_document_id')->nullable()->constrained('pmbm_applicant_documents')->nullOnDelete();
            }
        });

        Schema::table('pmbm_interviews', function (Blueprint $table): void {
            if (! Schema::hasColumn('pmbm_interviews', 'started_at')) {
                $table->timestamp('started_at')->nullable();
            }
            if (! Schema::hasColumn('pmbm_interviews', 'summary')) {
                $table->text('summary')->nullable();
            }
            if (! Schema::hasColumn('pmbm_interviews', 'public_note')) {
                $table->text('public_note')->nullable();
            }
            if (! Schema::hasColumn('pmbm_interviews', 'internal_note')) {
                $table->text('internal_note')->nullable();
            }
        });

        Schema::table('pmbm_observations', function (Blueprint $table): void {
            if (! Schema::hasColumn('pmbm_observations', 'scheduled_at')) {
                $table->timestamp('scheduled_at')->nullable();
            }
            if (! Schema::hasColumn('pmbm_observations', 'completed_at')) {
                $table->timestamp('completed_at')->nullable();
            }
            if (! Schema::hasColumn('pmbm_observations', 'summary')) {
                $table->text('summary')->nullable();
            }
            if (! Schema::hasColumn('pmbm_observations', 'internal_note')) {
                $table->text('internal_note')->nullable();
            }
        });

        Schema::table('pmbm_fittings', function (Blueprint $table): void {
            if (! Schema::hasColumn('pmbm_fittings', 'attendance_status')) {
                $table->string('attendance_status', 30)->nullable();
            }
            if (! Schema::hasColumn('pmbm_fittings', 'completed_by')) {
                $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('pmbm_fittings', 'other_sizes')) {
                $table->json('other_sizes')->nullable();
            }
        });

        Schema::table('pmbm_interview_questions', function (Blueprint $table): void {
            if (! Schema::hasColumn('pmbm_interview_questions', 'options')) {
                $table->json('options')->nullable();
            }
            if (! Schema::hasColumn('pmbm_interview_questions', 'required')) {
                $table->boolean('required')->default(false);
            }
        });
    }

    public function down(): void
    {
        // Kolom kerja tambahan tidak menghapus data; rollback hanya membuang tipe baru.
        if (Schema::hasTable('pmbm_interview_questions') && Schema::hasColumn('pmbm_interview_questions', 'required')) {
            Schema::table('pmbm_interview_questions', fn (Blueprint $table) => $table->dropColumn('required'));
        }
        if (Schema::hasTable('pmbm_interview_questions') && Schema::hasColumn('pmbm_interview_questions', 'options')) {
            Schema::table('pmbm_interview_questions', fn (Blueprint $table) => $table->dropColumn('options'));
        }
        if (Schema::hasTable('pmbm_fittings') && Schema::hasColumn('pmbm_fittings', 'completed_by')) {
            Schema::table('pmbm_fittings', fn (Blueprint $table) => $table->dropConstrainedForeignId('completed_by'));
        }
        foreach ([
            ['pmbm_fittings', 'other_sizes'],
            ['pmbm_fittings', 'attendance_status'],
            ['pmbm_observations', 'internal_note'],
            ['pmbm_observations', 'summary'],
            ['pmbm_observations', 'completed_at'],
            ['pmbm_observations', 'scheduled_at'],
            ['pmbm_interviews', 'internal_note'],
            ['pmbm_interviews', 'public_note'],
            ['pmbm_interviews', 'summary'],
            ['pmbm_interviews', 'started_at'],
        ] as [$table, $column]) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($column));
            }
        }
    }
};
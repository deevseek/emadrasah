<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('pmbm_applicants')) {
            return;
        }

        // 1. Longgarkan kolom lama yang wajib (NOT NULL) agar draft bisa dibuat
        Schema::table('pmbm_applicants', function (Blueprint $table): void {
            if (Schema::hasColumn('pmbm_applicants', 'academic_year_id')) {
                $table->unsignedBigInteger('academic_year_id')->nullable()->change();
            }
            if (Schema::hasColumn('pmbm_applicants', 'full_name')) {
                $table->string('full_name', 200)->nullable()->change();
            }
            if (Schema::hasColumn('pmbm_applicants', 'gender')) {
                $table->string('gender', 20)->nullable()->change();
            }
            if (Schema::hasColumn('pmbm_applicants', 'data')) {
                $table->json('data')->nullable()->change();
            }
            if (Schema::hasColumn('pmbm_applicants', 'public_token')) {
                $table->string('public_token', 64)->nullable()->change();
            }
        });

        // 2. Tambahkan semua kolom yang belum ada (dipakai DraftController & RegistrationService)
        Schema::table('pmbm_applicants', function (Blueprint $table): void {
            if (! Schema::hasColumn('pmbm_applicants', 'pmbm_period_id')) {
                $table->foreignId('pmbm_period_id')->nullable()->constrained('pmbm_periods')->restrictOnDelete();
            }
            if (! Schema::hasColumn('pmbm_applicants', 'religion')) {
                $table->string('religion', 60)->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicants', 'previous_school')) {
                $table->string('previous_school', 200)->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicants', 'family_card_number')) {
                $table->string('family_card_number', 30)->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicants', 'head_of_family')) {
                $table->string('head_of_family', 200)->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicants', 'identity_data')) {
                $table->json('identity_data')->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicants', 'address_data')) {
                $table->json('address_data')->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicants', 'father_data')) {
                $table->json('father_data')->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicants', 'mother_data')) {
                $table->json('mother_data')->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicants', 'guardian_data')) {
                $table->json('guardian_data')->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicants', 'additional_data')) {
                $table->json('additional_data')->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicants', 'guardian_name')) {
                $table->string('guardian_name', 200)->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicants', 'guardian_phone')) {
                $table->string('guardian_phone', 30)->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicants', 'guardian_email')) {
                $table->string('guardian_email')->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicants', 'status_token_hash')) {
                $table->string('status_token_hash', 64)->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicants', 'draft_data')) {
                $table->json('draft_data')->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicants', 'total_fee')) {
                $table->unsignedBigInteger('total_fee')->default(0);
            }
            if (! Schema::hasColumn('pmbm_applicants', 'initial_payment_percent')) {
                $table->decimal('initial_payment_percent', 5, 2)->default(50);
            }
            if (! Schema::hasColumn('pmbm_applicants', 'initial_payment_amount')) {
                $table->unsignedBigInteger('initial_payment_amount')->default(0);
            }
            if (! Schema::hasColumn('pmbm_applicants', 'paid_amount')) {
                $table->unsignedBigInteger('paid_amount')->default(0);
            }
            if (! Schema::hasColumn('pmbm_applicants', 'remaining_amount')) {
                $table->unsignedBigInteger('remaining_amount')->default(0);
            }
            if (! Schema::hasColumn('pmbm_applicants', 'payment_status')) {
                $table->string('payment_status', 30)->default('unpaid')->index();
            }
            if (! Schema::hasColumn('pmbm_applicants', 'decision_note')) {
                $table->string('decision_note')->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicants', 'internal_note')) {
                $table->text('internal_note')->nullable();
            }
            if (! Schema::hasColumn('pmbm_applicants', 'decision_by')) {
                $table->foreignId('decision_by')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('pmbm_applicants', 'decision_at')) {
                $table->timestamp('decision_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Jangan hapus kolom produksi saat rollback.
    }
};
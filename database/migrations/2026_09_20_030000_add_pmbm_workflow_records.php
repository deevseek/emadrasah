<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        // Kolom alur kerja pada pmbm_settings; abaikan yang sudah ada.
        Schema::table('pmbm_settings', function (Blueprint $table): void {
            if (! Schema::hasColumn('pmbm_settings', 'require_fitting')) {
                $table->boolean('require_fitting')->default(false)->after('offline_registration_enabled');
            }
            if (! Schema::hasColumn('pmbm_settings', 'require_parent_interview')) {
                $table->boolean('require_parent_interview')->default(false)->after('require_fitting');
            }
            if (! Schema::hasColumn('pmbm_settings', 'require_child_observation')) {
                $table->boolean('require_child_observation')->default(false)->after('require_parent_interview');
            }
            if (! Schema::hasColumn('pmbm_settings', 'require_headmaster_approval')) {
                $table->boolean('require_headmaster_approval')->default(false)->after('require_child_observation');
            }
            if (! Schema::hasColumn('pmbm_settings', 'require_payment_before_registration_complete')) {
                $table->boolean('require_payment_before_registration_complete')->default(true)->after('require_headmaster_approval');
            }
        });

        // Tabel lain sudah dibuat oleh 2026_09_19_000000_create_pmbm_tables.php.
        if (! Schema::hasTable('pmbm_interview_answers')) {
            Schema::create('pmbm_interview_answers', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('interview_id')->constrained('pmbm_interviews')->cascadeOnDelete();
                $table->foreignId('question_id')->constrained('pmbm_interview_questions')->cascadeOnDelete();
                $table->json('answer')->nullable();
                $table->timestamps();
                $table->unique(['interview_id', 'question_id']);
            });
        }

        if (! Schema::hasTable('pmbm_decisions')) {
            Schema::create('pmbm_decisions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('applicant_id')->unique()->constrained('pmbm_applicants')->cascadeOnDelete();
                $table->string('decision', 20);
                $table->text('public_note')->nullable();
                $table->text('internal_note')->nullable();
                $table->foreignId('decided_by')->constrained('users')->restrictOnDelete();
                $table->timestamp('decided_at');
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->unsignedInteger('waitlist_order')->nullable();
                $table->foreignId('promoted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('promoted_at')->nullable();
                $table->text('promotion_reason')->nullable();
                $table->timestamps();
            });
        }

        // Pertanyaan wawancara default diisi lewat seeder/aplikasi bila tabel kosong.
    }

    public function down(): void {
        Schema::dropIfExists('pmbm_decisions');
        Schema::dropIfExists('pmbm_interview_answers');
        Schema::table('pmbm_settings', function (Blueprint $table): void {
            foreach ([
                'require_fitting',
                'require_parent_interview',
                'require_child_observation',
                'require_headmaster_approval',
                'require_payment_before_registration_complete',
            ] as $column) {
                if (Schema::hasColumn('pmbm_settings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
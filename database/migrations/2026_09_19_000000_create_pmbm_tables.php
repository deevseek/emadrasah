<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('pmbm_periods')) {
            Schema::create('pmbm_periods', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('academic_year_id')->unique()->constrained()->restrictOnDelete();
                $table->string('number_prefix', 30)->default('PMBM-MIMNU');
                $table->unsignedInteger('last_number')->default(0);
                $table->unsignedInteger('quota')->nullable();
                $table->date('opens_at')->nullable();
                $table->date('closes_at')->nullable();
                $table->boolean('is_open')->default(false);
                $table->unsignedTinyInteger('minimum_initial_payment_percent')->default(50);
                $table->boolean('require_head_approval')->default(true);
                $table->text('requirements')->nullable();
                $table->text('contact')->nullable();
                $table->text('payment_instructions')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('pmbm_applicants')) {
            Schema::create('pmbm_applicants', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('pmbm_period_id')->constrained()->restrictOnDelete();
                $table->foreignId('student_id')->nullable()->unique()->constrained()->restrictOnDelete();
                $table->string('registration_number', 60)->nullable()->unique();
                $table->string('registration_source', 10);
                $table->string('status', 45)->index();
                $table->string('full_name', 200)->nullable()->index();
                $table->string('nickname', 100)->nullable();
                $table->string('nik', 30)->nullable();
                $table->string('nisn', 30)->nullable();
                $table->string('gender', 20)->nullable();
                $table->string('birth_place', 150)->nullable();
                $table->date('birth_date')->nullable();
                $table->string('religion', 60)->nullable();
                $table->string('previous_school', 200)->nullable();
                $table->string('family_card_number', 30)->nullable();
                $table->string('head_of_family', 200)->nullable();
                $table->json('identity_data')->nullable();
                $table->json('address_data')->nullable();
                $table->json('father_data')->nullable();
                $table->json('mother_data')->nullable();
                $table->json('guardian_data')->nullable();
                $table->json('additional_data')->nullable();
                $table->string('guardian_name', 200)->nullable();
                $table->string('guardian_phone', 30)->nullable();
                $table->string('guardian_email')->nullable();
                $table->string('status_token_hash', 64);
                $table->json('draft_data')->nullable();
                $table->unsignedBigInteger('total_fee')->default(0);
                $table->unsignedTinyInteger('initial_payment_percent')->default(50);
                $table->unsignedBigInteger('initial_payment_amount')->default(0);
                $table->unsignedBigInteger('paid_amount')->default(0);
                $table->unsignedBigInteger('remaining_amount')->default(0);
                $table->string('payment_status', 30)->default('unpaid')->index();
                $table->string('decision_note')->nullable();
                $table->text('internal_note')->nullable();
                $table->foreignId('decision_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decision_at')->nullable();
                $table->timestamp('consent_at')->nullable();
                $table->timestamp('submitted_at')->nullable();
                $table->timestamp('enrolled_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('enrolled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['pmbm_period_id', 'nik']);
                $table->unique(['pmbm_period_id', 'nisn']);
                $table->index(['pmbm_period_id', 'status']);
            });
        }
        if (! Schema::hasTable('pmbm_status_histories')) {
            Schema::create('pmbm_status_histories', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('pmbm_applicant_id')->constrained()->cascadeOnDelete();
                $table->string('from_status', 45)->nullable();
                $table->string('to_status', 45);
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('note')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }
        if (! Schema::hasTable('pmbm_document_requirements')) {
            Schema::create('pmbm_document_requirements', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('pmbm_period_id')->constrained()->cascadeOnDelete();
                $table->string('code', 60);
                $table->string('label', 150);
                $table->boolean('is_required')->default(false);
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
                $table->unique(['pmbm_period_id', 'code']);
            });
        }
        if (! Schema::hasTable('pmbm_documents')) {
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
        if (! Schema::hasTable('pmbm_fee_items')) {
            Schema::create('pmbm_fee_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('pmbm_period_id')->constrained()->cascadeOnDelete();
                $table->string('label', 150);
                $table->unsignedBigInteger('amount');
                $table->string('applies_to', 10)->default('all');
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('pmbm_payments')) {
            Schema::create('pmbm_payments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('pmbm_applicant_id')->constrained()->cascadeOnDelete();
                $table->unsignedBigInteger('amount');
                $table->string('method', 30);
                $table->string('status', 30)->default('pending');
                $table->string('proof_path')->nullable();
                $table->string('proof_mime', 100)->nullable();
                $table->timestamp('paid_at');
                $table->text('note')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('verified_at')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('pmbm_fittings')) {
            Schema::create('pmbm_fittings', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('pmbm_applicant_id')->unique()->constrained()->cascadeOnDelete();
                $table->dateTime('scheduled_at');
                $table->string('location', 200)->nullable();
                $table->foreignId('officer_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('shirt_size', 30)->nullable();
                $table->string('bottom_size', 30)->nullable();
                $table->string('hijab_size', 30)->nullable();
                $table->string('shoe_size', 30)->nullable();
                $table->text('note')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('pmbm_interview_questions')) {
            Schema::create('pmbm_interview_questions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('pmbm_period_id')->constrained()->cascadeOnDelete();
                $table->string('audience', 20);
                $table->text('question');
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('pmbm_interviews')) {
            Schema::create('pmbm_interviews', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('pmbm_applicant_id')->unique()->constrained()->cascadeOnDelete();
                $table->dateTime('scheduled_at');
                $table->foreignId('interviewer_id')->nullable()->constrained('users')->nullOnDelete();
                $table->json('answers')->nullable();
                $table->text('note')->nullable();
                $table->text('recommendation')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('pmbm_observations')) {
            Schema::create('pmbm_observations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('pmbm_applicant_id')->unique()->constrained()->cascadeOnDelete();
                $table->foreignId('observer_id')->constrained('users')->restrictOnDelete();
                $table->date('observed_at');
                $table->json('aspects');
                $table->text('note')->nullable();
                $table->string('recommendation', 30);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Do not drop PMBM data when this baseline is recorded after partial production setup.
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('student_payments')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            Schema::table('student_payments', function (Blueprint $table): void {
                $table->dropForeign(['student_id']);
            });
        }

        Schema::table('student_payments', function (Blueprint $table) use ($driver): void {
            $table->unsignedBigInteger('student_id')->nullable()->change();

            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                $table->foreign('student_id')
                    ->references('id')
                    ->on('students')
                    ->restrictOnDelete();
            }

            if (! Schema::hasColumn('student_payments', 'pmbm_payment_id')) {
                $table->foreignId('pmbm_payment_id')
                    ->nullable()
                    ->after('invoice_id')
                    ->unique()
                    ->constrained('pmbm_payments')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('student_payments', 'pmbm_applicant_id')) {
                $table->foreignId('pmbm_applicant_id')
                    ->nullable()
                    ->after('pmbm_payment_id')
                    ->index()
                    ->constrained('pmbm_applicants')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('student_payments')) {
            return;
        }

        Schema::table('student_payments', function (Blueprint $table): void {
            if (Schema::hasColumn('student_payments', 'pmbm_applicant_id')) {
                $table->dropConstrainedForeignId('pmbm_applicant_id');
            }

            if (Schema::hasColumn('student_payments', 'pmbm_payment_id')) {
                $table->dropConstrainedForeignId('pmbm_payment_id');
            }
        });
    }
};
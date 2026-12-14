<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('pmbm_status_histories')) {
            return;
        }

        if (! Schema::hasColumn('pmbm_status_histories', 'pmbm_applicant_id')) {
            Schema::table('pmbm_status_histories', function (Blueprint $table): void {
                $table->foreignId('pmbm_applicant_id')
                    ->nullable()
                    ->constrained('pmbm_applicants')
                    ->cascadeOnDelete();
            });

            if (Schema::hasColumn('pmbm_status_histories', 'applicant_id')) {
                DB::table('pmbm_status_histories')
                    ->whereNull('pmbm_applicant_id')
                    ->whereIn('applicant_id', DB::table('pmbm_applicants')->select('id'))
                    ->update(['pmbm_applicant_id' => DB::raw('applicant_id')]);
            }
        }

        if (! Schema::hasColumn('pmbm_status_histories', 'created_at')) {
            Schema::table('pmbm_status_histories', function (Blueprint $table): void {
                $table->timestamp('created_at')->useCurrent();
            });

            if (Schema::hasColumn('pmbm_status_histories', 'changed_at')) {
                DB::table('pmbm_status_histories')
                    ->update(['created_at' => DB::raw('changed_at')]);
            }
        }
    }

    public function down(): void
    {
        // Keep migrated history and compatibility columns to avoid losing audit data.
    }
};

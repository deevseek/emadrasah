<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach ([
            'pmbm_payments',
            'pmbm_fittings',
            'pmbm_interviews',
            'pmbm_observations',
        ] as $tableName) {
            $this->ensureApplicantKey($tableName);
        }
    }

    private function ensureApplicantKey(string $tableName): void
    {
        if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'pmbm_applicant_id')) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table): void {
            $table->foreignId('pmbm_applicant_id')
                ->nullable()
                ->constrained('pmbm_applicants')
                ->cascadeOnDelete();
        });

        if (! Schema::hasColumn($tableName, 'applicant_id')) {
            return;
        }

        DB::table($tableName)
            ->whereNull('pmbm_applicant_id')
            ->whereIn('applicant_id', DB::table('pmbm_applicants')->select('id'))
            ->update(['pmbm_applicant_id' => DB::raw('applicant_id')]);
    }

    public function down(): void
    {
        // Preserve applicant links and payment/process history during rollback.
    }
};

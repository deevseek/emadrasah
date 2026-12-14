<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach ([
            'pmbm_periods' => 'minimum_initial_payment_percent',
            'pmbm_settings' => 'minimum_initial_payment_percent',
            'pmbm_applicants' => 'initial_payment_percent',
        ] as $tableName => $columnName) {
            if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, $columnName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($columnName): void {
                $table->decimal($columnName, 5, 2)
                    ->default(50)
                    ->change();
            });
        }
    }

    public function down(): void
    {
        // Keep decimal precision on rollback so configured percentages are not rounded or lost.
    }
};

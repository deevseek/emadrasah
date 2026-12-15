
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('pmbm_payments', 'method')) {
            Schema::table('pmbm_payments', function (Blueprint $table) {
                $table->string('method', 50)
                    ->default('cash')
                    ->after('amount');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pmbm_payments', 'method')) {
            Schema::table('pmbm_payments', function (Blueprint $table) {
                $table->dropColumn('method');
            });
        }
    }
};

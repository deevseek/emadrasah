<?php

declare(strict_types=1);

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pmbm_periods', function (Blueprint $table): void {
            $table->decimal('minimum_initial_payment_percent', 5, 2)->default(50)->change();
        });

        Schema::table('pmbm_applicants', function (Blueprint $table): void {
            $table->decimal('initial_payment_percent', 5, 2)->default(50)->change();
        });
    }

    public function down(): void
    {
        Schema::table('pmbm_applicants', function (Blueprint $table): void {
            $table->unsignedTinyInteger('initial_payment_percent')->default(50)->change();
        });

        Schema::table('pmbm_periods', function (Blueprint $table): void {
            $table->unsignedTinyInteger('minimum_initial_payment_percent')->default(50)->change();
        });
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pmbm_applicants', function (Blueprint $table): void {
            if (! Schema::hasColumn('pmbm_applicants', 'citizenship')) {
                $table->string('citizenship', 8)->nullable()->after('nik');
            }
            if (! Schema::hasColumn('pmbm_applicants', 'religion')) {
                $table->string('religion', 50)->nullable()->after('gender');
            }
            if (! Schema::hasColumn('pmbm_applicants', 'aspiration')) {
                $table->string('aspiration', 100)->nullable()->after('religion');
            }
            if (! Schema::hasColumn('pmbm_applicants', 'child_order')) {
                $table->unsignedTinyInteger('child_order')->nullable()->after('aspiration');
            }
            if (! Schema::hasColumn('pmbm_applicants', 'sibling_count')) {
                $table->unsignedTinyInteger('sibling_count')->nullable()->after('child_order');
            }
        });

        // Skema tabel ini sudah ditetapkan oleh 2026_09_19_000000_create_pmbm_tables.php
        // (pmbm_period_id, code, label). Jangan dibuat ulang atau diisi dengan kolom lain.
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
                    });
                }
        }

    public function down(): void
    {
        Schema::dropIfExists('pmbm_document_requirements');

        Schema::table('pmbm_applicants', function (Blueprint $table): void {
            foreach (['citizenship', 'religion', 'aspiration', 'child_order', 'sibling_count'] as $column) {
                if (Schema::hasColumn('pmbm_applicants', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outgoing_emails', function (Blueprint $table) {
            if (! Schema::hasColumn('outgoing_emails', 'idempotency_key')) {
                $table->string('idempotency_key', 100)->nullable()->after('error_message');
            }

            if (! Schema::hasColumn('outgoing_emails', 'idempotency_hash')) {
                $table->string('idempotency_hash', 64)->nullable()->after('idempotency_key');
            }
        });

        Schema::table('outgoing_emails', function (Blueprint $table) {
            $table->unique(['user_id', 'idempotency_key'], 'outgoing_emails_user_idempotency_unique');
        });
    }

    public function down(): void
    {
        Schema::table('outgoing_emails', function (Blueprint $table) {
            $table->dropUnique('outgoing_emails_user_idempotency_unique');
            $table->dropColumn(['idempotency_key', 'idempotency_hash']);
        });
    }
};
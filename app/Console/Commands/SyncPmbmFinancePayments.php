<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Finance\PmbmFinanceSyncService;
use Illuminate\Console\Command;

class SyncPmbmFinancePayments extends Command
{
    protected $signature = 'pmbm:sync-finance-payments {--dry-run : Simulasikan sinkronisasi tanpa menulis ke database}';

    protected $description = 'Menyinkronkan seluruh pembayaran PMBM berstatus verified ke tabel student_payments modul Keuangan secara idempoten.';

    public function handle(PmbmFinanceSyncService $sync): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $stats = $sync->syncAllVerified($dryRun);

        $prefix = $dryRun ? '[DRY RUN] ' : '';
        $this->info(sprintf(
            '%sSinkronisasi selesai: %d baru, %d diperbarui, %d dilewati.',
            $prefix,
            $stats['synced'],
            $stats['updated'],
            $stats['skipped']
        ));

        return self::SUCCESS;
    }
}
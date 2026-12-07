<?php

namespace App\Console\Commands;

use App\Services\ProgramActivityReportReceiptCleanupService;
use Illuminate\Console\Command;

class CleanupProgramActivityReportReceipts extends Command
{
    protected $signature = 'reports:cleanup-receipts {--limit=100}';
    protected $description = 'Retry durable program activity report receipt cleanup';

    public function handle(ProgramActivityReportReceiptCleanupService $service): int
    {
        $count = $service->process((int) $this->option('limit'));
        $this->info("{$count} receipt(s) cleaned.");
        return self::SUCCESS;
    }
}

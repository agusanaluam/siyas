<?php

namespace App\Services;

use App\Models\Master\ProgramActivityReportReceiptCleanup;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProgramActivityReportReceiptCleanupService
{
    public function process(int $limit = 100): int
    {
        $processed = 0;
        ProgramActivityReportReceiptCleanup::query()
            ->whereIn('status', ['pending', 'failed'])
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->each(function (ProgramActivityReportReceiptCleanup $cleanup) use (&$processed): void {
                try {
                    $deleted = Storage::disk('public')->delete($cleanup->path);
                    if ($deleted !== true) {
                        throw new \RuntimeException('Receipt file could not be deleted.');
                    }
                    $cleanup->update(['status' => 'completed', 'processed_at' => now(), 'last_error' => null, 'attempts' => $cleanup->attempts + 1]);
                    $processed++;
                } catch (Throwable $e) {
                    $cleanup->update(['status' => 'failed', 'last_error' => $e->getMessage(), 'attempts' => $cleanup->attempts + 1]);
                }
            });

        return $processed;
    }
}

<?php

namespace App\Services;

use App\Models\Master\ProgramActivityReportReceiptCleanup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProgramActivityReportReceiptCleanupService
{
    public function process(int $limit = 100): int
    {
        $processed = 0;
        $candidateIds = ProgramActivityReportReceiptCleanup::query()
            ->whereIn('status', ['pending', 'failed'])
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        foreach ($candidateIds as $candidateId) {
            $cleanup = DB::transaction(function () use ($candidateId): ?ProgramActivityReportReceiptCleanup {
                $candidate = ProgramActivityReportReceiptCleanup::query()
                    ->whereKey($candidateId)
                    ->whereIn('status', ['pending', 'failed'])
                    ->lockForUpdate()
                    ->first();

                if (! $candidate) {
                    return null;
                }

                $candidate->update([
                    'status' => 'processing',
                    'attempts' => $candidate->attempts + 1,
                ]);

                return $candidate;
            });

            if (! $cleanup) {
                continue;
            }

            try {
                if (! ProgramActivityReportReceiptPathValidator::isValid($cleanup->path, $cleanup->campaign_id, $cleanup->report_id)) {
                    throw new \RuntimeException('Invalid report receipt cleanup path.');
                }

                $deleted = Storage::disk('public')->delete($cleanup->path);
                if ($deleted !== true) {
                    throw new \RuntimeException('Receipt file could not be deleted.');
                }

                $updated = ProgramActivityReportReceiptCleanup::query()
                    ->whereKey($cleanup->id)
                    ->where('status', 'processing')
                    ->update(['status' => 'completed', 'processed_at' => now(), 'last_error' => null]);
                if ($updated === 1) {
                    $processed++;
                }
            } catch (Throwable $e) {
                ProgramActivityReportReceiptCleanup::query()
                    ->whereKey($cleanup->id)
                    ->where('status', 'processing')
                    ->update(['status' => 'failed', 'last_error' => $e->getMessage()]);
            }
        }

        return $processed;
    }
}

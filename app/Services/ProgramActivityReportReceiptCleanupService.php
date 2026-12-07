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
        $leaseExpiredBefore = now()->subMinutes(10);
        $candidateIds = ProgramActivityReportReceiptCleanup::query()
            ->where(function ($query) use ($leaseExpiredBefore): void {
                $query->whereIn('status', ['pending', 'failed'])
                    ->orWhere(function ($query) use ($leaseExpiredBefore): void {
                        $query->where('status', 'processing')
                            ->where('processing_started_at', '<=', $leaseExpiredBefore);
                    });
            })
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        foreach ($candidateIds as $candidateId) {
            $cleanup = DB::transaction(function () use ($candidateId, $leaseExpiredBefore): ?ProgramActivityReportReceiptCleanup {
                $candidate = ProgramActivityReportReceiptCleanup::query()
                    ->whereKey($candidateId)
                    ->where(function ($query) use ($leaseExpiredBefore): void {
                        $query->whereIn('status', ['pending', 'failed'])
                            ->orWhere(function ($query) use ($leaseExpiredBefore): void {
                                $query->where('status', 'processing')
                                    ->where('processing_started_at', '<=', $leaseExpiredBefore);
                            });
                    })
                    ->lockForUpdate()
                    ->first();

                if (! $candidate) {
                    return null;
                }

                $candidate->update([
                    'status' => 'processing',
                    'processing_started_at' => now(),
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
                    ->where('processing_started_at', $cleanup->processing_started_at)
                    ->update(['status' => 'completed', 'processed_at' => now(), 'last_error' => null]);
                if ($updated === 1) {
                    $processed++;
                }
            } catch (Throwable $e) {
                ProgramActivityReportReceiptCleanup::query()
                    ->whereKey($cleanup->id)
                    ->where('status', 'processing')
                    ->where('processing_started_at', $cleanup->processing_started_at)
                    ->update(['status' => 'failed', 'last_error' => $e->getMessage()]);
            }
        }

        return $processed;
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Master\Campaign;
use App\Models\Master\ProgramActivityReport;
use App\Models\Master\ProgramActivityReportItem;
use App\Models\Master\ProgramActivityReportReceiptCleanup;
use App\Services\ProgramActivityReportReceiptCleanupService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class ProgramActivityReportController extends Controller
{
    public function index(Request $request, Campaign $campaign)
    {
        $this->ensureAssigned($request, $campaign);

        $reports = $campaign->activityReports()
            ->where('volunteer_id', $request->user()->volunteer_id)
            ->with('items')
            ->latest()
            ->get();

        return response()->json(['data' => $reports]);
    }

    public function reviewIndex(Request $request, Campaign $campaign)
    {
        $this->ensureReviewer($request, $campaign);
        $reports = $campaign->activityReports()->where('status', 'submitted')->with(['items', 'volunteer'])->latest()->get();
        return response()->json(['data' => $reports]);
    }

    public function review(Request $request, Campaign $campaign, ProgramActivityReport $report)
    {
        $this->ensureReviewer($request, $campaign);
        abort_if($report->program_id !== $campaign->id, Response::HTTP_NOT_FOUND, 'Laporan tidak ditemukan.');
        abort_if($report->status !== 'submitted', Response::HTTP_UNPROCESSABLE_ENTITY, 'Hanya laporan terkirim yang dapat ditinjau.');

        $validated = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
        ]);
        $status = $validated['status'];
        $validated['note'] = $request->validate([
            'note' => $status === 'rejected'
                ? ['required', 'string', 'max:5000']
                : ['nullable', 'string', 'max:5000'],
        ])['note'] ?? null;
        $now = now();
        $status = $validated['status'];
        \DB::transaction(function () use ($report, $campaign, $request, $status, $validated, $now) {
            // Re-check while holding the row lock: only one reviewer can claim submitted.
            $lockedReport = ProgramActivityReport::query()
                ->whereKey($report->id)
                ->where('program_id', $campaign->id)
                ->where('status', 'submitted')
                ->lockForUpdate()
                ->first();

            abort_if($lockedReport === null, Response::HTTP_UNPROCESSABLE_ENTITY, 'Laporan sudah ditinjau.');
            $this->ensureReviewer($request, $campaign);

            $lockedReport->update([
                'status' => $status,
                'reviewed_at' => $now,
                'reviewed_by' => $request->user()->id,
                'review_note' => $validated['note'] ?? null,
                'approved_at' => $status === 'approved' ? $now : null,
                'approved_by' => $status === 'approved' ? $request->user()->id : null,
            ]);
            $lockedReport->reviews()->create([
                'actor_id' => $request->user()->id,
                'previous_status' => 'submitted',
                'new_status' => $status,
                'note' => $validated['note'] ?? null,
            ]);
        });
        return response()->json(['message' => 'Laporan berhasil ditinjau.', 'data' => $report->fresh()->load('items')]);
    }

    public function store(Request $request, Campaign $campaign)
    {
        $this->ensureAssigned($request, $campaign);

        $validated = $request->validate([
            'report_type' => ['required', Rule::in(['activity', 'donation'])],
            'content' => ['nullable', 'string', 'max:10000'],
            'amount' => ['sometimes', 'integer', 'min:1'],
            'donor_name' => ['sometimes', 'string', 'max:150'],
            'donor_phone' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:2000'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);

        if ($validated['report_type'] === 'donation') {
            if (! data_get($validated, 'amount') || blank(data_get($validated, 'donor_name'))) {
                return response()->json([
                    'message' => 'Laporan donasi memerlukan jumlah dan nama donatur.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        if (! empty($validated['idempotency_key'])) {
            $existing = ProgramActivityReport::where('idempotency_key', $validated['idempotency_key'])
                ->where('volunteer_id', $request->user()->volunteer_id)
                ->where('program_id', $campaign->id)
                ->first();
            if ($existing) {
                return response()->json(['data' => $existing->load('items')]);
            }
        }

        try {
            $report = ProgramActivityReport::create([
                ...$validated,
                'program_id' => $campaign->id,
                'volunteer_id' => $request->user()->volunteer_id,
                'status' => 'draft',
            ]);
        } catch (QueryException $e) {
            if ((string) $e->getCode() === '23000' && ! empty($validated['idempotency_key'])) {
                $existing = ProgramActivityReport::where('idempotency_key', $validated['idempotency_key'])
                    ->where('volunteer_id', $request->user()->volunteer_id)
                    ->where('program_id', $campaign->id)
                    ->firstOrFail();
                return response()->json(['data' => $existing->load('items')]);
            }
            throw $e;
        }

        return response()->json(['message' => 'Laporan berhasil disimpan sebagai draft.', 'data' => $report->load('items')], Response::HTTP_CREATED);
    }

    public function update(Request $request, Campaign $campaign, ProgramActivityReport $report)
    {
        $this->ensureOwner($request, $campaign, $report);
        abort_if($report->status !== 'draft', Response::HTTP_UNPROCESSABLE_ENTITY, 'Laporan yang sudah dikirim tidak dapat diubah.');

        $validated = $request->validate([
            'content' => ['nullable', 'string', 'max:10000'],
            'amount' => ['nullable', 'integer', 'min:1'],
            'donor_name' => ['nullable', 'string', 'max:150'],
            'donor_phone' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $report->update($validated);

        return response()->json(['message' => 'Draft laporan berhasil diperbarui.', 'data' => $report->fresh()->load('items')]);
    }

    public function submit(Request $request, Campaign $campaign, ProgramActivityReport $report)
    {
        $this->ensureOwner($request, $campaign, $report);
        abort_if($report->status !== 'draft', Response::HTTP_UNPROCESSABLE_ENTITY, 'Laporan sudah dikirim.');
        if ($report->report_type === 'donation' && ($report->amount === null || blank($report->donor_name))) {
            return response()->json(['message' => 'Laporan donasi memerlukan jumlah dan nama donatur.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $report->update(['status' => 'submitted', 'submitted_at' => now()]);
        return response()->json(['message' => 'Laporan berhasil dikirim.', 'data' => $report->fresh()->load('items')]);
    }

    public function uploadReceipt(Request $request, Campaign $campaign, ProgramActivityReport $report)
    {
        $this->ensureOwner($request, $campaign, $report);
        abort_if($report->report_type !== 'donation' || $report->status !== 'draft', Response::HTTP_UNPROCESSABLE_ENTITY, 'Receipt hanya dapat ditambahkan ke draft laporan donasi.');
        $validated = $request->validate([
            'receipt' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'caption' => ['nullable', 'string', 'max:2000'],
        ]);
        $path = 'report-receipts/'.$campaign->id.'/'.$report->id.'/'.
            sha1($report->id.'|'.microtime(true).'|'.$request->file('receipt')->getClientOriginalName()).'.'.$request->file('receipt')->extension();
        $disk = Storage::disk('public');
        $writtenPath = null;

        try {
            $writtenPath = $disk->putFileAs(dirname($path), $validated['receipt'], basename($path));
            if ($writtenPath !== $path) {
                throw new \RuntimeException('Receipt file could not be written.');
            }

            $item = $report->items()->create([
                'item_type' => 'image',
                'item_url' => $path,
                'item_caption' => $validated['caption'] ?? null,
                'order_index' => (int) $report->items()->max('order_index') + 1,
            ]);
        } catch (\Throwable $e) {
            // Remove both the requested path and any path returned by the disk.
            // This covers partial writes and item insert failures alike.
            $disk->delete(array_values(array_unique(array_filter([$path, $writtenPath], 'is_string'))));
            throw $e;
        }

        return response()->json(['message' => 'Receipt berhasil diunggah.', 'data' => $item], Response::HTTP_CREATED);
    }

    public function deleteReceipt(Request $request, Campaign $campaign, ProgramActivityReport $report, ProgramActivityReportItem $item)
    {
        $this->ensureOwner($request, $campaign, $report);
        abort_if($report->report_type !== 'donation' || $report->status !== 'draft', Response::HTTP_UNPROCESSABLE_ENTITY, 'Receipt hanya dapat dihapus dari draft laporan donasi.');
        abort_if($item->report_id !== $report->id || $item->item_type !== 'image', Response::HTTP_NOT_FOUND, 'Receipt tidak ditemukan.');
        abort_unless($this->isReceiptPath($item->item_url, $campaign->id, $report->id), Response::HTTP_UNPROCESSABLE_ENTITY, 'Path receipt tidak valid.');

        try {
            $deleted = Storage::disk('public')->delete($item->item_url);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Receipt gagal dihapus dari penyimpanan.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
        if ($deleted !== true) {
            return response()->json(['message' => 'Receipt gagal dihapus dari penyimpanan.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        $item->delete();
        return response()->json(['message' => 'Receipt berhasil dihapus.']);
    }

    public function destroy(Request $request, Campaign $campaign, ProgramActivityReport $report)
    {
        $this->ensureOwner($request, $campaign, $report);
        abort_if($report->status !== 'draft', Response::HTTP_UNPROCESSABLE_ENTITY, 'Laporan yang sudah dikirim tidak dapat dihapus.');
        $receiptPaths = $report->items()
            ->where('item_type', 'image')
            ->whereNotNull('item_url')
            ->pluck('item_url')
            ->filter(fn ($path) => $this->isReceiptPath($path, $campaign->id, $report->id))
            ->values()
            ->all();

        // Enqueue cleanup in the same transaction as report deletion.
        \DB::transaction(function () use ($receiptPaths, $campaign, $report): void {
            foreach ($receiptPaths as $path) {
                ProgramActivityReportReceiptCleanup::firstOrCreate([
                    'report_id' => $report->id,
                    'path' => $path,
                ], [
                    'campaign_id' => $campaign->id,
                ]);
            }
            $report->delete();
        });

        app(ProgramActivityReportReceiptCleanupService::class)->process();

        return response()->json(['message' => 'Draft laporan berhasil dihapus.']);
    }

    private function isReceiptPath(?string $path, int $campaignId, int $reportId): bool
    {
        if (! is_string($path) || str_contains($path, '\\')) {
            return false;
        }

        $matches = [];
        if (preg_match('#\\Areport-receipts/(\\d+)/(\\d+)/([A-Za-z0-9][A-Za-z0-9._-]*)\\z#D', $path, $matches) !== 1) {
            return false;
        }

        return (int) $matches[1] === $campaignId
            && (int) $matches[2] === $reportId
            && $matches[3] !== '.'
            && $matches[3] !== '..'
            && ! str_contains($matches[3], '..');
    }

    private function ensureReviewer(Request $request, Campaign $campaign): void
    {
        $user = $request->user();
        if (in_array($user->level, ['administrator', 'root'], true)) {
            return;
        }
        $assigned = $user->volunteer_id && $campaign->assignments()
            ->where('volunteer_id', $user->volunteer_id)
            ->where('role', 'coordinator')
            ->where('status', 'active')->exists();
        abort_unless($assigned, Response::HTTP_FORBIDDEN, 'Hanya koordinator aktif program yang dapat meninjau laporan.');
    }

    private function ensureAssigned(Request $request, Campaign $campaign): void
    {
        $user = $request->user();
        $assigned = $user->volunteer_id && $campaign->assignments()
            ->where('volunteer_id', $user->volunteer_id)->where('status', 'active')->exists();
        abort_unless($assigned, Response::HTTP_FORBIDDEN, 'Hanya relawan yang ditugaskan ke program dapat membuat laporan.');
    }

    private function ensureOwner(Request $request, Campaign $campaign, ProgramActivityReport $report): void
    {
        abort_unless($report->program_id === $campaign->id && $report->volunteer_id === $request->user()->volunteer_id, Response::HTTP_NOT_FOUND, 'Laporan tidak ditemukan.');
        $this->ensureAssigned($request, $campaign);
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Master\Campaign;
use App\Models\Master\ProgramActivityReport;
use App\Models\Master\ProgramActivityReportItem;
use App\Models\Master\ProgramActivityReportReceiptCleanup;
use App\Models\Master\ProgramActivityReportReceiptAnalysis;
use App\Services\ProgramActivityReportReceiptCleanupService;
use App\Services\AiReceiptAnalysisService;
use App\Services\ProgramActivityReportReceiptPathValidator;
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

        $validated = $request->validate([
            'content' => ['nullable', 'string', 'max:10000'],
            'amount' => ['nullable', 'integer', 'min:1'],
            'donor_name' => ['nullable', 'string', 'max:150'],
            'donor_phone' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $updatedReport = \DB::transaction(function () use ($request, $campaign, $report, $validated): ProgramActivityReport {
            $lockedReport = $this->lockOwnedReport($request, $campaign, $report);
            abort_if($lockedReport->status !== 'draft', Response::HTTP_UNPROCESSABLE_ENTITY, 'Laporan yang sudah dikirim tidak dapat diubah.');
            $lockedReport->update($validated);

            return $lockedReport;
        });

        return response()->json(['message' => 'Draft laporan berhasil diperbarui.', 'data' => $updatedReport->fresh()->load('items')]);
    }

    public function submit(Request $request, Campaign $campaign, ProgramActivityReport $report)
    {
        $this->ensureOwner($request, $campaign, $report);
        $submittedReport = \DB::transaction(function () use ($request, $campaign, $report): ProgramActivityReport {
            $lockedReport = $this->lockOwnedReport($request, $campaign, $report);
            abort_if($lockedReport->status !== 'draft', Response::HTTP_UNPROCESSABLE_ENTITY, 'Laporan sudah dikirim.');
            if ($lockedReport->report_type === 'donation' && ($lockedReport->amount === null || blank($lockedReport->donor_name))) {
                abort(Response::HTTP_UNPROCESSABLE_ENTITY, 'Laporan donasi memerlukan jumlah dan nama donatur.');
            }
            $hasPendingVerification = ProgramActivityReportReceiptAnalysis::query()
                ->join('program_activity_report_items', 'program_activity_report_items.id', '=', 'program_activity_report_receipt_analyses.report_item_id')
                ->where('program_activity_report_items.report_id', $lockedReport->id)
                ->where('program_activity_report_items.item_type', 'image')
                ->where('program_activity_report_receipt_analyses.status', 'completed')
                ->where(function ($query) {
                    $query->where('program_activity_report_receipt_analyses.verification_status', 'pending')
                        ->orWhereNull('program_activity_report_receipt_analyses.verification_status');
                })
                ->exists();
            abort_if($hasPendingVerification, Response::HTTP_UNPROCESSABLE_ENTITY, 'Konfirmasi hasil analisis AI receipt masih diperlukan.');
            $lockedReport->update(['status' => 'submitted', 'submitted_at' => now()]);
            return $lockedReport;
        });
        return response()->json(['message' => 'Laporan berhasil dikirim.', 'data' => $submittedReport->fresh()->load('items')]);
    }

    public function uploadReceipt(Request $request, Campaign $campaign, ProgramActivityReport $report)
    {
        $this->ensureOwner($request, $campaign, $report);
        $validated = $request->validate([
            'receipt' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'caption' => ['nullable', 'string', 'max:2000'],
        ]);
        $writtenPath = null;
        $cleanupPath = null;
        try {
            $item = \DB::transaction(function () use ($request, $campaign, $report, $validated, &$writtenPath, &$cleanupPath): ProgramActivityReportItem {
                $lockedReport = $this->lockOwnedReport($request, $campaign, $report);
                abort_if($lockedReport->report_type !== 'donation' || $lockedReport->status !== 'draft', Response::HTTP_UNPROCESSABLE_ENTITY, 'Receipt hanya dapat ditambahkan ke draft laporan donasi.');
                $path = 'report-receipts/'.$campaign->id.'/'.$lockedReport->id.'/'.sha1($lockedReport->id.'|'.microtime(true).'|'.$request->file('receipt')->getClientOriginalName()).'.'.$request->file('receipt')->extension();
                $cleanupPath = $path;
                $disk = Storage::disk('public');
                $writtenPath = $disk->putFileAs(dirname($path), $validated['receipt'], basename($path));
                if ($writtenPath !== $path) throw new \RuntimeException('Receipt file could not be written.');
                return $lockedReport->items()->create(['item_type'=>'image','item_url'=>$path,'item_caption'=>$validated['caption'] ?? null,'order_index'=>(int)$lockedReport->items()->max('order_index')+1]);
            });
        } catch (\Throwable $e) {
            if ($cleanupPath) Storage::disk('public')->delete(array_values(array_unique(array_filter([$cleanupPath, $writtenPath], 'is_string'))));
            throw $e;
        }
        return response()->json(['message'=>'Receipt berhasil diunggah.','data'=>$item], Response::HTTP_CREATED);
    }

    public function analyzeReceipt(Request $request, Campaign $campaign, ProgramActivityReport $report, ProgramActivityReportItem $item)
    {
        $this->ensureOwner($request, $campaign, $report);
        $leaseToken = bin2hex(random_bytes(32));
        $claim = \DB::transaction(function () use ($request, $campaign, $report, $item, $leaseToken): array {
            $lockedReport = $this->lockOwnedReport($request, $campaign, $report);
            abort_if($lockedReport->report_type !== 'donation' || $lockedReport->status !== 'draft', Response::HTTP_UNPROCESSABLE_ENTITY, 'Analisis hanya tersedia untuk draft laporan donasi.');
            $lockedItem = $lockedReport->items()->whereKey($item->id)->lockForUpdate()->first();
            abort_if(! $lockedItem || $lockedItem->item_type !== 'image', Response::HTTP_NOT_FOUND, 'Receipt tidak ditemukan.');
            abort_unless($this->isReceiptPath($lockedItem->item_url, $campaign->id, $lockedReport->id), Response::HTTP_UNPROCESSABLE_ENTITY, 'Path receipt tidak valid.');
            $analysis = ProgramActivityReportReceiptAnalysis::query()->where('report_item_id', $lockedItem->id)->lockForUpdate()->first();
            if ($analysis?->status === 'completed') return ['state'=>'completed', 'analysis'=>$analysis];
            if ($analysis?->status === 'processing' && $analysis->processing_started_at?->gt(now()->subMinutes(5))) return ['state'=>'processing', 'analysis'=>$analysis];
            if (! $analysis) $analysis = new ProgramActivityReportReceiptAnalysis(['report_item_id'=>$lockedItem->id]);
            $analysis->fill(['status'=>'processing','processing_started_at'=>now(),'attempt'=>(int)$analysis->attempt + 1,'lease_token'=>$leaseToken,'error_message'=>null,'model'=>config('services.ai.model')])->save();
            return ['state'=>'claimed', 'analysis'=>$analysis, 'path'=>$lockedItem->item_url];
        });

        if ($claim['state'] !== 'claimed') return $this->receiptAnalysisResponse($claim['analysis'], $claim['state'] === 'processing' ? Response::HTTP_ACCEPTED : Response::HTTP_OK);
        $disk = Storage::disk('public');
        try {
            $mime = $disk->mimeType($claim['path']);
            if (! is_string($mime) || ! in_array($mime, ['image/jpeg','image/png','image/webp'], true)) throw new \RuntimeException('invalid receipt');
            $outcome = app(AiReceiptAnalysisService::class)->analyzeReceipt(base64_encode($disk->get($claim['path'])), $mime);
        } catch (\Throwable $e) {
            $outcome = ['status'=>'failed', 'error'=>'Provider unavailable'];
        }

        $analysis = \DB::transaction(function () use ($request, $campaign, $report, $item, $claim, $leaseToken, $outcome) {
            $lockedReport = ProgramActivityReport::query()->whereKey($report->id)->where('program_id',$campaign->id)->where('volunteer_id',$request->user()->volunteer_id)->lockForUpdate()->first();
            if (! $lockedReport || $lockedReport->status !== 'draft' || $lockedReport->report_type !== 'donation') return null;
            $lockedItem = $lockedReport->items()->whereKey($item->id)->lockForUpdate()->first();
            if (! $lockedItem || $lockedItem->item_type !== 'image' || ! $this->isReceiptPath($lockedItem->item_url,$campaign->id,$lockedReport->id)) return null;
            $query = ProgramActivityReportReceiptAnalysis::query()->whereKey($claim['analysis']->id)->where('status','processing')->where('lease_token',$leaseToken);
            $values = $outcome['status'] === 'completed'
                ? ['status'=>'completed','extracted_amount'=>$outcome['amount'],'extracted_date'=>$outcome['date'],'donor_name'=>$outcome['donor_name'],'bank_name'=>$outcome['bank_name'],'reference_number'=>$outcome['reference_number'],'confidence'=>$outcome['confidence'],'raw_text'=>$outcome['raw_text'],'error_message'=>null,'completed_at'=>now(),'lease_token'=>null]
                : ['status'=>'failed','error_message'=>$outcome['error'] === 'AI configuration missing' ? 'AI configuration missing' : 'AI analysis unavailable','lease_token'=>null];
            return $query->update($values) === 1 ? ProgramActivityReportReceiptAnalysis::find($claim['analysis']->id) : null;
        });
        if (! $analysis) return response()->json(['message'=>'Receipt analysis is no longer applicable.'], Response::HTTP_CONFLICT);
        $status = $analysis->status === 'completed' ? Response::HTTP_OK : ($analysis->error_message === 'AI configuration missing' ? Response::HTTP_SERVICE_UNAVAILABLE : Response::HTTP_BAD_GATEWAY);
        return $this->receiptAnalysisResponse($analysis, $status);
    }

    public function verifyReceiptAnalysis(Request $request, Campaign $campaign, ProgramActivityReport $report, ProgramActivityReportItem $item)
    {
        $this->ensureOwner($request, $campaign, $report);
        $validated = $request->validate([
            'action' => ['required', Rule::in(['confirmed', 'corrected', 'rejected'])],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'donor_name' => ['nullable', 'string', 'max:150'],
            'bank_name' => ['nullable', 'string', 'max:150'],
            'reference_number' => ['nullable', 'string', 'max:150'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $editable = ['amount', 'date', 'donor_name', 'bank_name', 'reference_number'];
        $allowed = $validated['action'] === 'corrected'
            ? array_merge(['action'], $editable)
            : ($validated['action'] === 'rejected' ? ['action', 'reason'] : ['action']);
        $unexpected = array_diff(array_keys($request->all()), $allowed);
        abort_if($unexpected !== [], Response::HTTP_UNPROCESSABLE_ENTITY, 'Kolom verifikasi tidak valid.');
        if ($validated['action'] === 'corrected' && $request->exists('reason')) {
            abort(Response::HTTP_UNPROCESSABLE_ENTITY, 'Koreksi tidak menerima alasan.');
        }
        if ($validated['action'] === 'corrected' && ! collect($editable)->contains(fn ($field) => $request->exists($field))) {
            abort(Response::HTTP_UNPROCESSABLE_ENTITY, 'Koreksi memerlukan setidaknya satu nilai.');
        }
        if ($validated['action'] === 'rejected' && blank($validated['reason'] ?? null)) {
            abort(Response::HTTP_UNPROCESSABLE_ENTITY, 'Penolakan memerlukan alasan.');
        }
        if ($validated['action'] === 'rejected' && collect($editable)->contains(fn ($field) => $request->exists($field))) {
            abort(Response::HTTP_UNPROCESSABLE_ENTITY, 'Penolakan tidak menerima nilai pengganti.');
        }
        if ($validated['action'] === 'confirmed' && (collect($editable)->contains(fn ($field) => $request->exists($field)) || $request->exists('reason'))) {
            abort(Response::HTTP_UNPROCESSABLE_ENTITY, 'Konfirmasi tidak menerima nilai pengganti.');
        }

        $fingerprint = hash('sha256', json_encode([
            'action' => $validated['action'],
            'amount' => $request->exists('amount') ? ($validated['amount'] ?? null) : '__absent__',
            'date' => $request->exists('date') ? ($validated['date'] ?? null) : '__absent__',
            'donor_name' => $request->exists('donor_name') ? ($validated['donor_name'] ?? null) : '__absent__',
            'bank_name' => $request->exists('bank_name') ? ($validated['bank_name'] ?? null) : '__absent__',
            'reference_number' => $request->exists('reference_number') ? ($validated['reference_number'] ?? null) : '__absent__',
            'reason' => $validated['reason'] ?? null,
        ]));

        $analysis = \DB::transaction(function () use ($request, $campaign, $report, $item, $validated, $editable, $fingerprint) {
            $lockedReport = $this->lockOwnedReport($request, $campaign, $report);
            abort_if($lockedReport->report_type !== 'donation' || $lockedReport->status !== 'draft', Response::HTTP_UNPROCESSABLE_ENTITY, 'Konfirmasi hanya tersedia untuk draft laporan donasi.');
            $lockedItem = $lockedReport->items()->whereKey($item->id)->lockForUpdate()->first();
            abort_if(! $lockedItem || $lockedItem->item_type !== 'image', Response::HTTP_NOT_FOUND, 'Receipt tidak ditemukan.');
            abort_unless($this->isReceiptPath($lockedItem->item_url, $campaign->id, $lockedReport->id), Response::HTTP_UNPROCESSABLE_ENTITY, 'Path receipt tidak valid.');
            $analysis = ProgramActivityReportReceiptAnalysis::where('report_item_id', $lockedItem->id)->lockForUpdate()->first();
            abort_if(! $analysis || $analysis->status !== 'completed', Response::HTTP_UNPROCESSABLE_ENTITY, 'Analisis AI yang selesai diperlukan.');
            $verificationStatus = $analysis->verification_status ?? 'pending';
            if ($verificationStatus !== 'pending') {
                if ($analysis->verified_by === $request->user()->id && hash_equals((string) $analysis->verification_fingerprint, $fingerprint)) return $analysis;
                abort(Response::HTTP_CONFLICT, 'Analisis AI sudah diverifikasi.');
            }
            $values = ['verification_status' => $validated['action'], 'verified_by' => $request->user()->id, 'verified_at' => now(), 'verification_fingerprint' => $fingerprint, 'verification_reason' => null];
            if ($validated['action'] === 'confirmed') {
                $values += ['verified_amount'=>$analysis->extracted_amount, 'verified_date'=>$analysis->extracted_date, 'verified_donor_name'=>$analysis->donor_name, 'verified_bank_name'=>$analysis->bank_name, 'verified_reference_number'=>$analysis->reference_number];
            } elseif ($validated['action'] === 'corrected') {
                $raw = ['amount'=>$analysis->extracted_amount, 'date'=>$analysis->extracted_date, 'donor_name'=>$analysis->donor_name, 'bank_name'=>$analysis->bank_name, 'reference_number'=>$analysis->reference_number];
                foreach ($editable as $field) $values['verified_'.($field === 'amount' ? 'amount' : $field)] = $request->exists($field) ? ($validated[$field] ?? null) : $raw[$field];
            } else {
                $values['verification_reason'] = $validated['reason'];
            }
            $analysis->update($values);
            return $analysis->fresh();
        });
        return $this->receiptAnalysisResponse($analysis, Response::HTTP_OK);
    }

    private function receiptAnalysisResponse(ProgramActivityReportReceiptAnalysis $analysis, int $status)
    {
        $verificationStatus = $analysis->verification_status ?? 'pending';
        $unverified = $analysis->status === 'completed' && $verificationStatus === 'pending';
        return response()->json(['message'=>$unverified ? 'AI receipt result is an unverified suggestion; human confirmation is required.' : 'Receipt AI verification recorded.','data'=>['unverified'=>$unverified,'status'=>$analysis->status,'suggestions'=>['amount'=>$analysis->extracted_amount,'date'=>$analysis->extracted_date?->format('Y-m-d'),'donor_name'=>$analysis->donor_name,'bank_name'=>$analysis->bank_name,'reference_number'=>$analysis->reference_number,'confidence'=>$analysis->confidence,'raw_text'=>$analysis->raw_text],'verification'=>['status'=>$verificationStatus,'amount'=>$analysis->verified_amount,'date'=>$analysis->verified_date?->format('Y-m-d'),'donor_name'=>$analysis->verified_donor_name,'bank_name'=>$analysis->verified_bank_name,'reference_number'=>$analysis->verified_reference_number,'reason'=>$analysis->verification_reason,'verified_by'=>$analysis->verified_by,'verified_at'=>$analysis->verified_at?->toISOString()],'error'=>$analysis->error_message,'completed_at'=>$analysis->completed_at]], $status);
    }

    public function deleteReceipt(Request $request, Campaign $campaign, ProgramActivityReport $report, ProgramActivityReportItem $item)
    {
        $this->ensureOwner($request, $campaign, $report);

        try {
            \DB::transaction(function () use ($request, $campaign, $report, $item): void {
                $lockedReport = $this->lockOwnedReport($request, $campaign, $report);
                abort_if($lockedReport->report_type !== 'donation' || $lockedReport->status !== 'draft', Response::HTTP_UNPROCESSABLE_ENTITY, 'Receipt hanya dapat dihapus dari draft laporan donasi.');
                $lockedItem = $lockedReport->items()->whereKey($item->id)->lockForUpdate()->first();
                abort_if(! $lockedItem || $lockedItem->item_type !== 'image', Response::HTTP_NOT_FOUND, 'Receipt tidak ditemukan.');
                abort_unless($this->isReceiptPath($lockedItem->item_url, $campaign->id, $lockedReport->id), Response::HTTP_UNPROCESSABLE_ENTITY, 'Path receipt tidak valid.');

                $path = $lockedItem->item_url;
                $lockedItem->delete();
                ProgramActivityReportReceiptCleanup::firstOrCreate(
                    ['report_id' => $lockedReport->id, 'path' => $path],
                    ['campaign_id' => $campaign->id]
                );

            });
        } catch (\Throwable $e) {
            if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpException) {
                throw $e;
            }
            return response()->json(['message' => 'Receipt gagal dihapus.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        // The durable outbox is committed before any physical deletion is attempted.
        app(ProgramActivityReportReceiptCleanupService::class)->process();

        return response()->json(['message' => 'Receipt berhasil dihapus.']);
    }

    public function destroy(Request $request, Campaign $campaign, ProgramActivityReport $report)
    {
        $this->ensureOwner($request,$campaign,$report);
        \DB::transaction(function () use ($request,$campaign,$report): void {
            $lockedReport=$this->lockOwnedReport($request,$campaign,$report);
            abort_if($lockedReport->status!=='draft', Response::HTTP_UNPROCESSABLE_ENTITY, 'Laporan yang sudah dikirim tidak dapat dihapus.');
            $paths=$lockedReport->items()->where('item_type','image')->whereNotNull('item_url')->pluck('item_url')->filter(fn($path)=>$this->isReceiptPath($path,$campaign->id,$lockedReport->id))->values()->all();
            foreach($paths as $path) ProgramActivityReportReceiptCleanup::firstOrCreate(['report_id'=>$lockedReport->id,'path'=>$path],['campaign_id'=>$campaign->id]);
            $lockedReport->delete();
        });
        app(ProgramActivityReportReceiptCleanupService::class)->process();
        return response()->json(['message'=>'Draft laporan berhasil dihapus.']);
    }

    private function lockOwnedReport(Request $request, Campaign $campaign, ProgramActivityReport $report): ProgramActivityReport
    {
        $locked=ProgramActivityReport::query()->whereKey($report->id)->where('program_id',$campaign->id)->where('volunteer_id',$request->user()->volunteer_id)->lockForUpdate()->first();
        abort_if($locked===null, Response::HTTP_NOT_FOUND, 'Laporan tidak ditemukan.');
        $this->ensureAssigned($request,$campaign);
        return $locked;
    }

    private function isReceiptPath(?string $path, int $campaignId, int $reportId): bool
    {
        return ProgramActivityReportReceiptPathValidator::isValid($path, $campaignId, $reportId);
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

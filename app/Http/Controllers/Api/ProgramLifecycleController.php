<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Master\Campaign;
use App\Models\Master\ProgramLifecycleState;
use App\Models\Master\ProgramLifecycleTransition;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class ProgramLifecycleController extends Controller
{
    private const STATUSES = ['draft', 'planned', 'active', 'paused', 'completed', 'cancelled'];

    private const TRANSITIONS = [
        'draft' => ['planned', 'cancelled'],
        'planned' => ['active', 'cancelled'],
        'active' => ['paused', 'completed', 'cancelled'],
        'paused' => ['active', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
    ];

    public function show(Request $request, Campaign $campaign)
    {
        $state = $this->stateFor($campaign);

        $this->authorizeRead($request, $campaign);

        return response()->json([
            'data' => $state->load(['transitions.actor']),
        ]);
    }

    public function update(Request $request, Campaign $campaign)
    {
        $this->authorizeRead($request, $campaign);

        $validated = $request->validate([
            'status' => ['required', Rule::in(self::STATUSES)],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $state = $this->stateFor($campaign);
        $current = $state->status;
        $target = $validated['status'];
        $user = $request->user();

        if (! in_array($target, self::TRANSITIONS[$current] ?? [], true)) {
            return response()->json([
                'message' => "Transisi dari {$current} ke {$target} tidak diizinkan.",
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (! in_array($user->level, ['administrator', 'root'], true)) {
            if ($target === 'cancelled' || $target === 'completed') {
                abort(Response::HTTP_FORBIDDEN, 'Hanya administrator atau root yang dapat menutup program.');
            }
        }

        $transition = DB::transaction(function () use ($state, $current, $target, $validated, $user, $campaign) {
            $state->update(['status' => $target]);

            return ProgramLifecycleTransition::create([
                'program_id' => $campaign->id,
                'from_status' => $current,
                'to_status' => $target,
                'note' => $validated['note'] ?? null,
                'changed_by' => $user->id,
            ]);
        });

        return response()->json([
            'message' => 'Lifecycle program berhasil diperbarui.',
            'data' => $state->fresh()->load(['transitions.actor']),
            'transition' => $transition->load('actor'),
        ]);
    }

    private function stateFor(Campaign $campaign): ProgramLifecycleState
    {
        return ProgramLifecycleState::firstOrCreate(
            ['program_id' => $campaign->id],
            ['status' => $this->legacyStatus($campaign->status)]
        );
    }

    private function legacyStatus($status): string
    {
        return match ((int) $status) {
            2 => 'active',
            3 => 'completed',
            default => 'planned',
        };
    }

    private function authorizeRead(Request $request, Campaign $campaign): void
    {
        $user = $request->user();
        if (in_array($user->level, ['administrator', 'root'], true)) {
            return;
        }

        $assigned = $user->volunteer_id
            && $campaign->assignments()
                ->where('volunteer_id', $user->volunteer_id)
                ->where('status', 'active')
                ->exists();

        abort_unless($assigned, Response::HTTP_FORBIDDEN, 'Anda tidak memiliki akses ke lifecycle program ini.');
    }
}

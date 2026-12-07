<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Master\Campaign;
use App\Models\Master\ProgramAssignment;
use App\Models\Master\Volunteer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class ProgramAssignmentController extends Controller
{
    public function index(Request $request, Campaign $campaign)
    {
        $this->authorizeProgramManagement($request, $campaign);

        $assignments = $campaign->assignments()
            ->with(['volunteer.group', 'volunteer.user'])
            ->orderByDesc('assigned_at')
            ->get();

        return response()->json(['data' => $assignments]);
    }

    public function store(Request $request, Campaign $campaign)
    {
        $this->authorizeProgramManagement($request, $campaign);

        $validated = $request->validate([
            'volunteer_id' => [
                'required',
                'integer',
                Rule::exists('m_volunteer', 'id')->whereNull('deleted_at'),
            ],
            'role' => ['required', Rule::in(['coordinator', 'volunteer'])],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ]);

        $this->ensureCoordinatorRoleMayBeAssigned($request, $validated['role']);
        $volunteer = Volunteer::with('user')->findOrFail($validated['volunteer_id']);
        if (! $volunteer->status || ! $volunteer->user) {
            return response()->json([
                'message' => 'Relawan harus aktif dan memiliki akun pengguna.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $assignment = ProgramAssignment::updateOrCreate(
            [
                'program_id' => $campaign->id,
                'volunteer_id' => $volunteer->id,
            ],
            [
                'role' => $validated['role'],
                'status' => $validated['status'] ?? 'active',
                'assigned_at' => now(),
                'ended_at' => null,
            ]
        );

        return response()->json([
            'message' => 'Penugasan program berhasil disimpan.',
            'data' => $assignment->load(['volunteer.group', 'volunteer.user']),
        ], $assignment->wasRecentlyCreated ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    public function update(Request $request, Campaign $campaign, ProgramAssignment $assignment)
    {
        $this->authorizeProgramManagement($request, $campaign);
        $this->ensureAssignmentBelongsToProgram($assignment, $campaign);

        $validated = $request->validate([
            'role' => ['sometimes', Rule::in(['coordinator', 'volunteer'])],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
        ]);

        $volunteer = $assignment->volunteer()->with('user')->firstOrFail();
        if (($validated['status'] ?? $assignment->status) === 'active'
            && (! $volunteer->status || ! $volunteer->user || $volunteer->trashed())) {
            abort(422, 'Relawan harus aktif dan memiliki akun pengguna.');
        }

        if (array_key_exists('role', $validated)) {
            $this->ensureCoordinatorRoleMayBeAssigned($request, $validated['role']);
        }

        if (array_key_exists('status', $validated)) {
            $validated['ended_at'] = $validated['status'] === 'inactive' ? now() : null;
        }

        $assignment->update($validated);

        return response()->json([
            'message' => 'Penugasan program berhasil diperbarui.',
            'data' => $assignment->fresh()->load(['volunteer.group', 'volunteer.user']),
        ]);
    }

    public function destroy(Request $request, Campaign $campaign, ProgramAssignment $assignment)
    {
        $this->authorizeProgramManagement($request, $campaign);
        $this->ensureAssignmentBelongsToProgram($assignment, $campaign);
        $assignment->delete();

        return response()->json(['message' => 'Penugasan program berhasil dihapus.']);
    }

    private function authorizeProgramManagement(Request $request, Campaign $campaign): void
    {
        $user = $request->user();

        if (in_array($user->level, ['administrator', 'root'], true)) {
            return;
        }

        $isCoordinator = $user->volunteer_id
            && $campaign->assignments()
                ->where('volunteer_id', $user->volunteer_id)
                ->where('role', 'coordinator')
                ->where('status', 'active')
                ->exists();

        abort_unless($isCoordinator, Response::HTTP_FORBIDDEN, 'Anda tidak memiliki akses mengelola penugasan program ini.');
    }

    private function ensureCoordinatorRoleMayBeAssigned(Request $request, string $role): void
    {
        if ($role !== 'coordinator' || in_array($request->user()->level, ['administrator', 'root'], true)) {
            return;
        }

        abort(Response::HTTP_FORBIDDEN, 'Hanya administrator atau root yang dapat menetapkan koordinator.');
    }

    private function ensureAssignmentBelongsToProgram(ProgramAssignment $assignment, Campaign $campaign): void
    {
        abort_unless(
            $assignment->program_id === $campaign->id,
            Response::HTTP_NOT_FOUND,
            'Penugasan tidak ditemukan pada program ini.'
        );
    }
}

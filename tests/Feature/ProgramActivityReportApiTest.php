<?php

namespace Tests\Feature;

use App\Models\Master\Campaign;
use App\Models\Master\CampaignCategory;
use App\Models\Master\Group;
use App\Models\Master\Volunteer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProgramActivityReportApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_assigned_volunteer_can_create_and_submit_activity_report(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        $this->assign($campaign, $volunteer);
        Sanctum::actingAs($user);

        $response = $this->postJson("/api/campaigns/{$campaign->id}/reports", [
            'report_type' => 'activity',
            'content' => 'Distribusi paket selesai.',
            'idempotency_key' => 'offline-report-001',
        ])->assertCreated()->assertJsonPath('data.status', 'draft');

        $reportId = $response->json('data.id');
        $this->postJson("/api/campaigns/{$campaign->id}/reports/{$reportId}/submit")
            ->assertOk()->assertJsonPath('data.status', 'submitted');

        $this->assertDatabaseHas('program_activity_reports', [
            'id' => $reportId,
            'volunteer_id' => $volunteer->id,
            'status' => 'submitted',
        ]);
    }

    public function test_donation_report_requires_amount_and_donor_name(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        $this->assign($campaign, $volunteer);
        Sanctum::actingAs($user);

        $this->postJson("/api/campaigns/{$campaign->id}/reports", [
            'report_type' => 'donation',
            'content' => 'Donasi tunai',
        ])->assertUnprocessable()->assertJsonPath('message', 'Laporan donasi memerlukan jumlah dan nama donatur.');
    }

    public function test_idempotency_key_returns_existing_report_without_duplicate(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        $this->assign($campaign, $volunteer);
        Sanctum::actingAs($user);
        $payload = [
            'report_type' => 'activity',
            'content' => 'Laporan offline',
            'idempotency_key' => 'same-key',
        ];

        $first = $this->postJson("/api/campaigns/{$campaign->id}/reports", $payload)->assertCreated();
        $second = $this->postJson("/api/campaigns/{$campaign->id}/reports", $payload)->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertDatabaseCount('program_activity_reports', 1);
    }

    public function test_inactive_assignment_blocks_existing_report_operations(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        $assignment = $campaign->assignments()->create([
            'volunteer_id' => $volunteer->id, 'role' => 'volunteer', 'status' => 'active', 'assigned_at' => now(),
        ]);
        Sanctum::actingAs($user);
        $reportId = $this->postJson("/api/campaigns/{$campaign->id}/reports", [
            'report_type' => 'activity', 'content' => 'Draft',
        ])->json('data.id');
        $assignment->update(['status' => 'inactive', 'ended_at' => now()]);

        $this->putJson("/api/campaigns/{$campaign->id}/reports/{$reportId}", ['content' => 'Blocked'])->assertForbidden();
        $this->postJson("/api/campaigns/{$campaign->id}/reports/{$reportId}/submit")->assertForbidden();
        $this->deleteJson("/api/campaigns/{$campaign->id}/reports/{$reportId}")->assertForbidden();
    }

    public function test_same_idempotency_key_is_scoped_to_program(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        $second = Campaign::create([
            'category_id' => $campaign->category_id, 'name' => 'Second Program', 'description' => 'Test',
            'status' => 2, 'start_date' => now(), 'end_date' => now()->addMonth(),
            'pic' => 'PIC Test', 'target_amount' => 100000, 'target_object' => 10, 'close_type' => 1,
        ]);
        $this->assign($campaign, $volunteer);
        $this->assign($second, $volunteer);
        Sanctum::actingAs($user);
        $payload = ['report_type' => 'activity', 'content' => 'Report', 'idempotency_key' => 'scoped-key'];

        $this->postJson("/api/campaigns/{$campaign->id}/reports", $payload)->assertCreated();
        $this->postJson("/api/campaigns/{$second->id}/reports", $payload)->assertCreated();
        $this->assertDatabaseCount('program_activity_reports', 2);
    }

    public function test_unassigned_user_cannot_create_report_and_submitted_report_is_immutable(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        Sanctum::actingAs($user);
        $this->postJson("/api/campaigns/{$campaign->id}/reports", [
            'report_type' => 'activity', 'content' => 'Tidak boleh',
        ])->assertForbidden();

        $this->assign($campaign, $volunteer);
        $report = $this->postJson("/api/campaigns/{$campaign->id}/reports", [
            'report_type' => 'activity', 'content' => 'Terkirim',
        ])->json('data');
        $this->postJson("/api/campaigns/{$campaign->id}/reports/{$report['id']}/submit")->assertOk();
        $this->putJson("/api/campaigns/{$campaign->id}/reports/{$report['id']}", ['content' => 'Diubah'])
            ->assertUnprocessable();
    }

    private function fixture(): array
    {
        $category = CampaignCategory::create(['name' => 'Category', 'pic' => 'PIC Test']);
        $campaign = Campaign::create([
            'category_id' => $category->id, 'name' => 'Report Program', 'description' => 'Test',
            'status' => 2, 'start_date' => now(), 'end_date' => now()->addMonth(),
            'pic' => 'PIC Test', 'target_amount' => 100000, 'target_object' => 10, 'close_type' => 1,
        ]);
        $group = Group::create(['name' => 'Group', 'description' => 'Test']);
        $volunteer = Volunteer::create(['group_id' => $group->id, 'name' => 'Volunteer', 'email' => 'volunteer@example.test', 'status' => true]);
        $user = User::create(['name' => 'Volunteer', 'email' => 'user@example.test', 'password' => 'password', 'level' => 'volunteer', 'volunteer_id' => $volunteer->id]);
        return [$campaign, $volunteer, $user];
    }

    private function assign(Campaign $campaign, Volunteer $volunteer): void
    {
        $campaign->assignments()->create([
            'volunteer_id' => $volunteer->id, 'role' => 'volunteer', 'status' => 'active', 'assigned_at' => now(),
        ]);
    }
}

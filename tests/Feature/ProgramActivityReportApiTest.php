<?php

namespace Tests\Feature;

use App\Models\Master\Campaign;
use App\Models\Master\CampaignCategory;
use App\Models\Master\Group;
use App\Models\Master\Volunteer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

    public function test_update_rechecks_locked_report_state_before_mutating(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        $this->assign($campaign, $volunteer);
        Sanctum::actingAs($user);
        $report = $this->postJson("/api/campaigns/{$campaign->id}/reports", [
            'report_type' => 'activity', 'content' => 'Original',
        ])->json('data');
        $this->postJson("/api/campaigns/{$campaign->id}/reports/{$report['id']}/submit")->assertOk();

        $this->putJson("/api/campaigns/{$campaign->id}/reports/{$report['id']}", ['content' => 'Must not change'])
            ->assertUnprocessable();
        $this->assertDatabaseHas('program_activity_reports', [
            'id' => $report['id'], 'status' => 'submitted', 'content' => 'Original',
        ]);
    }

    public function test_coordinator_can_list_only_submitted_reports_for_assigned_program(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        $this->assign($campaign, $volunteer);
        $submitted = $this->createSubmittedReport($campaign, $user);
        $this->createReport($campaign, $user, 'Draft report');
        [, $coordinator, $coordinatorUser] = $this->coordinatorFixture();
        $this->assign($campaign, $coordinator, 'coordinator');

        Sanctum::actingAs($coordinatorUser);
        $this->getJson("/api/campaigns/{$campaign->id}/reports/review")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $submitted);
    }

    public function test_coordinator_can_approve_submitted_report_with_note_and_audit_trail(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        $this->assign($campaign, $volunteer);
        $reportId = $this->createSubmittedReport($campaign, $user);
        [, $coordinator, $coordinatorUser] = $this->coordinatorFixture();
        $this->assign($campaign, $coordinator, 'coordinator');

        Sanctum::actingAs($coordinatorUser);
        $this->patchJson("/api/campaigns/{$campaign->id}/reports/{$reportId}/review", [
            'status' => 'approved', 'note' => 'Evidence verified.',
        ])->assertOk()->assertJsonPath('data.status', 'approved');

        $this->assertDatabaseHas('program_activity_reports', [
            'id' => $reportId, 'status' => 'approved', 'reviewed_by' => $coordinatorUser->id,
            'review_note' => 'Evidence verified.',
        ]);
        $this->assertDatabaseHas('program_activity_report_reviews', [
            'report_id' => $reportId, 'actor_id' => $coordinatorUser->id,
            'previous_status' => 'submitted', 'new_status' => 'approved', 'note' => 'Evidence verified.',
        ]);
        $audit = \DB::table('program_activity_report_reviews')->where('report_id', $reportId)->first();
        $this->assertNotNull($audit->created_at);
        $this->assertNotNull($audit->updated_at);
    }

    public function test_second_review_returns_conflict_without_a_second_audit(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        $this->assign($campaign, $volunteer);
        $reportId = $this->createSubmittedReport($campaign, $user);
        [, $coordinator, $coordinatorUser] = $this->coordinatorFixture();
        $this->assign($campaign, $coordinator, 'coordinator');
        Sanctum::actingAs($coordinatorUser);

        $this->patchJson("/api/campaigns/{$campaign->id}/reports/{$reportId}/review", [
            'status' => 'approved', 'note' => 'First decision.',
        ])->assertOk();
        $this->assertDatabaseCount('program_activity_report_reviews', 1);

        $this->patchJson("/api/campaigns/{$campaign->id}/reports/{$reportId}/review", [
            'status' => 'rejected', 'note' => 'Second decision.',
        ])->assertUnprocessable();
        $this->assertDatabaseCount('program_activity_report_reviews', 1);
        $this->assertDatabaseHas('program_activity_reports', [
            'id' => $reportId, 'status' => 'approved', 'review_note' => 'First decision.',
        ]);
    }

    public function test_rejection_requires_note(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        $this->assign($campaign, $volunteer);
        $reportId = $this->createSubmittedReport($campaign, $user);
        [, $coordinator, $coordinatorUser] = $this->coordinatorFixture();
        $this->assign($campaign, $coordinator, 'coordinator');
        Sanctum::actingAs($coordinatorUser);

        $this->patchJson("/api/campaigns/{$campaign->id}/reports/{$reportId}/review", ['status' => 'rejected'])
            ->assertUnprocessable()->assertJsonPath('message', 'The note field is required.');
        $this->patchJson("/api/campaigns/{$campaign->id}/reports/{$reportId}/review", [
            'status' => 'rejected', 'note' => 'Receipt is unreadable.',
        ])->assertOk()->assertJsonPath('data.status', 'rejected');
    }

    public function test_volunteer_and_wrong_program_coordinator_cannot_review(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        $this->assign($campaign, $volunteer);
        $reportId = $this->createSubmittedReport($campaign, $user);

        Sanctum::actingAs($user);
        $this->patchJson("/api/campaigns/{$campaign->id}/reports/{$reportId}/review", ['status' => 'approved'])
            ->assertForbidden();

        [$otherCampaign, $coordinator, $coordinatorUser] = $this->coordinatorFixture();
        $this->assign($otherCampaign, $coordinator, 'coordinator');
        Sanctum::actingAs($coordinatorUser);
        $this->patchJson("/api/campaigns/{$campaign->id}/reports/{$reportId}/review", ['status' => 'approved'])
            ->assertForbidden();
    }

    public function test_administrator_and_root_can_review_without_assignment(): void
    {
        foreach (['administrator', 'root'] as $level) {
            [$campaign, $volunteer, $user] = $this->fixture($level);
            $this->assign($campaign, $volunteer);
            $reportId = $this->createSubmittedReport($campaign, $user);
            $admin = User::create([
                'name' => $level, 'email' => $level.$reportId.'@example.test',
                'password' => 'password', 'level' => $level,
            ]);
            Sanctum::actingAs($admin);
            $this->patchJson("/api/campaigns/{$campaign->id}/reports/{$reportId}/review", ['status' => 'approved'])
                ->assertOk();
        }
    }

    public function test_draft_and_already_reviewed_reports_cannot_be_reviewed(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        $this->assign($campaign, $volunteer);
        $draftId = $this->createReport($campaign, $user, 'Draft');
        $submittedId = $this->createSubmittedReport($campaign, $user);
        [, $coordinator, $coordinatorUser] = $this->coordinatorFixture();
        $this->assign($campaign, $coordinator, 'coordinator');
        Sanctum::actingAs($coordinatorUser);

        $this->patchJson("/api/campaigns/{$campaign->id}/reports/{$draftId}/review", ['status' => 'approved'])
            ->assertUnprocessable();
        $this->patchJson("/api/campaigns/{$campaign->id}/reports/{$submittedId}/review", ['status' => 'approved'])
            ->assertOk();
        $this->patchJson("/api/campaigns/{$campaign->id}/reports/{$submittedId}/review", ['status' => 'rejected', 'note' => 'No'])
            ->assertUnprocessable();
    }

    public function test_inactive_coordinator_loses_review_access(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        $this->assign($campaign, $volunteer);
        $reportId = $this->createSubmittedReport($campaign, $user);
        [, $coordinator, $coordinatorUser] = $this->coordinatorFixture();
        $assignment = $campaign->assignments()->create([
            'volunteer_id' => $coordinator->id, 'role' => 'coordinator', 'status' => 'active', 'assigned_at' => now(),
        ]);
        $assignment->update(['status' => 'inactive', 'ended_at' => now()]);
        Sanctum::actingAs($coordinatorUser);

        $this->getJson("/api/campaigns/{$campaign->id}/reports/review")->assertForbidden();
        $this->patchJson("/api/campaigns/{$campaign->id}/reports/{$reportId}/review", ['status' => 'approved'])
            ->assertForbidden();
    }

    public function test_deleting_draft_report_removes_receipt_files_but_not_unrelated_items(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        $this->assign($campaign, $volunteer);
        Sanctum::actingAs($user);
        $report = $this->postJson("/api/campaigns/{$campaign->id}/reports", [
            'report_type' => 'donation', 'amount' => 10000, 'donor_name' => 'Donor',
        ])->json('data');
        Storage::fake('public');
        $receipt = $this->post("/api/campaigns/{$campaign->id}/reports/{$report['id']}/receipt", [
            'receipt' => UploadedFile::fake()->image('receipt.jpg'),
        ])->assertCreated()->json('data');
        $otherPath = 'unrelated/item.txt';
        Storage::disk('public')->put($otherPath, 'keep');
        \App\Models\Master\ProgramActivityReportItem::create([
            'report_id' => $report['id'], 'item_type' => 'text', 'item_url' => $otherPath,
        ]);

        $this->deleteJson("/api/campaigns/{$campaign->id}/reports/{$report['id']}")->assertOk();
        Storage::disk('public')->assertMissing($receipt['item_url']);
        Storage::disk('public')->assertExists($otherPath);
    }

    public function test_failed_receipt_item_insert_removes_written_file_and_creates_no_item(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        $this->assign($campaign, $volunteer);
        Sanctum::actingAs($user);
        $report = $this->postJson("/api/campaigns/{$campaign->id}/reports", [
            'report_type' => 'donation', 'amount' => 10000, 'donor_name' => 'Donor',
        ])->json('data');
        Storage::fake('public');
        $itemModel = \App\Models\Master\ProgramActivityReportItem::class;
        \Event::listen('eloquent.creating: '.$itemModel, static function (): void {
            throw new \RuntimeException('simulated item insert failure');
        });

        try {
            $this->post("/api/campaigns/{$campaign->id}/reports/{$report['id']}/receipt", [
                'receipt' => UploadedFile::fake()->image('receipt.jpg'),
            ])->assertServerError();
        } finally {
            \Event::forget('eloquent.creating: '.$itemModel);
        }
        $this->assertDatabaseCount('program_activity_report_items', 0);
        $this->assertCount(0, Storage::disk('public')->allFiles());
    }

    public function test_failed_receipt_storage_write_creates_no_item(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        $this->assign($campaign, $volunteer);
        Sanctum::actingAs($user);
        $report = $this->postJson("/api/campaigns/{$campaign->id}/reports", [
            'report_type' => 'donation', 'amount' => 10000, 'donor_name' => 'Donor',
        ])->json('data');
        Storage::fake('public');
        Storage::shouldReceive('disk')->with('public')->andReturnSelf();
        Storage::shouldReceive('putFileAs')->once()->andReturn(false);
        Storage::shouldReceive('delete')->once();

        $this->post("/api/campaigns/{$campaign->id}/reports/{$report['id']}/receipt", [
            'receipt' => UploadedFile::fake()->image('receipt.jpg'),
        ])->assertServerError();
        $this->assertDatabaseCount('program_activity_report_items', 0);
    }

    public function test_failed_receipt_storage_delete_leaves_durable_cleanup_after_item_delete(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        $this->assign($campaign, $volunteer);
        Sanctum::actingAs($user);
        $report = $this->postJson("/api/campaigns/{$campaign->id}/reports", [
            'report_type' => 'donation', 'amount' => 10000, 'donor_name' => 'Donor',
        ])->json('data');
        Storage::fake('public');
        $item = $this->post("/api/campaigns/{$campaign->id}/reports/{$report['id']}/receipt", [
            'receipt' => UploadedFile::fake()->image('receipt.jpg'),
        ])->assertCreated()->json('data');

        Storage::shouldReceive('disk')->with('public')->andReturnSelf();
        Storage::shouldReceive('delete')->once()->with($item['item_url'])->andReturn(false);

        $this->deleteJson("/api/campaigns/{$campaign['id']}/reports/{$report['id']}/receipt/{$item['id']}")
            ->assertOk();
        $this->assertDatabaseMissing('program_activity_report_items', ['id' => $item['id']]);
        $this->assertDatabaseHas('program_activity_report_receipt_cleanups', [
            'report_id' => $report['id'], 'path' => $item['item_url'], 'status' => 'failed',
        ]);
    }

    public function test_report_delete_failure_rolls_back_cleanup_outbox_and_preserves_receipt_file(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        $this->assign($campaign, $volunteer);
        Sanctum::actingAs($user);
        $report = $this->postJson("/api/campaigns/{$campaign->id}/reports", [
            'report_type' => 'donation', 'amount' => 10000, 'donor_name' => 'Donor',
        ])->json('data');
        Storage::fake('public');
        $item = $this->post("/api/campaigns/{$campaign->id}/reports/{$report['id']}/receipt", [
            'receipt' => UploadedFile::fake()->image('receipt.jpg'),
        ])->assertCreated()->json('data');

        $event = 'eloquent.deleting: '.\App\Models\Master\ProgramActivityReport::class;
        \Event::listen($event, function (): void {
            throw new \RuntimeException('forced report delete failure');
        });
        try {
            $this->deleteJson("/api/campaigns/{$campaign['id']}/reports/{$report['id']}")->assertServerError();
        } finally {
            \Event::forget($event);
        }

        $this->assertDatabaseHas('program_activity_reports', ['id' => $report['id']]);
        $this->assertDatabaseCount('program_activity_report_receipt_cleanups', 0);
        Storage::disk('public')->assertExists($item['item_url']);
    }

    public function test_failed_cleanup_is_durable_and_command_retries_it(): void
    {
        Storage::fake('public');
        $path = 'report-receipts/10/20/receipt.jpg';
        Storage::disk('public')->put($path, 'receipt');
        $cleanup = \App\Models\Master\ProgramActivityReportReceiptCleanup::create([
            'campaign_id' => 10, 'report_id' => 20, 'path' => $path,
        ]);

        Storage::shouldReceive('disk')->once()->with('public')->andThrow(new \RuntimeException('storage unavailable'));
        $this->artisan('reports:cleanup-receipts')->assertSuccessful();
        $this->assertDatabaseHas('program_activity_report_receipt_cleanups', [
            'id' => $cleanup->id, 'status' => 'failed', 'attempts' => 1,
        ]);

        app()->forgetInstance('filesystem');
        Storage::clearResolvedInstance('filesystem');
        Storage::fake('public');
        Storage::disk('public')->put($path, 'receipt');
        $this->artisan('reports:cleanup-receipts')->expectsOutput('1 receipt(s) cleaned.')->assertSuccessful();
        $this->assertDatabaseHas('program_activity_report_receipt_cleanups', [
            'id' => $cleanup->id, 'status' => 'completed', 'attempts' => 2,
        ]);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_cleanup_marks_poisoned_outbox_path_failed_without_deleting_it(): void
    {
        Storage::fake('public');
        $path = 'report-receipts/999/20/foreign.jpg';
        Storage::disk('public')->put($path, 'keep');
        $cleanup = \App\Models\Master\ProgramActivityReportReceiptCleanup::create([
            'campaign_id' => 10, 'report_id' => 20, 'path' => $path,
        ]);

        $processed = app(\App\Services\ProgramActivityReportReceiptCleanupService::class)->process();

        $this->assertSame(0, $processed);
        $this->assertDatabaseHas('program_activity_report_receipt_cleanups', [
            'id' => $cleanup->id, 'status' => 'failed', 'attempts' => 1,
            'last_error' => 'Invalid report receipt cleanup path.',
        ]);
        Storage::disk('public')->assertExists($path);
    }

    public function test_cleanup_reclaims_an_expired_processing_lease(): void
    {
        Storage::fake('public');
        $path = 'report-receipts/10/20/stale.jpg';
        Storage::disk('public')->put($path, 'receipt');
        $cleanup = \App\Models\Master\ProgramActivityReportReceiptCleanup::create([
            'campaign_id' => 10, 'report_id' => 20, 'path' => $path,
            'status' => 'processing', 'attempts' => 1,
            'processing_started_at' => now()->subMinutes(11),
        ]);

        $processed = app(\App\Services\ProgramActivityReportReceiptCleanupService::class)->process();

        $this->assertSame(1, $processed);
        $this->assertDatabaseHas('program_activity_report_receipt_cleanups', [
            'id' => $cleanup->id, 'status' => 'completed', 'attempts' => 2,
        ]);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_cleanup_does_not_process_a_row_already_claimed_by_another_worker(): void
    {
        Storage::fake('public');
        $path = 'report-receipts/10/20/receipt.jpg';
        Storage::disk('public')->put($path, 'receipt');
        $cleanup = \App\Models\Master\ProgramActivityReportReceiptCleanup::create([
            'campaign_id' => 10, 'report_id' => 20, 'path' => $path,
            'status' => 'processing', 'attempts' => 1,
        ]);

        $processed = app(\App\Services\ProgramActivityReportReceiptCleanupService::class)->process();

        $this->assertSame(0, $processed);
        $this->assertDatabaseHas('program_activity_report_receipt_cleanups', [
            'id' => $cleanup->id, 'status' => 'processing', 'attempts' => 1,
        ]);
        Storage::disk('public')->assertExists($path);
    }

    public function test_destroy_does_not_delete_foreign_or_traversal_image_paths(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        $this->assign($campaign, $volunteer);
        Sanctum::actingAs($user);
        $report = $this->postJson("/api/campaigns/{$campaign->id}/reports", [
            'report_type' => 'donation', 'amount' => 10000, 'donor_name' => 'Donor',
        ])->json('data');
        Storage::fake('public');
        $paths = [
            'report-receipts/999/999/foreign.jpg',
            "report-receipts/{$campaign['id']}/{$report['id']}/../foreign.jpg",
        ];
        foreach ($paths as $path) {
            Storage::disk('public')->put($path, 'keep');
            \App\Models\Master\ProgramActivityReportItem::create([
                'report_id' => $report['id'], 'item_type' => 'image', 'item_url' => $path,
            ]);
        }

        $this->deleteJson("/api/campaigns/{$campaign['id']}/reports/{$report['id']}")->assertOk();
        foreach ($paths as $path) {
            Storage::disk('public')->assertExists($path);
        }
    }

    public function test_assigned_volunteer_can_upload_and_delete_receipt_on_donation_draft(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        $this->assign($campaign, $volunteer);
        Sanctum::actingAs($user);
        $report = $this->postJson("/api/campaigns/{$campaign->id}/reports", [
            'report_type' => 'donation', 'amount' => 10000, 'donor_name' => 'Donor',
        ])->json('data');
        Storage::fake('public');

        $response = $this->post("/api/campaigns/{$campaign->id}/reports/{$report['id']}/receipt", [
            'receipt' => UploadedFile::fake()->image('receipt.jpg'), 'caption' => 'Receipt',
        ])->assertCreated();
        $item = $response->json('data');
        $this->assertSame('image', $item['item_type']);
        $this->assertSame('Receipt', $item['item_caption']);
        Storage::disk('public')->assertExists($item['item_url']);
        $this->deleteJson("/api/campaigns/{$campaign->id}/reports/{$report['id']}/receipt/{$item['id']}")->assertOk();
        $this->assertDatabaseMissing('program_activity_report_items', ['id' => $item['id']]);
        Storage::disk('public')->assertMissing($item['item_url']);
    }

    public function test_receipt_upload_requires_donation_draft_active_owner_and_valid_image(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        $this->assign($campaign, $volunteer);
        Sanctum::actingAs($user);
        $activity = $this->postJson("/api/campaigns/{$campaign->id}/reports", ['report_type' => 'activity'])->json('data');
        $donation = $this->postJson("/api/campaigns/{$campaign->id}/reports", ['report_type' => 'donation', 'amount' => 1, 'donor_name' => 'D'])->json('data');
        Storage::fake('public');
        $base = "/api/campaigns/{$campaign->id}/reports/";
        $this->post($base.$activity['id'].'/receipt', ['receipt' => UploadedFile::fake()->image('x.jpg')])->assertUnprocessable();
        $this->post($base.$donation['id'].'/receipt', ['receipt' => UploadedFile::fake()->create('x.exe', 10, 'application/octet-stream')])->assertUnprocessable();
        $this->post($base.$donation['id'].'/receipt', ['receipt' => UploadedFile::fake()->image('x.jpg')->size(2049)])->assertUnprocessable();
        $this->postJson($base.$donation['id'].'/submit')->assertOk();
        $this->post($base.$donation['id'].'/receipt', ['receipt' => UploadedFile::fake()->image('x.jpg')])->assertUnprocessable();
    }

    public function test_non_owner_cannot_upload_or_delete_receipts_and_denials_have_no_side_effects(): void
    {
        [$campaign, $volunteer, $owner] = $this->fixture('owner');
        $this->assign($campaign, $volunteer);
        [, $otherVolunteer, $otherUser] = $this->fixture('other');
        $this->assign($campaign, $otherVolunteer);

        Sanctum::actingAs($owner);
        $report = $this->postJson("/api/campaigns/{$campaign->id}/reports", [
            'report_type' => 'donation', 'amount' => 1, 'donor_name' => 'D',
        ])->json('data');
        Storage::fake('public');
        $item = $this->post("/api/campaigns/{$campaign->id}/reports/{$report['id']}/receipt", [
            'receipt' => UploadedFile::fake()->image('owner.jpg'),
        ])->assertCreated()->json('data');
        $reportCount = \DB::table('program_activity_reports')->count();
        $itemCount = \DB::table('program_activity_report_items')->count();

        Sanctum::actingAs($otherUser);
        $this->post("/api/campaigns/{$campaign->id}/reports/{$report['id']}/receipt", [
            'receipt' => UploadedFile::fake()->image('blocked.jpg'),
        ])->assertNotFound();
        $this->deleteJson("/api/campaigns/{$campaign->id}/reports/{$report['id']}/receipt/{$item['id']}")
            ->assertNotFound();

        $this->assertSame($reportCount, \DB::table('program_activity_reports')->count());
        $this->assertSame($itemCount, \DB::table('program_activity_report_items')->count());
        $this->assertDatabaseHas('program_activity_report_items', ['id' => $item['id']]);
        Storage::disk('public')->assertExists($item['item_url']);
    }

    public function test_receipt_item_cannot_be_deleted_through_another_campaign_url(): void
    {
        [$campaign, $volunteer, $owner] = $this->fixture('owner');
        $this->assign($campaign, $volunteer);
        [$otherCampaign] = $this->coordinatorFixture();
        $this->assign($otherCampaign, $volunteer);
        Sanctum::actingAs($owner);
        $report = $this->postJson("/api/campaigns/{$campaign->id}/reports", [
            'report_type' => 'donation', 'amount' => 1, 'donor_name' => 'D',
        ])->json('data');
        Storage::fake('public');
        $item = $this->post("/api/campaigns/{$campaign->id}/reports/{$report['id']}/receipt", [
            'receipt' => UploadedFile::fake()->image('receipt.jpg'),
        ])->assertCreated()->json('data');

        $this->deleteJson("/api/campaigns/{$otherCampaign->id}/reports/{$report['id']}/receipt/{$item['id']}")
            ->assertNotFound();
        $this->assertDatabaseHas('program_activity_report_items', ['id' => $item['id']]);
        Storage::disk('public')->assertExists($item['item_url']);
    }

    public function test_inactive_owner_cannot_upload_or_delete_receipts(): void
    {
        [$campaign, $volunteer, $owner] = $this->fixture();
        $assignment = $campaign->assignments()->create([
            'volunteer_id' => $volunteer->id, 'role' => 'volunteer', 'status' => 'active', 'assigned_at' => now(),
        ]);
        Sanctum::actingAs($owner);
        $report = $this->postJson("/api/campaigns/{$campaign->id}/reports", [
            'report_type' => 'donation', 'amount' => 1, 'donor_name' => 'D',
        ])->json('data');
        Storage::fake('public');
        $item = $this->post("/api/campaigns/{$campaign->id}/reports/{$report['id']}/receipt", [
            'receipt' => UploadedFile::fake()->image('receipt.jpg'),
        ])->assertCreated()->json('data');
        $assignment->update(['status' => 'inactive', 'ended_at' => now()]);

        $this->post("/api/campaigns/{$campaign->id}/reports/{$report['id']}/receipt", [
            'receipt' => UploadedFile::fake()->image('blocked.jpg'),
        ])->assertForbidden();
        $this->deleteJson("/api/campaigns/{$campaign->id}/reports/{$report['id']}/receipt/{$item['id']}")
            ->assertForbidden();
        $this->assertDatabaseHas('program_activity_report_items', ['id' => $item['id']]);
        Storage::disk('public')->assertExists($item['item_url']);
    }

    public function test_approved_and_rejected_donation_reports_cannot_upload_or_delete_receipts(): void
    {
        foreach (['approved', 'rejected'] as $status) {
            [$campaign, $volunteer, $owner] = $this->fixture($status);
            $this->assign($campaign, $volunteer);
            Sanctum::actingAs($owner);
            $report = $this->postJson("/api/campaigns/{$campaign->id}/reports", [
                'report_type' => 'donation', 'amount' => 1, 'donor_name' => 'D',
            ])->json('data');
            Storage::fake('public');
            $item = $this->post("/api/campaigns/{$campaign->id}/reports/{$report['id']}/receipt", [
                'receipt' => UploadedFile::fake()->image($status.'.jpg'),
            ])->assertCreated()->json('data');
            $this->postJson("/api/campaigns/{$campaign->id}/reports/{$report['id']}/submit")->assertOk();

            [, $coordinator, $coordinatorUser] = $this->coordinatorFixture();
            $this->assign($campaign, $coordinator, 'coordinator');
            Sanctum::actingAs($coordinatorUser);
            $review = ['status' => $status];
            if ($status === 'rejected') {
                $review['note'] = 'Receipt is unreadable.';
            }
            $this->patchJson("/api/campaigns/{$campaign->id}/reports/{$report['id']}/review", $review)->assertOk();

            Sanctum::actingAs($owner);
            $this->post("/api/campaigns/{$campaign->id}/reports/{$report['id']}/receipt", [
                'receipt' => UploadedFile::fake()->image('blocked.jpg'),
            ])->assertUnprocessable();
            $this->deleteJson("/api/campaigns/{$campaign->id}/reports/{$report['id']}/receipt/{$item['id']}")
                ->assertUnprocessable();
            $this->assertDatabaseHas('program_activity_report_items', ['id' => $item['id']]);
            Storage::disk('public')->assertExists($item['item_url']);
        }
    }

    public function test_receipt_access_is_scoped_and_reviewers_can_read_metadata_only(): void
    {
        [$campaign, $volunteer, $user] = $this->fixture();
        $this->assign($campaign, $volunteer);
        Sanctum::actingAs($user);
        $report = $this->postJson("/api/campaigns/{$campaign->id}/reports", ['report_type' => 'donation', 'amount' => 1, 'donor_name' => 'D'])->json('data');
        Storage::fake('public');
        $this->post("/api/campaigns/{$campaign->id}/reports/{$report['id']}/receipt", ['receipt' => UploadedFile::fake()->image('x.jpg')])->assertCreated();
        $this->postJson("/api/campaigns/{$campaign->id}/reports/{$report['id']}/submit")->assertOk();
        [, $coordinator, $coordinatorUser] = $this->coordinatorFixture();
        $this->assign($campaign, $coordinator, 'coordinator');
        Sanctum::actingAs($coordinatorUser);
        $this->getJson("/api/campaigns/{$campaign->id}/reports/review")->assertOk()->assertJsonPath('data.0.items.0.item_type', 'image');
        $this->post("/api/campaigns/{$campaign->id}/reports/{$report['id']}/receipt", ['receipt' => UploadedFile::fake()->image('x.jpg')])->assertNotFound();
    }

    private function createReport(Campaign $campaign, User $user, string $content): int
    {
        Sanctum::actingAs($user);
        return $this->postJson("/api/campaigns/{$campaign->id}/reports", [
            'report_type' => 'activity', 'content' => $content,
        ])->json('data.id');
    }

    private function createSubmittedReport(Campaign $campaign, User $user): int
    {
        $id = $this->createReport($campaign, $user, 'Submitted report');
        $this->postJson("/api/campaigns/{$campaign->id}/reports/{$id}/submit")->assertOk();
        return $id;
    }

    private function coordinatorFixture(): array
    {
        $category = CampaignCategory::create(['name' => 'Coordinator Category '.uniqid(), 'pic' => 'PIC Test']);
        $campaign = Campaign::create([
            'category_id' => $category->id, 'name' => 'Coordinator Program '.uniqid(), 'description' => 'Test',
            'status' => 2, 'start_date' => now(), 'end_date' => now()->addMonth(),
            'pic' => 'PIC Test', 'target_amount' => 100000, 'target_object' => 10, 'close_type' => 1,
        ]);
        $group = Group::create(['name' => 'Coordinator Group '.uniqid(), 'description' => 'Test']);
        $volunteer = Volunteer::create(['group_id' => $group->id, 'name' => 'Coordinator', 'email' => uniqid().'@example.test', 'status' => true]);
        $user = User::create(['name' => 'Coordinator', 'email' => uniqid().'@example.test', 'password' => 'password', 'level' => 'volunteer', 'volunteer_id' => $volunteer->id]);
        return [$campaign, $volunteer, $user];
    }

    private function fixture(string $suffix = ''): array
    {
        $category = CampaignCategory::create(['name' => 'Category '.$suffix, 'pic' => 'PIC Test']);
        $campaign = Campaign::create([
            'category_id' => $category->id, 'name' => 'Report Program '.$suffix, 'description' => 'Test',
            'status' => 2, 'start_date' => now(), 'end_date' => now()->addMonth(),
            'pic' => 'PIC Test', 'target_amount' => 100000, 'target_object' => 10, 'close_type' => 1,
        ]);
        $group = Group::create(['name' => 'Group '.$suffix, 'description' => 'Test']);
        $volunteer = Volunteer::create(['group_id' => $group->id, 'name' => 'Volunteer', 'email' => 'volunteer'.$suffix.'@example.test', 'status' => true]);
        $user = User::create(['name' => 'Volunteer', 'email' => 'user'.$suffix.'@example.test', 'password' => 'password', 'level' => 'volunteer', 'volunteer_id' => $volunteer->id]);
        return [$campaign, $volunteer, $user];
    }

    private function assign(Campaign $campaign, Volunteer $volunteer, string $role = 'volunteer'): void
    {
        $campaign->assignments()->create([
            'volunteer_id' => $volunteer->id, 'role' => $role, 'status' => 'active', 'assigned_at' => now(),
        ]);
    }
}

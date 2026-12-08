<?php

namespace Tests\Feature;

use App\Models\Master\Campaign;
use App\Models\Master\CampaignCategory;
use App\Models\Master\Group;
use App\Models\Master\ProgramActivityReportItem;
use App\Models\Master\ProgramActivityReportReceiptAnalysis;
use App\Models\Master\Volunteer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReceiptAiAnalysisTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_receives_unverified_ai_suggestions_and_they_are_persisted(): void
    {
        [$campaign, $volunteer, $user, $report, $item] = $this->receiptFixture();
        config(['services.ai.base_url' => 'https://ai.example/v1', 'services.ai.api_key' => 'test-key', 'services.ai.model' => 'test-model']);
        Http::fake(['https://ai.example/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => json_encode([
            'amount' => 12500, 'date' => '2026-12-08', 'donor_name' => 'Jane', 'bank_name' => 'Bank Test',
            'reference_number' => 'REF-1', 'confidence' => 0.93, 'raw_text' => 'Transfer 12.500',
        ])]]]], 200)]);
        Sanctum::actingAs($user);

        $this->postJson($this->endpoint($campaign, $report, $item))->assertOk()
            ->assertJsonPath('data.unverified', true)
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.suggestions.amount', '12500.00')
            ->assertJsonPath('data.suggestions.donor_name', 'Jane');
        Http::assertSentCount(1);
        $this->assertDatabaseHas('program_activity_report_receipt_analyses', ['report_item_id' => $item->id, 'status' => 'completed', 'donor_name' => 'Jane', 'model' => 'test-model']);
        $this->assertDatabaseHas('program_activity_reports', ['id' => $report->id, 'amount' => 1, 'donor_name' => 'Original']);
    }

    public function test_non_owner_and_inactive_assignment_are_blocked_without_http(): void
    {
        [$campaign, $volunteer, $owner, $report, $item] = $this->receiptFixture();
        [, $otherVolunteer, $other] = $this->userFixture('other');
        $this->assign($campaign, $otherVolunteer);
        config(['services.ai.base_url' => 'https://ai.example', 'services.ai.api_key' => 'key']); Http::fake();
        Sanctum::actingAs($other);
        $this->postJson($this->endpoint($campaign, $report, $item))->assertNotFound();
        $campaign->assignments()->where('volunteer_id', $volunteer->id)->update(['status' => 'inactive']);
        Sanctum::actingAs($owner);
        $this->postJson($this->endpoint($campaign, $report, $item))->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_non_donation_submitted_and_invalid_path_are_blocked_before_http(): void
    {
        [$campaign, $volunteer, $user, $report, $item] = $this->receiptFixture();
        config(['services.ai.base_url' => 'https://ai.example', 'services.ai.api_key' => 'key']); Http::fake(); Sanctum::actingAs($user);
        $report->update(['report_type' => 'activity']);
        $this->postJson($this->endpoint($campaign, $report, $item))->assertUnprocessable();
        $report->update(['report_type' => 'donation', 'status' => 'submitted']);
        $this->postJson($this->endpoint($campaign, $report, $item))->assertUnprocessable();
        $report->update(['status' => 'draft']); $item->update(['item_url' => 'report-receipts/999/999/evil.jpg']);
        $this->postJson($this->endpoint($campaign, $report, $item))->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_missing_configuration_and_bad_provider_responses_fail_without_mutating_report(): void
    {
        [$campaign, , $user, $report, $item] = $this->receiptFixture(); Sanctum::actingAs($user); Http::fake();
        config(['services.ai.base_url' => null, 'services.ai.api_key' => null]);
        $this->postJson($this->endpoint($campaign, $report, $item))->assertServiceUnavailable()->assertJsonPath('data.status', 'failed');
        Http::assertNothingSent();
        config(['services.ai.base_url' => 'https://ai.example', 'services.ai.api_key' => 'key']);
        Http::fake(['https://ai.example/chat/completions' => Http::response(['error' => 'upstream'], 500)]);
        $this->postJson($this->endpoint($campaign, $report, $item))->assertStatus(502)->assertJsonPath('data.status', 'failed');
        Http::fake(['https://ai.example/chat/completions' => Http::response(['choices' => [['message' => ['content' => 'not json']]]], 200)]);
        $this->postJson($this->endpoint($campaign, $report, $item))->assertStatus(502)->assertJsonPath('data.status', 'failed');
        $this->assertDatabaseHas('program_activity_reports', ['id' => $report->id, 'amount' => 1, 'donor_name' => 'Original', 'status' => 'draft']);
    }

    public function test_completed_analysis_is_idempotent_without_second_provider_call(): void
    {
        [$campaign, , $user, $report, $item] = $this->receiptFixture(); Sanctum::actingAs($user);
        config(['services.ai.base_url' => 'https://ai.example', 'services.ai.api_key' => 'key']);
        Http::fake(['https://ai.example/chat/completions' => Http::response(['choices' => [['message' => ['content' => json_encode(['amount'=>2,'date'=>null,'donor_name'=>null,'bank_name'=>null,'reference_number'=>null,'confidence'=>0.5,'raw_text'=>'x'])]]]], 200)]);
        $this->postJson($this->endpoint($campaign, $report, $item))->assertOk();
        $this->postJson($this->endpoint($campaign, $report, $item))->assertOk()->assertJsonPath('data.status', 'completed');
        Http::assertSentCount(1);
    }

    public function test_fresh_processing_returns_accepted_without_http_and_expired_processing_is_reclaimed(): void
    {
        [$campaign, , $user, $report, $item] = $this->receiptFixture();
        $analysis = $item->analysis()->create(['status' => 'processing', 'processing_started_at' => now(), 'lease_token' => 'fresh', 'attempt' => 1]);
        Sanctum::actingAs($user); Http::fake();
        $this->postJson($this->endpoint($campaign, $report, $item))->assertStatus(202)->assertJsonPath('data.status', 'processing');
        Http::assertNothingSent();

        $analysis->update(['processing_started_at' => now()->subMinutes(6), 'lease_token' => 'expired']);
        config(['services.ai.base_url' => 'https://ai.example', 'services.ai.api_key' => 'key']);
        Http::fake(['https://ai.example/chat/completions' => Http::response(['choices' => [['message' => ['content' => json_encode(['amount'=>2,'date'=>null,'donor_name'=>null,'bank_name'=>null,'reference_number'=>null,'confidence'=>0.5,'raw_text'=>'x'])]]]], 200)]);
        $this->postJson($this->endpoint($campaign, $report, $item))->assertStatus(502);
        Http::assertSentCount(1);
        $this->assertDatabaseHas('program_activity_report_receipt_analyses', ['id' => $analysis->id, 'attempt' => 2]);
    }

    public function test_old_lease_cannot_overwrite_after_token_changes(): void
    {
        [$campaign, , , $report, $item] = $this->receiptFixture();
        $analysis = $item->analysis()->create(['status' => 'processing', 'lease_token' => 'new-token']);
        $updated = \DB::table('program_activity_report_receipt_analyses')->where('id', $analysis->id)->where('status', 'processing')->where('lease_token', 'old-token')->update(['status' => 'completed', 'donor_name' => 'stale']);
        $this->assertSame(0, $updated);
        $this->assertDatabaseHas('program_activity_report_receipt_analyses', ['id' => $analysis->id, 'status' => 'processing', 'donor_name' => null]);
    }

    public function test_analysis_and_item_report_deletes_cascade(): void
    {
        [$campaign, , , $report, $item] = $this->receiptFixture();
        $analysis = $item->analysis()->create(['status' => 'failed']);
        $item->delete();
        $this->assertDatabaseMissing('program_activity_report_items', ['id' => $item->id]);
        $this->assertDatabaseMissing('program_activity_report_receipt_analyses', ['id' => $analysis->id]);

        [, , , $report2, $item2] = $this->receiptFixture();
        $analysis2 = $item2->analysis()->create(['status' => 'failed']);
        $report2->delete();
        $this->assertDatabaseMissing('program_activity_reports', ['id' => $report2->id]);
        $this->assertDatabaseMissing('program_activity_report_items', ['id' => $item2->id]);
        $this->assertDatabaseMissing('program_activity_report_receipt_analyses', ['id' => $analysis2->id]);
    }

    public function test_malformed_scalar_date_and_amount_responses_fail_without_report_mutation(): void
    {
        foreach ([
            ['amount' => '12'], ['date' => 'not-a-date'], ['confidence' => 'high'], ['donor_name' => ['bad']],
        ] as $bad) {
            [$campaign, , $user, $report, $item] = $this->receiptFixture(); Sanctum::actingAs($user);
            config(['services.ai.base_url' => 'https://ai.example', 'services.ai.api_key' => 'key']);
            $valid = ['amount' => 2, 'date' => null, 'donor_name' => null, 'bank_name' => null, 'reference_number' => null, 'confidence' => 0.5, 'raw_text' => 'x'];
            Http::fake(['https://ai.example/chat/completions' => Http::response(['choices' => [['message' => ['content' => json_encode(array_merge($valid, $bad))]]]], 200)]);
            $this->postJson($this->endpoint($campaign, $report, $item))->assertStatus(502)->assertJsonPath('data.status', 'failed');
            $this->assertDatabaseHas('program_activity_reports', ['id' => $report->id, 'amount' => 1, 'donor_name' => 'Original']);
        }
    }

    public function test_provider_payload_requests_json_object_and_text_image_url(): void
    {
        [$campaign, , $user, $report, $item] = $this->receiptFixture(); Sanctum::actingAs($user);
        config(['services.ai.base_url' => 'https://ai.example', 'services.ai.api_key' => 'key']);
        Http::fake(['https://ai.example/chat/completions' => Http::response(['choices' => [['message' => ['content' => json_encode(['amount'=>2,'date'=>null,'donor_name'=>null,'bank_name'=>null,'reference_number'=>null,'confidence'=>0.5,'raw_text'=>'x'])]]]], 200)]);
        $this->postJson($this->endpoint($campaign, $report, $item))->assertOk();
        Http::assertSent(function ($request) {
            $json = $request->data();
            $content = $json['messages'][1]['content'];
            return $json['response_format']['type'] === 'json_object'
                && $content[0]['type'] === 'text'
                && $content[1]['type'] === 'image_url'
                && str_starts_with($content[1]['image_url']['url'], 'data:image/');
        });
    }

    public function test_completed_receipt_can_be_confirmed_without_mutating_ai_or_report_values(): void
    {
        [$campaign, , $user, $report, $item] = $this->receiptFixture();
        Sanctum::actingAs($user);
        $analysis = $item->analysis()->create(['status'=>'completed','extracted_amount'=>12500,'extracted_date'=>'2026-12-08','donor_name'=>'AI Name','bank_name'=>'AI Bank','reference_number'=>'AI-1']);
        $this->postJson($this->verifyEndpoint($campaign, $report, $item), ['action'=>'confirmed'])->assertOk()->assertJsonPath('data.unverified', false)->assertJsonPath('data.verification.status', 'confirmed');
        $this->assertDatabaseHas('program_activity_report_receipt_analyses', ['id'=>$analysis->id,'verification_status'=>'confirmed','verified_donor_name'=>'AI Name','donor_name'=>'AI Name']);
        $this->assertDatabaseHas('program_activity_reports', ['id'=>$report->id,'amount'=>1,'donor_name'=>'Original']);
    }

    public function test_correction_is_a_separate_snapshot_and_identical_replay_is_idempotent(): void
    {
        [$campaign, , $user, $report, $item] = $this->receiptFixture();
        Sanctum::actingAs($user);
        $analysis = $item->analysis()->create(['status'=>'completed','extracted_amount'=>12500,'donor_name'=>'AI Name']);
        $payload = ['action'=>'corrected','amount'=>13000,'donor_name'=>'Human Name'];
        $this->patchJson($this->verifyEndpoint($campaign, $report, $item), $payload)->assertOk();
        $this->patchJson($this->verifyEndpoint($campaign, $report, $item), $payload)->assertOk();
        $this->assertDatabaseHas('program_activity_report_receipt_analyses', ['id'=>$analysis->id,'verification_status'=>'corrected','verified_amount'=>'13000.00','verified_donor_name'=>'Human Name','extracted_amount'=>'12500.00','donor_name'=>'AI Name']);
    }

    public function test_verification_authorization_and_scope_denials_do_not_mutate_analysis(): void
    {
        [$campaign, $volunteer, $owner, $report, $item] = $this->receiptFixture();
        $analysis = $item->analysis()->create(['status'=>'completed','donor_name'=>'AI Name']);
        $endpoint = $this->verifyEndpoint($campaign, $report, $item);
        $this->postJson($endpoint, ['action'=>'confirmed'])->assertUnauthorized();

        [, $otherVolunteer, $other] = $this->userFixture('verification-other');
        $this->assign($campaign, $otherVolunteer);
        Sanctum::actingAs($other);
        $this->postJson($endpoint, ['action'=>'confirmed'])->assertNotFound();

        [$otherCampaign, , $otherOwner, $otherReport, $otherItem] = $this->receiptFixture();
        $otherItem->analysis()->create(['status'=>'completed']);
        Sanctum::actingAs($owner);
        $this->postJson($this->verifyEndpoint($campaign, $report, $otherItem), ['action'=>'confirmed'])->assertNotFound();
        $this->postJson($this->verifyEndpoint($otherCampaign, $report, $item), ['action'=>'confirmed'])->assertNotFound();

        $campaign->assignments()->where('volunteer_id', $volunteer->id)->update(['status'=>'inactive']);
        $this->postJson($endpoint, ['action'=>'confirmed'])->assertForbidden();
        $this->assertDatabaseHas('program_activity_report_receipt_analyses', [
            'id'=>$analysis->id, 'verification_status'=>'pending', 'verified_by'=>null, 'donor_name'=>'AI Name',
        ]);
    }

    public function test_only_completed_pending_analysis_transitions_and_terminal_replays_conflict(): void
    {
        [$campaign, , $user, $report, $item] = $this->receiptFixture();
        Sanctum::actingAs($user);
        $analysis = $item->analysis()->create(['status'=>'processing']);
        $endpoint = $this->verifyEndpoint($campaign, $report, $item);
        $this->postJson($endpoint, ['action'=>'confirmed'])->assertUnprocessable();
        $analysis->update(['status'=>'failed']);
        $this->postJson($endpoint, ['action'=>'confirmed'])->assertUnprocessable();
        $analysis->update(['status'=>'completed']);
        $this->postJson($endpoint, ['action'=>'confirmed'])->assertOk();
        $this->postJson($endpoint, ['action'=>'confirmed'])->assertOk();
        $this->postJson($endpoint, ['action'=>'rejected','reason'=>'Different terminal action'])->assertConflict();
        $this->assertDatabaseHas('program_activity_report_receipt_analyses', [
            'id'=>$analysis->id, 'verification_status'=>'confirmed', 'verification_reason'=>null,
        ]);

        $conditionalUpdate = ProgramActivityReportReceiptAnalysis::query()
            ->whereKey($analysis->id)->where('status', 'completed')->where('verification_status', 'pending')
            ->update(['verification_status'=>'rejected']);
        $this->assertSame(0, $conditionalUpdate);
    }

    public function test_action_schemas_reject_disallowed_and_unknown_fields_without_mutation(): void
    {
        foreach ([
            ['action'=>'confirmed','reason'=>'not allowed'],
            ['action'=>'confirmed','amount'=>1],
            ['action'=>'corrected','reason'=>'not allowed','amount'=>1],
            ['action'=>'corrected'],
            ['action'=>'rejected','reason'=>'No receipt','amount'=>1],
            ['action'=>'confirmed','unexpected'=>'value'],
        ] as $payload) {
            [$campaign, , $user, $report, $item] = $this->receiptFixture();
            Sanctum::actingAs($user);
            $analysis = $item->analysis()->create(['status'=>'completed','extracted_amount'=>25,'donor_name'=>'AI']);
            $this->postJson($this->verifyEndpoint($campaign, $report, $item), $payload)->assertUnprocessable();
            $this->assertDatabaseHas('program_activity_report_receipt_analyses', [
                'id'=>$analysis->id, 'verification_status'=>'pending', 'extracted_amount'=>'25.00', 'donor_name'=>'AI',
            ]);
        }
    }

    public function test_correction_accepts_explicit_null_and_copies_nonprovided_ai_values(): void
    {
        [$campaign, , $user, $report, $item] = $this->receiptFixture();
        Sanctum::actingAs($user);
        $analysis = $item->analysis()->create([
            'status'=>'completed', 'extracted_amount'=>25, 'extracted_date'=>'2026-12-08',
            'donor_name'=>'AI donor', 'bank_name'=>'AI bank', 'reference_number'=>'AI ref',
        ]);
        $this->postJson($this->verifyEndpoint($campaign, $report, $item), [
            'action'=>'corrected', 'donor_name'=>null,
        ])->assertOk();
        $this->assertDatabaseHas('program_activity_report_receipt_analyses', [
            'id'=>$analysis->id, 'verification_status'=>'corrected', 'verified_amount'=>'25.00',
            'verified_date'=>'2026-12-08', 'verified_donor_name'=>null, 'verified_bank_name'=>'AI bank',
            'verified_reference_number'=>'AI ref', 'extracted_amount'=>'25.00', 'donor_name'=>'AI donor',
        ]);
        $this->assertDatabaseHas('program_activity_reports', ['id'=>$report->id,'amount'=>1,'donor_name'=>'Original']);
    }

    public function test_rejected_action_records_reason_without_mutating_ai_or_report_values(): void
    {
        [$campaign, , $user, $report, $item] = $this->receiptFixture();
        Sanctum::actingAs($user);
        $analysis = $item->analysis()->create(['status'=>'completed','extracted_amount'=>25,'donor_name'=>'AI']);
        $this->postJson($this->verifyEndpoint($campaign, $report, $item), [
            'action'=>'rejected', 'reason'=>'Receipt is unreadable',
        ])->assertOk()->assertJsonPath('data.verification.status', 'rejected')
            ->assertJsonPath('data.verification.reason', 'Receipt is unreadable');
        $this->assertDatabaseHas('program_activity_report_receipt_analyses', [
            'id'=>$analysis->id, 'verification_status'=>'rejected', 'verification_reason'=>'Receipt is unreadable',
            'extracted_amount'=>'25.00', 'donor_name'=>'AI', 'verified_amount'=>null,
        ]);
        $this->assertDatabaseHas('program_activity_reports', ['id'=>$report->id,'amount'=>1,'donor_name'=>'Original']);
    }

    public function test_submit_is_blocked_by_completed_pending_analysis_and_unblocked_after_verification(): void
    {
        [$campaign, , $user, $report, $item] = $this->receiptFixture();
        Sanctum::actingAs($user);
        $analysis = $item->analysis()->create(['status'=>'completed']);
        $this->postJson("/api/campaigns/{$campaign->id}/reports/{$report->id}/submit")->assertUnprocessable();
        $analysis->update(['verification_status'=>'confirmed']);
        $this->postJson("/api/campaigns/{$campaign->id}/reports/{$report->id}/submit")->assertOk();
    }

    private function receiptFixture(): array
    {
        [$campaign, $volunteer, $user] = $this->userFixture('owner'); $this->assign($campaign, $volunteer);
        $report = $campaign->activityReports()->create(['volunteer_id' => $volunteer->id, 'report_type' => 'donation', 'amount' => 1, 'donor_name' => 'Original', 'status' => 'draft']);
        Storage::fake('public'); $path = "report-receipts/{$campaign->id}/{$report->id}/receipt.jpg"; Storage::disk('public')->put($path, base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAX/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAH/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAEBAAEFAqf/xAAUEQEAAAAAAAAAAAAAAAAAAAAA/9oACAEDAQE/Aaf/xAAUEQEAAAAAAAAAAAAAAAAAAAAA/9oACAECAQE/Aaf/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAEBAAY/Aqf/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oACAEBAAE/IX//2gAMAwEAAgADAAAAEP/EABQRAQAAAAAAAAAAAAAAAAAAABD/2gAIAQMBAT8QH//EABQRAQAAAAAAAAAAAAAAAAAAABD/2gAIAQIBAT8QH//EABQQAQAAAAAAAAAAAAAAAAAAABD/2gAIAQEAAT8QH//Z'));
        $item = ProgramActivityReportItem::create(['report_id' => $report->id, 'item_type' => 'image', 'item_url' => $path]); return [$campaign, $volunteer, $user, $report, $item];
    }
    private function endpoint($campaign, $report, $item): string { return "/api/campaigns/{$campaign->id}/reports/{$report->id}/receipt/{$item->id}/analyze"; }
    private function verifyEndpoint($campaign, $report, $item): string { return "/api/campaigns/{$campaign->id}/reports/{$report->id}/receipt/{$item->id}/analysis/verify"; }
    private function userFixture(string $suffix): array { $category=CampaignCategory::create(['name'=>'C'.$suffix.uniqid(), 'pic'=>'P']); $campaign=Campaign::create(['category_id'=>$category->id,'name'=>'P'.uniqid(),'description'=>'x','status'=>2,'start_date'=>now(),'end_date'=>now()->addDay(),'pic'=>'P','target_amount'=>1,'target_object'=>1,'close_type'=>1]); $group=Group::create(['name'=>'G'.uniqid(),'description'=>'x']); $volunteer=Volunteer::create(['group_id'=>$group->id,'name'=>'V','email'=>uniqid().'@test.local','status'=>true]); $user=User::create(['name'=>'U','email'=>uniqid().'@test.local','password'=>'password','level'=>'volunteer','volunteer_id'=>$volunteer->id]); return [$campaign,$volunteer,$user]; }
    private function assign($campaign, $volunteer): void { $campaign->assignments()->create(['volunteer_id'=>$volunteer->id,'role'=>'volunteer','status'=>'active','assigned_at'=>now()]); }
}

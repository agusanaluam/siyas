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

class ProgramLifecycleApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_lifecycle_initializes_from_legacy_campaign_status(): void
    {
        [$campaign, , $user] = $this->programAndVolunteer(2);
        Sanctum::actingAs($user->forceFill(['level' => 'administrator']));

        $this->getJson("/api/campaigns/{$campaign->id}/lifecycle")
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonCount(0, 'data.transitions');
    }

    public function test_coordinator_can_make_allowed_operational_transition(): void
    {
        [$campaign, $coordinator, $user] = $this->programAndVolunteer(1);
        $campaign->assignments()->create([
            'volunteer_id' => $coordinator->id,
            'role' => 'coordinator',
            'status' => 'active',
            'assigned_at' => now(),
        ]);
        Sanctum::actingAs($user);

        $this->patchJson("/api/campaigns/{$campaign->id}/lifecycle", [
            'status' => 'active',
            'note' => 'Program siap dijalankan',
        ])->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('program_lifecycle_transitions', [
            'to_status' => 'active',
            'from_status' => 'planned',
            'changed_by' => $user->id,
        ]);
    }

    public function test_coordinator_cannot_cancel_or_skip_lifecycle_transition(): void
    {
        [$campaign, $coordinator, $user] = $this->programAndVolunteer(1);
        $campaign->assignments()->create([
            'volunteer_id' => $coordinator->id,
            'role' => 'coordinator',
            'status' => 'active',
            'assigned_at' => now(),
        ]);
        Sanctum::actingAs($user);

        $this->patchJson("/api/campaigns/{$campaign->id}/lifecycle", [
            'status' => 'cancelled',
        ])->assertForbidden();

        $this->patchJson("/api/campaigns/{$campaign->id}/lifecycle", [
            'status' => 'completed',
        ])->assertUnprocessable();
    }

    public function test_administrator_can_cancel_and_terminal_status_cannot_be_reopened(): void
    {
        [$campaign, , $user] = $this->programAndVolunteer(1);
        $user->update(['level' => 'administrator']);
        Sanctum::actingAs($user);

        $this->patchJson("/api/campaigns/{$campaign->id}/lifecycle", [
            'status' => 'cancelled',
        ])->assertOk();

        $this->patchJson("/api/campaigns/{$campaign->id}/lifecycle", [
            'status' => 'active',
        ])->assertUnprocessable();
    }

    private function programAndVolunteer(int $legacyStatus): array
    {
        $category = CampaignCategory::create(['name' => 'Category', 'pic' => 'PIC Test']);
        $campaign = Campaign::create([
            'category_id' => $category->id,
            'name' => 'Program Lifecycle Test',
            'description' => 'Program test',
            'status' => $legacyStatus,
            'start_date' => now()->addDay(),
            'end_date' => now()->addMonth(),
            'pic' => 'PIC Test',
            'target_amount' => 100000,
            'target_object' => 10,
            'close_type' => 1,
        ]);
        $group = Group::create(['name' => 'Group', 'description' => 'Group test']);
        $volunteer = Volunteer::create([
            'group_id' => $group->id,
            'name' => 'Volunteer',
            'email' => 'volunteer@example.test',
            'status' => true,
        ]);
        $user = User::create([
            'name' => 'Volunteer',
            'email' => 'user@example.test',
            'password' => 'password',
            'level' => 'volunteer',
            'volunteer_id' => $volunteer->id,
        ]);

        return [$campaign, $volunteer, $user];
    }
}

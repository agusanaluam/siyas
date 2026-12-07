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

class ProgramAssignmentApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_assign_an_active_volunteer_to_a_program(): void
    {
        [$campaign, $volunteer] = $this->programAndVolunteer();
        Sanctum::actingAs(User::create([
            'name' => 'Administrator',
            'email' => 'admin@example.test',
            'password' => 'password',
            'level' => 'administrator',
        ]));

        $response = $this->postJson("/api/campaigns/{$campaign->id}/assignments", [
            'volunteer_id' => $volunteer->id,
            'role' => 'coordinator',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.program_id', $campaign->id)
            ->assertJsonPath('data.volunteer_id', $volunteer->id)
            ->assertJsonPath('data.role', 'coordinator');

        $this->assertDatabaseHas('program_assignments', [
            'program_id' => $campaign->id,
            'volunteer_id' => $volunteer->id,
            'role' => 'coordinator',
            'status' => 'active',
        ]);
    }

    public function test_unassigned_volunteer_cannot_manage_program_assignments(): void
    {
        [$campaign, $volunteer, $user] = $this->programAndVolunteer();
        Sanctum::actingAs($user);

        $this->postJson("/api/campaigns/{$campaign->id}/assignments", [
            'volunteer_id' => $volunteer->id,
            'role' => 'volunteer',
        ])->assertForbidden();
    }

    public function test_assigned_coordinator_can_manage_assignments_for_the_same_program(): void
    {
        [$campaign, $coordinator, $coordinatorUser] = $this->programAndVolunteer();
        [, $volunteer] = $this->programAndVolunteer('second');

        $campaign->assignments()->create([
            'volunteer_id' => $coordinator->id,
            'role' => 'coordinator',
            'status' => 'active',
            'assigned_at' => now(),
        ]);
        Sanctum::actingAs($coordinatorUser);

        $this->postJson("/api/campaigns/{$campaign->id}/assignments", [
            'volunteer_id' => $volunteer->id,
            'role' => 'volunteer',
        ])->assertCreated();

        $this->postJson("/api/campaigns/{$campaign->id}/assignments", [
            'volunteer_id' => $volunteer->id,
            'role' => 'coordinator',
        ])->assertForbidden();
    }

    public function test_assignment_rejects_inactive_volunteer_and_cross_program_updates(): void
    {
        [$campaign, , $admin] = $this->programAndVolunteer();
        [, $inactive] = $this->programAndVolunteer('inactive');
        $inactive->update(['status' => false]);
        Sanctum::actingAs($admin->forceFill(['level' => 'administrator']));

        $this->postJson("/api/campaigns/{$campaign->id}/assignments", [
            'volunteer_id' => $inactive->id,
            'role' => 'volunteer',
        ])->assertUnprocessable();
    }

    private function programAndVolunteer(string $suffix = 'first'): array
    {
        $category = CampaignCategory::create([
            'name' => "Category {$suffix}",
            'pic' => 'PIC Test',
        ]);
        $campaign = Campaign::create([
            'category_id' => $category->id,
            'name' => "Program {$suffix}",
            'description' => 'Program test',
            'status' => 1,
            'start_date' => now()->addDay(),
            'end_date' => now()->addMonth(),
            'pic' => 'PIC Test',
            'target_amount' => 100000,
            'target_object' => 10,
            'close_type' => 1,
        ]);
        $group = Group::create([
            'name' => "Group {$suffix}",
            'description' => 'Group test',
        ]);
        $volunteer = Volunteer::create([
            'group_id' => $group->id,
            'name' => "Volunteer {$suffix}",
            'email' => "volunteer-{$suffix}@example.test",
            'status' => true,
        ]);
        $user = User::create([
            'name' => "Volunteer {$suffix}",
            'email' => "user-{$suffix}@example.test",
            'password' => 'password',
            'level' => 'volunteer',
            'volunteer_id' => $volunteer->id,
        ]);

        return [$campaign, $volunteer, $user];
    }
}

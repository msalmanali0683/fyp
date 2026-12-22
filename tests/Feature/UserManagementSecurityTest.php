<?php

namespace Tests\Feature;

use App\Models\Program;
use App\Models\Project;
use App\Models\User;
use App\Services\ProgramScopeService;
use Database\Seeders\DepartmentProgramSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserManagementSecurityTest extends TestCase
{
    use RefreshDatabase;

    private Program $cs;

    private Program $it;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->seed(DepartmentProgramSeeder::class);

        $this->cs = Program::where('code', 'CS')->firstOrFail();
        $this->it = Program::where('code', 'IT')->firstOrFail();
    }

    private function makeHead(Program $program): User
    {
        $head = User::factory()->create(['status' => 'active', 'program_id' => $program->id]);
        $head->assignRole('fyp-committee-head');
        app(ProgramScopeService::class)->syncMembership($head, $program->id, [
            'is_committee_head' => true,
            'is_committee_member' => true,
        ], true);

        return $head;
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('admin');

        return $admin;
    }

    private function member(Program $program, string $role = 'fyp-committee-member'): User
    {
        $user = User::factory()->create(['status' => 'active', 'program_id' => $program->id]);
        $user->assignRole($role);

        return $user;
    }

    private function payloadFor(User $user, array $overrides = []): array
    {
        return array_merge([
            'name' => $user->name,
            'email' => $user->email,
            'program_id' => $user->program_id,
            'roles' => $user->getRoleNames()->all(),
            'status' => $user->status,
        ], $overrides);
    }

    public function test_sap_id_must_be_unique_on_create_and_update(): void
    {
        Sanctum::actingAs($this->admin());

        $taken = $this->member($this->cs, 'student');
        $taken->update(['registration_no' => 'SAP-777']);
        $other = $this->member($this->cs, 'student');

        $this->postJson('/api/users', [
            'name' => 'Duplicate',
            'email' => 'duplicate@example.com',
            'password' => 'Password123!',
            'program_id' => $this->cs->id,
            'roles' => ['student'],
            'registration_no' => 'SAP-777',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['registration_no' => 'Another account already uses this SAP ID.']);

        $this->putJson("/api/users/{$other->id}", $this->payloadFor($other, ['registration_no' => 'SAP-777']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('registration_no');

        // Saving an account with its own SAP ID unchanged is fine.
        $this->putJson("/api/users/{$taken->id}", $this->payloadFor($taken, ['registration_no' => 'SAP-777']))
            ->assertOk();
    }

    public function test_committee_head_cannot_create_an_admin(): void
    {
        Sanctum::actingAs($this->makeHead($this->cs));

        $this->postJson('/api/users', [
            'name' => 'Sneaky',
            'email' => 'sneaky@example.com',
            'password' => 'Password123!',
            'program_id' => $this->cs->id,
            'roles' => ['admin'],
        ])->assertStatus(422)->assertJsonValidationErrors('roles');

        $this->assertDatabaseMissing('users', ['email' => 'sneaky@example.com']);
    }

    public function test_committee_head_cannot_promote_themselves_to_admin(): void
    {
        $head = $this->makeHead($this->cs);
        Sanctum::actingAs($head);

        $this->putJson("/api/users/{$head->id}", $this->payloadFor($head, [
            'roles' => ['fyp-committee-head', 'admin'],
        ]))->assertStatus(422);

        $this->assertFalse($head->fresh()->hasRole('admin'));
    }

    public function test_committee_head_cannot_touch_users_in_another_program(): void
    {
        Sanctum::actingAs($this->makeHead($this->cs));
        $outsider = $this->member($this->it);

        $this->getJson("/api/users/{$outsider->id}")->assertForbidden();
        $this->putJson("/api/users/{$outsider->id}", $this->payloadFor($outsider, ['name' => 'Changed']))
            ->assertForbidden();
        $this->patchJson("/api/users/{$outsider->id}/status", ['status' => 'suspended'])->assertForbidden();
        $this->deleteJson("/api/users/{$outsider->id}")->assertForbidden();

        $this->assertSame('active', $outsider->fresh()->status);
        $this->assertNotSame('Changed', $outsider->fresh()->name);
    }

    public function test_committee_head_cannot_manage_a_global_admin(): void
    {
        Sanctum::actingAs($this->makeHead($this->cs));
        $admin = $this->admin();

        $this->patchJson("/api/users/{$admin->id}/status", ['status' => 'suspended'])->assertForbidden();
        $this->assertSame('active', $admin->fresh()->status);
    }

    public function test_committee_head_can_still_update_users_in_their_program(): void
    {
        Sanctum::actingAs($this->makeHead($this->cs));
        $insider = $this->member($this->cs);

        $this->putJson("/api/users/{$insider->id}", $this->payloadFor($insider, ['name' => 'Renamed']))
            ->assertOk();

        $this->assertSame('Renamed', $insider->fresh()->name);
    }

    public function test_committee_head_cannot_move_a_user_into_another_program(): void
    {
        Sanctum::actingAs($this->makeHead($this->cs));
        $insider = $this->member($this->cs);

        $this->putJson("/api/users/{$insider->id}", $this->payloadFor($insider, ['program_id' => $this->it->id]))
            ->assertStatus(422);
    }

    public function test_user_cannot_delete_or_suspend_themselves(): void
    {
        $admin = $this->admin();
        $this->admin();
        Sanctum::actingAs($admin);

        $this->deleteJson("/api/users/{$admin->id}")->assertStatus(422);
        $this->patchJson("/api/users/{$admin->id}/status", ['status' => 'suspended'])->assertStatus(422);
        $this->putJson("/api/users/{$admin->id}", $this->payloadFor($admin, ['roles' => ['fyp-committee-member']]))
            ->assertStatus(422);

        $this->assertDatabaseHas('users', ['id' => $admin->id, 'status' => 'active']);
        $this->assertTrue($admin->fresh()->hasRole('admin'));
    }

    public function test_student_who_leads_a_project_cannot_be_deleted(): void
    {
        Sanctum::actingAs($this->admin());

        $student = User::factory()->create(['status' => 'active', 'program_id' => $this->cs->id]);
        $student->assignRole('student');

        $project = Project::create([
            'student_id' => $student->id,
            'program_id' => $this->cs->id,
            'title' => 'Keep Me',
            'academic_year' => '2025-2026',
            'current_phase' => 'proposal',
            'workflow_stage' => 'draft',
            'status' => 'active',
        ]);

        $this->deleteJson("/api/users/{$student->id}")
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('users', ['id' => $student->id]);
        $this->assertDatabaseHas('projects', ['id' => $project->id]);
    }

    public function test_unlinked_user_can_still_be_deleted(): void
    {
        Sanctum::actingAs($this->admin());
        $user = $this->member($this->cs);

        $this->deleteJson("/api/users/{$user->id}")->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_system_roles_cannot_be_renamed(): void
    {
        Sanctum::actingAs($this->makeHead($this->cs));
        $role = Role::where('name', 'student')->firstOrFail();

        $this->putJson("/api/roles/{$role->id}", ['name' => 'learner', 'permissions' => []])
            ->assertStatus(422);

        $this->assertDatabaseHas('roles', ['id' => $role->id, 'name' => 'student']);
    }

    public function test_login_is_rate_limited_after_repeated_failures(): void
    {
        User::factory()->create(['email' => 'target@example.com', 'status' => 'active']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['email' => 'target@example.com', 'password' => 'wrong'])
                ->assertStatus(401);
        }

        $this->postJson('/api/login', ['email' => 'target@example.com', 'password' => 'wrong'])
            ->assertStatus(429);
    }

    public function test_per_page_is_capped(): void
    {
        Sanctum::actingAs($this->admin());

        $this->getJson('/api/users?per_page=1000000')
            ->assertOk()
            ->assertJsonPath('data.meta.per_page', 500);
    }
}

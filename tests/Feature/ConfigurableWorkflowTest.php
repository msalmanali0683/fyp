<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Program;
use App\Models\Project;
use App\Models\ProjectEvaluator;
use App\Models\ProjectMember;
use App\Models\ProjectPhase;
use App\Models\ProposalSession;
use App\Models\ProposalWorkflowLog;
use App\Models\User;
use App\Services\ProgramScopeService;
use App\Services\ProposalSessionService;
use Database\Seeders\DepartmentProgramSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ConfigurableWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Program $program;

    private ProposalSession $session;

    private User $leader;

    private User $supervisor;

    private User $committee;

    private User $head;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->seed(DepartmentProgramSeeder::class);
        Storage::fake('public');
        Storage::fake('local');

        $this->program = Program::where('code', 'CS')->firstOrFail();

        $this->session = ProposalSession::create([
            'program_id' => $this->program->id,
            'name' => 'SP 2026',
            'code' => 'SP2026',
            'is_submission_open' => true,
            'is_fully_locked' => false,
            'status' => 'active',
            'lifecycle_phase' => ProposalSession::LIFECYCLE_PHASE_1,
        ]);

        $this->leader = $this->makeUser('student', ['session' => 'SP2026', 'is_proposal_enrolled' => true], false);
        $this->supervisor = $this->makeUser('supervisor');
        $this->committee = $this->makeUser('fyp-committee-member', [], true, ['is_committee_member' => true]);
        $this->head = $this->makeUser('fyp-committee-head', [], true, ['is_committee_head' => true, 'is_committee_member' => true]);

        $this->project = Project::create([
            'student_id' => $this->leader->id,
            'program_id' => $this->program->id,
            'proposal_session_id' => $this->session->id,
            'supervisor_id' => $this->supervisor->id,
            'supervisor_status' => 'accepted',
            'title' => 'Configurable Workflow Project',
            'workflow_stage' => 'approved',
            'current_phase' => 'phase_1',
            'status' => 'active',
        ]);

        ProjectPhase::create(['project_id' => $this->project->id, 'phase' => 'proposal', 'status' => 'approved', 'workflow_stage' => 'approved']);
        ProjectPhase::create(['project_id' => $this->project->id, 'phase' => 'phase_1', 'status' => 'draft', 'workflow_stage' => 'draft']);
        ProjectMember::create(['project_id' => $this->project->id, 'user_id' => $this->leader->id, 'role' => 'leader', 'status' => 'active']);
    }

    public function test_phase_skips_supervisor_and_evaluation_when_switched_off(): void
    {
        $this->setSessionSteps('phase_1', ['supervisor' => false, 'evaluation' => false]);

        Sanctum::actingAs($this->leader);
        $this->postJson("/api/projects/{$this->project->id}/phases/phase_1/attachment", [
            'file' => UploadedFile::fake()->create('phase-1.pdf', 100, 'application/pdf'),
        ])->assertOk();
        $this->postJson("/api/projects/{$this->project->id}/phases/phase_1/submit")->assertOk();

        $this->assertSame('committee_final', $this->phaseRow()->workflow_stage);
    }

    public function test_committee_final_approves_outright_when_head_approval_is_off(): void
    {
        $this->setSessionSteps('phase_1', ['head_approval' => false]);
        $this->phaseRow()->update(['workflow_stage' => 'committee_final', 'status' => 'submitted']);

        Sanctum::actingAs($this->committee);
        $this->postJson("/api/projects/{$this->project->id}/phases/phase_1/committee-final", ['approve' => true])->assertOk();

        $row = $this->phaseRow();
        $this->assertSame('approved', $row->workflow_stage);
        $this->assertSame('approved', $row->status);
    }

    public function test_both_approval_steps_cannot_be_switched_off(): void
    {
        Sanctum::actingAs($this->head);

        $this->putJson("/api/proposal-sessions/{$this->session->id}/workflow", [
            'workflow' => ['phase_1' => ['committee_final' => false, 'head_approval' => false]],
        ])->assertStatus(422);

        $this->assertNull($this->session->fresh()->workflow_config);
    }

    public function test_switching_off_a_step_moves_waiting_projects_on(): void
    {
        $this->phaseRow()->update(['workflow_stage' => 'committee_head_approval', 'status' => 'submitted']);

        Sanctum::actingAs($this->head);
        $payload = ['workflow' => ['phase_1' => ['head_approval' => false]]];

        $this->postJson("/api/proposal-sessions/{$this->session->id}/workflow/preview", $payload)
            ->assertOk()
            ->assertJsonCount(1, 'data.affected.phase_1');

        $this->putJson("/api/proposal-sessions/{$this->session->id}/workflow", $payload)
            ->assertOk()
            ->assertJsonPath('data.moved', 1);

        $this->assertSame('approved', $this->phaseRow()->workflow_stage);
        $this->assertSame('approved', $this->phaseRow()->status);
    }

    public function test_committee_member_cannot_change_workflow_steps(): void
    {
        Sanctum::actingAs($this->committee);

        $this->putJson("/api/proposal-sessions/{$this->session->id}/workflow", [
            'workflow' => ['phase_1' => ['supervisor' => false]],
        ])->assertStatus(422);
    }

    public function test_user_given_head_approval_permission_can_approve(): void
    {
        $this->phaseRow()->update(['workflow_stage' => 'committee_head_approval', 'status' => 'submitted']);

        $delegate = $this->makeUser('fyp-committee-member', [], true, ['is_committee_member' => true]);

        Sanctum::actingAs($delegate);
        $this->postJson("/api/projects/{$this->project->id}/phases/phase_1/committee-head-approve", ['approve' => true])
            ->assertStatus(422);

        $delegate->givePermissionTo('committee head approve');

        $this->postJson("/api/projects/{$this->project->id}/phases/phase_1/committee-head-approve", ['approve' => true])
            ->assertOk();

        $this->assertSame('approved', $this->phaseRow()->workflow_stage);
    }

    public function test_manual_stage_change_needs_reason_logs_and_notifies_the_group(): void
    {
        $this->phaseRow()->update(['workflow_stage' => 'supervisor_review', 'status' => 'submitted', 'submitted_at' => now()]);

        Sanctum::actingAs($this->committee);
        $this->postJson("/api/projects/{$this->project->id}/workflow/stage", [
            'stage' => 'committee_final',
            'reason' => 'Agreed in the committee meeting',
        ])->assertStatus(422);

        Sanctum::actingAs($this->head);
        $this->postJson("/api/projects/{$this->project->id}/workflow/stage", ['stage' => 'committee_final'])
            ->assertStatus(422);

        $this->postJson("/api/projects/{$this->project->id}/workflow/stage", [
            'stage' => 'committee_final',
            'reason' => 'Agreed in the committee meeting',
        ])->assertOk();

        $this->assertSame('committee_final', $this->phaseRow()->workflow_stage);
        $this->assertTrue(ProposalWorkflowLog::where('project_id', $this->project->id)
            ->where('fyp_phase', 'phase_1')
            ->where('comments', 'Agreed in the committee meeting')
            ->exists());
        $this->assertTrue(Notification::where('user_id', $this->leader->id)
            ->where('title', 'Project Stage Changed')
            ->exists());
    }

    public function test_evaluator_review_target_needs_evaluators(): void
    {
        $this->phaseRow()->update(['workflow_stage' => 'committee_review', 'status' => 'submitted', 'submitted_at' => now()]);

        Sanctum::actingAs($this->head);
        $this->postJson("/api/projects/{$this->project->id}/workflow/stage", [
            'stage' => 'evaluator_review',
            'reason' => 'Send to evaluators',
        ])->assertStatus(422);

        ProjectEvaluator::create([
            'project_id' => $this->project->id,
            'evaluator_id' => $this->makeUser('evaluator')->id,
            'assigned_by' => $this->head->id,
        ]);

        $this->postJson("/api/projects/{$this->project->id}/workflow/stage", [
            'stage' => 'evaluator_review',
            'reason' => 'Send to evaluators',
        ])->assertOk();
    }

    public function test_session_reopens_to_proposal_phase_when_no_phase_work_started(): void
    {
        Sanctum::actingAs($this->head);

        $this->getJson("/api/proposal-sessions/{$this->session->id}/workflow")
            ->assertOk()
            ->assertJsonPath('data.reopen.can_reopen', true);

        $this->postJson("/api/proposal-sessions/{$this->session->id}/reopen-phase")->assertOk();

        $this->assertSame(ProposalSession::LIFECYCLE_PROPOSAL_PHASE, $this->session->fresh()->lifecycle_phase);
        $this->assertSame('proposal', $this->project->fresh()->current_phase);
    }

    public function test_session_cannot_reopen_once_phase_work_started(): void
    {
        $this->phaseRow()->update(['workflow_stage' => 'supervisor_review', 'status' => 'submitted', 'submitted_at' => now()]);

        Sanctum::actingAs($this->head);
        $this->postJson("/api/proposal-sessions/{$this->session->id}/reopen-phase")->assertStatus(422);

        $this->assertSame(ProposalSession::LIFECYCLE_PHASE_1, $this->session->fresh()->lifecycle_phase);
        $this->assertSame('phase_1', $this->project->fresh()->current_phase);
    }

    public function test_new_session_starts_from_workflow_defaults(): void
    {
        Sanctum::actingAs($this->head);
        $this->putJson('/api/workflow/defaults', [
            'workflow' => ['proposal' => ['evaluation' => false]],
        ])->assertOk();

        $session = app(ProposalSessionService::class)->createSession($this->head, [
            'program_id' => $this->program->id,
            'name' => 'FA 2026',
            'code' => 'FA2026',
        ]);

        $this->assertFalse($session->fresh()->workflow_config['proposal']['evaluation']);
        $this->assertTrue($session->fresh()->workflow_config['phase_1']['evaluation']);
    }

    private function setSessionSteps(string $phase, array $steps): void
    {
        Sanctum::actingAs($this->head);

        $this->putJson("/api/proposal-sessions/{$this->session->id}/workflow", [
            'workflow' => [$phase => $steps],
        ])->assertOk();
    }

    private function phaseRow(): ProjectPhase
    {
        return $this->project->fresh()->phase('phase_1');
    }

    private function makeUser(string $role, array $attributes = [], bool $inProgram = true, array $membership = []): User
    {
        $user = User::factory()->create(array_merge([
            'status' => 'active',
            'program_id' => $this->program->id,
            'department_id' => $this->program->department_id,
        ], $attributes));
        $user->assignRole($role);

        if ($inProgram) {
            app(ProgramScopeService::class)->syncMembership($user, (int) $this->program->id, $membership, true);
        }

        return $user;
    }
}

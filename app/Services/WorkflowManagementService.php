<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectPhase;
use App\Models\ProposalSession;
use App\Models\User;
use App\Support\FypPhases;
use App\Support\FypProposal;
use App\Support\WorkflowSteps;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The three "change the workflow" actions:
 *  - per-session step settings (and moving projects out of a step that was switched off),
 *  - a manual stage change for one project, with a reason,
 *  - stepping a session back one lifecycle phase.
 */
class WorkflowManagementService
{
    public const PROPOSAL_STAGE_TARGETS = [
        'supervisor_pending',
        'supervisor_revision_pending',
        'revision_required',
        'committee_review',
        'evaluator_review',
        'committee_final',
        'committee_head_approval',
        'approved',
    ];

    public const PHASE_STAGE_TARGETS = [
        'supervisor_review',
        'supervisor_revision_pending',
        'revision_required',
        'committee_review',
        'evaluator_review',
        'committee_final',
        'committee_head_approval',
        'approved',
    ];

    public function __construct(
        private ProposalWorkflowService $workflowService,
        private PhaseDeliverableWorkflowService $phaseWorkflowService,
        private ProgramScopeService $programScope,
        private ProjectPhaseTransitionService $phaseTransitionService,
        private ProposalSessionService $sessionService,
    ) {}

    // ---------------------------------------------------------------- step settings

    /** Projects of the session sitting in a step that $config switches off, per phase. */
    public function affectedBy(ProposalSession $session, array $config): array
    {
        $affected = [];

        foreach (WorkflowSteps::PHASES as $phase) {
            $affected[$phase] = $this->sessionProjects($session, $phase)
                ->map(fn (Project $project) => [$project, $this->stageOf($project, $phase)])
                ->filter(function (array $pair) use ($phase, $config) {
                    $step = WorkflowSteps::stepForStage($phase, $pair[1]);

                    return $step !== null && ! ($config[$phase][$step] ?? true);
                })
                ->map(fn (array $pair) => [
                    'id' => $pair[0]->id,
                    'title' => $pair[0]->title,
                    'stage' => $pair[1],
                    'stage_label' => $this->stageName($phase, $pair[1]),
                ])
                ->values()
                ->all();
        }

        return $affected;
    }

    public function updateSessionConfig(User $actor, ProposalSession $session, array $input): array
    {
        if (! WorkflowSteps::canManage($actor)) {
            throw ValidationException::withMessages(['session' => ['You do not have permission to change workflow steps.']]);
        }

        $this->assertSessionInScope($actor, $session);

        $config = WorkflowSteps::validated($input);

        return DB::transaction(function () use ($actor, $session, $config) {
            $before = WorkflowSteps::forSession($session);
            $session->update(['workflow_config' => $config]);
            $session->refresh();

            $moved = 0;

            foreach (WorkflowSteps::PHASES as $phase) {
                foreach ($this->sessionProjects($session, $phase) as $project) {
                    if ($this->moveOutOfSwitchedOffSteps($project, $phase, $actor)) {
                        $moved++;
                    }
                }
            }

            ActivityLogService::log(
                'update',
                'proposal_sessions',
                "Changed workflow steps for {$session->name}: ".$this->describeChanges($before, $config).($moved ? " Moved {$moved} project(s) out of switched-off steps." : ''),
                $actor->id
            );

            return ['config' => $config, 'moved' => $moved];
        });
    }

    /**
     * Moves a project on while it sits in a step this session has switched off. Returns
     * whether it moved. Loops because the next step could also be off.
     */
    public function moveOutOfSwitchedOffSteps(Project $project, string $phase, User $actor): bool
    {
        $moved = false;

        for ($guard = 0; $guard < count(WorkflowSteps::STEPS); $guard++) {
            $project = $project->fresh();
            $stage = $this->stageOf($project, $phase);
            $step = WorkflowSteps::stepForStage($phase, $stage);

            if ($step === null || WorkflowSteps::enabled($project, $phase, $step)) {
                break;
            }

            $role = $actor->roles->first()?->name ?? 'admin';
            $lead = WorkflowSteps::STEP_LABELS[$step]." was switched off for this session by {$actor->name}";
            $next = WorkflowSteps::stageAfterFor($project, $phase, $step);
            $nextLabel = $this->stageName($phase, $next);

            if (WorkflowSteps::phaseKey($phase) === 'proposal') {
                if ($stage === 'supervisor_revision_pending') {
                    $this->workflowService->advanceRevisedProposalAfterSupervisorApproval($project, $actor, null, $role, "{$lead}; revised proposal");
                } else {
                    $this->workflowService->enterProposalStage($project, $next, $actor, $role, null, "{$lead}; moved on to {$nextLabel}");
                }
            } else {
                $row = $this->phaseRow($project, $phase);

                if ($stage === 'supervisor_revision_pending') {
                    $this->phaseWorkflowService->advanceAfterSupervisorRevisionApproval($project, $row, $phase, $actor, null, $role, "{$lead}; revised deliverable");
                } else {
                    $this->phaseWorkflowService->enterPhaseStage($project, $row, $phase, $next, $actor, $role, null, "{$lead}; moved on to {$nextLabel}");
                }
            }

            $moved = true;
        }

        return $moved;
    }

    // ---------------------------------------------------------------- manual stage change

    public function stageTargets(Project $project): array
    {
        $phase = $project->current_phase ?? 'proposal';
        $isProposal = WorkflowSteps::phaseKey($phase) === 'proposal';

        // Offer nothing where changeStage() would refuse, so the UI hides the button.
        if ($isProposal) {
            $current = $project->workflow_stage ?? 'draft';
            if (in_array($current, ['draft', 'invitations_pending'], true) || ! $project->supervisor_id) {
                return [];
            }
        } else {
            $row = $project->relationLoaded('phases')
                ? $project->phases->firstWhere('phase', $phase)
                : $project->phases()->where('phase', $phase)->first();
            if (! $row || ($row->workflow_stage === 'draft' && ! $row->submitted_at)) {
                return [];
            }
            $current = $row->workflow_stage;
        }

        $targets = array_values(array_filter(
            $isProposal ? self::PROPOSAL_STAGE_TARGETS : self::PHASE_STAGE_TARGETS,
            fn (string $stage) => $stage !== $current
        ));

        return array_map(fn (string $stage) => [
            'key' => $stage,
            'label' => $this->stageName($phase, $stage),
        ], $targets);
    }

    public function changeStage(User $actor, Project $project, string $stage, string $reason): Project
    {
        if (! WorkflowSteps::canChangeStage($actor)) {
            throw ValidationException::withMessages(['stage' => ['You do not have permission to change a project\'s stage.']]);
        }

        if (! $this->programScope->canAccessProject($actor, $project)) {
            throw ValidationException::withMessages(['stage' => ['This project is outside your programs.']]);
        }

        $phase = $project->current_phase ?? 'proposal';
        $isProposal = WorkflowSteps::phaseKey($phase) === 'proposal';
        $targets = $isProposal ? self::PROPOSAL_STAGE_TARGETS : self::PHASE_STAGE_TARGETS;

        if (! in_array($stage, $targets, true)) {
            throw ValidationException::withMessages(['stage' => ['Choose a valid stage.']]);
        }

        $current = $this->stageOf($project, $phase);

        if ($current === $stage) {
            throw ValidationException::withMessages(['stage' => ['The project is already at this stage.']]);
        }

        if ($isProposal) {
            if (in_array($current, ['draft', 'invitations_pending'], true)) {
                throw ValidationException::withMessages(['stage' => ['The group has not submitted its proposal yet, so its stage can\'t be changed.']]);
            }

            if (! $project->supervisor_id) {
                throw ValidationException::withMessages(['stage' => ['Assign a supervisor before moving this proposal.']]);
            }
        } else {
            $row = $this->phaseRow($project, $phase);

            if ($row->workflow_stage === 'draft' && ! $row->submitted_at) {
                throw ValidationException::withMessages(['stage' => ['The group has not submitted this deliverable yet, so its stage can\'t be changed.']]);
            }
        }

        if ($stage === 'evaluator_review' && $project->evaluators()->count() === 0) {
            throw ValidationException::withMessages(['stage' => ['Assign evaluators before moving the project to Evaluator Review.']]);
        }

        $role = $actor->roles->first()?->name ?? 'admin';
        $fromLabel = $this->stageName($phase, $current);
        $toLabel = $this->stageName($phase, $stage);
        $message = "Stage changed by {$actor->name} from {$fromLabel} to {$toLabel}";

        DB::transaction(function () use ($actor, $project, $phase, $isProposal, $current, $stage, $reason, $role, $message, $toLabel) {
            if ($isProposal) {
                if ($stage !== 'supervisor_pending' && $project->supervisor_status !== 'accepted') {
                    $project->update(['supervisor_status' => 'accepted']);
                }

                if ($current === 'approved') {
                    $project->phase('proposal')?->update(['status' => 'submitted', 'reviewed_at' => null, 'reviewed_by' => null]);
                }

                $this->workflowService->enterProposalStage($project, $stage, $actor, $role, $reason, $message);
            } else {
                $row = $this->phaseRow($project, $phase);

                if ($current === 'approved') {
                    $row->update(['reviewed_at' => null, 'reviewed_by' => null]);
                }

                $this->phaseWorkflowService->enterPhaseStage($project, $row, $phase, $stage, $actor, $role, $reason, $message);
            }

            if ($stage !== 'approved') {
                $this->workflowService->notifyGroupMembers(
                    $project,
                    'Project Stage Changed',
                    'Your '.FypPhases::label($phase)." was moved to {$toLabel} by {$actor->name}. Reason: {$reason}",
                    'info'
                );
            }

            if (in_array($stage, ['supervisor_pending', 'supervisor_review', 'supervisor_revision_pending'], true) && $project->supervisor_id) {
                NotificationService::send(
                    $project->supervisor_id,
                    'Review Required',
                    "\"{$project->title}\" was moved to {$toLabel} by {$actor->name} and needs your review.",
                    'info',
                    ['project_id' => $project->id]
                );
            }

            ActivityLogService::log(
                'update',
                'projects',
                "{$message} for {$project->title}. Reason: {$reason}",
                $actor->id,
                $project->id
            );
        });

        return $this->workflowService->loadProject($project->fresh());
    }

    // ---------------------------------------------------------------- reopen a phase

    /** What reopening would do, or why it can't, for the confirmation dialog. */
    public function reopenPreview(ProposalSession $session): array
    {
        $plan = $this->reopenPlan($session);

        return [
            'can_reopen' => $plan['blocked'] === null,
            'blocked_reason' => $plan['blocked'],
            'from_label' => $plan['from_label'],
            'to_label' => $plan['to_label'],
            'projects_affected' => $plan['projects']->count(),
        ];
    }

    public function reopenPreviousPhase(User $actor, ProposalSession $session): ProposalSession
    {
        if (! WorkflowSteps::canReopenPhase($actor)) {
            throw ValidationException::withMessages(['session' => ['You do not have permission to reopen a session phase.']]);
        }

        $this->assertSessionInScope($actor, $session);

        $plan = $this->reopenPlan($session);

        if ($plan['blocked'] !== null) {
            throw ValidationException::withMessages(['session' => [$plan['blocked']]]);
        }

        return DB::transaction(function () use ($actor, $session, $plan) {
            foreach ($plan['projects'] as $project) {
                $project->update($plan['project_updates']);
            }

            $session->update($plan['session_updates']);

            ActivityLogService::log(
                'update',
                'proposal_sessions',
                "Reopened {$session->name}: stepped back from {$plan['from_label']} to {$plan['to_label']}, {$plan['projects']->count()} project(s) moved back with it.",
                $actor->id
            );

            return $session->fresh();
        });
    }

    protected function reopenPlan(ProposalSession $session): array
    {
        $plan = ['blocked' => null, 'from_label' => null, 'to_label' => null, 'projects' => collect(), 'project_updates' => [], 'session_updates' => []];
        $label = fn (string $phase) => $this->sessionService->lifecycleLabel($phase);

        if ($session->phase_2_completed_at) {
            $plan['from_label'] = 'Completed';
            $plan['to_label'] = $label(ProposalSession::LIFECYCLE_PHASE_2);
            $plan['projects'] = Project::where('proposal_session_id', $session->id)
                ->where('current_phase', 'phase_2')
                ->where('status', 'completed')
                ->get();
            $plan['project_updates'] = ['status' => 'active'];
            $plan['session_updates'] = [
                'phase_2_completed_at' => null,
                'status' => 'active',
                'is_fully_locked' => false,
            ];
            $plan['blocked'] = $this->otherActiveSessionInLifecycle($session, ProposalSession::LIFECYCLE_PHASE_2);

            return $plan;
        }

        $steps = [
            ProposalSession::LIFECYCLE_PHASE_2 => [ProposalSession::LIFECYCLE_PHASE_1, 'phase_2', 'phase_1', ['phase_1_completed_at' => null]],
            ProposalSession::LIFECYCLE_PHASE_1 => [ProposalSession::LIFECYCLE_PROPOSAL_PHASE, 'phase_1', 'proposal', []],
        ];

        if (! isset($steps[$session->lifecycle_phase])) {
            $plan['blocked'] = 'The session is already in its first phase.';

            return $plan;
        }

        [$toLifecycle, $fromProjectPhase, $toProjectPhase, $extraSessionUpdates] = $steps[$session->lifecycle_phase];

        $plan['from_label'] = $label($session->lifecycle_phase);
        $plan['to_label'] = $label($toLifecycle);
        $plan['projects'] = Project::where('proposal_session_id', $session->id)
            ->where('current_phase', $fromProjectPhase)
            ->get();
        $plan['project_updates'] = ['current_phase' => $toProjectPhase];
        $plan['session_updates'] = array_merge(['lifecycle_phase' => $toLifecycle, 'is_fully_locked' => false], $extraSessionUpdates);

        $started = $plan['projects']->filter(fn (Project $project) => $this->phaseTransitionService->hasDeliverableStarted($project, $fromProjectPhase));

        if ($started->isNotEmpty()) {
            $plan['blocked'] = sprintf(
                '%d project(s) have already started %s work (for example "%s"), so the session can\'t go back.',
                $started->count(),
                FypPhases::label($fromProjectPhase),
                $started->first()->title
            );

            return $plan;
        }

        $plan['blocked'] = $this->otherActiveSessionInLifecycle($session, $toLifecycle);

        return $plan;
    }

    /** Only one session per program may be in each phase at a time. */
    protected function otherActiveSessionInLifecycle(ProposalSession $session, string $lifecycle): ?string
    {
        $query = ProposalSession::where('program_id', $session->program_id)
            ->where('id', '!=', $session->id)
            ->where('status', 'active')
            ->where('lifecycle_phase', $lifecycle);

        if ($lifecycle === ProposalSession::LIFECYCLE_PHASE_2) {
            $query->whereNull('phase_2_completed_at');
        }

        $other = $query->first();

        return $other
            ? "Another session for this program (\"{$other->name}\") is already in ".$this->sessionService->lifecycleLabel($lifecycle).'.'
            : null;
    }

    // ---------------------------------------------------------------- helpers

    protected function assertSessionInScope(User $actor, ProposalSession $session): void
    {
        if (! $this->programScope->canAccessProgram($actor, (int) $session->program_id)) {
            throw ValidationException::withMessages(['session' => ['This session is outside your programs.']]);
        }
    }

    /** @return Collection<int, Project> */
    protected function sessionProjects(ProposalSession $session, string $phase): Collection
    {
        return Project::where('proposal_session_id', $session->id)
            ->where('status', 'active')
            ->where('current_phase', $phase)
            ->get();
    }

    protected function stageOf(Project $project, string $phase): string
    {
        if (WorkflowSteps::phaseKey($phase) === 'proposal') {
            return $project->workflow_stage ?? 'draft';
        }

        return $project->phases()->where('phase', $phase)->value('workflow_stage') ?? 'draft';
    }

    protected function phaseRow(Project $project, string $phase): ProjectPhase
    {
        $row = $project->phases()->where('phase', $phase)->first();

        if (! $row) {
            throw ValidationException::withMessages(['phase' => [FypPhases::label($phase).' has not started for this project.']]);
        }

        return $row;
    }

    public function stageName(string $phase, string $stage): string
    {
        return match ($stage) {
            'supervisor_pending' => 'Supervisor Acceptance',
            'supervisor_revision_pending' => 'Supervisor Review of Revision',
            'revision_required' => 'Revision Required (with students)',
            'approved' => 'Approved',
            default => WorkflowSteps::phaseKey($phase) === 'proposal'
                ? FypProposal::stageLabel($stage)
                : FypProposal::deliverableStageLabel($stage),
        };
    }

    protected function describeChanges(array $before, array $after): string
    {
        $changes = [];

        foreach (WorkflowSteps::PHASES as $phase) {
            foreach (WorkflowSteps::STEPS as $step) {
                if (($before[$phase][$step] ?? true) !== ($after[$phase][$step] ?? true)) {
                    $changes[] = FypPhases::label($phase).' '.WorkflowSteps::STEP_LABELS[$step].' '.($after[$phase][$step] ? 'on' : 'off');
                }
            }
        }

        return $changes ? implode(', ', $changes).'.' : 'no step changed.';
    }
}

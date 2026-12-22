<?php

namespace App\Support;

use App\Models\Project;
use App\Models\ProposalSession;
use App\Models\User;
use App\Services\FypSettingsService;
use Illuminate\Validation\ValidationException;

/**
 * Which review steps a Proposal / Phase 1 / Phase 2 goes through, per session.
 *
 * Steps always run in this order; any can be switched off, but at least one of
 * Committee Final or Head Approval must stay on so something approves the work:
 *   supervisor      — supervisor review (phases) / supervisor review of a revised proposal
 *   evaluation      — committee assigns evaluators, evaluators review
 *   committee_final — committee final decision
 *   head_approval   — Committee Head (or anyone with "committee head approve") approves
 *
 * The proposal's own supervisor acceptance (supervisor_pending) is not a switchable
 * step: it is how the supervisor gets attached to the group.
 *
 * Resolution: session.workflow_config[phase] over the global default (Proposal
 * Settings → Workflow Defaults) over "everything on".
 */
class WorkflowSteps
{
    public const STEPS = ['supervisor', 'evaluation', 'committee_final', 'head_approval'];

    public const PHASES = ['proposal', 'phase_1', 'phase_2'];

    public const SETTINGS_KEY = 'workflow_defaults';

    public const STEP_LABELS = [
        'supervisor' => 'Supervisor review',
        'evaluation' => 'Committee & evaluator review',
        'committee_final' => 'Committee final decision',
        'head_approval' => 'Committee Head approval',
    ];

    /** Stage a project enters when it reaches a step from the step before it. */
    private const ENTRY_STAGE = [
        'evaluation' => 'committee_review',
        'committee_final' => 'committee_final',
        'head_approval' => 'committee_head_approval',
    ];

    public static function allOn(): array
    {
        return array_fill_keys(self::STEPS, true);
    }

    /** Global defaults for all three phases, as stored in Proposal Settings. */
    public static function defaults(): array
    {
        // Held in the container (fresh per request/test) so project lists don't query
        // the setting once per project.
        if (! app()->bound(self::CACHE_BINDING)) {
            app()->instance(self::CACHE_BINDING, self::fill(app(FypSettingsService::class)->get(self::SETTINGS_KEY, [])));
        }

        return app(self::CACHE_BINDING);
    }

    public static function saveDefaults(array $input): array
    {
        $config = self::validated($input);
        app(FypSettingsService::class)->set(self::SETTINGS_KEY, $config);
        app()->instance(self::CACHE_BINDING, $config);

        return $config;
    }

    private const CACHE_BINDING = 'fyp.workflow_defaults';

    /** Full three-phase config for a session (defaults where the session sets nothing). */
    public static function forSession(?ProposalSession $session): array
    {
        $defaults = self::defaults();

        if (! $session || ! is_array($session->workflow_config)) {
            return $defaults;
        }

        $config = [];

        foreach (self::PHASES as $phase) {
            $config[$phase] = array_merge(
                $defaults[$phase],
                self::onlySteps($session->workflow_config[$phase] ?? [])
            );
        }

        return $config;
    }

    public static function forPhase(?ProposalSession $session, string $phase): array
    {
        return self::forSession($session)[self::phaseKey($phase)];
    }

    public static function forProject(Project $project, ?string $phase = null): array
    {
        $phase ??= $project->current_phase ?? 'proposal';
        $session = $project->relationLoaded('proposalSession')
            ? $project->proposalSession
            : ($project->proposal_session_id ? ProposalSession::find($project->proposal_session_id) : null);

        return self::forPhase($session, $phase);
    }

    public static function enabled(Project $project, string $phase, string $step): bool
    {
        return (bool) (self::forProject($project, $phase)[$step] ?? true);
    }

    /**
     * The stage a project goes to once $afterStep is done (or skipped): the entry stage
     * of the next step that is on, or "approved" when no step is left.
     */
    public static function stageAfter(array $config, string $afterStep): string
    {
        $index = array_search($afterStep, self::STEPS, true);

        foreach (array_slice(self::STEPS, $index === false ? 0 : $index + 1) as $step) {
            if (($config[$step] ?? true) && isset(self::ENTRY_STAGE[$step])) {
                return self::ENTRY_STAGE[$step];
            }
        }

        return 'approved';
    }

    public static function stageAfterFor(Project $project, string $phase, string $afterStep): string
    {
        return self::stageAfter(self::forProject($project, $phase), $afterStep);
    }

    /** The switchable step a stage belongs to, or null for stages outside the steps. */
    public static function stepForStage(string $phase, string $stage): ?string
    {
        $isProposal = self::phaseKey($phase) === 'proposal';

        return match ($stage) {
            'supervisor_revision_pending' => 'supervisor',
            'supervisor_review' => $isProposal ? null : 'supervisor',
            'committee_review', 'evaluator_review' => 'evaluation',
            'committee_final' => 'committee_final',
            'committee_head_approval' => 'head_approval',
            default => null,
        };
    }

    /** Validate a three-phase config from a request; throws on a phase with no approver. */
    public static function validated(array $input): array
    {
        $config = self::fill($input);

        foreach ($config as $phase => $steps) {
            if (! $steps['committee_final'] && ! $steps['head_approval']) {
                throw ValidationException::withMessages([
                    "workflow.{$phase}" => [FypPhases::label($phase).': keep Committee final decision or Committee Head approval on, so someone approves the work.'],
                ]);
            }
        }

        return $config;
    }

    public static function canManage(?User $user): bool
    {
        return $user !== null && ($user->hasRole('fyp-committee-head') || $user->can('manage workflow'));
    }

    public static function canChangeStage(?User $user): bool
    {
        return $user !== null && ($user->hasRole('fyp-committee-head') || $user->can('change workflow stage'));
    }

    public static function canReopenPhase(?User $user): bool
    {
        return $user !== null && ($user->hasRole('fyp-committee-head') || $user->can('reopen session phase'));
    }

    /** Committee final decision: the committee roles, or anyone given "committee final review". */
    public static function canMakeCommitteeFinalDecision(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->hasAnyRole(FypProposal::settings()['committee_review_roles'] ?? [])
            || $user->can('committee final review');
    }

    /** Head approval: the Committee Head, or anyone given "committee head approve". */
    public static function canGiveHeadApproval(?User $user): bool
    {
        return $user !== null && ($user->hasRole('fyp-committee-head') || $user->can('committee head approve'));
    }

    public static function phaseKey(string $phase): string
    {
        return in_array($phase, ['phase_1', 'phase_2'], true) ? $phase : 'proposal';
    }

    private static function fill(array $input): array
    {
        $config = [];

        foreach (self::PHASES as $phase) {
            $config[$phase] = array_merge(self::allOn(), self::onlySteps($input[$phase] ?? []));
        }

        return $config;
    }

    private static function onlySteps($steps): array
    {
        if (! is_array($steps)) {
            return [];
        }

        $clean = [];

        foreach (self::STEPS as $step) {
            if (array_key_exists($step, $steps)) {
                $clean[$step] = filter_var($steps[$step], FILTER_VALIDATE_BOOLEAN);
            }
        }

        return $clean;
    }
}

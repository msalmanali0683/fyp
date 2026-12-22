<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProjectResource;
use App\Http\Resources\ProposalSessionResource;
use App\Models\Project;
use App\Models\ProposalSession;
use App\Services\ProgramScopeService;
use App\Services\ProposalSessionService;
use App\Services\WorkflowManagementService;
use App\Support\FypProposal;
use App\Support\WorkflowSteps;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Workflow steps (global defaults and per session), manual stage changes, and
 * reopening a session phase.
 */
class WorkflowController extends Controller
{
    use ApiResponse;

    public function __construct(
        private WorkflowManagementService $workflow,
        private ProgramScopeService $programScope,
        private ProposalSessionService $sessionService,
    ) {}

    public function defaults(Request $request): JsonResponse
    {
        if (! WorkflowSteps::canManage($request->user()) && ! FypProposal::canManageProposalSettings($request->user())) {
            return $this->error('Unauthorized.', 403);
        }

        return $this->success(array_merge($this->payload(WorkflowSteps::defaults()), [
            'can_manage' => WorkflowSteps::canManage($request->user()),
        ]));
    }

    public function updateDefaults(Request $request): JsonResponse
    {
        if (! WorkflowSteps::canManage($request->user())) {
            return $this->error('Unauthorized.', 403);
        }

        $validated = $request->validate(['workflow' => ['required', 'array']]);

        try {
            $config = WorkflowSteps::saveDefaults($validated['workflow']);
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 422, $e->errors());
        }

        return $this->success($this->payload($config), 'Workflow defaults saved. New sessions will start with these steps.');
    }

    public function showSession(Request $request, ProposalSession $proposalSession): JsonResponse
    {
        $user = $request->user();

        if (! $this->canViewSession($request, $proposalSession)) {
            return $this->error('Unauthorized.', 403);
        }

        return $this->success(array_merge($this->payload(WorkflowSteps::forSession($proposalSession)), [
            'can_manage' => WorkflowSteps::canManage($user),
            'can_reopen' => WorkflowSteps::canReopenPhase($user),
            'reopen' => $this->workflow->reopenPreview($proposalSession),
        ]));
    }

    public function previewSession(Request $request, ProposalSession $proposalSession): JsonResponse
    {
        if (! WorkflowSteps::canManage($request->user()) || ! $this->canViewSession($request, $proposalSession)) {
            return $this->error('Unauthorized.', 403);
        }

        $validated = $request->validate(['workflow' => ['required', 'array']]);

        try {
            $config = WorkflowSteps::validated($validated['workflow']);
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 422, $e->errors());
        }

        return $this->success(['affected' => $this->workflow->affectedBy($proposalSession, $config)]);
    }

    public function updateSession(Request $request, ProposalSession $proposalSession): JsonResponse
    {
        $validated = $request->validate(['workflow' => ['required', 'array']]);

        try {
            $result = $this->workflow->updateSessionConfig($request->user(), $proposalSession, $validated['workflow']);
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 422, $e->errors());
        }

        return $this->success(
            array_merge($this->payload($result['config']), ['moved' => $result['moved']]),
            $result['moved']
                ? "Workflow steps saved. {$result['moved']} project(s) moved on from switched-off steps."
                : 'Workflow steps saved.'
        );
    }

    public function reopenPhase(Request $request, ProposalSession $proposalSession): JsonResponse
    {
        try {
            $session = $this->workflow->reopenPreviousPhase($request->user(), $proposalSession);
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 422, $e->errors());
        }

        return $this->success(
            new ProposalSessionResource($session->load(['program.department', 'creator'])),
            'Session reopened at '.$this->sessionService->lifecycleLabel($session->lifecycle_phase).'.'
        );
    }

    public function changeStage(Request $request, Project $project): JsonResponse
    {
        $validated = $request->validate([
            'stage' => ['required', 'string', 'max:50'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        try {
            $project = $this->workflow->changeStage($request->user(), $project, $validated['stage'], trim($validated['reason']));
        } catch (ValidationException $e) {
            return $this->error($e->getMessage(), 422, $e->errors());
        }

        return $this->success(new ProjectResource($project), 'Stage changed.');
    }

    private function canViewSession(Request $request, ProposalSession $session): bool
    {
        $user = $request->user();

        $allowed = WorkflowSteps::canManage($user)
            || WorkflowSteps::canReopenPhase($user)
            || FypProposal::canManageProposalSessions($user);

        return $allowed && $this->programScope->canAccessProgram($user, (int) $session->program_id);
    }

    private function payload(array $config): array
    {
        return [
            'workflow' => $config,
            'steps' => collect(WorkflowSteps::STEPS)->map(fn ($step) => [
                'key' => $step,
                'label' => WorkflowSteps::STEP_LABELS[$step],
            ])->all(),
        ];
    }
}

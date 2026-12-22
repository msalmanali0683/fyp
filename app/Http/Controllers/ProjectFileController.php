<?php

namespace App\Http\Controllers;

use App\Models\ProjectPhase;
use App\Services\ProjectService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves private project documents (proposal PDFs, phase deliverables)
 * after checking the signed-in user may see the project. These files live
 * on the private disk, so this is the only way to reach them.
 *
 * It sits on the web (session) routes so a plain link or the PDF viewer
 * can open it with the user's normal login cookie.
 */
class ProjectFileController extends Controller
{
    public function __construct(private ProjectService $projectService) {}

    public function phaseAttachment(Request $request, ProjectPhase $projectPhase): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(401, 'Please sign in to view this file.');
        }

        $project = $projectPhase->project;

        if (! $project || ! $this->projectService->canAccessProject($user, $project)) {
            abort(403, 'You do not have access to this file.');
        }

        $path = $projectPhase->attachment;

        if (! $path) {
            abort(404, 'No file has been uploaded for this phase.');
        }

        $disk = $this->diskHolding($path);

        if (! $disk) {
            abort(404, 'The file is missing.');
        }

        return Storage::disk($disk)->response($path, $this->downloadName($projectPhase, $path), [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    /**
     * New uploads are on the private disk. Files uploaded before documents
     * became private may still be on the public disk until the move
     * migration has run, so fall back to it.
     */
    private function diskHolding(string $path): ?string
    {
        foreach ([config('fyp.proposal.document_disk', 'local'), 'public'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return $disk;
            }
        }

        return null;
    }

    private function downloadName(ProjectPhase $phase, string $path): string
    {
        $original = $phase->phase === 'proposal' ? (string) $phase->content : '';

        if ($original !== '' && Str::endsWith(Str::lower($original), '.pdf')) {
            return Str::ascii($original);
        }

        return basename($path);
    }
}

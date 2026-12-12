<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RepositoryProposalController extends Controller
{
    public function index(Project $project): JsonResponse
    {
        return response()->json(DB::table('project_repository_proposals as proposal')
            ->join('users', 'users.id', '=', 'proposal.user_id')->where('proposal.project_id', $project->id)
            ->orderByDesc('proposal.updated_at')->limit(50)
            ->get(['proposal.id', 'proposal.repository', 'proposal.branch', 'users.name as submitted_by']));
    }

    public function accept(Request $request, Project $project, int $proposal): JsonResponse
    {
        $query = DB::table('project_repository_proposals')->where('project_id', $project->id)->where('id', $proposal);
        $row = $query->first();
        abort_unless($row, 404);
        $request->merge(['repository' => $row->repository, 'branch' => $row->branch, 'client_visible' => false]);
        $response = app(ProjectRepositoryController::class)->update($request, $project);
        if ($response->isSuccessful()) $query->delete();

        return $response;
    }
}

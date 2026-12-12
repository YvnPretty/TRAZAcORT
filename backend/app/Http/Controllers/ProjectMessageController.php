<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\ProjectTracking as Tracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProjectMessageController extends Controller
{
    public function index(Request $request, int $project): JsonResponse
    {
        $this->project($request, $project);
        $rows = DB::table('project_messages')->where('project_id', $project)
            ->when($request->user()->role === 'cliente', fn ($q) => $q->where('visibility', 'shared'))
            ->orderByDesc('id')->limit(100)
            ->get(['id', 'author', 'author_role', 'visibility', 'body', 'created_at']);

        return response()->json($rows)->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, int $project): JsonResponse
    {
        $record = $this->project($request, $project);
        $user = $request->user();
        $client = $user->role === 'cliente';
        $data = $request->validate([
            'body' => ['required', 'string', 'max:1200'],
            'visibility' => [Rule::excludeIf($client), 'required', Rule::in(['internal', 'shared'])],
        ]);
        $row = DB::transaction(function () use ($data, $record, $user, $client) {
            $row = [
                'project_id' => $record->id, 'user_id' => $user->id,
                'author' => $user->name, 'author_role' => $user->role,
                'visibility' => $client ? 'shared' : $data['visibility'],
                'body' => $data['body'], 'created_at' => now(),
            ];
            $row['id'] = DB::table('project_messages')->insertGetId($row);
            Tracking::event($record, $user, 'message.created', [
                'id' => $row['id'], 'visibility' => $row['visibility'],
            ]);

            unset($row['user_id'], $row['project_id']);

            return $row;
        });

        return response()->json($row, 201);
    }

    private function project(Request $request, int $project): Project
    {
        $query = Project::whereKey($project);
        if ($request->user()->role === 'cliente') {
            abort_if($request->user()->customer_id === null, 404);
            $query->where('customer_id', $request->user()->customer_id)
                ->whereHas('customer', fn ($q) => $q->where('active', true));
        }

        return $query->firstOrFail();
    }
}

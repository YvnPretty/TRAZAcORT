<?php

namespace App\Http\Controllers;

use App\Support\ProjectAccess;
use App\Support\ProjectReferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

final class ReferenceController extends Controller
{
    private function scope(Request $request, string $scope, int $id, bool $writing = false): array
    {
        $actor = $request->user();
        $projectId = $scope === 'projects' ? $id : null;
        $requestId = null;
        if ($scope === 'requests') {
            $row = DB::table('project_requests')->where('id', $id)->when($writing, fn ($q) => $q->lockForUpdate())->first();
            abort_unless($row && DB::table('customers')->where('id', $row->customer_id)->where('active', true)->exists(), 404);
            if ($actor->role === 'cliente') {
                abort_unless($row->client_id === $actor->id && $row->customer_id === $actor->customer_id, 404);
            } elseif ($actor->role === 'gestor' && ($row->instant_key !== null || $row->delivery_manager_id || in_array($row->status, ['accepted', 'assigned', 'started'], true))) {
                abort_unless((int) ($row->instant_key !== null ? $row->manager_id : $row->delivery_manager_id) === $actor->id, 404);
            } elseif (! in_array($actor->role, ['administrador', 'gestor'], true)) {
                abort_unless($row->estimator_id === $actor->id, 404);
            }
            $requestId = $id;
            $projectId = $row->project_id;
        }
        if ($projectId) {
            $project = ProjectAccess::allowed($actor)->whereKey($projectId)->when($writing, fn ($q) => $q->lockForUpdate())->firstOrFail();
            $customer = $project->customer_id;
        } else {
            $customer = $row->customer_id;
        }
        $query = DB::table('project_references')->where('customer_id', $customer)->where($projectId ? 'project_id' : 'request_id', $projectId ?? $requestId);
        if ($actor->role === 'cliente') {
            $query->where('author_id', $actor->id);
        }

        return [$query, $requestId, $projectId];
    }

    public function index(Request $request, string $scope, int $id): JsonResponse
    {
        [$query] = $this->scope($request, $scope, $id);

        return response()->json(['items' => $query->orderByDesc('id')->get(['id', 'name', 'kind', 'bytes', 'created_at'])])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, string $scope, int $id): JsonResponse
    {
        return DB::transaction(function () use ($request, $scope, $id) {
            [, $requestId,$projectId] = $this->scope($request, $scope, $id, true);
            ProjectReferences::append($request, $requestId, $projectId);

            return $this->index($request, $scope, $id)->setStatusCode(201);
        });
    }

    public function file(Request $request, string $scope, int $id, int $file): Response
    {
        [$query] = $this->scope($request, $scope, $id);
        $item = $query->where('id', $file)->whereIn('kind', array_keys(ProjectReferences::TYPES))->firstOrFail();
        $inline = $request->boolean('preview') && $item->kind !== 'pptx';

        return response(base64_decode($item->payload, true), 200, [
            'Content-Type' => ProjectReferences::TYPES[$item->kind],
            'Content-Disposition' => HeaderUtils::makeDisposition($inline ? 'inline' : 'attachment',$item->name,'referencia.'.$item->kind),
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'self'",
        ]);
    }
}

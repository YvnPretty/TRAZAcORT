<?php

namespace App\Http\Controllers;

use App\Support\ProjectAccess;
use App\Support\CollaboratorWork;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientPortalController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $staff = in_array($user->role, ['colaborador', 'usuario'], true);
        $fields = ['id', 'name', 'status', 'start_date', 'delivery_date'];
        $projects = ProjectAccess::allowed($user)->latest()->get($staff ? [...$fields, 'demo_manager_id'] : $fields);
        $work = $staff ? ['work' => [
            'projects' => CollaboratorWork::active($user->id, $projects),
            'pending' => CollaboratorWork::pending($user->id),
        ]] : [];

        return response()->json(['projects' => $projects->makeHidden('demo_manager_id')] + $work)
            ->header('Cache-Control', 'private, no-store');
    }
}

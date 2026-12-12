<?php

namespace App\Http\Controllers;

use App\Support\ProjectAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientPortalController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $projects = ProjectAccess::allowed($request->user())
            ->latest()->get(['id', 'name', 'status', 'start_date', 'delivery_date']);

        return response()->json(['projects' => $projects])->header('Cache-Control', 'no-store');
    }
}

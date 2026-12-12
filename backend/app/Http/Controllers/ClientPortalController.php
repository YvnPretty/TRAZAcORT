<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientPortalController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $customerId = $request->user()->customer_id;
        $projects = $customerId === null ? [] : Project::query()
            ->where('customer_id', $customerId)
            ->whereHas('customer', fn ($query) => $query->where('active', true))
            ->latest()->get(['id', 'name', 'status', 'start_date', 'delivery_date']);

        return response()->json(['projects' => $projects])->header('Cache-Control', 'no-store');
    }
}

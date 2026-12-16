<?php

namespace App\Http\Controllers;

use App\Support\RequestCompensation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PendingCompensationController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json(['payments' => RequestCompensation::pendingFor($request->user()->id)])
            ->header('Cache-Control', 'private, no-store');
    }
}

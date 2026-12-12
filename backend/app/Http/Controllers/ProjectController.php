<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProjectController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): JsonResponse
    {
        return response()->json(Project::with('customer')->latest()->get());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => ['required', Rule::exists('customers', 'id')->where('active', true)],
            'name' => ['required', 'string', 'max:255'],
            'responsible' => ['nullable', 'string', 'max:255'],
            'technologies' => ['nullable', 'string', 'max:255'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'delivery_date' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['required', 'in:planning,active,paused,completed,cancelled'],
        ]);

        $this->verifyDates($validated);
        $project = Project::create($validated);

        return response()->json($project->load('customer'), 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Project $project): JsonResponse
    {
        return response()->json($project->load('customer'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Project $project): JsonResponse
    {
        if ((string) $request->input('customer_id') === (string) $project->customer_id) {
            $request->offsetUnset('customer_id');
        }
        $validated = $request->validate([
            'customer_id' => ['sometimes', 'required', Rule::exists('customers', 'id')->where('active', true)],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'responsible' => ['nullable', 'string', 'max:255'],
            'technologies' => ['nullable', 'string', 'max:255'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'delivery_date' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['sometimes', 'required', 'in:planning,active,paused,completed,cancelled'],
        ]);

        $this->verifyDates($validated + [
            'start_date' => $project->getRawOriginal('start_date'),
            'delivery_date' => $project->getRawOriginal('delivery_date'),
        ]);
        $project->update($validated);

        return response()->json($project->load('customer'));
    }

    private function verifyDates(array $dates): void
    {
        $start = $dates['start_date'] ?? null;
        $delivery = $dates['delivery_date'] ?? null;
        if ($start && $delivery && $delivery < $start) {
            throw ValidationException::withMessages(['delivery_date' => 'La entrega no puede ser anterior al inicio.']);
        }
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\ProjectAccess;
use App\Support\ProjectTracking as Tracking;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProjectController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(ProjectAccess::allowed($request->user())->with('customer')->latest()->get());
    }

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
        $project = DB::transaction(function () use ($request, $validated) {
            $record = Project::create($validated);
            Tracking::event($record, $request->user(), 'project.created', $record->only(Tracking::PROJECT_FIELDS));

            return $record;
        });

        return response()->json($project->load('customer'), 201);
    }

    public function show(Project $project): JsonResponse
    {
        return response()->json($project->load('customer'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Project $project): JsonResponse
    {
        abort_if(($project->demo_manager_id !== null || $project->delivery_manager_id !== null) && $request->has('customer_id')
            && (int) $request->input('customer_id') !== $project->customer_id, 409, 'No se puede reasignar el cliente de este proyecto.');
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

        if ($project->demo_manager_id !== null && isset($validated['name']) && ! str_ends_with($validated['name'], ' · Prueba')) {
            $validated['name'] = mb_substr($validated['name'], 0, 245).' · Prueba';
        }
        $project = DB::transaction(function () use ($project, $request, $validated) {
            $record = Project::query()->lockForUpdate()->findOrFail($project->id);
            $this->verifyDates($validated + [
                'start_date' => $record->getRawOriginal('start_date'),
                'delivery_date' => $record->getRawOriginal('delivery_date'),
            ]);
            $before = $record->only(Tracking::PROJECT_FIELDS);
            $record->update($validated);
            if ($record->wasChanged(Tracking::PROJECT_FIELDS)) {
                Tracking::event($record, $request->user(), 'project.updated',
                    $record->only(Tracking::PROJECT_FIELDS), $before);
            }

            return $record;
        });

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

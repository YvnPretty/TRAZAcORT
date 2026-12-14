<?php

namespace App\Http\Controllers;

use App\Support\ProjectIntake;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProjectIntakeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $admin = $request->user()->role === 'administrador';
        $rows = DB::table('project_requests as r')->select('r.*');
        if ($admin) {
            $rows->join('customers as c', 'c.id', '=', 'r.customer_id')->addSelect('c.name as customer_name');
        } else {
            $rows->where('r.customer_id', ProjectIntake::customer($request->user()));
        }

        return response()->json($rows->orderByDesc('r.id')->paginate(20))->header('Cache-Control', 'no-store');
    }

    public function store(Request $request): JsonResponse
    {
        $customer = ProjectIntake::customer($request->user());
        $data = $request->validate([
            'title' => 'required|string|max:160', 'description' => 'required|string|max:4000',
            'desired_delivery' => 'nullable|date_format:Y-m-d|after_or_equal:today',
            'budget_cents' => 'nullable|integer|min:0|max:99999999999',
        ]);
        $id = DB::table('project_requests')->insertGetId($data + [
            'customer_id' => $customer, 'requested_by' => $request->user()->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return response()->json(['id' => $id], 201);
    }

    public function quote(Request $request, int $intake): JsonResponse
    {
        $data = $request->validate([
            'scope' => 'required|string|max:4000',
            'quote_cents' => 'required|integer|min:1|max:99999999999',
            'advance_cents' => 'required|integer|min:0|lte:quote_cents',
            'payment_terms' => 'required|string|max:2000',
        ]);
        DB::transaction(function () use ($request, $intake, $data): void {
            $row = ProjectIntake::locked($intake);
            abort_unless(in_array($row->status, ['pending', 'revision'], true), 409, 'Esta solicitud ya tiene una cotización pendiente o aceptada.');
            DB::table('project_requests')->where('id', $intake)->update($data + [
                'status' => 'quoted', 'quote_version' => $row->quote_version + 1,
                'quoted_by' => $request->user()->id, 'updated_at' => now(),
            ]);
        });

        return response()->json(['status' => 'quoted']);
    }

    public function decide(Request $request, int $intake): JsonResponse
    {
        $user = $request->user();
        $customer = ProjectIntake::customer($user);
        $data = $request->validate([
            'decision' => 'required|in:accept,revise',
            'quote_version' => 'required|integer|min:1',
            'notes' => 'required_if:decision,revise|nullable|string|max:2000',
        ]);
        $result = DB::transaction(function () use ($user, $customer, $intake, $data): array {
            $row = ProjectIntake::locked($intake, $customer);
            abort_unless($row->status === 'quoted' && (int) $row->quote_version === (int) $data['quote_version'],
                409, 'La cotización cambió. Actualiza la solicitud antes de responder.');
            if ($data['decision'] === 'accept') {
                return ProjectIntake::accept($row, $user);
            }
            DB::table('project_requests')->where('id', $row->id)->update([
                'status' => 'revision', 'revision_notes' => $data['notes'], 'updated_at' => now(),
            ]);

            return ['status' => 'revision'];
        });

        return response()->json($result);
    }
}

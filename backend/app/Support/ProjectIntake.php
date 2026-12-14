<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProjectIntake
{
    public static function customer(User $user): int
    {
        abort_unless($user->customer_id && DB::table('customers')->where('id', $user->customer_id)->where('active', true)->exists(),
            403, 'Pide al administrador que vincule tu cuenta a un cliente activo.');

        return (int) $user->customer_id;
    }

    public static function locked(int $id, ?int $customer = null): object
    {
        return DB::table('project_requests')->where('id', $id)
            ->when($customer !== null, fn ($q) => $q->where('customer_id', $customer))
            ->lockForUpdate()->firstOrFail();
    }

    public static function accept(object $row, User $user): array
    {
        $project = Project::create([
            'name' => $row->title, 'customer_id' => $row->customer_id, 'status' => 'planning',
        ]);
        DB::table('project_requests')->where('id', $row->id)->update([
            'status' => 'accepted', 'project_id' => $project->id, 'updated_at' => now(),
        ]);
        ProjectTracking::event($project, $user, 'quote.accepted', [
            'request_id' => $row->id, 'version' => $row->quote_version, 'currency' => 'MXN',
            'total_cents' => $row->quote_cents, 'advance_cents' => $row->advance_cents,
            'scope' => $row->scope, 'payment_terms' => $row->payment_terms, 'quoted_by' => $row->quoted_by,
        ]);

        return ['status' => 'accepted', 'project_id' => $project->id];
    }
}

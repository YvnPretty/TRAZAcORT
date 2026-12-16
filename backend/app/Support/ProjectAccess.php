<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class ProjectAccess
{
    public static function allowed(User $user): Builder
    {
        $projects = Project::query();
        return match ($user->role) {
            'administrador', 'auditor' => $projects,
            'gestor' => $projects->where(fn ($q) => $q->whereNull('demo_manager_id')->orWhere('demo_manager_id', $user->id))
                ->where(fn ($q) => $q->whereNull('delivery_manager_id')->orWhere('delivery_manager_id', $user->id)),
            'cliente' => $projects->whereNotNull('customer_id')->where('customer_id', $user->customer_id)
                ->whereHas('customer', fn ($q) => $q->where('active', true))
                ->where(fn ($q) => $q->whereNull('demo_manager_id')->orWhereExists(fn ($request) => $request
                    ->selectRaw('1')->from('project_requests')->whereColumn('project_requests.project_id', 'projects.id')
                    ->where('client_id', $user->id))),
            'colaborador', 'usuario' => $projects->whereIn('projects.id', fn ($q) =>
                $q->select('project_id')->from('project_members')->where('user_id', $user->id)),
            default => $projects->whereRaw('1 = 0'),
        };
    }

    public static function verify(User $user, int $id): void
    {
        abort_unless(self::allowed($user)->whereKey($id)->exists(), 404);
    }

    public static function repository(User $user, int $id): ?object
    {
        self::verify($user, $id);
        $row = \Illuminate\Support\Facades\DB::table('project_repositories')->where('project_id', $id)
            ->when($user->role === 'cliente', fn ($q) => $q->where('client_visible', true))
            ->first(['repository', 'branch', 'client_visible']);
        if ($row) $row->client_visible = (bool) $row->client_visible;

        return $row;
    }
}

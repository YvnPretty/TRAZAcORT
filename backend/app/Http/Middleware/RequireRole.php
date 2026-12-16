<?php

namespace App\Http\Middleware;

use App\Models\Project;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        abort_unless($user && $user->active && in_array($user->role, $roles, true), 403, 'Tu perfil no permite esta operación.');

        $project = $request->route('project');
        if ($user->role === 'gestor' && $project instanceof Project && ($project->delivery_manager_id ?? $project->demo_manager_id) !== null) {
            abort_unless((int) ($project->delivery_manager_id ?? $project->demo_manager_id) === $user->id, 404);
        }

        return $next($request);
    }
}

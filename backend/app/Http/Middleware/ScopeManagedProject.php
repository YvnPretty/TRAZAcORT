<?php

namespace App\Http\Middleware;

use App\Support\ProjectAccess;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ScopeManagedProject
{
    public function handle(Request $request, Closure $next): Response
    {
        $project = $request->route('project');
        if ($request->user()->role === 'gestor' && $project !== null) {
            ProjectAccess::verify($request->user(), (int) ($project instanceof Model ? $project->getKey() : $project));
        }

        return $next($request);
    }
}

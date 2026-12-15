<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class TrialProjectStart
{
    public static function create(object $row, User $manager): int
    {
        $quote = DB::table('project_quotes')->where('request_id', $row->id)->where('status', 'accepted')->latest('version')->first();
        abort_unless($quote, 409);
        $team = json_decode($row->team ?? '[]', true, flags: JSON_THROW_ON_ERROR);
        self::checkTeam($team);
        $project = new Project([
            'name' => $row->title.' · Prueba', 'customer_id' => $row->customer_id,
            'responsible' => $manager->name, 'status' => 'active', 'start_date' => today(),
            'delivery_date' => $quote->delivery_on >= today()->toDateString() ? $quote->delivery_on : null,
        ]);
        $project->demo_manager_id = $manager->id;
        $project->save();

        DB::table('project_references')->where('request_id', $row->id)->update(['project_id' => $project->id]);
        ProjectTracking::event($project, $manager, 'trial.started', [
            'request_id' => $row->id, 'manager_id' => $manager->id, 'manager_assigned_by' => $row->trial_manager_assigned_by,
            'payment' => 'simulated', 'charged' => false,
        ]);
        foreach ($team as $id) {
            DB::table('project_members')->insert(['project_id' => $project->id, 'user_id' => $id, 'created_at' => now()]);
            ProjectTracking::event($project, $manager, 'team.assigned', ['user_id' => $id, 'assigned_by' => $manager->id]);
        }
        $stage = DB::table('project_milestones')->insertGetId([
            'project_id' => $project->id, 'title' => 'Planeación del proyecto', 'status' => 'planning',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        ProjectTracking::event($project, $manager, 'milestone.created', ['id' => $stage, 'title' => 'Planeación del proyecto']);

        return $project->id;
    }

    public static function checkTeam(array $ids): void
    {
        $active = User::whereIn('id', $ids)->whereIn('role', ['usuario', 'colaborador'])->where('active', true)->lockForUpdate()->pluck('id');
        abort_unless(count($ids) > 0 && count($ids) === $active->count(), 422, 'Selecciona integrantes activos con perfil de equipo.');
    }
}

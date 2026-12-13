<?php

namespace App\Support;

use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class AuditFilters
{
    private const KEYS = ['from', 'to', 'actor', 'action'];

    private function __construct(private readonly array $values) {}

    public static function from(Request $request): self
    {
        $query = $request->only(self::KEYS);
        $fields = Validator::make($query, [
            'from' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'to' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:9999-12-30',
                ...(!empty($query['from']) ? ['after_or_equal:from'] : [])],
            'actor' => ['nullable', 'string', 'max:255'],
            'action' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9_.-]+$/D'],
        ], attributes: ['from' => 'desde', 'to' => 'hasta', 'actor' => 'responsable', 'action' => 'tipo de evento'])->validate();

        return new self(array_filter($fields, fn ($value) => $value !== null && $value !== ''));
    }

    public function values(): array
    {
        return $this->values;
    }

    public function events(Project $project): Builder
    {
        $query = self::base($project);
        if (isset($this->values['from'])) $query->where('created_at', '>=', $this->values['from'].' 00:00:00');
        if (isset($this->values['to'])) {
            $nextDay = CarbonImmutable::parse($this->values['to'], 'UTC')->addDay()->toDateString();
            $query->where('created_at', '<', $nextDay.' 00:00:00');
        }
        foreach (['actor', 'action'] as $key) {
            if (isset($this->values[$key])) $query->where($key, $this->values[$key]);
        }

        return $query->orderByDesc('id');
    }

    public static function options(Project $project): array
    {
        return [
            'actors' => self::base($project)->distinct()->orderBy('actor')->pluck('actor'),
            'actions' => self::base($project)->distinct()->orderBy('action')->pluck('action')->map(
                fn ($action) => ['value' => $action, 'label' => AuditRows::actionLabel($action, $action)]
            ),
        ];
    }

    private static function base(Project $project): Builder
    {
        return DB::table('project_events')->where('project_id', $project->id);
    }
}

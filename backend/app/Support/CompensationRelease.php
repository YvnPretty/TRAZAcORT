<?php

namespace App\Support;

use App\Models\Project;
use Brick\Math\BigInteger;
use Illuminate\Support\Facades\DB;

final class CompensationRelease
{
    public static function forProject(Project $project, ?int $agreedPrice = null): self
    {
        $collected = DB::table('project_movements')->selectRaw('COALESCE(SUM(mxn_cents), 0)')
            ->whereColumn('project_id', 'projects.id')->whereNull('voided_at')
            ->whereIn('kind', ['advance', 'payment']);
        $row = DB::table('projects')->where('id', $project->id)->select('price_cents')
            ->selectSub($collected, 'collected_cents')->first();

        return new self($agreedPrice ?? (int) $row->price_cents, $row->collected_cents);
    }

    private function __construct(private int $price, private int|string $collected) {}

    public function amounts(int $agreed, bool $paid): array
    {
        $collected = BigInteger::of($this->collected);
        $released = $this->price < 1 || $collected->isNegativeOrZero() ? 0
            : ($collected->isGreaterThanOrEqualTo($this->price) ? $agreed
                : $collected->multipliedBy($agreed)->quotient($this->price)->toInt());

        return [
            'released_cents' => $released,
            'available_cents' => $paid ? 0 : $released,
            'unreleased_cents' => $paid ? 0 : $agreed - $released,
            'awaiting_contract_price' => !$paid && $this->price < 1,
        ];
    }
}

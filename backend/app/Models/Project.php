<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Project extends Model
{
    protected $fillable = [
        'customer_id',
        'name',
        'responsible',
        'technologies',
        'start_date',
        'delivery_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'delivery_date' => 'date',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}

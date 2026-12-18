<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StepTool extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['default_parameters' => 'array', 'parameter_schema' => 'array', 'enabled' => 'boolean'];
    }

    public function step(): BelongsTo
    {
        return $this->belongsTo(Step::class);
    }
}

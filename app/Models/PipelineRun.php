<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PipelineRun extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime', 'cancel_requested_at' => 'datetime'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(PipelineBranch::class, 'pipeline_branch_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(PipelineStepRun::class)->orderBy('id');
    }
}

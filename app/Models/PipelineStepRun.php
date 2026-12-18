<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PipelineStepRun extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['parameters' => 'array', 'input_artefacts' => 'array', 'commands' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PipelineRun::class, 'pipeline_run_id');
    }

    public function step(): BelongsTo
    {
        return $this->belongsTo(Step::class);
    }

    public function outputs(): HasMany
    {
        return $this->hasMany(PipelineStepOutput::class);
    }
}

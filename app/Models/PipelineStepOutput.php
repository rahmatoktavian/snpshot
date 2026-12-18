<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PipelineStepOutput extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer'];
    }

    protected $table = 'pipeline_step_output';

    public function stepRun(): BelongsTo
    {
        return $this->belongsTo(PipelineStepRun::class, 'pipeline_step_run_id');
    }
}

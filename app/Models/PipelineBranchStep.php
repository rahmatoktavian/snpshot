<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PipelineBranchStep extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'parameters' => 'array', 'position' => 'integer'];
    }

    public function tool(): BelongsTo
    {
        return $this->belongsTo(StepTool::class, 'step_tool_id');
    }

    public function step(): BelongsTo
    {
        return $this->belongsTo(Step::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(PipelineBranch::class, 'pipeline_branch_id');
    }
}

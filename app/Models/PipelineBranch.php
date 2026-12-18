<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PipelineBranch extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [];
    }

    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(Pipeline::class);
    }

    public function steps(): HasMany
    {
        return $this->hasMany(PipelineBranchStep::class)->orderBy('position');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(PipelineRun::class)->latest('id');
    }

    public function latestRun(): HasOne
    {
        return $this->hasOne(PipelineRun::class)->latestOfMany();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_branch_id');
    }
}

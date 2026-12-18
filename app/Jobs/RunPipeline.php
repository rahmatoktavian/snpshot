<?php

namespace App\Jobs;

use App\Models\PipelineRun;
use App\Services\PipelineRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RunPipeline implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 172800;

    public bool $failOnTimeout = true;

    public function __construct(public int $runId) {}

    public function handle(PipelineRunner $runner): void
    {
        $runner->run($this->runId);
    }

    public function failed(?\Throwable $exception): void
    {
        $run = PipelineRun::find($this->runId);
        if ($run && in_array($run->status, ['queued', 'running'])) {
            $run->steps()->whereIn('status', ['pending', 'running'])->update(['status' => 'failed', 'finished_at' => now(), 'error' => 'Worker berhenti.']);
            $run->update(['status' => 'failed', 'finished_at' => now(), 'error' => $exception?->getMessage() ?? 'Worker berhenti.']);
        }
    }
}

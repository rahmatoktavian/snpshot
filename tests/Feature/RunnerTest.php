<?php

namespace Tests\Feature;

use App\Models\PipelineRun;
use App\Models\Step;
use App\Models\StepTool;
use App\Models\User;
use App\Services\CommandRunner;
use App\Services\PipelineManager;
use App\Services\PipelineRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\TestCase;

class RunnerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['snpshot.admin_password' => 'test-password', 'snpshot.java' => PHP_BINARY]);
        Storage::fake('pipelines');
        $this->seed();
        Queue::fake();
    }

    private function runRecord(?int $trimmingQuality = null): PipelineRun
    {
        $steps = Step::with('tools')->orderBy('position')->get()->map(function ($s) use ($trimmingQuality) {
            $tool = $s->key === 'alignment' ? $s->tools->firstWhere('key', 'bwa') : $s->tools->first();
            $parameters = $tool->default_parameters;
            $enabled = in_array($s->key, ['alignment', 'binary_alignment', 'calling']);
            if ($s->key === 'trimming' && $trimmingQuality !== null) {
                $parameters['quality'] = $trimmingQuality;
                $enabled = true;
            }
            if ($s->key === 'qc') {
                $enabled = $trimmingQuality === null;
            }

            return ['step_id' => $s->id, 'step_tool_id' => $tool->id, 'enabled' => $enabled, 'parameters' => $parameters];
        })->all();
        StepTool::query()->update(['executable' => PHP_BINARY, 'version' => 'test']);
        $pipeline = app(PipelineManager::class)->create(User::first()->id, ['name' => 'Runner test', 'organism' => 'Escherichia coli', 'steps' => $steps], ['read1' => UploadedFile::fake()->createWithContent('read.fastq', "@r1\nACGT\n+\nIIII\n"), 'reference' => UploadedFile::fake()->createWithContent('ref.fasta', ">chr\nACGT\n")]);

        return app(PipelineManager::class)->enqueue($pipeline->branches()->first());
    }

    public function test_failed_process_is_recorded_with_log_and_downstream_steps_do_not_run(): void
    {
        $run = $this->runRecord();
        app(PipelineRunner::class)->run($run->id);
        $run->refresh();
        $this->assertSame('failed', $run->status);
        $this->assertNotNull($run->finished_at);
        $this->assertSame('failed', $run->steps()->first()->status);
        $this->assertGreaterThan(0, $run->steps()->first()->exit_code);
        $this->assertTrue($run->steps()->first()->outputs()->where('kind', 'log')->exists());
        $this->assertFalse($run->steps()->where('status', 'pending')->exists());
        $count = $run->steps()->first()->outputs()->count();
        app(PipelineRunner::class)->run($run->id);
        $this->assertSame($count, $run->steps()->first()->outputs()->count());
    }

    public function test_cancelled_queued_run_never_launches_process(): void
    {
        $run = $this->runRecord();
        $run->update(['cancel_requested_at' => now()]);
        app(PipelineRunner::class)->run($run->id);
        $this->assertSame('cancelled', $run->fresh()->status);
        $this->assertDatabaseCount('pipeline_step_output', 0);
    }

    public function test_fastqc_uses_the_snapshotted_java_and_requires_reports(): void
    {
        $run = $this->runRecord();
        $this->mock(CommandRunner::class, function (MockInterface $mock) {
            $mock->shouldReceive('run')->once()->andReturnUsing(function (array $args): void {
                $this->assertSame(['--java', PHP_BINARY], array_slice($args, 1, 2));
            });
        });

        app(PipelineRunner::class)->run($run->id);

        $this->assertSame('failed', $run->fresh()->status);
        $this->assertStringContainsString('FastQC tidak menghasilkan laporan', $run->fresh()->error);
    }

    public function test_zero_trimming_quality_omits_sliding_window_and_empty_output_stops_the_run(): void
    {
        $this->mock(CommandRunner::class, function (MockInterface $mock) {
            $mock->shouldReceive('run')->once()->andReturnUsing(function (array $args, string $directory): void {
                $this->assertFalse(collect($args)->contains(fn ($arg) => str_starts_with($arg, 'SLIDINGWINDOW:')));
                $this->assertContains('MINLEN:36', $args);
                file_put_contents($directory.'/trimmed_R1.fastq.gz', gzencode(''));
                file_put_contents($directory.'/commands.log', 'No reads survived');
            });
        });
        $run = $this->runRecord(trimmingQuality: 0);

        app(PipelineRunner::class)->run($run->id);

        $steps = $run->fresh()->steps;
        $this->assertSame('failed', $steps[1]->status);
        $this->assertStringContainsString('Trimming tidak menyisakan reads', $steps[1]->error);
        $this->assertTrue($steps[1]->outputs()->where('kind', 'log')->exists());
        $this->assertSame('skipped', $steps[2]->status);
    }

    public function test_modified_input_is_detected_before_execution(): void
    {
        $run = $this->runRecord();
        Storage::disk('pipelines')->put($run->snapshot['inputs']['read1']['path'], 'modified');
        app(PipelineRunner::class)->run($run->id);
        $this->assertSame('failed', $run->fresh()->status);
        $this->assertStringContainsString('Checksum', $run->fresh()->error);
        $this->assertDatabaseCount('pipeline_step_output', 0);
    }
}

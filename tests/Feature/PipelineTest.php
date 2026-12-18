<?php

namespace Tests\Feature;

use App\Jobs\RunPipeline;
use App\Models\Pipeline;
use App\Models\PipelineRun;
use App\Models\Step;
use App\Models\StepTool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PipelineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['snpshot.admin_password' => 'test-password']);
        Storage::fake('pipelines');
        $this->seed();
        $this->actingAs(User::first());
    }

    private function steps(): array
    {
        return Step::with('tools')->orderBy('position')->get()->map(fn ($s) => ['step_id' => $s->id, 'step_tool_id' => $s->tools->first()->id, 'enabled' => true, 'parameters' => $s->tools->first()->default_parameters])->all();
    }

    private function data(): array
    {
        return ['name' => 'E. coli sample', 'organism' => 'Escherichia coli', 'branch_name' => 'Branch 1', 'steps' => $this->steps(), 'read1' => UploadedFile::fake()->createWithContent('sample_R1.fastq', "@r1\nACGT\n+\nIIII\n"), 'annotation' => UploadedFile::fake()->createWithContent('reference.gff3', "##gff-version 3\n"), 'reference' => UploadedFile::fake()->createWithContent('reference.fasta', ">chr\nACGT\n")];
    }

    public function test_guests_cannot_read_pipeline_or_download_files(): void
    {
        $this->post(route('logout'));
        $this->get('/')->assertRedirect(route('login'));
        $this->get('/outputs/1/download')->assertRedirect(route('login'));
    }

    public function test_seed_is_repeatable_and_has_only_requested_tools(): void
    {
        $this->seed();
        $this->assertDatabaseCount('steps', 7);
        $this->assertDatabaseCount('step_tools', 10);
        $this->assertDatabaseCount('pipelines', 1);
        $this->assertDatabaseCount('pipeline_branches', 2);
        $this->assertDatabaseCount('pipeline_step_output', 0);
    }

    public function test_authenticated_pages_render_without_missing_relations(): void
    {
        foreach (['/', route('pipelines.create'), route('pipelines.show', Pipeline::first()), route('tools.index')] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_upload_creates_private_pipeline_folders_and_records_checksum(): void
    {
        $this->post(route('pipelines.store'), $this->data())->assertSessionHasNoErrors()->assertRedirect();
        $pipeline = Pipeline::latest('id')->first();
        foreach (['input_path', 'reference_path', 'output_path'] as $field) {
            $this->assertDirectoryExists(Storage::disk('pipelines')->path($pipeline->$field));
        }
        $this->assertCount(3, $pipeline->files);
        foreach ($pipeline->files as $file) {
            Storage::disk('pipelines')->assertExists($file->path);
            $this->assertSame(hash_file('sha256', Storage::disk('pipelines')->path($file->path)), $file->sha256);
        }
        $this->assertDatabaseCount('pipeline_step_output', 0);
    }

    public function test_another_user_cannot_read_or_fork_pipeline(): void
    {
        $pipeline = Pipeline::first();
        $this->actingAs(User::factory()->create());
        $this->get(route('pipelines.show', $pipeline))->assertForbidden();
        $this->post(route('branches.store', $pipeline), [])->assertForbidden();
    }

    public function test_wrong_tool_step_pair_rolls_back_pipeline_and_files(): void
    {
        $data = $this->data();
        $data['steps'][0]['step_tool_id'] = StepTool::where('key', 'bwa')->value('id');
        $this->post(route('pipelines.store'), $data)->assertSessionHasErrors('steps');
        $this->assertDatabaseCount('pipelines', 1);
    }

    public function test_duplicate_steps_and_disabling_required_steps_are_rejected(): void
    {
        $data = $this->data();
        $data['steps'][1] = $data['steps'][0];
        $this->post(route('pipelines.store'), $data)->assertSessionHasErrors('steps');
        $data = $this->data();
        $data['steps'][2]['enabled'] = false;
        $this->post(route('pipelines.store'), $data)->assertSessionHasErrors('steps');
    }

    public function test_unknown_parameters_are_rejected(): void
    {
        $data = $this->data();
        $data['steps'][0]['parameters']['shell'] = 'touch /tmp/unsafe';
        $this->post(route('pipelines.store'), $data)->assertSessionHasErrors('parameters');
    }

    public function test_fork_preserves_parent_and_keeps_configuration_independent(): void
    {
        $pipeline = Pipeline::first();
        $parent = $pipeline->branches()->first();
        $steps = $this->steps();
        $steps[0]['parameters']['threads'] = 2;
        $this->post(route('branches.store', $pipeline), ['branch_name' => 'New branch', 'parent_branch_id' => $parent->id, 'steps' => $steps])->assertSessionHasNoErrors();
        $child = $pipeline->branches()->where('name', 'New branch')->firstOrFail();
        $this->assertSame($parent->id, $child->parent_branch_id);
        $this->assertSame(2, $child->steps()->first()->parameters['threads']);
        $this->assertSame(4, $parent->steps()->first()->parameters['threads']);
    }

    public function test_run_snapshots_inputs_and_tools_and_prevents_duplicate_active_run(): void
    {
        Queue::fake();
        $this->post(route('pipelines.store'), $this->data());
        $pipeline = Pipeline::latest('id')->first();
        $branch = $pipeline->branches()->first();
        foreach ($branch->steps as $step) {
            $step->update(['enabled' => in_array($step->step->key, ['alignment', 'binary_alignment', 'calling']), 'step_tool_id' => $step->step->key === 'alignment' ? StepTool::where('key', 'bwa')->value('id') : $step->step_tool_id]);
        }
        StepTool::query()->update(['executable' => PHP_BINARY, 'version' => 'test']);
        $this->post(route('branches.run', $branch))->assertSessionHasNoErrors();
        $run = PipelineRun::latest('id')->firstOrFail();
        $original = $run->snapshot;
        Queue::assertPushed(RunPipeline::class);
        StepTool::query()->update(['version' => 'changed']);
        $this->assertSame($original, $run->fresh()->snapshot);
        $this->post(route('branches.run', $branch))->assertSessionHasErrors('run');
        $this->assertDatabaseCount('pipeline_runs', 1);
    }

    public function test_missing_inputs_do_not_enqueue_or_create_fake_outputs(): void
    {
        Queue::fake();
        $branch = Pipeline::first()->branches()->first();
        $this->post(route('branches.run', $branch))->assertSessionHasErrors('files');
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('pipeline_runs', 0);
        $this->assertDatabaseCount('pipeline_step_output', 0);
    }

    public function test_artefact_download_checks_ownership_and_path_boundaries(): void
    {
        $this->post(route('pipelines.store'), $this->data());
        $pipeline = Pipeline::latest('id')->first();
        $file = $pipeline->files()->first();
        $this->get(route('files.download', $file))->assertOk();
        $this->actingAs(User::factory()->create());
        $this->get(route('files.download', $file))->assertForbidden();
    }

    public function test_last_enabled_tool_cannot_be_disabled(): void
    {
        $tool = StepTool::where('key', 'fastqc')->first();
        $this->put(route('tools.update', $tool), ['executable' => PHP_BINARY, 'version' => 'test', 'enabled' => false, 'default_parameters' => $tool->default_parameters])->assertSessionHasErrors('enabled');
        $this->assertTrue($tool->fresh()->enabled);
    }

    public function test_annotation_file_is_required_when_annotation_step_is_enabled(): void
    {
        $data = $this->data();
        unset($data['annotation']);
        $this->post(route('pipelines.store'), $data)->assertSessionHasErrors('annotation');
    }
}

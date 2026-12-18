<?php

namespace App\Http\Controllers;

use App\Models\Pipeline;
use App\Models\PipelineBranch;
use App\Models\PipelineFile;
use App\Models\PipelineRun;
use App\Models\PipelineStepOutput;
use App\Models\Step;
use App\Services\PipelineManager;
use App\Services\PipelineStorage;
use App\Services\ToolRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PipelineController extends Controller
{
    public function __construct(private PipelineManager $manager, private PipelineStorage $storage, private ToolRegistry $registry) {}

    private function authorizePipeline(Pipeline $pipeline): void
    {
        abort_unless($pipeline->user_id === auth()->id(), 403);
    }

    private function catalog(): array
    {
        return Step::with(['tools' => fn ($q) => $q->where('enabled', true)])->orderBy('position')->get()->map(function ($step) {
            return [...$step->toArray(), 'tools' => $step->tools->map(fn ($tool) => [...$tool->toArray(), 'available' => $this->registry->available($tool)])];
        })->all();
    }

    private function configurationRules(): array
    {
        return ['steps' => 'required|array|size:7', 'steps.*.step_id' => 'required|integer|exists:steps,id', 'steps.*.step_tool_id' => 'required|integer|exists:step_tools,id', 'steps.*.enabled' => 'required|boolean', 'steps.*.parameters' => 'present|array'];
    }

    public function index(Request $request): Response
    {
        $query = Pipeline::where('user_id', $request->user()->id);
        if ($search = $request->string('search')->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%'.$search.'%')->orWhere('accession_code', 'like', '%'.$search.'%');
            });
        }
        $pipelines = $query->with(['branches.latestRun'])->latest()->paginate(12)->withQueryString()->through(function ($pipeline) {
            $run = $pipeline->branches->map->latestRun->filter()->sortByDesc('id')->first();

            return [...$pipeline->only(['id', 'name', 'organism', 'accession_code', 'reference_assembly', 'created_at']), 'branch_count' => $pipeline->branches->count(), 'status' => $run?->status ?? 'draft', 'url' => route('pipelines.show', $pipeline)];
        });

        return Inertia::render('Pipelines/Index', ['pipelines' => $pipelines, 'filters' => ['search' => $search], 'stats' => ['pipelines' => Pipeline::where('user_id', auth()->id())->count(), 'runs' => PipelineRun::whereHas('branch.pipeline', fn ($q) => $q->where('user_id', auth()->id()))->count(), 'running' => PipelineRun::whereHas('branch.pipeline', fn ($q) => $q->where('user_id', auth()->id()))->whereIn('status', ['queued', 'running'])->count()]]);
    }

    public function create(): Response
    {
        return Inertia::render('Pipelines/Create', ['catalog' => $this->catalog(), 'storeUrl' => route('pipelines.store')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([...$this->configurationRules(), 'name' => 'required|string|max:150', 'organism' => 'required|string|in:Escherichia coli', 'accession_code' => 'nullable|string|max:100', 'reference_assembly' => 'nullable|string|max:150', 'description' => 'nullable|string|max:2000', 'branch_name' => 'required|string|max:100', 'read1' => ['required', 'file', 'extensions:fastq,fq,gz', 'max:'.config('snpshot.upload_max_kb')], 'read2' => ['nullable', 'file', 'extensions:fastq,fq,gz', 'max:'.config('snpshot.upload_max_kb')], 'reference' => ['required', 'file', 'extensions:fa,fna,fasta,gz', 'max:'.config('snpshot.upload_max_kb')], 'annotation' => [Rule::requiredIf(function () use ($request) {
            $annotationId = Step::where('key', 'annotation')->value('id');
            $row = collect($request->input('steps', []))->firstWhere('step_id', $annotationId);

            return filter_var($row['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
        }), 'nullable', 'file', 'extensions:gff,gff3,gz', 'max:'.config('snpshot.upload_max_kb')]]);
        $pipeline = $this->manager->create($request->user()->id, $data, $request->only(['read1', 'read2', 'reference', 'annotation']));

        return to_route('pipelines.show', $pipeline)->with('success', 'Pipeline dibuat. Input, reference, dan output memiliki folder tersendiri.');
    }

    public function show(Request $request, Pipeline $pipeline): Response
    {
        $this->authorizePipeline($pipeline);
        $pipeline->load('files', 'branches.latestRun', 'branches.steps.tool', 'branches.steps.step');
        $branch = $request->filled('branch') ? $pipeline->branches()->findOrFail($request->integer('branch')) : $pipeline->branches()->firstOrFail();
        $branch->load('steps.step', 'steps.tool');
        $runs = $branch->runs()->limit(20)->get(['id', 'uuid', 'pipeline_branch_id', 'status', 'started_at', 'finished_at', 'created_at', 'error']);
        $run = $request->filled('run') ? $branch->runs()->findOrFail($request->integer('run')) : $branch->runs()->first();
        if ($run) {
            $run->load('steps.step', 'steps.outputs');
            foreach ($run->steps as $step) {
                foreach ($step->outputs as $output) {
                    $output->setAttribute('download_url', route('outputs.download', $output));
                }
            }$run->setAttribute('cancel_url', route('runs.cancel', $run));
        }
        $pipeline->setAttribute('show_url', route('pipelines.show', $pipeline));
        $pipeline->setAttribute('branch_url', route('branches.store', $pipeline));
        foreach ($pipeline->files as $file) {
            $file->setAttribute('download_url', route('files.download', $file));
        }

        return Inertia::render('Pipelines/Show', ['pipeline' => $pipeline, 'branch' => $branch, 'runs' => $runs, 'run' => $run, 'catalog' => $this->catalog(), 'runUrl' => route('branches.run', $branch), 'folders' => collect(['input_path', 'reference_path', 'output_path'])->mapWithKeys(fn ($key) => [$key => $this->storage->disk()->path($pipeline->$key)])]);
    }

    public function branch(Request $request, Pipeline $pipeline): RedirectResponse
    {
        $this->authorizePipeline($pipeline);
        $data = $request->validate([...$this->configurationRules(), 'branch_name' => 'required|string|max:100', 'parent_branch_id' => 'required|integer']);
        $parent = $pipeline->branches()->findOrFail($data['parent_branch_id']);
        $branch = $this->manager->branch($pipeline, $data['branch_name'], $data['steps'], $parent);

        return to_route('pipelines.show', [$pipeline, 'branch' => $branch->id])->with('success', 'Cabang baru dibuat. Setiap run dimulai dari input pipeline.');
    }

    public function run(PipelineBranch $branch): RedirectResponse
    {
        $this->authorizePipeline($branch->pipeline);
        $run = $this->manager->enqueue($branch);

        return to_route('pipelines.show', [$branch->pipeline, 'branch' => $branch->id, 'run' => $run->id])->with('success', 'Run masuk antrean. Worker akan memprosesnya.');
    }

    public function cancel(PipelineRun $run): RedirectResponse
    {
        $this->authorizePipeline($run->branch->pipeline);
        DB::transaction(function () use ($run) {
            $locked = PipelineRun::lockForUpdate()->findOrFail($run->id);
            if ($locked->status === 'queued') {
                $locked->update(['cancel_requested_at' => now(), 'status' => 'cancelled', 'finished_at' => now()]);
                $locked->steps()->where('status', 'pending')->update(['status' => 'skipped', 'finished_at' => now()]);
            } elseif ($locked->status === 'running') {
                $locked->update(['cancel_requested_at' => now()]);
            }
        });

        return back()->with('success', 'Permintaan pembatalan dikirim.');
    }

    public function output(PipelineStepOutput $output): BinaryFileResponse
    {
        $pipeline = $output->stepRun->run->branch->pipeline;
        $this->authorizePipeline($pipeline);
        $path = $this->storage->verifiedPath($output->path, $pipeline->output_path);

        return response()->download($path, $output->artefact_name, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function file(PipelineFile $file): BinaryFileResponse
    {
        $pipeline = $file->pipeline;
        $this->authorizePipeline($pipeline);
        $path = $this->storage->verifiedPath($file->path, $pipeline->uuid);

        return response()->download($path, $file->name, ['X-Content-Type-Options' => 'nosniff']);
    }
}

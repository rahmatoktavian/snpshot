<?php

namespace App\Services;

use App\Jobs\RunPipeline;
use App\Models\Pipeline;
use App\Models\PipelineBranch;
use App\Models\PipelineRun;
use App\Models\Step;
use App\Models\StepTool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PipelineManager
{
    public function __construct(private PipelineStorage $storage, private ToolRegistry $registry) {}

    public function create(int $userId, array $data, array $files = []): Pipeline
    {
        $uuid = (string) Str::uuid();
        $base = $uuid;
        try {
            return DB::transaction(function () use ($userId, $data, $files, $uuid, $base) {
                $pipeline = Pipeline::create(['uuid' => $uuid, 'user_id' => $userId, 'name' => $data['name'], 'organism' => $data['organism'], 'accession_code' => $data['accession_code'] ?? null, 'reference_assembly' => $data['reference_assembly'] ?? null, 'description' => $data['description'] ?? null, 'input_path' => $base.'/input', 'reference_path' => $base.'/reference', 'output_path' => $base.'/output']);
                $this->storage->directories($pipeline);
                foreach ($files as $role => $file) {
                    if ($file) {
                        $this->storage->upload($pipeline, $role, $file);
                    }
                }
                $this->branch($pipeline, $data['branch_name'] ?? 'Branch 1', $data['steps']);

                return $pipeline;
            });
        } catch (\Throwable $e) {
            $this->storage->disk()->deleteDirectory($base);
            throw $e;
        }
    }

    public function branch(Pipeline $pipeline, string $name, array $steps, ?PipelineBranch $parent = null): PipelineBranch
    {
        if ($parent && $parent->pipeline_id !== $pipeline->id) {
            throw ValidationException::withMessages(['parent_branch_id' => 'Cabang induk bukan milik pipeline ini.']);
        }
        $catalog = Step::orderBy('position')->get();
        if (count($steps) !== $catalog->count() || count(array_unique(array_column($steps, 'step_id'))) !== $catalog->count() || array_diff($catalog->modelKeys(), array_column($steps, 'step_id'))) {
            throw ValidationException::withMessages(['steps' => 'Konfigurasi harus memuat setiap step tepat satu kali.']);
        }
        $prepared = [];
        foreach ($catalog as $step) {
            $row = collect($steps)->firstWhere('step_id', $step->id);
            $enabled = filter_var($row['enabled'], FILTER_VALIDATE_BOOLEAN);
            $tool = StepTool::where('step_id', $step->id)->where('enabled', true)->find($row['step_tool_id'] ?? 0);
            if (! $tool) {
                throw ValidationException::withMessages(['steps' => 'Tool tidak sesuai dengan tahap '.$step->name.'.']);
            }
            if (in_array($step->key, ['alignment', 'binary_alignment', 'calling']) && ! $enabled) {
                throw ValidationException::withMessages(['steps' => 'Alignment, Binary Alignment, dan Calling wajib aktif untuk input FASTQ.']);
            }
            $prepared[] = ['step_id' => $step->id, 'step_tool_id' => $tool->id, 'position' => $step->position, 'enabled' => $enabled, 'parameters' => $this->registry->parameters($tool, $row['parameters'] ?? [])];
        }

        return DB::transaction(function () use ($pipeline, $name, $parent, $prepared) {
            if ($pipeline->branches()->where('name', $name)->exists()) {
                throw ValidationException::withMessages(['branch_name' => 'Nama cabang sudah digunakan.']);
            }
            $branch = $pipeline->branches()->create(['name' => $name, 'parent_branch_id' => $parent?->id]);
            $branch->steps()->createMany($prepared);

            return $branch;
        });
    }

    public function enqueue(PipelineBranch $branch): PipelineRun
    {
        return DB::transaction(function () use ($branch) {
            $branch = PipelineBranch::lockForUpdate()->findOrFail($branch->id);
            if ($branch->runs()->whereIn('status', ['queued', 'running'])->exists()) {
                throw ValidationException::withMessages(['run' => 'Cabang ini masih memiliki run aktif.']);
            }
            $branch->load('steps.tool', 'steps.step', 'pipeline.files');
            $inputs = [];
            foreach ($branch->pipeline->files as $file) {
                $absolute = $this->storage->verifiedPath($file->path, $branch->pipeline->uuid);
                if (hash_file('sha256', $absolute) !== $file->sha256) {
                    throw ValidationException::withMessages(['files' => 'Checksum input berubah: '.$file->name]);
                }
                $inputs[$file->role] = $file->only(['id', 'path', 'name', 'sha256']);
            }
            foreach (['read1', 'reference'] as $role) {
                if (! isset($inputs[$role])) {
                    throw ValidationException::withMessages(['files' => 'Input belum tersedia: '.$role]);
                }
            }
            if ($branch->steps->contains(fn ($s) => $s->enabled && $s->step->key === 'annotation') && ! isset($inputs['annotation'])) {
                throw ValidationException::withMessages(['annotation' => 'Upload GFF3 referensi untuk menjalankan Annotation.']);
            }
            $helpers = [];
            foreach (['samtools', 'bcftools_call'] as $key) {
                $helper = StepTool::where('key', $key)->firstOrFail();
                $helpers[$key] = $this->registry->executable($helper);
            }
            $snapshots = [];
            foreach ($branch->steps as $step) {
                $tool = $step->tool;
                $executable = $step->enabled ? $this->registry->executable($tool) : $tool->executable;
                if ($step->enabled && $tool->key === 'bowtie2') {
                    $build = dirname($executable).'/bowtie2-build';
                    if (! is_executable($build)) {
                        throw ValidationException::withMessages(['tools' => 'bowtie2-build harus berada satu folder dengan bowtie2.']);
                    }$helpers['bowtie2_build'] = $build;
                }
                if ($step->enabled && $tool->key === 'snpeff' && ! is_file(dirname($executable).'/snpEff.config')) {
                    throw ValidationException::withMessages(['tools' => 'snpEff.config harus berada satu folder dengan snpEff.jar.']);
                }
                $snapshots[] = ['branch_step_id' => $step->id, 'step_id' => $step->step_id, 'step_key' => $step->step->key, 'position' => $step->position, 'enabled' => $step->enabled, 'key' => $tool->key, 'name' => $tool->name, 'version' => $tool->version, 'runtime' => $tool->runtime, 'executable' => $executable, 'executable_sha256' => $step->enabled ? hash_file('sha256', $executable) : null, 'parameters' => $step->parameters];
            }
            $run = $branch->runs()->create(['uuid' => (string) Str::uuid(), 'status' => 'queued', 'snapshot' => ['inputs' => $inputs, 'steps' => $snapshots, 'helpers' => $helpers, 'java' => config('snpshot.java'), 'reference_assembly' => $branch->pipeline->reference_assembly]]);
            foreach ($snapshots as $step) {
                $run->steps()->create(['pipeline_branch_step_id' => $step['branch_step_id'], 'step_id' => $step['step_id'], 'tool_key' => $step['key'], 'tool_version' => $step['version'], 'parameters' => $step['parameters'], 'status' => $step['enabled'] ? 'pending' : 'skipped']);
            }
            RunPipeline::dispatch($run->id)->afterCommit();

            return $run;
        });
    }
}

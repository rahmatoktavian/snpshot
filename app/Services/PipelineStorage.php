<?php

namespace App\Services;

use App\Models\Pipeline;
use App\Models\PipelineFile;
use App\Models\PipelineStepRun;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PipelineStorage
{
    public function disk(): FilesystemAdapter
    {
        return Storage::disk('pipelines');
    }

    public function directories(Pipeline $pipeline): void
    {
        foreach (['input_path', 'reference_path', 'output_path'] as $field) {
            $this->disk()->makeDirectory($pipeline->$field);
        }
    }

    public function upload(Pipeline $pipeline, string $role, UploadedFile $file): PipelineFile
    {
        $base = in_array($role, ['read1', 'read2']) ? $pipeline->input_path : $pipeline->reference_path;
        $extension = match ($role) {
            'read1','read2' => '.fastq','reference' => '.fasta',default => '.gff3'
        };
        if (str_ends_with(strtolower($file->getClientOriginalName()), '.gz')) {
            $extension .= '.gz';
        }
        $path = $base.'/'.Str::uuid().'-'.$role.$extension;
        $this->disk()->putFileAs($base, $file, basename($path));

        return $pipeline->files()->create(['role' => $role, 'name' => basename($file->getClientOriginalName()), 'path' => $path, 'size_bytes' => $this->disk()->size($path), 'sha256' => hash_file('sha256', $this->disk()->path($path))]);
    }

    public function register(PipelineStepRun $stepRun, string $directory): void
    {
        foreach ($this->disk()->allFiles($directory) as $path) {
            $absolute = $this->disk()->path($path);
            $stepRun->outputs()->updateOrCreate(['path' => $path], ['artefact_name' => basename($path), 'path' => $path, 'kind' => str_ends_with($path, '.log') ? 'log' : 'data', 'size_bytes' => filesize($absolute), 'sha256' => hash_file('sha256', $absolute)]);
        }
    }

    public function verifiedPath(string $path, string $prefix): string
    {
        $absolute = realpath($this->disk()->path($path));
        $base = realpath($this->disk()->path($prefix));
        abort_unless($absolute && $base && str_starts_with($absolute, $base.DIRECTORY_SEPARATOR) && is_file($absolute), 404);

        return $absolute;
    }
}

<?php

namespace App\Services;

use App\Models\StepTool;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class ToolRegistry
{
    public function executable(StepTool|array $tool): string
    {
        $path = is_array($tool) ? ($tool['executable'] ?? '') : ($tool->executable ?? '');
        if (! $path) {
            throw ValidationException::withMessages(['tools' => 'Executable/JAR belum dikonfigurasi untuk '.(is_array($tool) ? $tool['key'] : $tool->name).'.']);
        }
        $candidate = base_path($path);
        $resolved = is_file($path) ? realpath($path) : (is_file($candidate) ? realpath($candidate) : (new ExecutableFinder)->find($path));
        if (! $resolved) {
            throw ValidationException::withMessages(['tools' => 'Executable tidak ditemukan: '.$path]);
        }
        $runtime = is_array($tool) ? $tool['runtime'] : $tool->runtime;
        $key = is_array($tool) ? $tool['key'] : $tool->key;
        if ($runtime !== 'java' && ! is_executable($resolved)) {
            throw ValidationException::withMessages(['tools' => 'File tidak executable: '.$path]);
        }
        if (($runtime === 'java' || $key === 'fastqc') && ! (new ExecutableFinder)->find(config('snpshot.java')) && ! is_executable(config('snpshot.java'))) {
            throw ValidationException::withMessages(['tools' => 'Java tidak ditemukan. Atur JAVA_BINARY.']);
        }

        return $resolved;
    }

    public function available(StepTool $tool): bool
    {
        try {
            $this->executable($tool);

            return true;
        } catch (ValidationException) {
            return false;
        }
    }

    public function parameters(StepTool $tool, array $parameters): array
    {
        $rules = [];
        foreach ($tool->parameter_schema as $key => $schema) {
            $rules[$key] = ['required', $schema['type'] === 'number' ? 'numeric' : $schema['type']];
            if (isset($schema['min'])) {
                $rules[$key][] = 'min:'.$schema['min'];
            }
            if (isset($schema['max'])) {
                $rules[$key][] = 'max:'.$schema['max'];
            }
            if ($schema['type'] === 'string') {
                $rules[$key][0] = 'nullable';
            }
        }
        if (array_diff(array_keys($parameters), array_keys($rules))) {
            throw ValidationException::withMessages(['parameters' => 'Parameter tidak dikenal.']);
        }
        $values = Validator::make(array_replace($tool->default_parameters, $parameters), $rules)->validate();
        foreach (['adapter_r1', 'adapter_r2'] as $key) {
            if (! empty($values[$key]) && ! preg_match('/^[ACGTRYSWKMBDHVNacgtryswkmbdhvn]+$/', $values[$key])) {
                throw ValidationException::withMessages(['parameters' => 'Adapter harus berupa sekuens nukleotida.']);
            }
        }

        return $values;
    }

    public function check(StepTool $tool): array
    {
        try {
            $exe = $this->executable($tool);
            $command = match (true) {
                $tool->runtime === 'java' => [config('snpshot.java'), '-jar', $exe, '-version'],
                $tool->key === 'fastqc' => [$exe, '--java', config('snpshot.java'), '--version'],
                $tool->key === 'bwa' => [$exe],
                default => [$exe, '--version'],
            };
            $process = new Process($command);
            $process->setTimeout(15);
            $process->run();
            $text = trim($process->getOutput()."\n".$process->getErrorOutput());

            $available = match ($tool->key) {
                'fastqc' => $process->isSuccessful() && preg_match('/^FastQC v\d/m', $text) === 1,
                'bwa' => $process->isSuccessful() || str_contains($text, 'Version:'),
                default => $process->isSuccessful(),
            };

            return ['available' => $available, 'exit_code' => $process->getExitCode(), 'message' => mb_substr($text, 0, 500)];
        } catch (\Throwable $e) {
            return ['available' => false, 'message' => $e->getMessage()];
        }
    }
}

<?php

namespace App\Services;

use App\Models\PipelineRun;
use App\Models\PipelineStepRun;
use Symfony\Component\Process\Process;

class CommandRunner
{
    public function run(array $arguments, string $cwd, PipelineRun $run, PipelineStepRun $step, ?string $stdout = null): void
    {
        $commands = $step->commands ?? [];
        $commands[] = $arguments;
        $step->update(['commands' => $commands]);
        $log = fopen($cwd.'/commands.log', 'ab');
        $output = $stdout ? fopen($stdout, 'wb') : null;
        fwrite($log, json_encode($arguments, JSON_UNESCAPED_SLASHES)."\n");
        $process = new Process(array_map('strval', $arguments), $cwd, null, null, config('snpshot.process_timeout'));
        try {
            $process->start(function (string $type, string $buffer) use ($log, $output, $process) {
                if ($type === Process::OUT && $output) {
                    fwrite($output, $buffer);
                } else {
                    fwrite($log, $buffer);
                }
                $process->clearOutput();
                $process->clearErrorOutput();
            });
            while ($process->isRunning()) {
                if ($run->fresh()->cancel_requested_at) {
                    $process->stop(1);
                    throw new \RuntimeException('Run dibatalkan oleh pengguna.');
                }
                $process->checkTimeout();
                usleep(100000);
            }
            $code = $process->getExitCode();
            $step->update(['exit_code' => $code]);
            if ($code !== 0) {
                throw new \RuntimeException('Tool gagal dengan exit code '.$code.'. Lihat commands.log.');
            }
        } finally {
            if ($process->isRunning()) {
                $process->stop(1);
            }
            fclose($log);
            if ($output) {
                fclose($output);
            }
        }
    }
}

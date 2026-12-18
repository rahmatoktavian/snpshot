<?php

namespace App\Console\Commands;

use App\Models\Step;
use App\Models\User;
use App\Services\PipelineManager;
use App\Services\PipelineRunner;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;

class SmokePipeline extends Command
{
    protected $signature = 'snpshot:smoke {--alternative : Cutadapt + BWA + FreeBayes}';

    protected $description = 'Uji integrasi tools dengan reads sintetis; bukan validasi biologis E. coli';

    public function handle(PipelineManager $manager, PipelineRunner $runner): int
    {
        $temporary = storage_path('app/smoke-fixtures-'.bin2hex(random_bytes(4)));
        mkdir($temporary, 0775, true);
        try {
            mt_srand(42);
            $bases = ['A', 'C', 'G', 'T'];
            $reference = '';
            for ($i = 0; $i < 12000; $i++) {
                $reference .= $bases[mt_rand(0, 3)];
            }
            $mutated = $reference;
            foreach ([1000, 4000, 8000] as $position) {
                $mutated[$position] = $reference[$position] === 'A' ? 'C' : 'A';
            }
            file_put_contents($temporary.'/reference.fasta', ">synthetic_chr\n".chunk_split($reference, 80));
            $gff = "##gff-version 3\n";
            for ($start = 1,$gene = 1; $start < 11700; $start += 600,$gene++) {
                $end = $start + 598;
                $gff .= "synthetic_chr\tsynthetic\tgene\t$start\t$end\t.\t+\t.\tID=gene$gene;Name=gene$gene\nsynthetic_chr\tsynthetic\tmRNA\t$start\t$end\t.\t+\t.\tID=tx$gene;Parent=gene$gene\nsynthetic_chr\tsynthetic\tCDS\t$start\t$end\t.\t+\t0\tID=cds$gene;Parent=tx$gene\n";
            }
            file_put_contents($temporary.'/reference.gff3', $gff);
            $one = fopen($temporary.'/R1.fastq', 'w');
            $two = fopen($temporary.'/R2.fastq', 'w');
            for ($i = 0; $i < 1800; $i++) {
                $start = mt_rand(0, 11600);
                $r1 = substr($mutated, $start, 150);
                $r2 = strrev(strtr(substr($mutated, $start + 200, 150), 'ACGT', 'TGCA'));
                fwrite($one, "@synthetic_$i/1\n$r1\n+\n".str_repeat('I', 150)."\n");
                fwrite($two, "@synthetic_$i/2\n$r2\n+\n".str_repeat('I', 150)."\n");
            }
            fclose($one);
            fclose($two);
            $alternative = $this->option('alternative');
            $steps = Step::with('tools')->orderBy('position')->get()->map(function ($step) use ($alternative) {
                $key = $alternative ? match ($step->key) {
                    'trimming' => 'cutadapt','alignment' => 'bwa','calling' => 'freebayes',default => null
                } : null;
                $tool = $key ? $step->tools->firstWhere('key', $key) : $step->tools->first();
                $parameters = $tool->default_parameters;
                if ($step->key === 'filtering') {
                    $parameters['min_depth'] = 3;
                    $parameters['min_qual'] = 10;
                }

                return ['step_id' => $step->id, 'step_tool_id' => $tool->id, 'enabled' => true, 'parameters' => $parameters];
            })->all();
            $user = User::where('email', config('snpshot.admin_email'))->firstOrFail();
            $pipeline = $manager->create($user->id, ['name' => 'SYNTHETIC SMOKE TEST '.now()->format('Ymd His').($alternative ? ' alternative' : ''), 'organism' => 'Escherichia coli', 'description' => 'Data sintetis acak untuk menguji eksekusi dan pencatatan artefak. BUKAN genom atau hasil biologis E. coli.', 'steps' => $steps], ['read1' => new UploadedFile($temporary.'/R1.fastq', 'R1.fastq', null, null, true), 'read2' => new UploadedFile($temporary.'/R2.fastq', 'R2.fastq', null, null, true), 'reference' => new UploadedFile($temporary.'/reference.fasta', 'reference.fasta', null, null, true), 'annotation' => new UploadedFile($temporary.'/reference.gff3', 'reference.gff3', null, null, true)]);
            Queue::fake();
            $run = $manager->enqueue($pipeline->branches()->first());
            $this->info('Menjalankan data sintetis; pipeline #'.$pipeline->id.', run #'.$run->id);
            $runner->run($run->id);
            $run->refresh();
            $this->table(['Step', 'Status', 'Outputs'], $run->steps()->with('step')->get()->map(fn ($s) => [$s->step->name, $s->status, $s->outputs()->count()])->all());
            if ($run->status !== 'succeeded') {
                $this->error($run->error);

                return self::FAILURE;
            }$this->info('Integrasi berhasil; ini bukan validasi biologis.');

            return self::SUCCESS;
        } finally {
            File::deleteDirectory($temporary);
        }
    }
}

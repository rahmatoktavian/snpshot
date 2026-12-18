<?php

namespace App\Services;

use App\Models\PipelineRun;
use App\Models\PipelineStepRun;
use Illuminate\Support\Facades\DB;

class PipelineRunner
{
    public function __construct(private PipelineStorage $storage, private CommandRunner $commands) {}

    public function run(int $id): void
    {
        $run = DB::transaction(function () use ($id) {
            $run = PipelineRun::lockForUpdate()->findOrFail($id);
            if ($run->status !== 'queued') {
                return null;
            }$run->update(['status' => 'running', 'started_at' => now()]);

            return $run;
        });
        if (! $run) {
            return;
        }
        $run->load('branch.pipeline', 'steps');
        $snapshot = $run->snapshot;
        $pipeline = $run->branch->pipeline;
        $base = $pipeline->output_path.'/branch-'.$run->pipeline_branch_id.'/'.$run->uuid;
        $this->storage->disk()->makeDirectory($base);
        $baseAbsolute = $this->storage->disk()->path($base);
        $active = null;
        $relative = null;
        try {
            if ($run->fresh()->cancel_requested_at) {
                throw new \RuntimeException('Run dibatalkan.');
            }
            $inputs = [];
            foreach ($snapshot['inputs'] as $role => $file) {
                $inputs[$role] = $this->storage->verifiedPath($file['path'], $pipeline->uuid);
                if (hash_file('sha256', $inputs[$role]) !== $file['sha256']) {
                    throw new \RuntimeException('Checksum input berubah: '.$role);
                }
            }
            $state = ['read1' => $inputs['read1'], 'read2' => $inputs['read2'] ?? null, 'reference_source' => $inputs['reference'], 'annotation_source' => $inputs['annotation'] ?? null];
            foreach ($snapshot['steps'] as $spec) {
                $active = $run->steps->firstWhere('pipeline_branch_step_id', $spec['branch_step_id']);
                if (! $spec['enabled']) {
                    continue;
                }
                if ($run->fresh()->cancel_requested_at) {
                    throw new \RuntimeException('Run dibatalkan.');
                }
                if (! is_file($spec['executable']) || hash_file('sha256', $spec['executable']) !== $spec['executable_sha256']) {
                    throw new \RuntimeException('Paket tool berubah sejak run dibuat. Buat run baru.');
                }
                $relative = $base.'/'.str_pad((string) $spec['position'], 2, '0', STR_PAD_LEFT).'-'.$spec['step_key'];
                $this->storage->disk()->makeDirectory($relative);
                $directory = $this->storage->disk()->path($relative);
                $active->update(['status' => 'running', 'started_at' => now(), 'input_artefacts' => $this->provenance($state)]);
                $state = $this->execute($spec, $state, $directory, $run, $active, $snapshot);
                $this->storage->register($active, $relative);
                $relative = null;
                $active->update(['status' => 'succeeded', 'finished_at' => now()]);
                $active = null;
            }
            $run->update(['status' => 'succeeded', 'finished_at' => now()]);
        } catch (\Throwable $e) {
            $cancelled = (bool) $run->fresh()->cancel_requested_at;
            if ($active && $active->status !== 'skipped') {
                if ($relative) {
                    $this->storage->register($active, $relative);
                }
                $active->update(['status' => $cancelled ? 'cancelled' : 'failed', 'error' => $e->getMessage(), 'finished_at' => now()]);
            }
            $run->steps()->where('status', 'pending')->update(['status' => 'skipped', 'finished_at' => now()]);
            $run->update(['status' => $cancelled ? 'cancelled' : 'failed', 'error' => $e->getMessage(), 'finished_at' => now()]);
        }
    }

    private function provenance(array $state): array
    {
        $result = [];
        foreach ($state as $role => $path) {
            if (is_string($path) && is_file($path)) {
                $result[$role] = ['path' => $path, 'sha256' => hash_file('sha256', $path)];
            }
        }

        return $result;
    }

    private function unpack(string $source, string $destination): string
    {
        $compressed = str_ends_with($source, '.gz');
        $input = $compressed ? gzopen($source, 'rb') : fopen($source, 'rb');
        $output = fopen($destination, 'wb');
        if (! $input || ! $output) {
            throw new \RuntimeException('Gagal membaca referensi.');
        }
        try {
            while (($line = $compressed ? gzgets($input) : fgets($input)) !== false) {
                fwrite($output, rtrim($line, "\r\n")."\n");
            }
        } finally {
            if ($compressed) {
                gzclose($input);
            } else {
                fclose($input);
            }
            fclose($output);
        }

        return $destination;
    }

    private function requireTrimmedReads(string $read1, ?string $read2): void
    {
        foreach (array_filter([$read1, $read2]) as $path) {
            if (! is_file($path) || ($input = gzopen($path, 'rb')) === false) {
                throw new \RuntimeException('FASTQ hasil trimming tidak dapat dibaca. Lihat commands.log.');
            }
            try {
                if (gzgetc($input) === false) {
                    $unit = $read2 ? 'pasangan reads' : 'reads';
                    throw new \RuntimeException("Trimming tidak menyisakan $unit. Periksa ambang kualitas dan panjang minimum di konfigurasi cabang. Lihat commands.log.");
                }
            } finally {
                gzclose($input);
            }
        }
    }

    private function execute(array $spec, array $state, string $dir, PipelineRun $run, PipelineStepRun $step, array $snapshot): array
    {
        $exe = $spec['executable'];
        $p = $spec['parameters'];
        $sam = $snapshot['helpers']['samtools'];
        $bcf = $snapshot['helpers']['bcftools_call'];
        $command = function (array $argv, ?string $out = null) use ($dir, $run, $step) {
            $this->commands->run($argv, $dir, $run, $step, $out);
        };
        switch ($spec['key']) {
            case 'fastqc':
                $reads = array_filter([$state['read1'], $state['read2']]);
                $command([$exe, '--java', $snapshot['java'], '--threads', $p['threads'], '--outdir', $dir, ...$reads]);
                foreach ($reads as $read) {
                    $report = preg_replace('/\.(?:fastq|fq)(?:\.gz)?$/i', '', basename($read)).'_fastqc';
                    if (! is_file($dir.'/'.$report.'.html') || ! is_file($dir.'/'.$report.'.zip')) {
                        throw new \RuntimeException('FastQC tidak menghasilkan laporan untuk '.basename($read).'. Periksa commands.log dan pengaturan JAVA_BINARY.');
                    }
                }
                break;
            case 'trimmomatic':
                $r1 = $dir.'/trimmed_R1.fastq.gz';
                $r2 = $dir.'/trimmed_R2.fastq.gz';
                $args = [$snapshot['java'], '-jar', $exe];
                if ($state['read2']) {
                    $args = array_merge($args, ['PE', '-threads', $p['threads'], '-phred33', $state['read1'], $state['read2'], $r1, $dir.'/unpaired_R1.fastq.gz', $r2, $dir.'/unpaired_R2.fastq.gz']);
                } else {
                    $args = array_merge($args, ['SE', '-threads', $p['threads'], '-phred33', $state['read1'], $r1]);
                }
                $adapters = dirname($exe).'/adapters/TruSeq3-PE.fa';
                if ($state['read2'] && is_file($adapters)) {
                    $args[] = 'ILLUMINACLIP:'.$adapters.':2:30:10';
                }
                $args = array_merge($args, ['LEADING:'.$p['leading'], 'TRAILING:'.$p['trailing']]);
                if ((int) $p['quality'] > 0) {
                    $args[] = 'SLIDINGWINDOW:'.$p['window'].':'.$p['quality'];
                }
                $args[] = 'MINLEN:'.$p['min_length'];
                $command($args);
                $this->requireTrimmedReads($r1, $state['read2'] ? $r2 : null);
                $state['read1'] = $r1;
                $state['read2'] = $state['read2'] ? $r2 : null;
                break;
            case 'cutadapt':
                $args = [$exe, '-j', $p['threads'], '-q', $p['quality'], '-m', $p['min_length'], '-o', $dir.'/trimmed_R1.fastq.gz'];
                if (! empty($p['adapter_r1'])) {
                    $args = array_merge($args, ['-a', $p['adapter_r1']]);
                }
                if ($state['read2']) {
                    $args = array_merge($args, ['-p', $dir.'/trimmed_R2.fastq.gz']);
                    if (! empty($p['adapter_r2'])) {
                        $args = array_merge($args, ['-A', $p['adapter_r2']]);
                    }
                }
                $args[] = $state['read1'];
                if ($state['read2']) {
                    $args[] = $state['read2'];
                }
                $command($args);
                $r1 = $dir.'/trimmed_R1.fastq.gz';
                $r2 = $state['read2'] ? $dir.'/trimmed_R2.fastq.gz' : null;
                $this->requireTrimmedReads($r1, $r2);
                $state['read1'] = $r1;
                $state['read2'] = $r2;
                break;
            case 'bowtie2':case 'bwa':
                $reference = $this->unpack($state['reference_source'], $dir.'/reference.fasta');
                $command([$sam, 'faidx', $reference]);
                $state['reference'] = $reference;
                $output = $dir.'/alignment.sam';
                if ($spec['key'] === 'bowtie2') {
                    $command([$snapshot['helpers']['bowtie2_build'], $reference, $dir.'/reference']);
                    $args = [$exe, '-p', $p['threads'], '--rg-id', 'sample', '--rg', 'SM:sample', '-x', $dir.'/reference', '-S', $output];
                    $args = array_merge($args, $state['read2'] ? ['-1', $state['read1'], '-2', $state['read2']] : ['-U', $state['read1']]);
                    $command($args);
                } else {
                    $command([$exe, 'index', $reference]);
                    $args = [$exe, 'mem', '-t', $p['threads'], '-R', '@RG\tID:sample\tSM:sample', $reference, $state['read1']];
                    if ($state['read2']) {
                        $args[] = $state['read2'];
                    }$command($args, $output);
                }
                $state['sam'] = $output;
                break;
            case 'samtools':
                $bam = $dir.'/alignment.sorted.bam';
                $command([$exe, 'sort', '-@', $p['threads'], '-O', 'BAM', '-o', $bam, $state['sam']]);
                $command([$exe, 'index', '-@', $p['threads'], $bam]);
                $command([$exe, 'flagstat', $bam], $dir.'/flagstat.txt');
                $command([$exe, 'coverage', $bam], $dir.'/coverage.tsv');
                $state['bam'] = $bam;
                break;
            case 'bcftools_call':
                $pileup = $dir.'/pileup.bcf';
                $vcf = $dir.'/raw.vcf.gz';
                $command([$exe, 'mpileup', '--threads', $p['threads'], '-Ob', '-o', $pileup, '-f', $state['reference'], '-a', 'FORMAT/AD,FORMAT/DP', '-q', $p['mapping_quality'], '-Q', $p['base_quality'], $state['bam']]);
                $command([$exe, 'call', '--ploidy', $p['ploidy'], '-m', '-v', '-Oz', '-o', $vcf, $pileup]);
                $command([$exe, 'index', '-f', $vcf]);
                $state['vcf'] = $vcf;
                break;
            case 'freebayes':
                $raw = $dir.'/raw.vcf';
                $vcf = $dir.'/raw.vcf.gz';
                $command([$exe, '-f', $state['reference'], '-p', $p['ploidy'], '-m', $p['mapping_quality'], '-q', $p['base_quality'], '-F', $p['min_alt_fraction'], $state['bam']], $raw);
                $command([$bcf, 'sort', '-Oz', '-o', $vcf, $raw]);
                $command([$bcf, 'index', '-f', $vcf]);
                $state['vcf'] = $vcf;
                break;
            case 'bcftools_filter':
                $normalized = $dir.'/normalized.vcf.gz';
                $vcf = $dir.'/filtered.vcf.gz';
                $command([$exe, 'norm', '-f', $state['reference'], '-m', '-any', '-Oz', '-o', $normalized, $state['vcf']]);
                $command([$exe, 'view', '-i', 'INFO/DP>='.$p['min_depth'].' && QUAL>='.$p['min_qual'], '-Oz', '-o', $vcf, $normalized]);
                $command([$exe, 'index', '-f', $vcf]);
                $state['vcf'] = $vcf;
                break;
            case 'snpeff':
                $database = $dir.'/data/ecoli';
                if (! is_dir($database)) {
                    mkdir($database, 0775, true);
                }
                copy($state['reference'], $database.'/sequences.fa');
                $this->unpack($state['annotation_source'], $database.'/genes.gff');
                $config = file_get_contents(dirname($exe).'/snpEff.config');
                $config .= "\ndata.dir = $dir/data\necoli.genome : Escherichia coli\n";
                $handle = fopen($state['reference'], 'r');
                while (($line = fgets($handle)) !== false) {
                    if (str_starts_with($line, '>')) {
                        $contig = preg_split('/\s+/', substr(trim($line), 1))[0];
                        if (! preg_match('/^[A-Za-z0-9_.-]+$/', $contig)) {
                            throw new \RuntimeException('Nama contig tidak valid untuk konfigurasi snpEff.');
                        }$config .= 'ecoli.'.$contig.".codonTable : Bacterial_and_Plant_Plastid\n";
                    }
                }
                fclose($handle);
                file_put_contents($dir.'/snpEff.config', $config);
                $java = [$snapshot['java'], '-Xmx'.$p['memory_gb'].'g', '-jar', $exe];
                $command(array_merge($java, ['build', '-c', $dir.'/snpEff.config', '-gff3', '-noCheckCds', '-noCheckProtein', 'ecoli']));
                $output = $dir.'/annotated.vcf';
                $command(array_merge($java, ['ann', '-c', $dir.'/snpEff.config', '-ud', $p['upstream_downstream'], '-stats', $dir.'/summary.html', 'ecoli', $state['vcf']]), $output);
                $handle = fopen($output, 'r');
                $annotated = false;
                while (($line = fgets($handle)) !== false) {
                    if (str_contains($line, 'ERROR_CHROMOSOME_NOT_FOUND') || str_contains($line, 'ERROR_OUT_OF_CHROMOSOME_RANGE')) {
                        fclose($handle);
                        throw new \RuntimeException('Contig/koordinat VCF tidak cocok dengan database anotasi.');
                    }
                    if (! str_starts_with($line, '#')) {
                        if (! str_contains($line, 'ANN=')) {
                            fclose($handle);
                            throw new \RuntimeException('Varian tidak memperoleh anotasi ANN. Periksa GFF3.');
                        }$annotated = true;
                    }
                }
                fclose($handle);
                $state['vcf'] = $output;
                break;
            default:throw new \RuntimeException('Adapter tool belum tersedia.');
        }

        return $state;
    }
}

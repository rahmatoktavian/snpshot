<?php

namespace App\Console\Commands;

use App\Models\StepTool;
use App\Services\ToolRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ManageTools extends Command
{
    protected $signature = 'snpshot:tools {--import-local= : Folder snp_pipelines yang sudah ada} {--discover : Cari tool alternatif pada PATH} {--bundled : Terapkan manifest library yang dibundel}';

    protected $description = 'Import library lokal tanpa mengubah sumber, atau periksa executable katalog';

    public function handle(ToolRegistry $registry): int
    {
        if ($this->option('bundled')) {
            $manifestPath = storage_path('app/tool-libraries/manifest.json');
            if (! is_file($manifestPath)) {
                $this->error('Manifest library belum tersedia.');

                return self::FAILURE;
            }
            foreach (json_decode(file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR) as $key => $entry) {
                StepTool::where('key', $key)->update(['executable' => $entry['executable'], 'version' => $entry['version']]);
            }
        }
        if ($source = $this->option('import-local')) {
            $mapping = [
                'fastqc' => ['0_fastqc_lib', 'fastqc', true, '0.12.1'],
                'trimmomatic' => ['1_trimmomatic_lib', 'trimmomatic-0.39.jar', true, '0.39'],
                'bowtie2' => ['2_bowtie2_lib', 'bowtie2', true, '2.5.4'],
                'samtools' => ['3_samtools_lib', 'samtools', false, '1.22'],
                'bcftools_call' => ['4_bcftools_lib', 'bcftools', false, '1.23'],
                'snpeff' => ['5_snpeff_lib', 'snpEff.jar', false, '5.4c'],
            ];
            foreach ($mapping as $key => [$folder,$filename,$whole,$version]) {
                $origin = rtrim($source, '/').'/'.$folder;
                $relative = 'storage/app/tool-libraries/'.$key;
                $target = base_path($relative);
                if (! is_file($origin.'/'.$filename)) {
                    $this->warn('Tidak ditemukan: '.$origin.'/'.$filename);

                    continue;
                }
                File::ensureDirectoryExists($target);
                if ($whole) {
                    File::copyDirectory($origin, $target);
                } else {
                    copy($origin.'/'.$filename, $target.'/'.$filename);
                }
                foreach (File::allFiles($target) as $copied) {
                    $original = $origin.'/'.$copied->getRelativePathname();
                    if (is_executable($original)) {
                        chmod($copied->getPathname(), 0755);
                    }
                }
                if ($key === 'snpeff' && is_file($origin.'/snpEff.config')) {
                    copy($origin.'/snpEff.config', $target.'/snpEff.config');
                }
                StepTool::where('key', $key)->update(['executable' => $relative.'/'.$filename, 'version' => $version]);
                if ($key === 'bcftools_call') {
                    StepTool::where('key', 'bcftools_filter')->update(['executable' => $relative.'/'.$filename, 'version' => $version]);
                }
            }
        }
        if ($this->option('discover')) {
            foreach (['cutadapt', 'bwa', 'freebayes'] as $key) {
                $tool = StepTool::where('key', $key)->first();
                if ($tool && ! $tool->executable) {
                    $tool->update(['executable' => $key]);
                }
            }
        }
        $rows = [];
        $missing = false;
        foreach (StepTool::all() as $tool) {
            $available = $registry->available($tool);
            $rows[] = [$tool->name, $tool->version ?? '—', $available ? 'ready' : 'missing', $tool->executable ?? '—'];
            if (! $available) {
                $missing = true;
            }
        }
        $this->table(['Tool', 'Catalog version', 'File', 'Executable'], $rows);

        return $missing ? self::FAILURE : self::SUCCESS;
    }
}

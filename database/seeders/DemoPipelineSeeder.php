<?php

namespace Database\Seeders;

use App\Models\Pipeline;
use App\Models\Step;
use App\Models\User;
use App\Services\PipelineManager;
use Illuminate\Database\Seeder;

class DemoPipelineSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::where('email', config('snpshot.admin_email'))->firstOrFail();
        if (Pipeline::where('user_id', $user->id)->where('name', 'E. coli — template analisis')->exists()) {
            return;
        }
        $steps = Step::with('tools')->orderBy('position')->get()->map(fn ($step) => ['step_id' => $step->id, 'step_tool_id' => $step->tools->first()->id, 'enabled' => true, 'parameters' => $step->tools->first()->default_parameters])->all();
        $manager = app(PipelineManager::class);
        $pipeline = $manager->create($user->id, ['name' => 'E. coli — template analisis', 'organism' => 'Escherichia coli', 'accession_code' => null, 'reference_assembly' => null, 'description' => 'Template konfigurasi tanpa data biologis dan tanpa hasil analisis. Buat pipeline baru dan upload FASTQ, FASTA serta GFF3 Anda.', 'branch_name' => 'Trimmomatic · Bowtie2 · bcftools', 'steps' => $steps]);
        $alternative = Step::with('tools')->get()->keyBy('id');
        foreach ($steps as &$row) {
            $step = $alternative[$row['step_id']];
            $key = match ($step->key) {
                'trimming' => 'cutadapt','alignment' => 'bwa','calling' => 'freebayes',default => null
            };
            if ($key) {
                $tool = $step->tools->firstWhere('key', $key);
                $row['step_tool_id'] = $tool->id;
                $row['parameters'] = $tool->default_parameters;
            }
        }unset($row);
        $manager->branch($pipeline, 'Cutadapt · BWA · FreeBayes', $steps, $pipeline->branches()->first());
    }
}

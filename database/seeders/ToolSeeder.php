<?php

namespace Database\Seeders;

use App\Models\Step;
use App\Models\StepTool;
use Illuminate\Database\Seeder;

class ToolSeeder extends Seeder
{
    public function run(): void
    {
        $items = json_decode(file_get_contents(__DIR__.'/tools.json'), true, 512, JSON_THROW_ON_ERROR);
        $manifestPath = storage_path('app/tool-libraries/manifest.json');
        $manifest = is_file($manifestPath) ? json_decode(file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR) : [];
        $position = 0;
        $steps = [];
        foreach ($items as $item) {
            if (! isset($steps[$item['step_key']])) {
                $steps[$item['step_key']] = Step::firstOrCreate(['key' => $item['step_key']], ['name' => $item['step_name'], 'position' => ++$position, 'description' => $item['description']]);
            }
            StepTool::firstOrCreate(['key' => $item['key']], ['step_id' => $steps[$item['step_key']]->id, 'name' => $item['name'], 'runtime' => $item['runtime'], 'executable' => $manifest[$item['key']]['executable'] ?? null, 'version' => $manifest[$item['key']]['version'] ?? null, 'source_url' => $item['source_url'], 'default_parameters' => $item['default_parameters'], 'parameter_schema' => $item['parameter_schema']]);
        }
    }
}

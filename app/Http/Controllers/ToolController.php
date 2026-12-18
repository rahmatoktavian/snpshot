<?php

namespace App\Http\Controllers;

use App\Models\Step;
use App\Models\StepTool;
use App\Services\ToolRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ToolController extends Controller
{
    public function __construct(private ToolRegistry $registry) {}

    public function index(): Response
    {
        $steps = Step::with('tools')->orderBy('position')->get();
        foreach ($steps as $step) {
            foreach ($step->tools as $tool) {
                $tool->setAttribute('available', $this->registry->available($tool));
                $tool->setAttribute('update_url', route('tools.update', $tool));
                $tool->setAttribute('check_url', route('tools.check', $tool));
            }
        }

        return Inertia::render('Settings/Tools', ['steps' => $steps]);
    }

    public function update(Request $request, StepTool $tool): RedirectResponse
    {
        $data = $request->validate(['executable' => 'nullable|string|max:1500', 'version' => 'nullable|string|max:100', 'enabled' => 'required|boolean', 'default_parameters' => 'required|array']);
        if (! $data['enabled'] && ! StepTool::where('step_id', $tool->step_id)->where('id', '!=', $tool->id)->where('enabled', true)->exists()) {
            throw ValidationException::withMessages(['enabled' => 'Sisakan minimal satu tool aktif pada setiap step. Step opsional dapat dilewati pada konfigurasi branch.']);
        }
        $data['default_parameters'] = $this->registry->parameters($tool, $data['default_parameters']);
        $tool->update($data);

        return back()->with('success', 'Konfigurasi tool disimpan. Run sebelumnya tetap menggunakan snapshot tersimpan.');
    }

    public function check(StepTool $tool): RedirectResponse
    {
        $result = $this->registry->check($tool);

        return back()->with($result['available'] ? 'success' : 'error', $result['message'] ?: 'Executable ditemukan.');
    }
}

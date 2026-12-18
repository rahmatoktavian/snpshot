<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('steps', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->string('name');
            $t->unsignedInteger('position');
            $t->text('description');
            $t->timestamps();
        });
        Schema::create('step_tools', function (Blueprint $t) {
            $t->id();
            $t->foreignId('step_id')->constrained()->restrictOnDelete();
            $t->string('key')->unique();
            $t->string('name');
            $t->string('version')->nullable();
            $t->text('executable')->nullable();
            $t->string('runtime')->default('native');
            $t->json('default_parameters');
            $t->json('parameter_schema');
            $t->string('source_url');
            $t->boolean('enabled')->default(true);
            $t->timestamps();
        });
        Schema::create('pipelines', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('name');
            $t->string('organism');
            $t->string('accession_code')->nullable();
            $t->string('reference_assembly')->nullable();
            $t->text('description')->nullable();
            $t->string('input_path');
            $t->string('reference_path');
            $t->string('output_path');
            $t->timestamps();
        });
        Schema::create('pipeline_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pipeline_id')->constrained()->cascadeOnDelete();
            $t->string('role');
            $t->string('name');
            $t->text('path');
            $t->unsignedBigInteger('size_bytes');
            $t->char('sha256', 64);
            $t->timestamps();
            $t->unique(['pipeline_id', 'role']);
        });
        Schema::create('pipeline_branches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pipeline_id')->constrained()->cascadeOnDelete();
            $t->foreignId('parent_branch_id')->nullable()->constrained('pipeline_branches')->restrictOnDelete();
            $t->string('name');
            $t->timestamps();
            $t->unique(['pipeline_id', 'name']);
        });
        Schema::create('pipeline_branch_steps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pipeline_branch_id')->constrained()->cascadeOnDelete();
            $t->foreignId('step_id')->constrained()->restrictOnDelete();
            $t->foreignId('step_tool_id')->nullable()->constrained()->restrictOnDelete();
            $t->unsignedInteger('position');
            $t->boolean('enabled')->default(true);
            $t->json('parameters');
            $t->timestamps();
            $t->unique(['pipeline_branch_id', 'step_id']);
        });
        Schema::create('pipeline_runs', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('pipeline_branch_id')->constrained()->restrictOnDelete();
            $t->string('status')->default('queued')->index();
            $t->json('snapshot');
            $t->text('error')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamp('cancel_requested_at')->nullable();
            $t->timestamps();
        });
        Schema::create('pipeline_step_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pipeline_run_id')->constrained()->cascadeOnDelete();
            $t->foreignId('pipeline_branch_step_id')->constrained()->restrictOnDelete();
            $t->foreignId('step_id')->constrained()->restrictOnDelete();
            $t->string('tool_key')->nullable();
            $t->string('tool_version')->nullable();
            $t->json('parameters');
            $t->json('input_artefacts')->nullable();
            $t->string('status')->default('pending');
            $t->integer('exit_code')->nullable();
            $t->json('commands')->nullable();
            $t->text('error')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
            $t->unique(['pipeline_run_id', 'pipeline_branch_step_id'], 'step_run_unique');
        });
        Schema::create('pipeline_step_output', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pipeline_step_run_id')->constrained()->cascadeOnDelete();
            $t->string('artefact_name');
            $t->string('kind')->default('data');
            $t->string('disk')->default('pipelines');
            $t->text('path');
            $t->unsignedBigInteger('size_bytes');
            $t->char('sha256', 64);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['pipeline_step_output', 'pipeline_step_runs', 'pipeline_runs', 'pipeline_branch_steps', 'pipeline_branches', 'pipeline_files', 'pipelines', 'step_tools', 'steps'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};

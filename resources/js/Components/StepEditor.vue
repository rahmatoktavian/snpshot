<script setup>
const props=defineProps({catalog:Array,modelValue:Array});const emit=defineEmits(['update:modelValue']);
const row=(id)=>props.modelValue.find(r=>r.step_id===id);
const tool=(step)=>step.tools.find(t=>t.id===row(step.id)?.step_tool_id);
function update(id,change){emit('update:modelValue',props.modelValue.map(r=>r.step_id===id?{...r,...change}:r));}
function choose(step,id){const selected=step.tools.find(t=>t.id===Number(id));update(step.id,{step_tool_id:selected.id,parameters:{...selected.default_parameters}});}
function parameter(step,key,event,schema){const value=schema.type==='string'?event.target.value:Number(event.target.value);update(step.id,{parameters:{...row(step.id).parameters,[key]:value}});}
</script>
<template>
 <div class="divide-y divide-slate-100">
  <div v-for="step in catalog" :key="step.id" class="p-5 sm:px-6" :class="{'bg-slate-50/70':!row(step.id)?.enabled}">
   <div class="grid items-start gap-4 lg:grid-cols-[210px_230px_1fr]">
    <div class="flex gap-3 pt-2"><input type="checkbox" :aria-label="`Aktifkan ${step.name}`" :checked="row(step.id)?.enabled" :disabled="['alignment','binary_alignment','calling'].includes(step.key)" @change="update(step.id,{enabled:$event.target.checked})"><div><div class="text-sm font-semibold"><span class="mr-2 text-[11px] text-slate-400">{{String(step.position).padStart(2,'0')}}</span>{{step.name}}</div><div class="mt-1 text-[11px] text-slate-400">{{row(step.id)?.enabled?'Aktif':'Dilewati'}}</div></div></div>
    <div><label :for="`tool-${step.id}`" class="field-label">Tool</label><select :id="`tool-${step.id}`" :value="row(step.id)?.step_tool_id" :disabled="!row(step.id)?.enabled" @change="choose(step,$event.target.value)"><option v-for="t in step.tools" :key="t.id" :value="t.id">{{t.name}}</option></select><div class="mt-2 flex items-center gap-1.5 text-[10px]" :class="tool(step)?.available?'text-emerald-600':'text-amber-600'"><span class="h-1.5 w-1.5 rounded-full bg-current"></span>{{tool(step)?.available?'Executable tersedia':'Executable belum dikonfigurasi'}}<span class="text-slate-400">{{tool(step)?.version}}</span></div></div>
    <div><div class="mb-2 text-xs font-semibold text-slate-500">Parameter</div><div class="grid grid-cols-2 gap-3 xl:grid-cols-3"><div v-for="(schema,key) in tool(step)?.parameter_schema" :key="key"><label :for="`param-${step.id}-${key}`" class="mb-1 block text-[10px] text-slate-400">{{schema.label}}</label><input :id="`param-${step.id}-${key}`" :type="schema.type==='string'?'text':'number'" :step="schema.type==='number'?'any':1" :min="schema.min" :max="schema.max" :value="row(step.id)?.parameters[key]" :disabled="!row(step.id)?.enabled" class="!min-h-0 !py-2 !text-xs" @input="parameter(step,key,$event,schema)"></div></div></div>
   </div>
  </div>
 </div>
</template>

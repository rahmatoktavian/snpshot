<script setup>
import { computed } from 'vue';
const props=defineProps({status:{type:String,default:'draft'}});
const colors={draft:'bg-slate-100 text-slate-500',pending:'bg-slate-100 text-slate-500',queued:'bg-amber-50 text-amber-700',running:'bg-blue-50 text-blue-700',succeeded:'bg-emerald-50 text-emerald-700',failed:'bg-rose-50 text-rose-700',skipped:'bg-slate-100 text-slate-400',cancelled:'bg-orange-50 text-orange-700'};
const labels={draft:'Draft',pending:'Pending',queued:'Queued',running:'Running',succeeded:'Done',failed:'Failed',skipped:'Skipped',cancelled:'Cancelled'};
</script>
<template><span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold" :class="colors[status]||colors.draft"><span class="h-1.5 w-1.5 rounded-full bg-current" :class="{'animate-pulse':status==='running'}"></span>{{labels[status]||status}}</span></template>

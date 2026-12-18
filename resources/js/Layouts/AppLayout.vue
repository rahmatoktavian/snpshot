<script setup>
import { ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Dna, GitBranch, Plus, Settings, LogOut, Menu } from '@lucide/vue';
const page=usePage();const open=ref(false);
</script>
<template>
 <div class="min-h-screen">
  <div v-if="open" class="fixed inset-0 z-40 bg-slate-900/40 md:hidden" @click="open=false"></div>
  <aside class="fixed inset-y-0 left-0 z-50 flex w-[238px] flex-col bg-[#1e2a4a] text-[#bdc8e0] transition-transform md:translate-x-0" :class="open?'translate-x-0':'-translate-x-full'">
   <Link :href="page.props.urls.home" class="flex h-[82px] items-center gap-3 border-b border-white/7 px-7 text-white"><div class="rounded-xl bg-[#4f6df5] p-2"><Dna :size="25"/></div><div><div class="text-[23px] font-bold tracking-tight">SNP<span class="font-normal text-[#a9bcff]">Shot</span></div></div></Link>
   <nav class="flex-1 space-y-2 px-4 py-8">
    <p class="mb-4 px-3 text-[10px] font-semibold tracking-[.18em] text-[#7586a9]">WORKSPACE</p>
    <Link :href="page.props.urls.home" @click="open=false" class="flex items-center gap-3 rounded-lg px-3 py-3 text-[13px] font-medium" :class="page.component.startsWith('Pipelines')&&!page.component.endsWith('Create')?'bg-[#30416e] text-white':'hover:bg-white/5'"><GitBranch :size="18"/> Pipelines</Link>
    <Link :href="page.props.urls.create" @click="open=false" class="flex items-center gap-3 rounded-lg px-3 py-3 text-[13px] font-medium" :class="page.component.endsWith('Create')?'bg-[#30416e] text-white':'hover:bg-white/5'"><Plus :size="18"/> Create Pipeline</Link>
    <p class="px-3 pt-8 pb-3 text-[10px] font-semibold tracking-[.18em] text-[#7586a9]">CONFIGURATION</p>
    <Link :href="page.props.urls.tools" @click="open=false" class="flex items-center gap-3 rounded-lg px-3 py-3 text-[13px] font-medium" :class="page.component.startsWith('Settings')?'bg-[#30416e] text-white':'hover:bg-white/5'"><Settings :size="18"/> Setting Step & Tools</Link>
   </nav>
  </aside>
  <div class="md:ml-[238px]">
   <header class="flex h-[66px] items-center justify-between border-b border-[#e5e9f2] bg-white px-5 sm:px-8"><div class="flex items-center gap-3"><button class="md:hidden" aria-label="Buka menu" @click="open=true"><Menu :size="21"/></button><span class="text-xs text-slate-400">Workspace <span class="mx-2 text-slate-300">/</span><span class="text-slate-600">{{page.component.startsWith('Settings')?'Configuration':'Pipelines'}}</span></span></div><div class="flex items-center gap-3"><div class="hidden text-right sm:block"><div class="text-xs font-semibold">{{page.props.auth.user.name}}</div><div class="mt-0.5 text-[10px] text-slate-400">{{page.props.auth.user.email}}</div></div><div class="flex h-8 w-8 items-center justify-center rounded-full border border-indigo-100 bg-indigo-50 text-xs font-bold text-indigo-500">R</div><Link :href="page.props.urls.logout" method="post" as="button" class="p-2 text-slate-400 hover:text-indigo-500" aria-label="Keluar"><LogOut :size="16"/></Link></div></header>
   <main class="mx-auto max-w-[1580px] p-5 sm:p-8"><div v-if="page.props.flash.success" class="flash flash-success mb-5">{{page.props.flash.success}}</div><div v-if="page.props.flash.error" class="flash flash-error mb-5">{{page.props.flash.error}}</div><div v-if="Object.keys(page.props.errors||{}).length" class="flash flash-error mb-5"><p v-for="(error,key) in page.props.errors" :key="key">{{error}}</p></div><slot/></main>
  </div>
 </div>
</template>

<script setup lang="ts">
import {nextTick,ref,watch} from 'vue';
const props=defineProps<{errors:Record<string,string>}>();
const summary=ref<HTMLDivElement|null>(null);
watch(()=>props.errors,async errors=>{if(Object.keys(errors).length){await nextTick();summary.value?.focus();}},{deep:true,immediate:true});
</script>
<template><div v-if="Object.keys(errors).length" ref="summary" role="alert" aria-live="polite" tabindex="-1" class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm leading-7 text-rose-800 outline-offset-4"><p class="font-semibold">لطفاً موارد زیر را بررسی کنید:</p><ul class="list-inside list-disc"><li v-for="(message,key) in errors" :key="key">{{message}}</li></ul></div></template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Activity, CalendarDays, LayoutDashboard, Inbox, ListTodo, FolderKanban, Bell, Mails, Archive, Folders, Files, ContactRound, Phone, Mail, MessageCircle, Handshake, Building2, Users, ShieldCheck, Globe, Settings, SlidersHorizontal, ChevronDown, Wallet } from '@lucide/vue';
import type { Component } from 'vue';
import type { NavigationGroup } from '@/Utils/navigation';
const props = defineProps<{ groups: NavigationGroup[]; idPrefix: string }>();
defineEmits<{ navigate: [] }>();
const icons: Record<string, Component> = { Activity, CalendarDays, LayoutDashboard, Inbox, ListTodo, FolderKanban, Bell, Mails, Archive, Folders, Files, ContactRound, Phone, Mail, MessageCircle, Handshake, Building2, Users, ShieldCheck, Globe, Settings, SlidersHorizontal, Wallet };
const expanded = ref<Record<string, boolean>>({});
const activeGroup = computed(() => props.groups.find(group => group.items.some(item => item.active))?.id);
watch(activeGroup, value => { if (value) expanded.value[value] = true; }, { immediate: true });
</script>

<template>
    <nav aria-label="منوی اصلی" class="space-y-2">
        <section v-for="group in groups" :key="group.id">
            <button type="button" class="flex min-h-11 w-full items-center justify-between gap-2 rounded-xl px-3 py-2 text-start text-xs font-semibold text-slate-500 hover:bg-slate-100 hover:text-slate-900 focus-visible:ring-2 focus-visible:ring-indigo-500" :aria-expanded="Boolean(expanded[group.id])" :aria-controls="`${idPrefix}-${group.id}`" @click="expanded[group.id] = !expanded[group.id]">
                <span>{{ group.label }}</span><ChevronDown aria-hidden="true" class="h-4 w-4 shrink-0" :class="{ 'rotate-180': expanded[group.id] }" />
            </button>
            <ul v-show="expanded[group.id]" :id="`${idPrefix}-${group.id}`" class="mt-1 space-y-1">
                <li v-for="item in group.items" :key="item.id">
                    <Link :href="route(item.route)" :aria-current="item.active ? 'page' : undefined" class="flex min-h-11 items-center gap-3 rounded-xl px-3 py-2 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-indigo-500 motion-reduce:transition-none" :class="item.active ? 'bg-indigo-50 text-indigo-800 ring-1 ring-inset ring-indigo-100' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-950'" @click="$emit('navigate')">
                        <component :is="icons[item.icon]" aria-hidden="true" class="h-5 w-5 shrink-0" :stroke-width="1.7" /><span class="min-w-0 break-words leading-6">{{ item.label }}</span>
                    </Link>
                </li>
            </ul>
        </section>
    </nav>
</template>

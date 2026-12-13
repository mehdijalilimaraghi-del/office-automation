<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { playNotificationSound } from '@/Utils/notificationSound';
import LiveCustomerCalls from '@/Components/LiveCustomerCalls.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import AppNavigation from '@/Components/AppNavigation.vue';
import { buildNavigation } from '@/Utils/navigation';
import { Link, router, usePage } from '@inertiajs/vue3';
import { ChevronDown, Menu, X } from '@lucide/vue';

const page = usePage();
const showingNavigationDropdown = ref(false);
const openDesktopMenu = ref<string | null>(null);
const notificationDropdownOpen = ref(false);
const unreadNotificationCount = ref(0);
const latestNotifications = ref<Array<{ id: string; type: string; title: string; message: string; url: string | null; read_at: string | null; created_at: string | null }>>([]);
let notificationRefreshTimer: number | undefined;
const reminderBanner = ref<{ id: string; title: string; message: string; url: string | null; read_at: string | null } | null>(null);
const soundBlocked = ref(false);
async function enableReminderSound(): Promise<void> {
    soundBlocked.value = (await playNotificationSound()) !== 'playing';
}
function notificationDestination(url: string | null): string {
    if (!url) return new URL(route('notifications.index'), window.location.href).pathname;
    try {
        const target = new URL(url, window.location.href);
        if (!['http:', 'https:'].includes(target.protocol)) return '/notifications';
        return target.pathname + target.search + target.hash;
    } catch { return '/notifications'; }
}
const seenReminderIds = new Set<string>();

async function refreshNotificationSummary(): Promise<void> {
    try {
        const response = await fetch(route('notifications.summary'), {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        if (!response.ok) return;
        const data = await response.json() as {
            unreadCount: number;
            notifications: Array<{ id: string; type: string; title: string; message: string; url: string | null; read_at: string | null; created_at: string | null }>;
        };
        unreadNotificationCount.value = data.unreadCount;
        latestNotifications.value = data.notifications;
        if (!reminderBanner.value) {
            for (const item of data.notifications) {
                if (item.read_at || !['task_reminder', 'archive_return_reminder'].includes(item.type) || seenReminderIds.has(item.id)) continue;
                seenReminderIds.add(item.id);
                let alreadyShown = false;
                try {
                    alreadyShown = sessionStorage.getItem('office-reminder:' + item.id) === 'shown';
                    sessionStorage.setItem('office-reminder:' + item.id, 'shown');
                } catch { /* Keep reminders available when browser storage is disabled. */ }
                if (!alreadyShown) {
                    reminderBanner.value = item;
                    void playNotificationSound().then(result => { soundBlocked.value = result !== 'playing'; });
                    break;
                }
            }
        }
    } catch {
        // Keep navigation usable if the optional notification refresh fails.
    }
}

function toggleNotificationDropdown(): void {
    openDesktopMenu.value = null;
    notificationDropdownOpen.value = !notificationDropdownOpen.value;
    if (notificationDropdownOpen.value) void refreshNotificationSummary();
}

function openNotification(item: { id: string; url: string | null; read_at: string | null }): void {
    notificationDropdownOpen.value = false;
    const destination = notificationDestination(item.url);
    const navigate = (): void => { reminderBanner.value = null; router.visit(destination); };
    if (item.read_at) {
        navigate();
        return;
    }
    router.patch(route('notifications.read', item.id), {}, {
        preserveScroll: true,
        onSuccess: navigate,
        onError: navigate,
    });
}
const navigation = computed(() => buildNavigation((page.props.auth.abilities ?? {}) as Record<string, boolean>, pattern => Boolean(route().current(pattern)), name => route().has(name)));
let previousBodyOverflow = '';
const drawer = ref<HTMLElement | null>(null);
const menuButton = ref<HTMLButtonElement | null>(null);
watch(() => page.url, () => { showingNavigationDropdown.value = false; notificationDropdownOpen.value = false; });
watch(showingNavigationDropdown, async value => {
    if (value) { previousBodyOverflow = document.body.style.overflow; document.body.style.overflow = 'hidden'; } else document.body.style.overflow = previousBodyOverflow;
    await nextTick();
    if (value) drawer.value?.querySelector<HTMLElement>('button, a')?.focus();
    else menuButton.value?.focus();
});
function drawerKey(event: KeyboardEvent): void {
    if (event.key === 'Escape') { showingNavigationDropdown.value = false; return; }
    if (event.key !== 'Tab') return;
    const nodes = Array.from(drawer.value?.querySelectorAll<HTMLElement>('button:not([disabled]), a[href]') ?? []).filter(node => !node.closest('[style*="display: none"]'));
    const first = nodes[0], last = nodes[nodes.length - 1];
    if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
    else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
}
function closeHeaderPopoversOnOutsidePointer(event: PointerEvent): void {
    if (event.target instanceof Element && !event.target.closest('[data-header-notifications]')) notificationDropdownOpen.value = false;
}
let desktopQuery: MediaQueryList | undefined;
function onDesktopChange(event: MediaQueryListEvent): void { if (event.matches) showingNavigationDropdown.value = false; }
onMounted(() => { desktopQuery = window.matchMedia('(min-width: 1280px)'); desktopQuery.addEventListener('change', onDesktopChange); document.addEventListener('pointerdown', closeHeaderPopoversOnOutsidePointer); void refreshNotificationSummary(); notificationRefreshTimer = window.setInterval(() => void refreshNotificationSummary(), 30000); });
onUnmounted(() => { desktopQuery?.removeEventListener('change', onDesktopChange); if (showingNavigationDropdown.value) document.body.style.overflow = previousBodyOverflow; document.removeEventListener('pointerdown', closeHeaderPopoversOnOutsidePointer); if (notificationRefreshTimer !== undefined) window.clearInterval(notificationRefreshTimer); });
</script>

<template>
    <LiveCustomerCalls />
    <div dir="rtl" class="app-shell min-h-screen">
        <a href="#main-content" class="sr-only fixed right-4 top-4 z-[100] rounded-xl bg-white px-4 py-3 text-indigo-800 shadow-lg focus:not-sr-only">رفتن به محتوای اصلی</a>
        <aside v-if="reminderBanner" :inert="showingNavigationDropdown || undefined" role="status" aria-live="polite" class="fixed inset-x-4 top-20 z-[80] mx-auto max-w-lg rounded-2xl border border-indigo-200 bg-white p-4 shadow-xl"><div class="flex items-start justify-between gap-3"><div><p class="font-bold text-indigo-900">{{ reminderBanner.title }}</p><p class="mt-2 text-sm leading-6 text-slate-700">{{ reminderBanner.message }}</p><button type="button" class="mt-3 inline-block text-sm font-semibold text-indigo-700" @click="openNotification(reminderBanner)">مشاهده و پیگیری</button><button v-if="soundBlocked" type="button" class="ms-4 mt-3 text-xs font-semibold text-slate-600" @click="enableReminderSound">فعال‌کردن صدای اعلان</button></div><button type="button" aria-label="بستن پیام یادآوری" class="rounded-lg px-2 py-1 text-slate-500 hover:bg-slate-100" @click="reminderBanner = null">بستن</button></div></aside>

        <header class="sticky top-0 z-40 border-b border-slate-200 bg-white/95 backdrop-blur" :inert="showingNavigationDropdown || undefined">
            <div class="flex h-16 items-center justify-between gap-3 px-4 sm:px-6">
                <div class="flex min-w-0 items-center gap-3">
                    <button ref="menuButton" type="button" aria-label="بازکردن منوی اصلی" :aria-expanded="showingNavigationDropdown" aria-controls="mobile-navigation" class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-slate-600 hover:bg-slate-100 xl:hidden" @click="showingNavigationDropdown = true"><Menu aria-hidden="true" class="h-5 w-5" /></button>
                    <Link :href="route('dashboard')" class="flex min-w-0 items-center gap-2 rounded-lg"><ApplicationLogo class="h-8 w-8 shrink-0" /><span class="truncate text-sm font-bold text-slate-800">اتوماسیون اداری</span></Link>
                </div>
                <div class="flex shrink-0 items-center gap-1">
                            <div class="relative me-3" data-header-notifications>
                                <button type="button" class="relative inline-flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 shadow-sm transition hover:bg-slate-50 hover:text-slate-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500" aria-label="اعلان‌ها" :aria-expanded="notificationDropdownOpen" aria-controls="header-notifications" @click="toggleNotificationDropdown" @keydown.escape="notificationDropdownOpen = false">
                                    <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg>
                                    <span v-if="unreadNotificationCount > 0" class="absolute -right-1 -top-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-rose-600 px-1 text-[10px] font-bold text-white ring-2 ring-white">{{ unreadNotificationCount > 99 ? '99+' : unreadNotificationCount }}</span>
                                </button>
                                <div v-if="notificationDropdownOpen" class="absolute left-0 z-50 mt-2 w-[min(24rem,calc(100vw-2rem))] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl" role="region" id="header-notifications" aria-label="فهرست اعلان‌ها">
                                    <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
                                        <div><p class="text-sm font-bold text-slate-900">اعلان‌ها</p><p class="mt-0.5 text-xs text-slate-500">{{ unreadNotificationCount }} خوانده‌نشده</p></div>
                                        <button v-if="unreadNotificationCount > 0" type="button" class="text-xs font-semibold text-indigo-700 hover:underline" @click="router.patch(route('notifications.read-all'), {}, { preserveScroll: true, onSuccess: () => void refreshNotificationSummary() })">خواندن همه</button>
                                    </div>

                                    <div v-if="latestNotifications.length === 0" class="px-4 py-8 text-center text-sm text-slate-500">اعلانی برای نمایش وجود ندارد.</div>
                                    <div v-else class="max-h-[22rem] overflow-y-auto divide-y divide-slate-100">
                                        <Link v-for="item in latestNotifications" :key="item.id" :href="item.url || route('notifications.index')" class="block px-4 py-3 transition hover:bg-slate-50" :class="{ 'bg-indigo-50/50': !item.read_at }" @click.prevent="openNotification(item)">
                                            <div class="flex items-start gap-2"><span class="mt-1.5 h-2 w-2 shrink-0 rounded-full" :class="item.read_at ? 'bg-transparent' : 'bg-indigo-600'"></span><span class="min-w-0 flex-1"><span class="block text-sm font-semibold text-slate-900">{{ item.title }}</span><span class="mt-1 block line-clamp-2 text-xs leading-5 text-slate-600">{{ item.message }}</span><span v-if="item.created_at" class="mt-1 block text-[10px] text-slate-400">{{ new Intl.DateTimeFormat('fa-IR', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(item.created_at)) }}</span></span></div>
                                        </Link>
                                    </div>
                                    <Link :href="route('notifications.index')" class="block border-t border-slate-100 px-4 py-3 text-center text-xs font-bold text-indigo-700 hover:bg-slate-50" @click="notificationDropdownOpen = false">مشاهده همه اعلان‌ها</Link>
                                </div>
                            </div>

                    <Dropdown align="left" width="48">
                        <template #trigger><button type="button" class="flex min-h-11 items-center gap-2 rounded-xl px-2 text-sm font-medium text-slate-700 hover:bg-slate-100" aria-label="حساب کاربری"><UserAvatar :name="$page.props.auth.user.name" :avatar-path="$page.props.auth.user.profile?.avatar_path" size="sm" /><span class="hidden max-w-36 truncate sm:block">{{ $page.props.auth.user.name }}</span><ChevronDown aria-hidden="true" class="h-4 w-4" /></button></template>
                        <template #content><DropdownLink :href="route('profile.edit')">پروفایل</DropdownLink><DropdownLink :href="route('logout')" method="post" as="button">خروج از حساب</DropdownLink></template>
                    </Dropdown>
                </div>
            </div>
        </header>
        <aside class="fixed bottom-0 right-0 top-16 z-30 hidden w-64 flex-col border-l border-slate-200 bg-white xl:flex" aria-label="ناوبری دسکتاپ">
            <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain p-3"><AppNavigation :groups="navigation" id-prefix="desktop-nav" /></div>
            <div class="border-t border-slate-100 p-4"><p class="truncate text-xs font-semibold text-slate-700">{{ $page.props.auth.user.name }}</p><p class="mt-1 truncate text-xs text-slate-400" dir="auto">{{ $page.props.auth.user.email }}</p></div>
        </aside>
        <div v-if="showingNavigationDropdown" class="fixed inset-0 z-[70] bg-slate-950/40 xl:hidden" @click.self="showingNavigationDropdown = false">
            <aside id="mobile-navigation" ref="drawer" role="dialog" aria-modal="true" aria-label="منوی اصلی" class="absolute inset-y-0 right-0 flex w-[min(20rem,90vw)] flex-col bg-white shadow-xl" @keydown="drawerKey">
                <div class="flex items-center justify-between border-b border-slate-100 p-3"><span class="px-2 text-sm font-bold text-slate-800">منوی سامانه</span><button type="button" aria-label="بستن منوی اصلی" class="flex h-11 w-11 items-center justify-center rounded-xl text-slate-500 hover:bg-slate-100" @click="showingNavigationDropdown = false"><X aria-hidden="true" class="h-5 w-5" /></button></div>
                <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain p-3"><AppNavigation :groups="navigation" id-prefix="mobile-nav" @navigate="showingNavigationDropdown = false" /></div>
            </aside>
        </div>
        <div :inert="showingNavigationDropdown || undefined">
            <header v-if="$slots.header" class="app-page-header xl:mr-64"><div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8"><slot name="header" /></div></header>
            <main id="main-content" tabindex="-1" class="app-main min-w-0 scroll-mt-20 xl:mr-64"><slot /></main>
        </div>
    </div>
</template>

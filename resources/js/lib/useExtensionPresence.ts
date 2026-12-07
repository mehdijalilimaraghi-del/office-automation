import { onMounted, onUnmounted, ref } from 'vue';
export type ExtensionPresence = { state: 'available' | 'ringing' | 'busy' | 'offline' | 'unknown'; observed_at: string | null };
export function useExtensionPresence() {
    const states = ref<Record<string, ExtensionPresence>>({});
    let timer: ReturnType<typeof setInterval> | undefined;
    let request: AbortController | null = null;
    let alive = true;
    async function refresh(): Promise<void> {
        if (document.hidden || request) return;
        const controller = new AbortController(); request = controller;
        const timeout = setTimeout(() => controller.abort(), 4000);
        try {
            const response = await fetch(route('telephony.presence'), { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store', signal: controller.signal });
            if (!response.ok) throw new Error('presence_unavailable');
            const data = await response.json();
            if (alive) states.value = data.extensions;
        } catch { if (alive) states.value = {}; }
        finally { clearTimeout(timeout); request = null; }
    }
    function visibility(): void { states.value = {}; if (!document.hidden) void refresh(); }
    onMounted(() => { alive = true; void refresh(); timer = setInterval(() => { void refresh(); }, 5000); document.addEventListener('visibilitychange', visibility); });
    onUnmounted(() => { alive = false; clearInterval(timer); request?.abort(); document.removeEventListener('visibilitychange', visibility); });
    return states;
}

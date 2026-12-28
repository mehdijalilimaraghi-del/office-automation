import { createServer } from 'vite';
import vue from '@vitejs/plugin-vue';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';

// Runs the actual payroll workspace and dialog in an isolated Chromium profile.
const chrome = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const run = promisify(execFile);
const profile = await mkdtemp(path.join(tmpdir(), 'payroll-browser-'));
const initial = {
    component: 'PayrollWorkspace', url: '/payroll', version: null,
    props: { errors: {}, mode: 'attendance', people: [{ id: 1, name: 'کارمند آزمایشی' }], userId: 1,
        year: 1405, month: 1, days: [{ day: 1, weekday: 0, date: '1405/01/01', holiday: false }],
        entries: [], preview: null, slipId: null },
};
const fixture = `
import { createApp, h } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import Workspace from '/resources/js/Pages/Payroll/Workspace.vue';
window.route = name => name === 'payroll.index' ? '/payroll' : '/fixture/' + name;
window.confirm = () => { throw new Error('Native confirm must not be used'); };
let visits = 0;
router.on('success', () => visits++);
const wait = async predicate => {
    for (let i = 0; i < 100; i++) {
        if (predicate()) return;
        await new Promise(resolve => setTimeout(resolve, 50));
    }
    throw new Error('Timed out waiting for UI');
};
const submit = () => document.querySelector('form').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
const button = text => [...document.querySelectorAll('button')].find(b => b.textContent.includes(text));
createInertiaApp({
    resolve: () => Workspace,
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) }).use(plugin).mount(el);
        (async () => {
            try {
                await wait(() => document.querySelector('input[type=time]'));
                submit();
                await wait(() => visits === 1);
                if (document.querySelector('dialog[open]')) throw new Error('Unexpected prompt without edits');
                const input = document.querySelector('input[type=time]');
                input.value = '08:30';
                input.dispatchEvent(new Event('input', { bubbles: true }));
                await new Promise(resolve => setTimeout(resolve, 50));
                submit();
                await wait(() => document.querySelector('dialog[open]'));
                if (visits !== 1) throw new Error('Navigation occurred before confirmation');
                button('بازگشت به صفحه').click();
                await wait(() => !document.querySelector('dialog[open]'));
                if (input.value !== '08:30') throw new Error('Cancel lost the edit');
                submit();
                await wait(() => document.querySelector('dialog[open]'));
                button('صرف‌نظر و ادامه').click();
                await wait(() => visits === 2);
                const file = document.querySelector('input[type=file]');
                const transfer = new DataTransfer();
                transfer.items.add(new File(['test'], 'attendance.xlsx'));
                file.files = transfer.files;
                file.dispatchEvent(new Event('change', { bubbles: true }));
                await new Promise(resolve => setTimeout(resolve, 50));
                submit();
                await wait(() => document.querySelector('dialog[open]'));
                button('صرف‌نظر و ادامه').click();
                await wait(() => visits === 3);
                if (document.querySelector('input[type=file]').files.length) throw new Error('Discard retained the upload');
                document.body.insertAdjacentHTML('beforeend', '<pre id="result">PASS</pre>');
            } catch (error) {
                const result = document.createElement('pre');
                result.id = 'result'; result.textContent = 'FAIL: ' + error.message;
                document.body.append(result);
            }
        })();
    },
});
`;
const server = await createServer({
    configFile: false,
    plugins: [vue(), {
        name: 'payroll-browser-fixture',
        resolveId(source) {
            if (source === 'virtual:payroll-layout-stub') return '\0payroll-layout-stub';
            if (source === 'virtual:payroll-draft-test') return '\0payroll-draft-test';
        },
        load(id) {
            if (id === '\0payroll-layout-stub') return 'export default { setup(_, { slots }) { return () => slots.default?.(); } }';
            if (id === '\0payroll-draft-test') return fixture;
        },
        configureServer(vite) {
            vite.middlewares.use(async (req, res, next) => {
                if (!req.url?.startsWith('/payroll')) return next();
                if (req.headers['x-inertia']) {
                    res.setHeader('X-Inertia', 'true');
                    res.setHeader('Content-Type', 'application/json');
                    return res.end(JSON.stringify(initial));
                }
                const page = JSON.stringify(initial).replaceAll('&', '&amp;').replaceAll("'", '&#39;');
                const html = `<!doctype html><html dir="rtl"><head><meta charset="utf-8"></head><body><div id="app" data-page='${page}'></div><script type="module" src="/@id/virtual:payroll-draft-test"></script></body></html>`;
                res.setHeader('Content-Type', 'text/html');
                res.end(await vite.transformIndexHtml('/payroll', html));
            });
        },
    }],
    resolve: { alias: [
        { find: '@/Components/PayrollLayout.vue', replacement: 'virtual:payroll-layout-stub' },
        { find: '@', replacement: path.resolve('resources/js') },
    ] },
    server: { host: '127.0.0.1', port: 0 },
});
try {
    await server.listen();
    const port = server.httpServer.address().port;
    const { stdout, stderr } = await run(chrome, ['--headless=new', '--disable-gpu', '--enable-logging=stderr', '--no-first-run',
        '--no-default-browser-check', '--disable-background-networking', '--user-data-dir=' + profile,
        '--dump-dom', '--virtual-time-budget=15000', `http://127.0.0.1:${port}/payroll`],
    { timeout: 60000, windowsHide: true, maxBuffer: 8 * 1024 * 1024 });
    const result = stdout.match(/<pre id="result">([^<]*)<\/pre>/)?.[1];
    if (result !== 'PASS') {
        console.error(stdout.slice(0, 1800), stderr.split('\n').filter(line => line.includes('CONSOLE')).slice(-8).join('\n'));
        throw new Error(result || 'Browser test did not complete');
    }
    console.log('Payroll draft navigation browser test: PASS');
} finally {
    await server.close();
    if (path.dirname(profile) === tmpdir() && path.basename(profile).startsWith('payroll-browser-')) {
        await rm(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 200 });
    }
}

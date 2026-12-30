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
    props: { errors: {}, mode: 'attendance', people: [{ id: 1, name: 'کارمند آزمایشی' }], selectedPerson: { id: 1, name: 'کارمند آزمایشی' }, availablePeople: [{ id: 2, name: 'کارمند دیگر' }], userId: 1,
        year: 1405, month: 1, shift: { start: 510, end: 1020, lunch: 30 }, workweek: 6, thursdayShift: { start: 540, end: 780, lunch: 0 }, days: [
            { day: 1, weekday: 0, date: '1405/01/01', holiday: false },
            { day: 2, weekday: 1, date: '1405/01/02', holiday: false },
            { day: 3, weekday: 2, date: '1405/01/03', holiday: false },
            { day: 4, weekday: 3, date: '1405/01/04', holiday: true },
            { day: 5, weekday: 6, date: '1405/01/05', holiday: false },
            { day: 6, weekday: 5, date: '1405/01/06', holiday: false },
        ], entries: [
            { id: 1, kind: 'attendance', month: 1, day: 2, revision: 1, payload: { Enter: '09:00', Left: '16:00' } },
            { id: 2, kind: 'attendance', month: 1, day: 3, revision: 1, payload: { Enter: '*' } },
        ], preview: null, slipId: null },
};
const fixture = `
import { createApp, h } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import Workspace from '/resources/js/Pages/Payroll/Workspace.vue';
import { fillScheduledAttendance } from '/resources/js/Utils/payrollAttendance.ts';
import { normalizeDigits } from '/resources/js/Utils/persianNumbers.ts';
window.route = name => name === 'payroll.index' ? '/payroll' : '/fixture/' + name;
window.confirm = () => { throw new Error('Native confirm must not be used'); };
let visits = 0;
router.on('success', () => visits++);
const wait = async predicate => {
    for (let i = 0; i < 100; i++) {
        if (predicate()) return;
        await new Promise(resolve => setTimeout(resolve, 50));
    }
    throw new Error('Timed out waiting for UI: ' + predicate + ' visits=' + visits + ' totals=' + [...document.querySelectorAll('dl dd')].map(n=>n.textContent).join('|'));
};
const submit = () => document.querySelector('form').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
const button = text => [...document.querySelectorAll('button')].find(b => b.textContent.includes(text));
createInertiaApp({
    resolve: () => Workspace,
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) }).use(plugin).mount(el);
        (async () => {
            try {
                await wait(() => document.querySelector('input[data-persian-time]'));
                const printLink = [...document.querySelectorAll('a')].find(a => a.textContent.trim() === 'چاپ ساعت کاری');
                if (!printLink || !printLink.href.includes('payroll.attendance.print')) throw new Error('Print action missing');
                const roster = document.querySelector('[role=combobox]');
                if (!roster) throw new Error('Custom employee combobox missing');
                roster.click();
                await wait(() => document.querySelector('[role=listbox] [role=option]'));
                const rosterOptions = [...document.querySelectorAll('[role=listbox] [role=option]')].map(n => n.textContent.trim());
                if (rosterOptions.includes('کارمند دیگر') || rosterOptions.filter(n => n === 'کارمند آزمایشی').length !== 1) throw new Error('Roster includes unrelated or duplicate employees');
                document.querySelector('[role=listbox]').dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
                await wait(() => roster.getAttribute('aria-expanded') === 'false');
                button('ثبت کارکرد کارمند دیگر').click();
                await wait(() => document.body.textContent.includes('کارمند بدون کارکرد در این دوره'));
                const pickers = [...document.querySelectorAll('[role=combobox]')];
                pickers[2].click();
                const pickerPanel = () => document.getElementById(pickers[2].getAttribute('aria-controls'));
                await wait(() => pickerPanel()?.querySelector('[role=option]'));
                if (![...pickerPanel().querySelectorAll('[role=option]')].some(n => n.textContent.trim() === 'کارمند دیگر')) throw new Error('New employee selection missing');
                pickerPanel().dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
                await wait(() => pickers[2].getAttribute('aria-expanded') === 'false');
                button('ثبت کارکرد کارمند دیگر').click();
                if (document.body.textContent.includes('گزارش کارکرد')) throw new Error('Unexpected report section');
                const year = document.querySelector('input[inputmode=numeric][pattern]');
                if (!year || year.value !== '۱۴۰۵') throw new Error('Year is not Persian');
                year.value = '1406';
                year.dispatchEvent(new Event('input', { bubbles: true }));
                if (year.value !== '۱۴۰۶' || !year.checkValidity()) throw new Error('Latin year input was not normalized');
                year.value = '۱۴۰۵';
                year.dispatchEvent(new Event('input', { bubbles: true }));
                submit();
                await wait(() => visits === 1);
                if (document.querySelector('dialog[open]')) throw new Error('Unexpected prompt without edits');
                const input = document.querySelector('input[data-persian-time]');
                input.value = '08:30';
                input.dispatchEvent(new Event('input', { bubbles: true }));
                await new Promise(resolve => setTimeout(resolve, 50));
                submit();
                await wait(() => document.querySelector('dialog[open]'));
                if (visits !== 1) throw new Error('Navigation occurred before confirmation');
                button('بازگشت به صفحه').click();
                await wait(() => !document.querySelector('dialog[open]'));
                if (normalizeDigits(input.value) !== '08:30') throw new Error('Cancel lost the edit');
                submit();
                await wait(() => document.querySelector('dialog[open]'));
                button('صرف‌نظر و ادامه').click();
                await wait(() => visits === 2 && !document.querySelector('dialog[open]'));
                const file = document.querySelector('input[type=file]');
                const transfer = new DataTransfer();
                transfer.items.add(new File(['test'], 'attendance.xlsx'));
                file.files = transfer.files;
                file.dispatchEvent(new Event('change', { bubbles: true }));
                await new Promise(resolve => setTimeout(resolve, 50));
                submit();
                await wait(() => document.querySelector('dialog[open]'));
                button('صرف‌نظر و ادامه').click();
                await wait(() => visits === 3 && !document.querySelector('dialog[open]'));
                if (document.querySelector('input[type=file]').files.length) throw new Error('Discard retained the upload');
                button('تکمیل ساعت‌ها از شیفت').click();
                await wait(() => document.querySelector('[role=status]'));
                const times = [...document.querySelectorAll('tbody tr')].map(row =>
                    [...row.querySelectorAll('input[data-persian-time]')].slice(0, 2).map(input => normalizeDigits(input.value)).join(','));
                if (times.join('|') !== '08:30,17:00|09:00,16:00|,|,|,|09:00,13:00') throw new Error('Unexpected shift fill: ' + times.join('|'));
                const totals = () => [...document.querySelectorAll('dl dd')].map(n => n.textContent).join('|');
                if (totals() !== '۰۰:۰۰|۰۱:۰۰|۱ روز|۰ روز') throw new Error(totals());
                const exit = document.querySelectorAll('tbody tr input[data-persian-time]')[1];
                exit.value = '19:00';
                exit.dispatchEvent(new Event('input', { bubbles: true }));
                await wait(() => totals() === '۰۱:۰۰|۰۰:۰۰|۱ روز|۰ روز');
                if (button('ذخیره ساعت کاری').disabled) throw new Error('Save disabled after live edit');
                const fiveDay = fillScheduledAttendance([{ day: 1, revision: 0, status: 'work', enter: '', left: '', leave: '', home: '', lunch: 0 }],
                    [{ day: 1, weekday: 5, date: '', holiday: false }], { start: 510, end: 1020, lunch: 30 }, 5, { start: 540, end: 780, lunch: 0 });
                if (fiveDay.filled || fiveDay.rows[0].enter) throw new Error('Five-day schedule filled Thursday');
                if (document.querySelector('tbody tr input[data-persian-number]').value !== '۱') throw new Error('Shift lunch not applied');
                if (visits !== 3) throw new Error('Shift fill saved without review');
                submit();
                await wait(() => document.querySelector('dialog[open]'));
                button('بازگشت به صفحه').click();
                await wait(() => !document.querySelector('dialog[open]'));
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
    { timeout: 120000, windowsHide: true, maxBuffer: 8 * 1024 * 1024 });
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

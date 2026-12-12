const fs = require('fs'), path = require('path'), cp = require('child_process');
const root = process.argv[2];
if (!root)
    throw Error('A generated fixture directory is required');
const origin = fs.readFileSync(path.join(root, 'origin.txt'), 'utf8').trim();
const profile = path.join(root, 'chrome-' + Date.now());
fs.mkdirSync(profile);
const child = cp.spawn(process.env.SALES_TEST_BROWSER || 'C:/Program Files/Google/Chrome/Application/chrome.exe', ['--headless=new', '--disable-gpu', '--no-first-run', '--remote-debugging-port=0', '--user-data-dir=' + profile, 'about:blank'], { windowsHide: true, stdio: 'ignore' });
const sleep = ms => new Promise(r => setTimeout(r, ms));
(async () => {
    let socket;
    try {
        const file = path.join(profile, 'DevToolsActivePort');
        for (let i = 0; i < 150 && !fs.existsSync(file); i++)
            await sleep(100);
        if (!fs.existsSync(file))
            throw Error('Isolated Chrome did not expose its debugging port');
        const port = fs.readFileSync(file, 'utf8').split(/\r?\n/)[0];
        const target = await (await fetch('http://127.0.0.1:' + port + '/json/new?about:blank', { method: 'PUT' })).json();
        socket = new WebSocket(target.webSocketDebuggerUrl);
        await new Promise((ok, no) => { socket.onopen = ok; socket.onerror = no; });
        let id = 0;
        const pending = new Map(), errors = [];
        socket.onmessage = e => { const m = JSON.parse(e.data); if (m.id) {
            const p = pending.get(m.id);
            pending.delete(m.id);
            if (m.error)
                p.reject(Error(m.error.message));
            else
                p.resolve(m.result);
        }
        else if (m.method === 'Network.responseReceived' && m.params.response.status >= 400)
            console.error('HTTP ' + m.params.response.status + ' ' + m.params.response.url);
        else if (m.method === 'Network.loadingFailed')
            console.error('NETWORK ' + JSON.stringify(m.params));
        else if (m.method === 'Runtime.consoleAPICalled' && m.params.type === 'error')
            (errors.push('Vue console error'), console.error('CONSOLE ' + JSON.stringify(m.params.args)));
        else if (m.method === 'Runtime.exceptionThrown')
            (console.error(JSON.stringify(m.params.exceptionDetails)), errors.push(m.params.exceptionDetails.text + ': ' + (m.params.exceptionDetails.exception?.description ?? ''))); };
        const send = (method, params = {}) => new Promise((resolve, reject) => { const n = ++id; pending.set(n, { resolve, reject }); socket.send(JSON.stringify({ id: n, method, params })); });
        const evaluate = async (expression) => { const r = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true }); if (r.exceptionDetails)
            throw Error(r.exceptionDetails.text); return r.result.value; };
        await send('Page.enable');
        await send('Network.enable');
        await send('Runtime.enable');
        const results = [];
        async function page(url, width, name) { await send('Emulation.setDeviceMetricsOverride', { width, height: 1000, deviceScaleFactor: 1, mobile: false }); await send('Page.navigate', { url: origin + url }); let ready = false; for (let i = 0; i < 100; i++) {
            await sleep(100);
            if (await evaluate('Boolean(document.querySelector("#main-content"))')) {
                ready = true;
                break;
            }
        } if (!ready)
            throw Error('Page did not render ' + url + ' ' + await evaluate('document.documentElement.outerHTML.slice(-1200)')); await evaluate('document.fonts.ready.then(()=>true)'); await sleep(200); const metrics = await evaluate('({width:innerWidth,scroll:document.documentElement.scrollWidth,main:document.querySelector("#main-content").getBoundingClientRect().right,sidebar:document.querySelector("aside[aria-label=\\"ناوبری دسکتاپ\\"]").getBoundingClientRect().left})'); if (metrics.scroll > width)
            throw Error('Overflow ' + url + ': ' + JSON.stringify(metrics)); const shot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false }); fs.writeFileSync(path.join(root, name + '.png'), Buffer.from(shot.data, 'base64')); results.push({ url, ...metrics }); }
        await page('/sales/documents/1?fixture=reference-cancelled-parent',1440,'reference-cancelled-parent');
        if(!await evaluate(`document.body.innerText.includes('این صورتحساب ابطال شده است')`))throw Error('Cancelled parent has no obsolete-record warning');
        await page('/sales/documents/1?fixture=reference-replaced-parent',390,'reference-replaced-parent');
        if(!await evaluate(`document.body.innerText.includes('این نسخه با صورتحساب ارجاعی تأییدشده جایگزین شده است')`))throw Error('Replaced parent has no obsolete-record warning');
        await page('/sales/documents/1?fixture=reference-original', 1440, 'reference-original-desktop');
        await page('/sales/documents/1?fixture=reference-original', 390, 'reference-original-mobile');
        await evaluate(`([...document.querySelectorAll('button')].find(b=>b.innerText.includes('ایجاد پیش‌نویس اصلاحی'))).click()`);
        await sleep(100);
        await sleep(350);
        if (!await evaluate(`Boolean(document.querySelector('#reference-reason'))`))
            throw Error('Reference confirmation did not open');
        const modalShot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
        fs.writeFileSync(path.join(root, 'reference-confirmation-mobile.png'), Buffer.from(modalShot.data, 'base64'));
        await evaluate(`([...document.querySelectorAll('button')].find(b=>b.innerText.trim()==='بازگشت')).click()`);
        await sleep(100);
        await page('/sales/documents/2/edit?fixture=reference-return-form', 1440, 'reference-return-desktop');
        const returnFields = await evaluate(`(()=>{const q=s=>document.querySelector(s);return {customer:q('#document-customer').readOnly,price:q('input[id^="price-"]').readOnly,identity:q('input[id^="fiscal-id-"]').readOnly,vat:q('input[id^="tax-"]').readOnly,discount:q('input[id^="discount-"]').readOnly,quantity:q('input[id^="quantity-"]').readOnly,add:[...document.querySelectorAll('button')].some(b=>b.innerText.includes('افزودن ردیف'))};})()`);
        if (!returnFields.customer || !returnFields.price || !returnFields.identity || !returnFields.vat || !returnFields.discount || returnFields.quantity || returnFields.add)
            throw Error('Return editor violated frozen-reference fields ' + JSON.stringify(returnFields));
        await page('/sales/documents/2/edit?fixture=reference-cancellation-form', 390, 'reference-cancellation-mobile');
        if (!await evaluate(`document.querySelector('form fieldset').disabled&&!document.querySelector('button[aria-label^="حذف ردیف"]')`))
            throw Error('Cancellation snapshot is editable');
        await page('/sales/documents/2/edit?fixture=reference-correction-form', 1440, 'reference-correction-desktop');
        if (!await evaluate(`document.querySelector('input[id^="fiscal-id-"]').readOnly&&!document.querySelector('input[id^="price-"]').readOnly`))
            throw Error('Correction identity/price controls are wrong');
        console.log(JSON.stringify({ referenceDialog: true, returnFields, cancellationFrozen: true, correctionIdentityFrozen: true }));
        await page('/sales/reports', 1440, 'reports-desktop');
        await page('/sales/reports', 390, 'reports-mobile');
        await page('/sales/tax', 1440, 'tax-workspace-desktop');
        await page('/sales/tax', 390, 'tax-workspace-mobile');
        await send('Page.addScriptToEvaluateOnNewDocument', { source: "Object.defineProperty(Crypto.prototype,'randomUUID',{value:undefined,configurable:true});" });
        await page('/sales/documents/create?kind=invoice', 1440, 'editor-http-compatible');
        const beforeRows = await evaluate('document.querySelectorAll("form fieldset").length');
        await evaluate(`([...document.querySelectorAll('button')].find(b=>b.innerText.includes('افزودن ردیف'))).click()`);
        await sleep(100);
        const afterRows = await evaluate('document.querySelectorAll("form fieldset").length');
        if (afterRows !== beforeRows + 1)
            throw Error('Document row addition depends on crypto.randomUUID');
        console.log(JSON.stringify({ httpRowAddition: true, beforeRows, afterRows }));
        await page('/sales', 1440, 'overview-desktop');
        await page('/sales/settings', 1440, 'settings-desktop');
        await page('/sales/settings/tax', 1440, 'tax-settings-desktop');
        await page('/sales/settings/tax', 390, 'tax-settings-mobile');
        await page('/sales/documents/create?kind=invoice', 1440, 'editor-desktop');
        await page('/sales/documents/1', 1440, 'document-desktop');
        await page('/sales/customers/1', 900, 'customer-tablet');
        await page('/sales/documents/create?kind=invoice', 390, 'editor-mobile');
        await evaluate('document.querySelector(\'[aria-label="بازکردن منوی اصلی"]\').click()');
        await sleep(200);
        const nav = await evaluate('({open:!!document.querySelector(\'#mobile-navigation\'),active:document.querySelector(\'#mobile-navigation [aria-current="page"]\')?.innerText,focus:document.activeElement?.getAttribute("aria-label")})');
        console.log(JSON.stringify({ nav, errors }));
        if (!nav.open || !nav.active) {
            const fail = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
            fs.writeFileSync(path.join(root, 'navigation-failure.png'), Buffer.from(fail.data, 'base64'));
            throw Error('Mobile drawer or active route missing');
        }
        const shot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
        fs.writeFileSync(path.join(root, 'navigation-mobile.png'), Buffer.from(shot.data, 'base64'));
        const trap = await evaluate(`(()=>{const d=document.querySelector('#mobile-navigation');const n=[...d.querySelectorAll('button:not([disabled]),a[href]')].filter(x=>x.getClientRects().length);n[n.length-1].focus();return n.length;})()`);
        await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Tab', code: 'Tab' });
        await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Tab', code: 'Tab' });
        const wrapped = await evaluate(`document.activeElement===document.querySelector('#mobile-navigation button')`);
        if (!wrapped)
            throw Error('Focus did not wrap inside mobile drawer');
        console.log(JSON.stringify({ focusTrap: wrapped, focusable: trap }));
        await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape' });
        await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Escape', code: 'Escape' });
        await sleep(200);
        const closed = await evaluate('!document.querySelector("#mobile-navigation")');
        if (!closed)
            throw Error('Escape did not close mobile drawer');
        const restored = await evaluate(`document.activeElement===document.querySelector('[aria-label="بازکردن منوی اصلی"]')`);
        if (!restored)
            throw Error('Focus did not return to menu opener');
        await evaluate(`document.querySelector('[aria-label="بازکردن منوی اصلی"]').click()`);
        await sleep(100);
        await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 1000, deviceScaleFactor: 1, mobile: false });
        await sleep(200);
        const resizeClosed = await evaluate(`!document.querySelector('#mobile-navigation')&&!document.querySelector('main').inert&&document.body.style.overflow!=='hidden'`);
        if (!resizeClosed)
            throw Error('Desktop resize left the page inert or scroll locked');
        console.log(JSON.stringify({ focusRestored: restored, desktopResize: resizeClosed }));
        if (errors.length)
            throw Error(errors.join('\n'));
        console.log(JSON.stringify({ results, nav, escape: closed, errors }));
        await send('Browser.close');
        socket.close();
    }
    catch (e) {
        console.error(e.message);
        process.exitCode = 1;
        socket?.close();
        child.kill();
    }
})();

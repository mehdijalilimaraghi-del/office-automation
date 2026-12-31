import { createServer } from 'vite';
import vue from '@vitejs/plugin-vue';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';

// Isolated browser fixture, no application database or external Bale calls.
const run = promisify(execFile);
const chrome = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const profile = await mkdtemp(path.join(tmpdir(), 'bale-browser-'));
const fixture = `
import { createApp, h, reactive, nextTick } from 'vue';
import Component from '/resources/js/Components/BaleNotificationSettings.vue';
import '/resources/css/app.css';
window.route = name => '/fixture/' + name;
const state = reactive({enabled:true, username:'OfficeTestBot', connected:true, canConfigure:true,
  pairingCode:null, notifications:false, reminders:false, calls:false, previews:false, voice_files:false,
  lastPollAt:null, lastError:null, lastDelivery:null, lastAudio:null});
const provider = new URLSearchParams(location.search).get('provider') || 'bale';
createApp({render:()=>h(Component,{state,provider})}).mount('#app');
const button = text => [...document.querySelectorAll('button')].find(b=>b.textContent.includes(text));
const label = text => [...document.querySelectorAll('label')].find(l=>l.textContent.includes(text))?.querySelector('input');
const wait = () => new Promise(resolve=>setTimeout(resolve,300));
try {
 await nextTick();
 if (!document.body.textContent.includes(provider === 'telegram' ? 'تلگرام' : 'بله')) throw Error('Provider label');
 const calls=label('تماس‌های بی‌پاسخ'), audio=label('ارسال فایل صوتی');
 if (!calls || !audio || !audio.disabled) throw Error('Initial call preferences');
 calls.click(); await nextTick();
 if (audio.disabled) throw Error('Audio consent not available');
 audio.click(); await nextTick(); calls.click(); await nextTick();
 if (audio.checked || !audio.disabled) throw Error('Audio consent retained');
 button('قطع اتصال').click(); await wait();
 if (!document.querySelector('dialog[open]')) throw Error('Confirmation did not open');
 button('بازگشت').click(); await wait();
 if (document.querySelector('dialog[open]')) throw Error('Confirmation did not close');
 state.connected=false; state.pairingCode='a'.repeat(48); await nextTick();
 if (!document.querySelector('input[readonly]')?.value.startsWith('/start ')) throw Error('Pairing command');
 if (document.documentElement.scrollWidth > innerWidth) throw Error('Horizontal overflow');
 document.body.insertAdjacentHTML('beforeend','<pre id="result">PASS</pre>');
} catch(e) { const r=document.createElement('pre'); r.id='result'; r.textContent='FAIL '+e.message; document.body.append(r); }
`;
const server = await createServer({ configFile:false, plugins:[vue(), {
    name:'bale-browser-fixture',
    resolveId(id) { if (id === 'virtual:bale-test') return '\0bale-test'; },
    load(id) { if (id === '\0bale-test') return fixture; },
    configureServer(vite) { vite.middlewares.use(async (req,res,next) => {
        if (req.url?.split('?')[0] !== '/bale-fixture') return next();
        res.setHeader('Content-Type','text/html');
        res.end(await vite.transformIndexHtml(req.url, '<!doctype html><html dir="rtl" lang="fa"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><div id="app"></div><script type="module" src="/@id/virtual:bale-test"></script></body></html>'));
    }); },
}], resolve:{alias:{'@':path.resolve('resources/js')}}, server:{host:'127.0.0.1',port:0} });
try {
    await server.listen();
    const port=server.httpServer.address().port;
    for (const provider of ['bale','telegram']) for (const width of [390,1280]) {
        const {stdout,stderr}=await run(chrome,['--headless=new','--disable-gpu','--no-first-run','--disable-background-networking',
            '--user-data-dir='+profile,'--window-size='+width+',900','--dump-dom','--virtual-time-budget=6000',`http://127.0.0.1:${port}/bale-fixture?provider=${provider}`],
            {timeout:120000,windowsHide:true,maxBuffer:8*1024*1024});
        const result=stdout.match(/<pre id="result">([^<]*)<\/pre>/)?.[1];
        if (result!=='PASS') throw Error(result || stderr.split('\n').filter(l=>l.includes('CONSOLE')).slice(-4).join('\n') || 'Browser fixture did not finish');
        console.log(`${provider} notification browser fixture ${width}: PASS`);
    }
} finally {
    await server.close();
    if (path.dirname(profile)===tmpdir() && path.basename(profile).startsWith('bale-browser-')) {
        await rm(profile,{recursive:true,force:true,maxRetries:5,retryDelay:200});
    }
}

import { createServer } from 'vite';
import vue from '@vitejs/plugin-vue';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';

const profile = await mkdtemp(path.join(tmpdir(), 'payroll-print-'));
const fixture = `
import { createApp, h, nextTick } from 'vue';
import '/resources/css/app.css';
import AttendancePrint from '/resources/js/Pages/Payroll/AttendancePrint.vue';
const days = Array.from({length:31}, (_, i) => ({day:i+1, weekday:i%7, date:'1405/01/'+String(i+1).padStart(2,'0'), holiday:i===1}));
const people = ['علی', 'مریم', 'رضا', 'زهرا'].map((name, i) => ({id:i+1, name}));
createApp({render:()=>h(AttendancePrint, {year:1405, month:1, days, people})}).mount('#app');
await nextTick();
let printed=false; window.print=()=>{printed=true};
document.querySelector('.print-button').click();
const ok = printed && document.querySelectorAll('.sheet').length===2
  && document.querySelector('.sheet').querySelectorAll('tbody tr').length===31
  && [...document.querySelectorAll('.person-name')].filter(n => n.textContent.trim()).length===4
  && [...document.querySelectorAll('tbody td')].filter(n => !n.hasAttribute('dir')).every(n => !n.textContent.trim())
  && document.querySelectorAll('tr.holiday').length===2;
const result=document.createElement('pre'); result.id='result'; result.textContent=ok?'PASS':'FAIL'; document.body.append(result);
`;
const server = await createServer({ configFile:false, plugins:[vue(), {
    name:'attendance-print-fixture',
    resolveId(id) { if (id==='virtual:print') return '\0print'; },
    load(id) { if (id==='\0print') return fixture; },
    configureServer(v) { v.middlewares.use(async (req,res,next) => {
        if (req.url!=='/test') return next();
        res.setHeader('Content-Type','text/html');
        res.end(await v.transformIndexHtml('/test','<!doctype html><html dir="rtl"><meta charset="utf-8"><div id="app"></div><script type="module" src="/@id/virtual:print"></script></html>'));
    }); },
}], resolve:{alias:{'@':path.resolve('resources/js')}}, server:{host:'127.0.0.1',port:0} });
try {
    await server.listen();
    const url = 'http://127.0.0.1:'+server.httpServer.address().port+'/test';
    const chrome = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
    const args = ['--headless=new','--disable-gpu','--no-first-run','--disable-background-networking','--user-data-dir='+profile,'--virtual-time-budget=12000'];
    const run = promisify(execFile);
    const { stdout, stderr } = await run(chrome, [...args,'--dump-dom',url], {timeout:120000,windowsHide:true,maxBuffer:8*1024*1024});
    if (!stdout.includes('<pre id="result">PASS</pre>')) {
        console.error(stdout.slice(0, 1000), stderr.split('\n').filter(line => line.includes('CONSOLE')).slice(-5).join('\n'));
        throw Error('Attendance print browser checks failed');
    }
    if (process.env.PAYROLL_PRINT_PDF) {
        await run(chrome, [...args,'--no-pdf-header-footer','--print-to-pdf='+path.resolve(process.env.PAYROLL_PRINT_PDF),url], {timeout:120000,windowsHide:true});
    }
    console.log('Monthly attendance print browser test: PASS');
} finally {
    await server.close();
    if (path.dirname(profile)===tmpdir() && path.basename(profile).startsWith('payroll-print-'))
        await rm(profile,{recursive:true,force:true,maxRetries:5,retryDelay:200});
}

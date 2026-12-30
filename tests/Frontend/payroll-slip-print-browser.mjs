import { createServer } from 'vite';
import vue from '@vitejs/plugin-vue';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';

const profile = await mkdtemp(path.join(tmpdir(), 'payroll-slip-'));
const fixture = `
import { createApp, h, nextTick } from 'vue';
import '/resources/css/app.css';
import Slip from '/resources/js/Pages/Payroll/Slip.vue';
import PrintBatch from '/resources/js/Pages/Payroll/PrintBatch.vue';
import { rialWords } from '/resources/js/Utils/rialWords.ts';
try {
const snapshot = { employee_name:'کارمند آزمایشی', days:31, base:467853519, housing:30000000,
  food:22000000, transport:0, marriage:5000000, children:0, seniority:46626728, overtime:0,
  mission:0, reward:90760452, loan:0, shortfall:1735840, insurance:24113793, tax:0,
  supplementary:0, gross:662240699, deductions:25849633, net:636391066,
  allocation:{company:320368965,personal:316022101,confirmed:true,revision:1},
  insurance_print:{income:{base:30000000,housing:30000000,food:22000000,marriage:5000000,children:0,seniority:0},days:30,employee_insurance:2100000},
  print_details:{organization:'سازمان آزمایشی', first_name:'کارمند', last_name:'آزمایشی',
    employee_code:'102', national_id:'1234567890', salary_type:3, month_days:31,
    education:'لیسانس',gender:'آقا',bank_account:'0222365398008',iban:'IR190170000000222365398008',
    overtime_minutes:0, shortfall_minutes:46, mission_days:0} };
const logoUrl='data:image/svg+xml,'+encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="80" height="80"><circle cx="40" cy="40" r="34" fill="#155e75"/></svg>');
const batch=new URLSearchParams(location.search).has('batch');
const app=createApp({render:()=>batch
  ? h(PrintBatch,{sheets:Array.from({length:5},()=>({year:1405,month:6,snapshot})),variant:'insurance',paper:'bulk',organization:'شرکت تنظیمات',logoUrl})
  : h(Slip,{slip:{year:1405,month:6,snapshot,organization:'شرکت تنظیمات',logo_url:logoUrl}})});
app.config.globalProperties.route=()=>'/payroll/mine';
app.mount('#app');
await nextTick();
let printed=false; window.print=()=>{printed=true};
await document.fonts.ready;
await document.querySelector('.organization img').decode();
document.querySelector(batch ? '.toolbar button' : '.print-button').click();
for (let i=0; i<20 && !printed; i++) await new Promise(resolve=>setTimeout(resolve,50));
const sheet=document.querySelector('.payslip');
const checks=batch ? [printed, document.querySelectorAll('.sheet-list').length===2,
 document.querySelectorAll('.payslip').length===5, sheet.textContent.includes('فیش اعلامی بیمه'),
 !sheet.textContent.includes('حساب شرکت'), sheet.textContent.includes('بیمه سهم فرد')]
 : [printed, sheet.querySelectorAll('.slip-body section').length===3,
 sheet.textContent.includes('شرکت تنظیمات'), sheet.querySelector('.organization img')?.naturalWidth===80,
 sheet.textContent.includes('خالص قابل پرداخت'),
 sheet.textContent.includes('لیسانس') && sheet.textContent.includes('حساب شرکت') && sheet.textContent.includes('حساب شخصی'),
 sheet.textContent.includes('۶۳۶٬۳۹۱٬۰۶۶'), sheet.textContent.includes('ریال'),
 rialWords(1200300)==='یک میلیون و دویست هزار و سیصد ریال',
 Math.abs(sheet.getBoundingClientRect().width-200*96/25.4)<3,
 sheet.getBoundingClientRect().height<138*96/25.4+3];
const result=document.createElement('pre'); result.id='result'; result.textContent=checks.every(Boolean)?'PASS':'FAIL '+JSON.stringify(checks); document.body.append(result);
} catch(error) { const result=document.createElement('pre'); result.id='result'; result.textContent='FAIL '+error.stack; document.body.append(result); }
`;
const server = await createServer({ configFile:false, plugins:[vue(), {
    name:'slip-print-fixture',
    enforce:'pre',
    resolveId(id) {
        if (id==='virtual:slip') return '\0slip';
        if (id==='@inertiajs/vue3') return '\0inertia-stub';
    },
    load(id) {
        if (id==='\0slip') return fixture;
        if (id==='\0inertia-stub') return "export const Head = { render: () => null }; export const Link = { render() { return null } }; export const router = { visit() {} };";
    },
    configureServer(v) { v.middlewares.use(async (req,res,next) => {
        if (!req.url?.startsWith('/test')) return next();
        res.setHeader('Content-Type','text/html');
        res.end(await v.transformIndexHtml('/test','<!doctype html><html dir="rtl"><meta charset="utf-8"><style>@media print { #result { display:none !important; } }</style><div id="app"></div><script type="module" src="/@id/virtual:slip"></script></html>'));
    }); },
}], resolve:{alias:{'@':path.resolve('resources/js')}}, server:{host:'127.0.0.1',port:0} });
try {
    await server.listen();
    const url='http://127.0.0.1:'+server.httpServer.address().port+'/test';
    const chrome=process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
    const args=['--headless=new','--disable-gpu','--no-first-run','--disable-background-networking',
        '--user-data-dir='+profile,'--virtual-time-budget=12000'];
    const run=promisify(execFile);
    const {stdout}=await run(chrome,[...args,'--dump-dom',url],{timeout:120000,windowsHide:true,maxBuffer:8*1024*1024});
    if (!stdout.includes('<pre id="result">PASS</pre>')) {
        console.error(stdout.match(/<pre id="result">([^<]*)/)?.[1] ?? stdout.slice(0,300));
        throw Error('Payslip print browser checks failed');
    }
    if (process.env.PAYROLL_SLIP_PDF) {
        await run(chrome,[...args,'--no-pdf-header-footer','--print-to-pdf='+path.resolve(process.env.PAYROLL_SLIP_PDF),url],
            {timeout:120000,windowsHide:true});
    }
    const batchUrl=url+'?batch=1';
    const batch=await run(chrome,[...args,'--dump-dom',batchUrl],{timeout:120000,windowsHide:true,maxBuffer:8*1024*1024});
    if (!batch.stdout.includes('<pre id="result">PASS</pre>')) throw Error('Insurance batch browser checks failed');
    if (process.env.PAYROLL_BATCH_PDF) {
        await run(chrome,[...args,'--no-pdf-header-footer','--print-to-pdf='+path.resolve(process.env.PAYROLL_BATCH_PDF),batchUrl],
            {timeout:120000,windowsHide:true});
    }
    console.log('Payslip print browser test: PASS');
} finally {
    await server.close();
    if (path.dirname(profile)===tmpdir() && path.basename(profile).startsWith('payroll-slip-'))
        await rm(profile,{recursive:true,force:true,maxRetries:5,retryDelay:200});
}

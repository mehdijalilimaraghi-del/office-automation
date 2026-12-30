import { createServer } from 'vite';
import vue from '@vitejs/plugin-vue';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';

const profile = await mkdtemp(path.join(tmpdir(), 'payroll-settings-'));
const fixture = `
import { createApp, h, nextTick, reactive } from 'vue';
import Settings from '/resources/js/Pages/Payroll/Settings.vue';
import axios from 'axios';
import { router } from '@inertiajs/vue3';
// Reproduce a settings page retained across a deployment without the new Inertia prop.
history.replaceState({}, '', '/office/payroll/settings');
let imported=false, reloaded=false;
router.reload = () => { reloaded=true; };
axios.defaults.adapter = async config => {
 if(config.url==='/office/payroll/holidays/import' && config.method==='post') {
  imported=JSON.parse(config.data).year===1405;
  return {config,status:200,statusText:'OK',headers:{},data:{count:1}};
 }
 if(config.url!=='/office/payroll/holidays/preview') throw Error('Wrong endpoint');
  return {config, status:200, statusText:'OK', headers:{}, data:{year:1405, fingerprint:'a'.repeat(64), source:'', offline:true, days:[{month:1,day:1,title:'نوروز',estimate:false,exists:true,current_occasion:'عنوان قبلی',occasion_changed:true}]}};
};
window.route = name => '/' + name;
const props = reactive({
 settings: {department_id:null,delegates:[],revision:1,shift_start:510,shift_end:1020,lunch_minutes:30,workweek_days:5,thursday_start:null,thursday_end:null,thursday_lunch:null},
 departments:[], people:[], canConfigure:true, canEditSettings:true, canManageRules:true,
 holidays:[{year:1404,month:1,day:1,is_active:true},{year:'1405',month:2,day:12,is_active:'0',occasion:'مناسبت ثبت‌شده'},{year:1405,month:3,day:1,is_active:true}],
 brackets:[
 {year:'1404',level:'1',lower_amount:'0',upper_amount:'100000',percent:'0',previous_tax:'0'},
 {year:'1405',level:'1',lower_amount:'0',upper_amount:'100000',percent:'0',previous_tax:'0'},
 {year:'1405',level:'2',lower_amount:'100000',upper_amount:null,percent:'10',previous_tax:'0'}
 ]});
router.post = async (url, data, options) => {
 if(url !== '/payroll.tax.save') throw Error('Wrong tax endpoint');
 props.brackets.push(Object.fromEntries(Object.entries(data).map(([key,value]) => [key, value === null ? null : String(value)])));
 await options.onSuccess?.({props:{errors:{}}});
 options.onFinish?.({});
};
createApp({render:()=>h(Settings,props)}).mount('#app');
(async()=>{
 const check=(v,m)=>{if(!v)throw Error(m)};
 const wait=async()=>{await nextTick();await new Promise(r=>setTimeout(r,250))};
 const button=t=>[...document.querySelectorAll('button')].find(b=>b.textContent.trim()===t);
 const chooseYear=async year=>{
  const trigger=[...document.querySelectorAll('label')].find(l=>l.textContent.includes('سال مالیاتی')).querySelector('[role=combobox]');
  trigger.click();await wait();
  const panel=document.getElementById(trigger.getAttribute('aria-controls'));
  [...panel.querySelectorAll('[role=option]')].find(o=>o.textContent.trim()===year).click();await wait();
 };
 try {
  await wait();
  check(![...document.querySelectorAll('option')].some(o=>o.textContent.includes('۱٬۴۰۵')),'Year contains grouping');
  check(document.querySelector('article').textContent.includes('۱۲ اردیبهشت'),'Holiday date order failed');
  check(document.querySelector('article').textContent.includes('غیرفعال'),'Holiday active state failed');
  const hs=[...document.querySelectorAll('label')].find(l=>l.textContent.includes('سال تقویم')).querySelector('select');
  check([...hs.options].filter(o=>o.value==='1405').length===1,'Duplicate holiday year');
  hs.value='1404';hs.dispatchEvent(new Event('change',{bubbles:true}));await wait();
  check(document.querySelector('article').textContent.includes('۱ فروردین'),'Holiday year selection failed');
  hs.value='1405';hs.dispatchEvent(new Event('change',{bubbles:true}));await wait();
  button('دریافت تعطیلات سال').click();await wait();
  button('دریافت پیش‌نمایش').click();await wait();
  check(document.querySelector('dialog[open]').textContent.includes('نوروز'),'Holiday preview failed');
  check(document.querySelector('dialog[open]').textContent.includes('نسخه محلی'),'Offline status missing');
  check(document.querySelector('dialog[open]').textContent.includes('عنوان قبلی'),'Previous occasion missing');
  button('تأیید و ثبت تغییرات').click();await wait();
  check(imported && reloaded,'Holiday import fallback failed');
  button('ویرایش مناسبت').click();await wait();
  check(document.querySelector('dialog[open] textarea').value==='مناسبت ثبت‌شده','Occasion editor failed');
  button('انصراف').click();await wait();
  button('ثبت تعطیلی').click();await wait();
  check(document.querySelector('dialog[open]'),'Holiday dialog did not open');
  button('انصراف').click();await wait();
  check(document.querySelectorAll('tbody tr').length===2,'Current year brackets missing');
  await chooseYear('۱۴۰۴');
  check(document.querySelectorAll('tbody tr').length===1,'Years mixed together');
  check(document.querySelector('tbody').textContent.includes('۱۰۰٬۰۰۰') || document.querySelector('tbody').textContent.includes('100'),'Year selection failed');
  button('ویرایش').click();await wait();
  check(document.querySelector('dialog[open]'),'Edit dialog did not open');
  check(!document.querySelector('dialog[open] input[type=checkbox]').checked,'Bounded bracket marked unlimited');
  const fields=[...document.querySelectorAll('dialog[open] input[data-persian-number]')];
  check(fields[0].value==='۱۴۰۴','Wrong year in dialog');
  fields[4].value='۲۵';fields[4].dispatchEvent(new Event('input',{bubbles:true}));await wait();
  check(fields[4].value==='۲۵','Persian input failed');
  button('انصراف').click();await wait();
  check(!document.querySelector('dialog[open]'),'Dialog did not close');
  button('افزودن پله').click();await wait();
  let inputs=[...document.querySelectorAll('dialog[open] input[data-persian-number]')];
  check(inputs[0].value==='۱۴۰۴' && inputs[1].value==='۲','Next level is incorrect');
  inputs[0].value='۱۴۰۶';inputs[0].dispatchEvent(new Event('input',{bubbles:true}));await wait();
  check(inputs[1].value==='۱','New year should start at level one');
  check(!document.querySelector('dialog[open] input[type=checkbox]').checked,'New bracket defaults to unlimited');
  button('انصراف').click();await wait();
  await chooseYear('۱۴۰۵');
  check(document.querySelectorAll('tbody tr').length===2,'Previous brackets disappeared after year selection');
  [...document.querySelectorAll('tbody button')].at(-1).click();await wait();
  check(document.querySelector('dialog[open] input[type=checkbox]').checked,'Existing unlimited bracket lost its setting');
  button('انصراف').click();await wait();
  button('افزودن پله').click();await wait();
  inputs=[...document.querySelectorAll('dialog[open] input[data-persian-number]')];
  check(inputs[1].value==='۳','String level incremented incorrectly');
  check(document.querySelector('dialog[open]').textContent.includes('پله آخر این سال سقف ندارد'),'Unlimited predecessor warning missing');
  check(!document.querySelector('dialog[open] input[type=checkbox]').checked,'Added bracket defaults to unlimited');
  inputs[0].value='۱۴۰۶';inputs[0].dispatchEvent(new Event('input',{bubbles:true}));await wait();
  inputs[3].value='۲۰۰۰۰۰';inputs[3].dispatchEvent(new Event('input',{bubbles:true}));await wait();
  button('ذخیره پله').click();await wait();
  check(!document.querySelector('dialog[open]') && document.querySelectorAll('tbody tr').length===1,'Saved new year not displayed');
  check(document.querySelector('tbody').textContent.includes('۲۰۰٬۰۰۰'),'Saved bracket missing');
  await chooseYear('۱۴۰۵');
  check(document.querySelectorAll('tbody tr').length===2,'Previous year lost after saving');
  document.body.insertAdjacentHTML('beforeend','<pre id="result">PASS</pre>');
 }catch(e){const p=document.createElement('pre');p.id='result';p.textContent='FAIL: '+e.message;document.body.append(p)}
})();
`;
const server=await createServer({configFile:false,plugins:[vue(),{
 name:'payroll-settings-fixture',
 resolveId(id){if(id==='virtual:layout')return '\0layout';if(id==='virtual:test')return '\0test';},
 load(id){if(id==='\0layout')return 'export default {setup(_, {slots}) {return ()=>slots.default?.()}}';if(id==='\0test')return fixture;},
 configureServer(v){v.middlewares.use(async(req,res,next)=>{
  if(req.url!=='/test')return next();
  res.setHeader('Content-Type','text/html');
  res.end(await v.transformIndexHtml('/test','<!doctype html><html dir="rtl"><meta charset="utf-8"><div id="app"></div><script type="module" src="/@id/virtual:test"></script></html>'));
 });}
}],resolve:{alias:[{find:'@/Components/PayrollLayout.vue',replacement:'virtual:layout'},{find:'@',replacement:path.resolve('resources/js')}]},server:{host:'127.0.0.1',port:0}});
try{
 await server.listen();
 const port=server.httpServer.address().port;
 const chrome=process.env.CHROME_PATH||'C:/Program Files/Google/Chrome/Application/chrome.exe';
 const {stdout}=await promisify(execFile)(chrome,['--headless=new','--disable-gpu','--no-first-run','--disable-background-networking','--user-data-dir='+profile,'--dump-dom','--virtual-time-budget=12000','http://127.0.0.1:'+port+'/test'],{timeout:120000,windowsHide:true,maxBuffer:8*1024*1024});
 const result=stdout.match(/<pre id="result">([^<]*)<\/pre>/)?.[1];
 if(result!=='PASS')throw Error(result||'Browser test did not complete');
 console.log('Payroll tax settings browser test: PASS');
}finally{await server.close();await rm(profile,{recursive:true,force:true,maxRetries:5,retryDelay:200});}

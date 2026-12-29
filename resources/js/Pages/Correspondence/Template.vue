<script setup lang="ts">
import PersianNumberInput from "@/Components/PersianNumberInput.vue";

import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { formatPageNumber } from '@/lib/pageNumbers';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch, nextTick } from 'vue';

type Role = 'meta'|'heading'|'page_number'|'appendix_page_number'|'issuer'|'header'|'footer'|'repeat'|'body';
type Kind = 'text'|'stamp'|'signature';
type PageFormat = 'number_of'|'slash'|'short'|'page';
interface ElementBox { id:string; kind:Kind; role:Role; label:string; content:string; x:number; y:number; width:number; spacing:number; font_size:number; font_family:string; page_format:PageFormat; page_prefix?:string|null; bold:boolean; align:'right'|'center'|'left'; visible:boolean; }
interface Token { key:string; label:string; }
const props = defineProps<{ elements:ElementBox[]; appendixHeading?:string|null; pageLayout:{top:number;right:number;bottom:number;left:number;header_height:number;footer_height:number}; pageSize:'A4'|'A5'; tokens:Token[]; letterheadDataUri:string|null; stampDataUri:string|null; defaultFontFamily:string; previewValues:Record<string,string>; previewBody:string }>();
const pageWidthMm = computed(() => props.pageSize === 'A5' ? 148 : 210);
const pageHeightMm = computed(() => props.pageSize === 'A5' ? 210 : 297);
const form = useForm({ elements: props.elements.map(item => ({ ...item, role: item.role ?? 'repeat', spacing: item.spacing ?? 0, font_family: item.font_family ?? 'default', page_format: item.page_format ?? 'number_of' })), page_layout: { ...props.pageLayout }, appendix_numbering_configured: true, appendix_heading: props.appendixHeading === undefined ? 'پیوست' : props.appendixHeading ?? '' });
const selectedId = ref(form.elements[0]?.id ?? '');
const previewMode = ref(false);
const previewSection = ref<'letter'|'appendix'>('letter');
const showPageLayoutDialog = ref(false);
const selected = computed(() => form.elements.find(item => item.id === selectedId.value) ?? null);
const page = ref<HTMLElement|null>(null);
const measuredBodyOffsetMm = ref(0);
let previewLayoutObserver:ResizeObserver|null=null;
const dragging = ref<{id:string; lastX:number; lastY:number}|null>(null);
const roleLabels:Record<Role,string> = { meta:'شماره و تاریخ', heading:'خطاب و موضوع', page_number:'شماره صفحه نامه', appendix_page_number:'شماره صفحه پیوست', issuer:'تنظیم‌کننده و امضا', header:'سربرگ تکرارشونده', footer:'پاصفحه تکرارشونده', repeat:'سربرگ/پاصفحه قدیمی', body:'متن اصلی نامه' };
const addableRoles = computed(() => Object.fromEntries(Object.entries(roleLabels).filter(([role]) => role !== 'repeat')) as Partial<Record<Role,string>>);
const fontOptions = [{value:'default',label:'فونت پیش‌فرض تنظیمات'},{value:'Vazirmatn',label:'وزیرمتن'},{value:'Tahoma',label:'Tahoma'},{value:'Arial',label:'Arial'},{value:'B Nazanin',label:'B Nazanin'},{value:'B Mitra',label:'B Mitra'},{value:'IRANSans',label:'IRANSans'},{value:'Times New Roman',label:'Times New Roman'}];
const roleTokens:Record<Role,string[]> = {
 meta:['{{letter_number}}','{{registration_number}}','{{date}}','{{attachment_pages}}','{{letter_type}}'],
 heading:['{{recipient_name}}','{{recipient_organization}}','{{recipient_unit}}','{{recipient_position}}','{{recipient_organizational_title_prefix}}','{{recipient_personal_title_prefix}}','{{recipient_title}}','{{subject}}'],
 page_number:[],
 appendix_page_number:[],
 issuer:['{{creator_name}}','{{creator_unit_title}}','{{creator_department_name}}','{{manager_name}}','{{manager_position}}','{{manager_title}}'],
 header:['{{organization_name}}','{{short_name}}','{{address}}','{{postal_code}}','{{tel}}','{{email}}','{{website}}'],
 footer:['{{organization_name}}','{{short_name}}','{{address}}','{{postal_code}}','{{tel}}','{{email}}','{{website}}'],
 repeat:['{{organization_name}}','{{short_name}}','{{address}}','{{postal_code}}','{{tel}}','{{email}}','{{website}}'],
 body:[]
};
const availableTokens = computed(() => props.tokens.filter(token => selected.value && roleTokens[selected.value.role].includes(token.key)));
const flowMeta = computed(() => form.elements.filter(item => item.visible && item.role === 'meta'));
const flowHeading = computed(() => form.elements.filter(item => item.visible && item.role === 'heading'));
const flowIssuer = computed(() => previewSection.value==='letter' ? form.elements.filter(item => item.visible && item.role === 'issuer') : []);
const flowBody = computed(() => form.elements.find(item => item.role === 'body' && item.visible) ?? null);
const repeating = computed(() => form.elements.filter(item => item.visible && ['header','footer','repeat'].includes(item.role)));
const pageNumberEnabled = computed(() => form.elements.some(item => item.visible && item.role === 'page_number'));
function isPageNumber(role:Role):boolean { return role==='page_number'||role==='appendix_page_number'; }
const canvasElements = computed(() => form.elements.filter(item => item.visible
 && item.role!=='body' && item.role!=='issuer'
 && (previewSection.value==='appendix'
     ? ['header','footer','repeat','appendix_page_number'].includes(item.role)
     : item.role!=='appendix_page_number')));
function setPreviewSection(section:'letter'|'appendix'):void {
 previewSection.value=section;
 const counter=form.elements.find(item=>item.role===(section==='appendix'?'appendix_page_number':'page_number'));
 if(counter)selectedId.value=counter.id;
}
watch(()=>selected.value?.role,role=>{
 if(role==='page_number')previewSection.value='letter';
 else if(role==='appendix_page_number')previewSection.value='appendix';
});
watch(previewSection,()=>{void observePreviewLayout();});
const safeAreaStyle = computed(() => ({
 top: (Math.max(form.page_layout.top,form.page_layout.header_height??0) / pageHeightMm.value * 100) + '%',
 right: (form.page_layout.right / pageWidthMm.value * 100) + '%',
 bottom: (Math.max(form.page_layout.bottom,form.page_layout.footer_height??0) / pageHeightMm.value * 100) + '%',
 left: (form.page_layout.left / pageWidthMm.value * 100) + '%',
}));
const headerZoneStyle = computed(() => ({ height: Math.max(form.page_layout.top,form.page_layout.header_height??0)+'mm' }));
const footerZoneStyle = computed(() => ({ height: Math.max(form.page_layout.bottom,form.page_layout.footer_height??0)+'mm' }));
const contentPreviewStyle = computed(() => ({
 top: Math.max(form.page_layout.top,form.page_layout.header_height??0) + 'mm',
 right: form.page_layout.right + 'mm',
 left: form.page_layout.left + 'mm',
 bottom: Math.max(form.page_layout.bottom,form.page_layout.footer_height??0) + 'mm',
}));
function addRole(role:string):void { if (role in roleLabels) addBox(role as Role); }
function addBox(role:Role, kind:Kind='text'):void {
 const id='item_'+Math.random().toString(36).slice(2,9);
 const labels:Record<Role,string> = roleLabels;
 form.elements.push({id,kind,role,label:kind==='stamp'?'مهر سازمان':kind==='signature'?'امضای مدیر واحد':labels[role],content:isPageNumber(role)||role==='body'?'':role==='meta'?'شماره: {{letter_number}}\nتاریخ: {{date}}\n{{attachment_pages}}':role==='issuer'?'{{creator_unit_title}}\n{{creator_name}}':'',x:8,y:role==='appendix_page_number'?94:role==='header'?8:role==='footer'?92:role==='repeat'?8:0,width:role==='appendix_page_number'?30:84,spacing:role==='issuer'?16:role==='body'?12:0,font_size:role==='appendix_page_number'?9:role==='meta'?10:12,font_family:'default',page_format:role==='appendix_page_number'?'page':'number_of',bold:role==='heading',align:'right',visible:true});
 selectedId.value=id;
}
function removeBox():void { if(!selected.value)return; form.elements=form.elements.filter(item=>item.id!==selectedId.value);selectedId.value=form.elements[0]?.id??''; }
function insertToken(token:string):void { if(selected.value)selected.value.content+=token; }
function pointerDown(event:PointerEvent,item:ElementBox):void {
 if(!page.value || item.role==='body')return;event.preventDefault();selectedId.value=item.id;
 dragging.value={id:item.id,lastX:event.clientX,lastY:event.clientY};
 (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
}
function roundCoordinate(value:number):number { return Math.round(value*100)/100; }
function coordinateMm(field:'x'|'y'|'width'):number {
 if(!selected.value)return 0;
 return Math.round(selected.value[field]*(field==='y'?pageHeightMm.value:pageWidthMm.value)/100*10)/10;
}
function updateCoordinateMm(field:'x'|'y'|'width',value:number | null):void {
 if(!selected.value || value === null)return;
 if(!Number.isFinite(value))return;
 selected.value[field]=roundCoordinate(value/(field==='y'?pageHeightMm.value:pageWidthMm.value)*100);
 normalizeSelectedBounds();
}
function normalizeSelectedBounds():void {
 if(!selected.value)return;
 // Element coordinates are percentages of the physical paper, not the safe text area.
 // Keeping the full 100% range allows headers/page counters to span the complete sheet.
 selected.value.width=Math.max(5,Math.min(100,roundCoordinate(Number(selected.value.width)||5)));
 selected.value.x=Math.max(0,Math.min(100-selected.value.width,roundCoordinate(Number(selected.value.x)||0)));
 selected.value.y=Math.max(0,Math.min(100,roundCoordinate(Number(selected.value.y)||0)));
}
function pointerMove(event:PointerEvent):void {
 if(!dragging.value||!page.value)return;
 const rect=page.value.getBoundingClientRect();
 if(rect.width<=0||rect.height<=0)return;
 const dx=(event.clientX-dragging.value.lastX)/rect.width*100;
 const dy=(event.clientY-dragging.value.lastY)/rect.height*100;
 const item=form.elements.find(entry=>entry.id===dragging.value?.id);if(!item)return;
 dragging.value.lastX=event.clientX;
 dragging.value.lastY=event.clientY;
 item.x=roundCoordinate(Math.max(0,Math.min(100-item.width,item.x-dx)));
 item.y=roundCoordinate(Math.max(0,Math.min(100,item.y+dy)));
}
function pointerUp():void{dragging.value=null;}
function resolvePreviewText(content:string):string {
 return content.replace(/\{\{([a-z_]+)\}\}/g,(_token,key:string)=>props.previewValues[key]??'');
}
function displayText(item:ElementBox):string {
 if(item.kind==='stamp')return props.stampDataUri?'': 'مهر سازمان';
 if(item.kind==='signature')return 'محل امضای مدیر واحد';
 if(item.role==='heading'&&!item.content.trim())return [
  [props.previewValues.recipient_organizational_title_prefix,props.previewValues.recipient_position].filter(Boolean).join(' '),
  [props.previewValues.recipient_title,props.previewValues.recipient_name].filter(Boolean).join(' '),
  [props.previewValues.recipient_organization,props.previewValues.recipient_unit].filter(Boolean).join(' - '),
  'موضوع: '+props.previewValues.subject,
 ].filter(Boolean).join('\n');
 return resolvePreviewText(item.content||item.label);
}
function flowStyle(item:ElementBox):Record<string,string> { return { width:item.width+'%', marginTop:item.spacing+'mm', fontSize:item.font_size+'px', fontWeight:item.bold?'700':'400', textAlign:item.align }; }
function resolvedFont(item:ElementBox):string { return item.font_family==='default'?props.defaultFontFamily:item.font_family; }
function elementStyle(item:ElementBox):Record<string,string> { return { right:item.x+'%', top:item.y+'%', width:item.width+'%', fontSize:item.font_size+'px', fontFamily:resolvedFont(item), fontWeight:item.bold?'700':'400', textAlign:item.align }; }
function updateBodyPreviewOffset():void {
 if(!page.value)return;
 const rect=page.value.getBoundingClientRect();
 const pxPerMm=rect.height/pageHeightMm.value;
 if(pxPerMm<=0)return;
 const safeTop=rect.top+Math.max(form.page_layout.top,form.page_layout.header_height??0)*pxPerMm;
 const preceding=Array.from(page.value.querySelectorAll<HTMLElement>('.template-flow-previous'));
 const lastBottom=preceding.reduce((bottom,element)=>Math.max(bottom,element.getBoundingClientRect().bottom),safeTop);
 measuredBodyOffsetMm.value=Math.max(0,(lastBottom-safeTop)/pxPerMm);
}
async function observePreviewLayout():Promise<void> {
 await nextTick();
 updateBodyPreviewOffset();
 previewLayoutObserver?.disconnect();
 if(typeof ResizeObserver!=='undefined'&&page.value){
  previewLayoutObserver=new ResizeObserver(()=>updateBodyPreviewOffset());
  previewLayoutObserver.observe(page.value);
  page.value.querySelectorAll<HTMLElement>('.template-flow-previous').forEach(element=>previewLayoutObserver?.observe(element));
 }
}
function bodyPreviewStyle():Record<string,string> { const item=flowBody.value; return { width:(item?.width??84)+'%', marginTop:(previewSection.value==='appendix'?0:(item?.spacing??0)+measuredBodyOffsetMm.value)+'mm', fontSize:(item?.font_size??12)+'px', fontFamily:item?resolvedFont(item):props.defaultFontFamily, fontWeight:item?.bold?'700':'400', textAlign:item?.align??'right' }; }
onMounted(()=>{void observePreviewLayout();});
watch(()=>form.elements.map(item=>[item.role,item.content,item.x,item.y,item.width,item.font_size,item.visible]),()=>{void observePreviewLayout();},{deep:true});
onBeforeUnmount(()=>previewLayoutObserver?.disconnect());
function issuerPreviewStyle(item:ElementBox):Record<string,string> { return { width:item.width+'%', marginTop:item.spacing+'mm', marginRight:`calc(${item.x*pageWidthMm.value/100}mm - ${props.pageLayout.right}mm)`, fontSize:item.font_size+'px', fontFamily:resolvedFont(item), fontWeight:item.bold?'700':'400', textAlign:item.align }; }
function pageNumberPreview(item:ElementBox):string { return formatPageNumber(item.page_format,1,item.role==='appendix_page_number'?3:5,item.role==='appendix_page_number', item.page_prefix === undefined ? undefined : item.page_prefix ?? ''); }
function pageNumberElementStyle(item:ElementBox):Record<string,string> {
 // Do not snap counters to thirds of the page. The saved x/y/width values are
 // the source of truth and must be reflected in both editor and print previews.
 return {
  right:item.x+'%',
  top:item.y+'%',
  width:item.width+'%',
  fontSize:item.font_size+'pt',
  fontFamily:resolvedFont(item),
  fontWeight:item.bold?'700':'400',
  textAlign:item.align,
  direction:item.page_format==='slash'?'ltr':'rtl',
  padding:'0',
  whiteSpace:'nowrap',
 };
}
</script>

<template>
 <Head title="طراح قالب نامه"/>
 <AuthenticatedLayout>
  <template #header><div class="flex flex-wrap items-center justify-between gap-3"><div><p class="text-xs font-semibold text-teal-700">مکاتبات</p><h2 class="mt-1 text-2xl font-bold text-slate-900">طراح قالب نامه</h2><p class="mt-1 text-sm text-slate-500">نوع هر بخش را مشخص کنید؛ متن اصلی نامه خودکار و با قالب ثبت‌شده درج می‌شود.</p></div><Link :href="route('settings.organization.edit')" class="text-sm font-semibold text-slate-600">بازگشت به تنظیمات سازمان</Link></div></template>
  <div class="bg-slate-50 py-6" dir="rtl">
   <div class="mx-auto grid max-w-[1500px] gap-5 px-4" :class="previewMode ? 'grid-cols-1' : 'xl:grid-cols-[minmax(0,1fr)_340px]'">
    <section class="overflow-auto rounded-2xl border border-slate-200 bg-slate-200 p-4">
     <div class="mx-auto mb-3 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600" :style="{maxWidth:pageWidthMm+'mm'}"><span>{{ previewMode ? 'پیش‌نمایش نمونه با اطلاعات تنظیمات سازمان' : 'پیش‌نمایش '+props.pageSize+' · محدوده هدر، فوتر و متن' }}</span><button v-if="!previewMode" type="button" class="rounded-lg border border-slate-300 bg-white px-3 py-2 font-semibold" @click="showPageLayoutDialog = true">تنظیمات محدوده چاپ</button><button type="button" class="rounded-lg bg-slate-900 px-3 py-2 font-semibold text-white" @click="previewMode = !previewMode">{{ previewMode ? 'بازگشت به ویرایش' : 'پیش‌نمایش قالب' }}</button><div v-if="!previewMode" class="flex flex-wrap gap-2"><button v-for="(label,role) in addableRoles" :key="role" type="button" :disabled="role==='body' && form.elements.some(item=>item.role==='body')" class="rounded-lg bg-white px-3 py-2 font-semibold disabled:cursor-not-allowed disabled:opacity-40" @click="addRole(role)">{{label}} +</button><button type="button" class="rounded-lg bg-white px-3 py-2" @click="addBox('issuer','stamp')">مهر +</button><button type="button" class="rounded-lg bg-white px-3 py-2" @click="addBox('issuer','signature')">امضا +</button></div></div>
     <div class="mx-auto mb-3 flex items-center gap-2" :style="{maxWidth:pageWidthMm+'mm'}" role="group" aria-label="بخش پیش‌نمایش">
      <span class="text-xs font-semibold text-slate-600">پیش‌نمایش:</span>
      <button type="button" :aria-pressed="previewSection==='letter'" class="rounded-lg border px-4 py-2 text-sm" :class="previewSection==='letter'?'border-teal-600 bg-teal-600 text-white':'border-slate-300 bg-white text-slate-700'" @click="setPreviewSection('letter')">نامه</button>
      <button type="button" :aria-pressed="previewSection==='appendix'" class="rounded-lg border px-4 py-2 text-sm" :class="previewSection==='appendix'?'border-teal-600 bg-teal-600 text-white':'border-slate-300 bg-white text-slate-700'" @click="setPreviewSection('appendix')">پیوست</button>
     </div>
     <div ref="page" :data-preview-section="previewSection" class="relative mx-auto w-full overflow-hidden bg-white shadow-xl" :style="[{aspectRatio:pageWidthMm+'/'+pageHeightMm,maxWidth:pageWidthMm+'mm'},letterheadDataUri?{backgroundImage:'url('+letterheadDataUri+')',backgroundSize:'100% 100%',backgroundPosition:'center'}:{}]" @pointermove="pointerMove" @pointerup="pointerUp" @pointercancel="pointerUp">
      <div class="pointer-events-none absolute left-0 right-0 top-0 z-0 flex items-end justify-center border-b border-dashed border-sky-400 bg-sky-100/35 text-[10px] font-semibold text-sky-800" :style="headerZoneStyle"><span class="mb-1 rounded bg-white/80 px-2 py-0.5">ناحیه رزروشده سربرگ</span></div>
      <div class="pointer-events-none absolute bottom-0 left-0 right-0 z-0 flex items-start justify-center border-t border-dashed border-amber-400 bg-amber-100/35 text-[10px] font-semibold text-amber-800" :style="footerZoneStyle"><span class="mt-1 rounded bg-white/80 px-2 py-0.5">ناحیه رزروشده پاصفحه</span></div>
      <div class="pointer-events-none absolute z-20 border border-dashed border-slate-400" :style="safeAreaStyle"><span class="absolute -top-5 right-0 rounded bg-white/90 px-1 text-[10px] text-slate-600">محدوده امن متن</span></div>
      <div class="absolute z-10 whitespace-pre-wrap text-right" :style="contentPreviewStyle">
       <div v-if="flowBody" class="whitespace-pre-wrap p-3 text-sm leading-8" :class="previewMode?'text-slate-900':'border border-dashed border-slate-300 bg-white/70 text-slate-500'" :style="bodyPreviewStyle()">
        <p v-if="!previewMode" class="mb-2 font-semibold">{{ previewSection==='appendix' ? 'متن پیوست — درج خودکار' : 'متن اصلی نامه — درج خودکار' }}</p><h2 v-if="previewSection==='appendix' && form.appendix_heading.trim()" class="font-bold">{{ form.appendix_heading }}</h2>
        <p>{{ previewSection==='appendix' ? 'این متن نمونه پیوست نامه است. شماره صفحات پیوست به‌صورت مستقل از متن اصلی نامه محاسبه می‌شود.' : previewMode ? previewBody : 'متن نامه از این قسمت آغاز می‌شود و در صورت نیاز به صفحات بعد ادامه می‌یابد.' }}</p>
       </div>
       <div v-for="item in flowIssuer" :key="item.id" class="whitespace-pre-wrap p-2 text-slate-900" :class="previewMode?'':(selectedId===item.id?'border border-dashed border-teal-600 bg-teal-50/80 ring-1 ring-teal-500':'border border-dashed border-slate-300 bg-white/70')" :style="issuerPreviewStyle(item)" @click="selectedId=item.id"><img v-if="item.kind==='stamp'&&stampDataUri" :src="stampDataUri" alt="مهر سازمان" class="pointer-events-none block h-auto w-full max-w-none object-contain"/><span v-else class="pointer-events-none">{{displayText(item)}}</span></div>
      </div>
      <div v-for="item in canvasElements" :key="item.id" :data-page-number-role="isPageNumber(item.role)?item.role:undefined" class="absolute z-10 whitespace-pre-wrap p-2 text-slate-900" :class="[previewMode?'':(selectedId===item.id?'border border-dashed border-teal-600 bg-teal-50/80 ring-1 ring-teal-500':'border border-dashed border-slate-300 bg-white/70'),['meta','heading'].includes(item.role)?'template-flow-previous':'']" :style="isPageNumber(item.role)?pageNumberElementStyle(item):elementStyle(item)" @pointerdown="!previewMode&&pointerDown($event,item)"><span class="pointer-events-none"><bdi v-if="isPageNumber(item.role)" :dir="item.page_format==='slash'?'ltr':'rtl'">{{pageNumberPreview(item)}}</bdi><template v-else>{{displayText(item)}}</template></span></div>
     </div>
    </section>
    <aside v-if="!previewMode" class="space-y-4">
     <label v-if="previewSection==='appendix'" class="block rounded-xl border border-slate-200 bg-white p-4 text-sm font-semibold">عنوان بالای پیوست<input v-model="form.appendix_heading" maxlength="80" class="mt-1 w-full rounded-lg border-slate-300"/><span class="mt-1 block text-xs font-normal text-slate-600">برای حذف عنوان، این کادر را خالی بگذارید.</span><InputError :message="form.errors.appendix_heading"/></label>
     
     <section class="rounded-2xl border border-slate-200 bg-white p-4"><div class="mb-3 flex items-center justify-between"><h3 class="font-bold">بخش‌های قالب</h3><button type="button" class="text-xs text-rose-600" @click="removeBox">حذف انتخابی</button></div><div class="space-y-1"><button v-for="item in form.elements" :key="item.id" type="button" class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-sm" :class="selectedId===item.id?'bg-teal-50 text-teal-800':'hover:bg-slate-50'" @click="selectedId=item.id"><span>{{item.label}}</span><span class="text-xs text-slate-400">{{roleLabels[item.role]}}</span></button></div></section>
     <section v-if="selected" class="space-y-3 rounded-2xl border border-slate-200 bg-white p-4">
      <h3 class="font-bold">تنظیمات بخش</h3>
      <label class="block text-xs font-semibold">نوع بخش<select v-model="selected.role" class="mt-1 w-full rounded-lg border-slate-300 text-sm"><option v-for="(label,role) in roleLabels" :key="role" :value="role">{{label}}</option></select></label>
      <label class="block text-xs font-semibold">عنوان<input v-model="selected.label" class="mt-1 w-full rounded-lg border-slate-300 text-sm"/></label>
      <label v-if="selected.kind==='text' && !['page_number','appendix_page_number','body'].includes(selected.role)" class="block text-xs font-semibold">متن / الگو<textarea v-model="selected.content" rows="3" class="mt-1 w-full rounded-lg border-slate-300 text-sm"/></label>
      <p v-if="selected.role==='heading' && selected.kind==='text'" class="rounded-lg bg-slate-50 p-2 text-xs leading-5">با خالی گذاشتن متن، خطاب پیش‌فرض نمایش داده می‌شود. برای چیدمان دلخواه، متغیرهای زیر را به متن اضافه کنید. مقدار هر متغیر از مخاطب انتخاب‌شده خوانده می‌شود.</p>
      <p v-if="isPageNumber(selected.role)" class="rounded-lg bg-slate-50 p-2 text-xs leading-5">شماره صفحات نامه و پیوست مستقل هستند. قالب، موقعیت و ظاهر هرکدام را جدا تنظیم کنید. نمونه نامه ۵ صفحه و نمونه پیوست ۳ صفحه دارد؛ در خروجی، تعداد واقعی صفحات هر بخش نمایش داده می‌شود.</p>
      <p v-if="selected.role==='body'" class="rounded-lg bg-slate-50 p-2 text-xs leading-5">این المان محتوای نامه را کنترل نمی‌کند؛ فاصله از بخش قبلی، عرض و قلم بدنه را تنظیم می‌کند. متن واقعی به‌صورت خودکار از نامه خوانده می‌شود.</p>
      <p v-if="selected.role==='issuer'" class="rounded-lg bg-slate-50 p-2 text-xs leading-5">این بخش پس از متن نامه قرار می‌گیرد. برای المان متنی این بخش، متغیرهای نام تنظیم‌کننده، عنوان و نام واحد ایجادکننده، نام مدیر واحد و سمت/عنوان سازمانی مدیر در دسترس است. فاصله منفی باعث هم‌پوشانی با بخش قبلی می‌شود؛ برای قرار گرفتن مهر یا امضا روی نام تنظیم‌کننده از مقدار منفی استفاده کنید.</p>
      <p v-if="selected.role==='repeat'" class="rounded-lg bg-slate-50 p-2 text-xs leading-5">این بخش در مختصات تعیین‌شده در تمام صفحات تکرار می‌شود؛ برای هدر آن را نزدیک بالای صفحه و برای فوتر نزدیک پایین صفحه قرار دهید. محدوده بدنه چاپ با حاشیه‌ها و ناحیه‌های رزروشده سربرگ و پاصفحه محافظت می‌شود.</p>
      <div class="grid grid-cols-2 gap-2">
       <label class="text-xs">عرض (mm)<PersianNumberInput :model-value="coordinateMm('width')" :min="10" :max="pageWidthMm" :step="0.5" @update:model-value="updateCoordinateMm('width', $event)" class="mt-1 w-full rounded-lg border-slate-300"/><span class="mt-1 block text-[11px] font-normal text-slate-500">با افزایش عرض، موقعیت از راست در صورت نیاز خودکار اصلاح می‌شود تا المان از صفحه بیرون نزند.</span></label>
       <label v-if="selected.role==='issuer' || selected.role==='body'" class="text-xs">فاصله از بخش قبل (mm)<PersianNumberInput v-model="selected.spacing" :min="selected.role==='body'?0:-80" :max="80" :step="0.5" class="mt-1 w-full rounded-lg border-slate-300"/></label>
       <label v-if="['meta','heading','header','footer','repeat','page_number','appendix_page_number'].includes(selected.role)" class="text-xs">موقعیت از بالای صفحه (mm)<PersianNumberInput :model-value="coordinateMm('y')" :min="0" :max="pageHeightMm" :step="0.5" @update:model-value="updateCoordinateMm('y', $event)" class="mt-1 w-full rounded-lg border-slate-300"/></label>
       <label v-if="selected.role!=='body'" class="text-xs">موقعیت از راست صفحه (mm)<PersianNumberInput :model-value="coordinateMm('x')" :min="0" :max="pageWidthMm-coordinateMm('width')" :step="0.5" @update:model-value="updateCoordinateMm('x', $event)" class="mt-1 w-full rounded-lg border-slate-300"/></label>
       <label v-if="selected.kind==='text'" class="text-xs">اندازه قلم<PersianNumberInput v-model="selected.font_size" :min="7" :max="48" class="mt-1 w-full rounded-lg border-slate-300"/></label>
       <label v-if="selected.kind==='text'" class="text-xs">نوع قلم<select v-model="selected.font_family" class="mt-1 w-full rounded-lg border-slate-300"><option v-for="font in fontOptions" :key="font.value" :value="font.value">{{font.label}}</option></select></label>
       <label v-if="isPageNumber(selected.role)" class="col-span-2 text-xs">قالب شماره صفحه<select v-model="selected.page_format" class="mt-1 w-full rounded-lg border-slate-300"><option value="number_of">۱ از ۵</option><option value="slash">۱/۵</option><option value="short">ص۱ از ۵</option><option value="page">صفحه ۱ از ۵</option></select></label>
       <label v-if="selected.role==='appendix_page_number'" class="col-span-2 text-xs">عبارت قبل از شماره صفحه<input :value="selected.page_prefix === undefined ? 'پیوست' : selected.page_prefix ?? ''" maxlength="80" @input="selected.page_prefix = ($event.target as HTMLInputElement).value" class="mt-1 w-full rounded-lg border-slate-300"/><span class="mt-1 block text-slate-600">کادر خالی یعنی فقط شماره صفحه نمایش داده شود.</span></label>
       <label class="text-xs">تراز<select v-model="selected.align" class="mt-1 w-full rounded-lg border-slate-300"><option value="right">راست</option><option value="center">وسط</option><option value="left">چپ</option></select></label>
      </div>
      <label v-if="selected.kind==='text'" class="flex items-center gap-2 text-sm"><input v-model="selected.bold" type="checkbox"/> قلم ضخیم</label>
      <label class="flex items-center gap-2 text-sm"><input v-model="selected.visible" type="checkbox"/> نمایش در خروجی</label>
      <div v-if="selected.kind==='text' && availableTokens.length" class="border-t pt-3"><p class="mb-2 text-xs font-bold">متغیرهای مرتبط با این بخش</p><div class="grid gap-1.5"><button v-for="token in availableTokens" :key="token.key" type="button" class="rounded-md bg-slate-100 px-2 py-2 text-right text-xs hover:bg-teal-50 focus-visible:ring-2 focus-visible:ring-teal-600" @click="insertToken(token.key)"><span class="block font-medium">{{token.label}}</span><code dir="ltr" class="mt-1 block break-all text-left text-slate-600">{{token.key}}</code></button></div></div>
     </section>
     <div class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs leading-6 text-amber-900">محتوای نامه به‌صورت خودکار از متن ثبت‌شده نامه درج می‌شود؛ المان «متن اصلی نامه» فقط محل شروع، عرض و ظاهر بدنه را کنترل می‌کند. فاصله منفی امکان هم‌پوشانی مهر و امضا با نام تنظیم‌کننده را فراهم می‌کند. اجزای تکرارشونده در هر دو بخش نمایش داده می‌شوند؛ شماره صفحه نامه و پیوست فقط در بخش مربوط به خودشان نمایش داده می‌شوند. تنظیمات چاپ {{props.pageSize}} از پنجره «تنظیمات محدوده چاپ» انجام می‌شود؛ فاصله بدنه از بخش قبلی فقط در ابتدای متن اعمال می‌شود و در صفحه‌های بعد تکرار نمی‌شود.</div>
     <PrimaryButton class="w-full justify-center" :disabled="form.processing" @click="form.put(route('correspondence.template.update'))">ذخیره قالب نامه</PrimaryButton><InputError :message="form.errors.elements"/>
    </aside>
    <div v-if="showPageLayoutDialog" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4" @click.self="showPageLayoutDialog=false" @keydown.esc="showPageLayoutDialog=false">
     <section role="dialog" aria-modal="true" aria-labelledby="page-layout-title" class="max-h-[90vh] w-full max-w-xl overflow-y-auto rounded-2xl bg-white p-5 shadow-2xl">
      <div class="mb-4 flex items-center justify-between"><div><h3 id="page-layout-title" class="text-lg font-bold">تنظیمات محدوده چاپ {{props.pageSize}}</h3><p class="mt-1 text-xs text-slate-500">حاشیه متن و فضای رزروشده سربرگ و پاصفحه مستقل هستند.</p></div><button type="button" class="rounded-lg px-3 py-2 text-slate-500 hover:bg-slate-100" aria-label="بستن" @click="showPageLayoutDialog=false">✕</button></div>
      <div class="grid grid-cols-2 gap-3">
       <label class="text-sm">حاشیه متن از بالا (mm)<PersianNumberInput v-model="form.page_layout.top" :min="5" :max="80" :step="0.5" class="mt-1 w-full rounded-lg border-slate-300"/></label>
       <label class="text-sm">حاشیه متن از پایین (mm)<PersianNumberInput v-model="form.page_layout.bottom" :min="5" :max="70" :step="0.5" class="mt-1 w-full rounded-lg border-slate-300"/></label>
       <label class="text-sm">حاشیه متن از راست (mm)<PersianNumberInput v-model="form.page_layout.right" :min="5" :max="50" :step="0.5" class="mt-1 w-full rounded-lg border-slate-300"/></label>
       <label class="text-sm">حاشیه متن از چپ (mm)<PersianNumberInput v-model="form.page_layout.left" :min="5" :max="50" :step="0.5" class="mt-1 w-full rounded-lg border-slate-300"/></label>
       <label class="text-sm">ارتفاع ناحیه سربرگ (mm)<PersianNumberInput v-model="form.page_layout.header_height" :min="0" :max="100" :step="0.5" class="mt-1 w-full rounded-lg border-slate-300"/></label>
       <label class="text-sm">ارتفاع ناحیه پاصفحه (mm)<PersianNumberInput v-model="form.page_layout.footer_height" :min="0" :max="70" :step="0.5" class="mt-1 w-full rounded-lg border-slate-300"/></label>
      </div>
      <p class="mt-4 rounded-lg bg-slate-50 p-3 text-xs leading-6 text-slate-600">ناحیه‌های رنگی سربرگ و پاصفحه و کادر خط‌چین محدوده امن متن را در پیش‌نمایش نشان می‌دهند. بدنه نامه خارج از این محدوده‌ها قرار می‌گیرد.</p>
      <div class="mt-5 flex justify-end gap-2"><button type="button" class="rounded-lg border border-slate-300 px-4 py-2 text-sm" @click="showPageLayoutDialog=false">بستن</button><button type="button" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white" @click="showPageLayoutDialog=false">اعمال تنظیمات</button></div>
     </section>
    </div>
   </div>
  </div>
 </AuthenticatedLayout>
</template>

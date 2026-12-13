export type SourceType =
    | "task"
    | "letter"
    | "request"
    | "sales_document"
    | "call";
export const sourceLabels: Record<string, string> = {
    task: "دستورکارها",
    letter: "مکاتبات",
    request: "درخواست‌های سازمانی",
    sales_document: "اسناد فروش",
    call: "تماس‌ها",
};
export const eventLabels: Record<string, string> = {
    "task.completed": "تکمیل دستورکار",
    "letter.registered": "ثبت نامه",
    "request.approved": "تأیید نهایی درخواست",
    "sales_document.approved": "تأیید سند فروش",
    "sla.exceeded": "گذشتن از مهلت و ارجاع تأخیر",
};
export const statusLabels: Record<string, string> = {
    todo: "انجام‌نشده",
    observed: "مشاهده‌شده",
    in_progress: "در حال انجام",
    submitted: "در انتظار تأیید",
    completed: "تکمیل‌شده",
    cancelled: "لغوشده",
    cannot_continue: "امکان ادامه ندارد",
    draft: "پیش‌نویس",
    returned: "برگشتی",
    rejected: "ردشده",
    approved: "تأییدشده",
    withdrawn: "پس‌گرفته‌شده",
    fulfilled: "انجام‌شده",
    registered: "ثبت‌شده",
    converted: "تبدیل‌شده",
    awaiting_registration: "در انتظار ثبت",
    awaiting_manager_approval: "در انتظار تأیید مدیر",
    letter_draft_pending_manager: "بررسی پیش‌نویس مدیر",
    dispatched: "ارسال‌شده",
    unspecified: "بدون گردش فعال",
    general_review_pending_manager: "بررسی مدیر",
    letter_creation_by_manager: "تهیهٔ نامه توسط مدیر",
    letter_draft_pending_employee: "تهیهٔ پیش‌نویس",
    assigned_to_employee: "ارجاع به کارشناس",
    result_pending_manager: "تأیید نتیجه توسط مدیر",
    returned_for_correction: "برگشت برای اصلاح",
    awaiting_dispatch: "در انتظار ارسال",
    project_review_pending_manager: "بررسی درخواست پروژه",
    project_request_approved: "درخواست پروژه تأیید شده",
    approved_for_registration: "آمادهٔ ثبت نهایی",
    completed_with_result: "اقدام انجام‌شده",
    workflow_completed: "گردش تکمیل‌شده",
    letter_registered: "نامه ثبت‌شده",
    answered: "پاسخ‌داده‌شده",
    missed: "پاسخ داده نشد",
    busy: "اشغال",
    failed: "ناموفق",
    abandoned: "قطع توسط تماس‌گیرنده",
    dialed: "شماره‌گیری‌شده",
    voicemail: "پیام صوتی",
};
export const basisLabels: Record<string, string> = {
    created_at: "زمان ایجاد",
    submitted_at: "زمان ارسال برای تأیید",
    review_requested_at: "زمان درخواست بررسی مدیر",
    registered_at: "زمان ثبت نامه",
    due_date: "تاریخ سررسید دستورکار",
};
export const recipientLabels: Record<string, string> = {
    owner: "مسئول یا درخواست‌کننده",
    manager: "مدیر فعلی واحد یا پروژه",
    current_approver: "تأییدکنندهٔ فعلی",
};
export const slaStatuses: Record<string, string> = {
    open: "در مهلت",
    overdue: "مهلت گذشته",
    escalated: "تأخیر ارجاع شد",
    resolved: "بسته‌شده",
    superseded: "سیاست یا مبنا تغییر کرد",
    suspended: "متوقف به علت تغییر دسترسی",
};
export const runStatuses: Record<string, string> = {
    pending: "در صف",
    retry: "در انتظار تلاش بعدی",
    completed: "انجام‌شده",
    cancelled: "لغو به علت تغییر شرایط",
    failed: "ناموفق",
};
export const errorLabels: Record<string, string> = {
    authorization_revoked: "دسترسی مسئول سیاست تغییر کرده است",
    recipient_unavailable: "مخاطبِ فعال و مجاز پیدا نشد",
    authorization_or_rule_changed: "قاعده یا دسترسی اجرا تغییر کرده است",
    validation_or_authorization_changed: "الگو، ورودی یا دسترسی معتبر نیست",
    execution_failed: "اجرا ناموفق بود؛ تلاش بعدی طبق برنامه انجام می‌شود",
};
export interface SourceOption {
    type: string;
    label: string;
    bases: string[];
    statuses: string[];
}
export function intelligenceDate(value: string | null): string {
    return value
        ? new Intl.DateTimeFormat("fa-IR", {
              dateStyle: "medium",
              timeStyle: "short",
              timeZone: "Asia/Tehran",
          }).format(new Date(value))
        : "—";
}
export function exactRial(value: string): string {
    return BigInt(value).toLocaleString("fa-IR");
}

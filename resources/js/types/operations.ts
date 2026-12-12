export const requestKinds: Record<string, string> = {
    personnel: "درخواست پرسنلی",
    leave: "مرخصی",
    purchase: "خرید",
    purchase_order: "سفارش خرید",
    stock: "کالا از انبار",
    asset: "تخصیص دارایی",
    maintenance: "تعمیر و نگهداری",
};
export const requestStatuses: Record<string, string> = {
    draft: "پیش‌نویس",
    submitted: "در انتظار تأیید",
    returned: "برگشت برای اصلاح",
    rejected: "رد شده",
    approved: "تأیید شده",
    withdrawn: "پس گرفته شده",
    fulfilled: "انجام شده",
    cancelled: "لغو شده",
};
export interface BusinessRequest {
    id: number;
    title: string;
    kind: string;
    status: string;
    revision: number;
    generation: number;
    approval_step: number;
    approval_policy: Array<{ label?: string; type: string; id: number }>;
    requester?: { id: number; name: string };
    department?: { id: number; name: string };
    updated_at: string;
    submitted_at: string | null;
}
export interface OperationsPage<T> {
    data: T[];
    total: number;
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}
export function operationsDate(value: string | null): string {
    return value
        ? new Intl.DateTimeFormat("fa-IR", {
              dateStyle: "medium",
              timeStyle: "short",
              timeZone: "Asia/Tehran",
          }).format(new Date(value))
        : "—";
}

export function inventoryQuantity(value: number | string): string {
    const n = BigInt(value);
    const sign = n < 0n ? "-" : "";
    const a = n < 0n ? -n : n;
    const whole = a / 1000n;
    const fraction = (a % 1000n).toString().padStart(3, "0").replace(/0+$/, "");
    return (
        sign + whole.toLocaleString("fa-IR") + (fraction ? "٫" + fraction : "")
    );
}

export const assetStates: Record<string, string> = {
    available: "آمادهٔ تحویل",
    assigned: "تحویل‌شده",
    maintenance: "در حال تعمیر",
    retired: "خارج از خدمت",
};
export const assetActions: Record<string, string> = {
    assign: "تحویل دارایی",
    return: "بازگشت دارایی",
    maintenance_start: "شروع تعمیر",
    maintenance_complete: "پایان تعمیر و سرویس",
    retire: "خروج از خدمت",
};

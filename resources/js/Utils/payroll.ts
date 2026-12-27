export const payrollMonths = ["فروردین", "اردیبهشت", "خرداد", "تیر", "مرداد", "شهریور", "مهر", "آبان", "آذر", "دی", "بهمن", "اسفند"];
export const salaryFields: Record<string, string> = {
    Base: "حقوق روزانه", Saati: "نرخ ساعتی", Maskan: "مسکن", Bon: "بن", RoundTrip: "ایاب و ذهاب",
    Marriage: "تأهل", Children: "اولاد", Sanavat: "سنوات روزانه", Reward: "پاداش",
    BimeTakmili: "بیمه تکمیلی", BimeDastmozd: "مزد مشمول بیمه", BimeMazaya: "مزایای مشمول بیمه",
    Karkard: "روز کارکرد", KarkardBime: "روز بیمه",
};
export const slipLabels: Record<string, string> = {
    days: "روز کارکرد", base: "حقوق پایه", seniority: "سنوات", housing: "مسکن", food: "بن",
    transport: "ایاب و ذهاب", marriage: "تأهل", children: "اولاد", reward: "پاداش",
    overtime: "اضافه کار", mission: "مأموریت", insurance: "بیمه", tax: "مالیات", loan: "وام",
    shortfall: "کسری کار", supplementary: "بیمه تکمیلی", gross: "جمع درآمد", deductions: "جمع کسورات",
    net: "خالص حقوق", paid: "پرداختی",
};
export const faNumber = (n: unknown) => Number(n ?? 0).toLocaleString("fa-IR");
export function requestId(): string {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = Array.from(bytes, b => b.toString(16).padStart(2, "0")).join("");
    return `${hex.slice(0,8)}-${hex.slice(8,12)}-${hex.slice(12,16)}-${hex.slice(16,20)}-${hex.slice(20)}`;
}
export function durationMinutes(value: unknown): number {
    if (typeof value === "number") return value;
    const match = /^(\d+):(\d{2})$/.exec(String(value ?? ""));
    return match ? Number(match[1]) * 60 + Number(match[2]) : Number(value) || 0;
}

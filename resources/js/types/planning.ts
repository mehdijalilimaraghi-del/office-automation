export type MeetingStatus = "draft" | "scheduled" | "cancelled" | "completed";
export interface MeetingParticipant {
    id: number;
    user_id: number;
    response: "pending" | "accepted" | "tentative" | "declined";
    user: { id: number; name: string };
}
export interface Meeting {
    id: number;
    title: string;
    location: string | null;
    organizer_id: number;
    organizer?: { id: number; name: string };
    starts_at: string;
    ends_at: string;
    status: MeetingStatus;
    revision: number;
    agenda: string[];
    reminder_minutes: number;
    participants?: MeetingParticipant[];
    cancellation_reason?: string | null;
}
export const meetingStatus: Record<MeetingStatus, string> = {
    draft: "پیش‌نویس",
    scheduled: "برنامه‌ریزی‌شده",
    cancelled: "لغوشده",
    completed: "برگزارشده",
};
export const responses: Record<string, string> = {
    pending: "در انتظار پاسخ",
    accepted: "می‌آیم",
    tentative: "احتمالاً می‌آیم",
    declined: "نمی‌آیم",
};
export function meetingDate(value: string): string {
    const d = new Date(value);
    return Number.isNaN(d.getTime())
        ? "—"
        : new Intl.DateTimeFormat("fa-IR", {
              dateStyle: "long",
              timeStyle: "short",
              timeZone: "Asia/Tehran",
          }).format(d);
}
export function localMeetingInput(value: string): string {
    const f = new Intl.DateTimeFormat("en-CA", {
        timeZone: "Asia/Tehran",
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
        hour: "2-digit",
        minute: "2-digit",
        second: "2-digit",
        hourCycle: "h23",
    });
    const p = Object.fromEntries(
        f.formatToParts(new Date(value)).map((i) => [i.type, i.value]),
    );
    return `${p.year}-${p.month}-${p.day}T${p.hour}:${p.minute}:${p.second}`;
}

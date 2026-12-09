export type EmailAccount = {
    id: number;
    name: string;
    address: string;
    department_id: number;
    sent_folder: string;
    trash_folder: string;
    signature: string | null;
};
export type MailAddress = { address: string; name: string };
export type MailSummary = {
    uid: number;
    subject: string;
    from: MailAddress[];
    to: MailAddress[];
    cc: MailAddress[];
    reply_to: MailAddress[];
    date: string | null;
    seen: boolean;
    flagged: boolean;
    message_id: string;
};
export type MailMessage = MailSummary & {
    text: string;
    html: string;
    links: { text: string; url: string }[];
    attachments: { part: number; name: string; size: number }[];
};
export type EmailDraft = {
    id: number;
    subject: string;
    body: string;
    recipients: { to: string[]; cc: string[]; bcc: string[] };
    status: string;
    revision: number;
    error_code: string | null;
    sent_copy_saved: boolean;
    sent_at: string | null;
    attachments: { id: number; name: string; size: number }[];
};
export const emailDate = (date: string | null): string =>
    date && !Number.isNaN(Date.parse(date))
        ? new Intl.DateTimeFormat('fa-IR', {
              dateStyle: 'medium',
              timeStyle: 'short',
              timeZone: 'Asia/Tehran',
          }).format(new Date(date))
        : '—';

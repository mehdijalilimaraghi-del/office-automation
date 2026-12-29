import { durationMinutes } from "./payroll";

export type AttendanceRow = {
    day: number;
    revision: number;
    status: string;
    enter: string;
    left: string;
    leave: string;
    home: string;
    lunch: number;
};

export type PayrollDay = { day: number; weekday: number; date: string; holiday: boolean };
export type PayrollShift = { start: number | null; end: number | null; lunch: number | null };

export function validAttendanceShift(shift: PayrollShift): boolean {
    return shift.start !== null && shift.end !== null && shift.lunch !== null
        && Number.isInteger(shift.start) && Number.isInteger(shift.end) && Number.isInteger(shift.lunch)
        && shift.start >= 0 && shift.end < 1440 && shift.end > shift.start && shift.lunch >= 0 && shift.lunch < shift.end - shift.start;
}

function clock(minutes: number): string {
    return String(Math.floor(minutes / 60)).padStart(2, '0') + ':' + String(minutes % 60).padStart(2, '0');
}

/** Fill only empty working days. Existing times and absence statuses remain untouched. */
export function fillScheduledAttendance(rows: AttendanceRow[], days: PayrollDay[], shift: PayrollShift, workweek: number, thursday: PayrollShift) {
    if (!validAttendanceShift(shift) || (workweek === 6 && !validAttendanceShift(thursday))) return { rows, filled: 0 };
    const calendar = new Map(days.map(day => [day.day, day]));
    let filled = 0;
    const result = rows.map(row => {
        const day = calendar.get(row.day);
        if (!day || day.holiday || day.weekday === 6 || (day.weekday === 5 && workweek !== 6) || row.status !== 'work' || row.enter || row.left) return row;
        const scheduled = day.weekday === 5 ? thursday : shift;
        filled++;
        return { ...row, enter: clock(scheduled.start!), left: clock(scheduled.end!), lunch: row.lunch || (scheduled.lunch! > 0 ? 1 : 0) };
    });
    return { rows: result, filled };
}

export function previewAttendance(rows: AttendanceRow[], days: PayrollDay[], regular: PayrollShift, week: number, thursday: PayrollShift) {
    let delta = 0, extra = 0, Leave = 0, Mission = 0;
    let error = "";
    rows.forEach((row, i) => {
        if (error) return;
        if (row.status === "leave") { Leave++; return; }
        if (row.status === "mission") { Mission++; return; }
        if ([row.enter, row.left, row.leave, row.home].some(value =>
            value !== "" && !/^(?:[01]\d|2[0-3]):[0-5]\d$/.test(value))) {
            error = "ساعت روز " + days[i].date + " را به صورت ساعت و دقیقه وارد کنید.";
            return;
        }
        if (!row.enter && !row.left && !row.leave && !row.home && !row.lunch) return;
        if (!row.enter || !row.left) {
            error = "ورود و خروج روز " + days[i].date + " را کامل کنید.";
            return;
        }
        const { weekday, holiday } = days[i];
        const off = holiday || weekday === 6 || (weekday === 5 && week === 5);
        const shift = weekday === 5 && !off ? thursday : regular;
        const worked = durationMinutes(row.left) - durationMinutes(row.enter) - durationMinutes(row.leave)
            + durationMinutes(row.home) - row.lunch * (shift.lunch ?? 0);
        if (worked < 0) error = "ساعت‌های روز " + days[i].date + " را بررسی کنید.";
        else if (off) extra += worked;
        else delta += worked - (shift.end! - shift.start! - shift.lunch!);
    });
    return { error, totals: { OverTime: extra + Math.max(delta, 0), UnderTime: Math.max(-delta, 0), Leave, Mission } };
}

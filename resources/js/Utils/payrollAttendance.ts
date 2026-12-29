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

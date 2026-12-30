export type PrintIdentity = {
    organization?: string | null; first_name?: string | null; last_name?: string | null;
    employee_code?: string | null; national_id?: string | null; position?: string | null;
    education?: string | null; gender?: string | null; bank_account?: string | null; iban?: string | null;
    salary_type?: number | null; overtime_minutes?: number | string | null;
    shortfall_minutes?: number | string | null; mission_days?: number | null; month_days?: number | null;
};
export type PrintSnapshot = Record<string, unknown> & {
    print_details?: PrintIdentity;
    insurance_print?: { income: Record<string, number>; days: number; employee_insurance: number } | null;
    allocation?: { company: number; personal: number; confirmed: boolean; revision: number };
};
export type PrintSlip = { year: number; month: number; snapshot: PrintSnapshot; organization?: string | null; logo_url?: string | null };
export type Settlement = {
    employee_name: string; identity: PrintIdentity;
    inputs: Record<string, number>; result: { gross: Record<string, number>; remaining: Record<string, number>; total: number };
};

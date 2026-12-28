export interface User {
    id: number;
    name: string;
    username: string;
    email: string;
    email_verified_at?: string;
    profile?: {
        avatar_path?: string | null;
    } | null;
}

export interface AuthAbilities {
    crm_live?:boolean;
    intelligence_access?:boolean;
    operations_access?: boolean;
    payroll_access?: boolean;
    payroll_staff?: boolean;
    payroll_import_users?: boolean;
    payroll_settings?: boolean;
    planning_access?: boolean;
    sales_access?: boolean;
    sales_tax?: boolean;
    email_access?: boolean;
    tasks_view?: boolean;
    projects_view?: boolean;
    external_parties_view?: boolean;
    users_view?: boolean;
    departments_view?: boolean;
    roles_view?: boolean;
    cartable_view?: boolean;
    settings_manage?: boolean;
    departments_create?: boolean;
    departments_edit?: boolean;
    departments_delete?: boolean;
    departments_toggle_status?: boolean;
    departments_manage_positions?: boolean;
    users_manage_departments?: boolean;
    users_manage_roles?: boolean;
    custom_fields_manage?: boolean;
}

export type PageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    auth: {
        user: User;
        abilities?: AuthAbilities;
    };
};

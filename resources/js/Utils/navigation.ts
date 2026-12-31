export interface NavigationItem { id: string; label: string; icon: string; route: string; active: boolean }
export interface NavigationGroup { id: string; label: string; items: NavigationItem[] }
type AbilityMap = Record<string, boolean>;

/** One permission-filtered definition for desktop and mobile. Server authorization remains authoritative. */
export function buildNavigation(abilities: AbilityMap, current: (pattern: string) => boolean, exists: (name: string) => boolean): NavigationGroup[] {
    const can = (key: string) => Boolean(abilities[key]);
    const groups: NavigationGroup[] = [];
    function group(id: string, label: string, rows: Array<[string, string, string, string, boolean, string[]]>): void {
        const items = rows.filter(row => row[4] && exists(row[3])).map(row => ({ id: row[0], label: row[1], icon: row[2], route: row[3], active: row[5].some(current) }));
        if (items.length) groups.push({ id, label, items });
    }
    group('work', 'فضای کار', [
        ['dashboard', 'داشبورد', 'LayoutDashboard', 'dashboard', true, ['dashboard']],
        ['planning', 'برنامه‌ریزی و همکاری', 'CalendarDays', 'planning.index', can('planning_access'), ['planning.*']],
        ['cartable', 'کارتابل', 'Inbox', 'cartable.index', can('cartable_view'), ['cartable.*']],
        ['tasks', 'دستورکارها', 'ListTodo', 'tasks.index', can('tasks_view'), ['tasks.*']],
        ['projects', 'پروژه‌ها', 'FolderKanban', 'projects.index', can('projects_view'), ['projects.*']],
        ['notifications', 'اعلان‌ها', 'Bell', 'notifications.index', true, ['notifications.*']],
    ]);
    group('documents', 'مکاتبات و اسناد', [
        ['correspondence', 'مکاتبات اداری', 'Mails', can('correspondence_view') ? 'correspondence.index' : 'correspondence.create', can('correspondence_view') || can('correspondence_create'), ['correspondence.*']],
        ['central', 'بایگانی مرکزی سازمان', 'Archive', 'archive.central.index', can('archive_central'), ['archive.central.*']],
        ['unit-archive', 'بایگانی واحدهای من', 'Folders', 'archive.departments.index', can('archive_units_manage'), ['archive.departments.*']],
        ['archive', 'جست‌وجوی اسناد', 'Files', 'archive.index', can('documents_view'), ['archive.index', 'archive.create', 'archive.show']],
    ]);
    group('communications', 'ارتباطات', [
        ['phonebook', 'دفتر تلفن', 'ContactRound', 'telephony.phonebook.index', can('telephony_access'), ['telephony.phonebook.*']],
        ['telephony', 'تلفن سازمانی', 'Phone', 'telephony.calls.index', can('telephony_access'), ['telephony.calls.*', 'telephony.voicemail.*']],
        ['email', 'ایمیل واحدها', 'Mail', 'email.index', can('email_access'), ['email.*']],
    ]);
    group('sales', 'مشتریان و فروش', [
        ['sales', 'مشتریان و فروش', 'Handshake', 'sales.index', can('sales_access'), ['sales.*']],
    ]);
    group('finance', 'مالی', [
        ['payroll', 'حقوق و دستمزد', 'Wallet', 'payroll.index', can('payroll_access'), ['payroll.*']],
    ]);
    group('intelligence', 'گزارش و خودکارسازی', [
        ['intelligence', 'گزارش و خودکارسازی', 'SlidersHorizontal', 'intelligence.index', can('intelligence_access'), ['intelligence.*']],
    ]);
    group('operations', 'منابع و عملیات', [
        ['operations', 'منابع و عملیات', 'Building2', 'operations.index', can('operations_access'), ['operations.*']],
    ]);
    group('organization', 'سازمان و دسترسی', [
        ['departments', 'واحدهای سازمان', 'Building2', 'departments.index', can('departments_view'), ['departments.*']],
        ['users', 'کاربران', 'Users', 'users.index', can('users_view'), ['users.*']],
        ['roles', 'نقش‌ها و دسترسی‌ها', 'ShieldCheck', 'roles.index', can('roles_view'), ['roles.*']],
        ['external', 'سازمان‌ها و مخاطبان بیرونی', 'Globe', 'external-parties.index', can('external_parties_view'), ['external-parties.*']],
    ]);
    group('settings', 'تنظیمات', [
        ['system-health', 'سلامت سامانه', 'Activity', 'system.health', can('settings_manage'), ['system.health']],
        ['organization-settings', 'تنظیمات سازمان', 'Settings', 'settings.organization.edit', can('settings_manage'), ['settings.*']],
        ['telegram-settings', 'اتصال تلگرام', 'MessageCircle', 'telegram.settings.edit', can('settings_manage'), ['telegram.settings.*']],
        ['bale-settings', 'اتصال بله', 'MessageCircle', 'bale.settings.edit', can('settings_manage'), ['bale.settings.*']],
        ['custom-fields', 'فیلدهای سفارشی', 'SlidersHorizontal', 'custom-fields.index', can('custom_fields_manage'), ['custom-fields.*']],
        ['telephony-settings', 'تنظیمات تلفن', 'Phone', 'telephony.scenarios', can('telephony_manage'), ['telephony.scenarios', 'telephony.devices.*', 'telephony.fax-settings*', 'telephony.extensions.*']],
    ]);
    return groups;
}

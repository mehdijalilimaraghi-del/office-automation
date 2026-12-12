# بازبینی منوی سامانه — ۲۰۲۶/۱۲/۱۱

بازبینی کد با اسکیل web-design-guidelines نسخه1.1.0 از vercel-labs/agent-skills انجام شد. محل نصب:C:/Users/Mehdi/.codex/skills/web-design-guidelines. SHA256 قواعد bundled:D246B026F4F29B5823A9CC857F9EDF3D2507002E055E32040CADEAF3B38E0234؛ با مقدار مرجع خود اسکیل تطبیق دارد. نصب با helper رسمی skill-installer انجام شد. این گزارش بررسی کد است؛ بررسی تصویری، صفحه‌کلید واقعی و اصلاح رابط هنوز انجام نشده‌اند.

## یافته‌ها

- resources/js/Layouts/AuthenticatedLayout.vue:229 — لینک‌های ایمیل و تلفن رنگ indigo ثابت دارند؛ hover، آیکون، اندازه و حالت فعال آن‌ها با NavLinkهای مجاور یکسان نیست. همین اختلاف در sidebar خط744 تکرار شده است.
- resources/js/Layouts/AuthenticatedLayout.vue:201 — تشخیص فعال‌بودن گروه کار، مسیرهای ایمیل، تلفن و بایگانی را شامل نمی‌شود؛ ممکن است کاربر در یکی از زیرصفحه‌ها باشد ولی گروه فعال دیده نشود.
- resources/js/Layouts/AuthenticatedLayout.vue:151 — بازشدن اولیهٔ گروه موبایل نیز مسیرهای جدید را پوشش نمی‌دهد؛ وضعیت در route change هم بازبینی نمی‌شود چون فقط onMounted است.
- resources/js/Layouts/AuthenticatedLayout.vue:223 — role=menu با لینک‌های عادی و بدون قرارداد menuitem/جابجایی فوکوس استفاده شده است. برای ناوبری سایت، الگوی disclosure navigation یا پیاده‌سازی کامل منوی دسترس‌پذیر انتخاب شود.
- resources/js/Layouts/AuthenticatedLayout.vue:746 — لینک‌های بایگانی مرکزی/واحد آیکون ندارند؛ بایگانی واحد حالت فعال پویا ندارد. نشانهٔ بصری مسیر جاری بین ماژول‌ها ناهماهنگ است.
- resources/js/Components/NavLink.vue:19 — active فقط کلاس ظاهری را تغییر می‌دهد؛ aria-current=page برای مسیر جاری وجود ندارد. ResponsiveNavLink.vue:19 نیز همین مشکل را دارد.
- resources/js/Layouts/AuthenticatedLayout.vue:803 — main شناسهٔ مقصد ندارد و پیوند پرش به محتوای اصلی در layout وجود ندارد.

## علت ساختاری

منوی هدر دسکتاپ، منوی موبایل و sidebar جدا نوشته شده‌اند. اضافه‌شدن لینک مستقیم در هر سه بخش بدون تعریف داده‌ای و قرارداد نمایشی مشترک، عامل قابل مشاهدهٔ تکرار و اختلاف است. اسکیل جایگزین مسئولیت طراحی و بازبینی توسعه‌دهنده نیست.

## طرح اصلاح برای بررسی مالک

یک تعریف مشترک برای عنوان، route، آیکون، مجوز، تشخیص مسیر جاری و گروه ایجاد شود؛ نمایش دسکتاپ/موبایل از همان تعریف استفاده کند. مجوز سمت سرور و رفتار صفحات تغییر نکند. از مجموعه آیکون موجود Lucide، فونت موجود و کامپوننت‌های پروژه استفاده شود. رنگ عادی خنثی و رنگ تأکیدی فقط برای گزینهٔ فعال باشد. شمارنده‌ها badge داشته باشند.

گروه‌های پیشنهادی:فضای کار؛ مکاتبات و اسناد؛ ارتباطات؛ مشتریان و فروش؛ سازمان و دسترسی؛ تنظیمات. گروه خالی و قابلیت پیاده‌سازی‌نشده نمایش داده نشود. اعلان و حساب کاربری در نوار بالا باقی بمانند. انتخاب نهایی چیدمان و مرزبندی زیرمنوها پیش از بازنویسی layout با مالک بررسی شود.

پذیرش بعد از اصلاح:نمایش واقعی RTL در دسکتاپ/تبلت/موبایل، نبود overflow، برچسب‌های بلند، حالت فعال همهٔ routeها، Tab/Enter/Escape و بازگشت فوکوس، دسترسی مدیر/مدیرواحد/کاربرعادی و گروه‌های خالی، TypeScript/Build و تست‌های مجوز مرتبط. تست یا اصلاح انجام‌نشده موفق اعلام نشود.

## نتیجهٔ اصلاح و بررسی اجرایی

سه تعریف مستقل منو با Utils/navigation.ts و AppNavigation.vue جایگزین شدند؛ گروه‌بندی، آیکون، حالت فعال و فیلتر مجوز مشترک‌اند. فرم‌های فروش مستقل‌اند و موبایل پوشش ناخواستهٔ دکمهٔ ثابت روی فیلدها ندارد. Fixtureهای مصنوعی ده صفحه و تست مرورگر در۱۴۴۰/۹۰۰/۳۹۰ بدون خطایJS یا سرریز افقی تأیید شدند. منوی موبایل تلهٔ فوکوس، Escape، بازگشت فوکوس و بستن هنگام رسیدن به عرض دسکتاپ دارد. آزمون مرورگر جای پذیرش مالک با دادهٔ واقعی را نمی‌گیرد.

## Final referenced-invoice browser checks — 2026-12-12

Reproducible runner passed20 desktop/tablet/mobile states (1440/900/390), with no JavaScript errors or horizontal overflow. It verifies historical cancellation/replacement warnings, reference forms, readonly source identity/rate/return price, HTTP row creation, focus trapping/Escape/focus restoration and desktop resize. New historical fixtures exposed an ISO timestamp incorrectly treated as a date-only value in printed metadata; parsing now supports both forms and uses Asia/Tehran for display. Synthetic Chrome evidence was inspected; real organization print acceptance remains separate.

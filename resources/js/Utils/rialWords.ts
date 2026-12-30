const ones = ['صفر', 'یک', 'دو', 'سه', 'چهار', 'پنج', 'شش', 'هفت', 'هشت', 'نه',
    'ده', 'یازده', 'دوازده', 'سیزده', 'چهارده', 'پانزده', 'شانزده', 'هفده', 'هجده', 'نوزده'];
const tens = ['', '', 'بیست', 'سی', 'چهل', 'پنجاه', 'شصت', 'هفتاد', 'هشتاد', 'نود'];
const hundreds = ['', 'صد', 'دویست', 'سیصد', 'چهارصد', 'پانصد', 'ششصد', 'هفتصد', 'هشتصد', 'نهصد'];
const scales = ['', 'هزار', 'میلیون', 'میلیارد', 'هزار میلیارد', 'میلیارد میلیارد'];

function underThousand(n: number): string {
    const parts: string[] = [];
    if (n >= 100) parts.push(hundreds[Math.floor(n / 100)]);
    const rest = n % 100;
    if (rest >= 20) {
        parts.push(tens[Math.floor(rest / 10)]);
        if (rest % 10) parts.push(ones[rest % 10]);
    } else if (rest) parts.push(ones[rest]);
    return parts.join(' و ');
}

/** Persian words for an integer rial amount. */
export function rialWords(amount: number): string {
    if (!Number.isSafeInteger(amount) || Math.abs(amount) >= 1e18) return '';
    if (amount === 0) return 'صفر ریال';
    let n = Math.abs(amount);
    const groups: string[] = [];
    for (let i = 0; n > 0; i++, n = Math.floor(n / 1000)) {
        const part = n % 1000;
        if (part) groups.unshift([underThousand(part), scales[i]].filter(Boolean).join(' '));
    }
    return (amount < 0 ? 'منفی ' : '') + groups.join(' و ') + ' ریال';
}

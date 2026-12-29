export function persianDigits(value: string): string {
    return value.replace(/[0-9]/g, digit => '۰۱۲۳۴۵۶۷۸۹'[Number(digit)]);
}

export function normalizeDigits(value: string): string {
    return value.replace(/[۰-۹]/g, digit => String(digit.charCodeAt(0) - 1776))
        .replace(/[٠-٩]/g, digit => String(digit.charCodeAt(0) - 1632));
}

/** Choose the digit alphabet for the entire displayed phrase. */
export function localizeMixedText(value: string): string {
    return /[A-Za-z]/.test(value) ? normalizeDigits(value) : persianDigits(normalizeDigits(value));
}

/** Format rendered text without changing form values or stored content. */
export function installNumberPresentation(): void {
    const excluded = 'script,style,textarea,input,select,code,pre,[contenteditable],[data-original-digits]';
    const format = (node: Node) => {
        if (node.nodeType === Node.TEXT_NODE) {
            const parent = node.parentElement;
            if (!parent || parent.closest(excluded)) return;
            const value = node.textContent ?? '';
            if (!/[0-9۰-۹٠-٩]/.test(value)) return;
            const phrase = parent.closest('[data-number-phrase],p,td,th,li,label,button,h1,h2,h3,h4') ?? parent;
            const formatted = /[A-Za-z]/.test(phrase.textContent ?? '')
                ? normalizeDigits(value) : persianDigits(normalizeDigits(value));
            if (value !== formatted) node.textContent = formatted;
        } else if (node.nodeType === Node.ELEMENT_NODE) {
            const walker = document.createTreeWalker(node, NodeFilter.SHOW_TEXT);
            let child: Node | null;
            while ((child = walker.nextNode())) format(child);
        }
    };
    format(document.body);
    new MutationObserver(records => {
        for (const record of records) {
            const element = record.target.nodeType === Node.ELEMENT_NODE
                ? record.target as Element : record.target.parentElement;
            const phrase = element?.closest('[data-number-phrase],p,td,th,li,label,button,h1,h2,h3,h4');
            if (phrase) format(phrase);
            else if (record.type === 'characterData') format(record.target);
            else record.addedNodes.forEach(format);
        }
    }).observe(document.body, { childList: true, characterData: true, subtree: true });
}

export function formatAmount(value: string | number | bigint): string {
    const [whole, fraction] = normalizeDigits(String(value)).replace(/[٬,]/g, '').split('.');
    const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, '٬');
    return persianDigits(grouped + (fraction === undefined ? '' : '٫' + fraction));
}

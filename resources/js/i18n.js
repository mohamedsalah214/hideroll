/** Translations from lang/{locale}.json, injected by the server as window.Hideroll.i18n. */
export function t(key, replace = {}) {
    const dict = window.Hideroll?.i18n || {};
    let text = dict[key] || key;

    for (const [name, value] of Object.entries(replace)) {
        text = text.replaceAll(`:${name}`, value);
    }

    return text;
}

/** "{1} one photo|[2,*] :count photos" with the same rules as Laravel's trans_choice, simplified. */
export function tc(key, count, replace = {}) {
    const choices = t(key, replace).split('|');
    const n = Number(count);

    for (const choice of choices) {
        const match = choice.match(/^\s*(\{(\d+)\}|\[(\d+),(\d+|\*)\])\s*(.*)$/s);
        if (!match) continue;
        const [, , exact, from, to, text] = match;
        if ((exact !== undefined && n === Number(exact)) || (from !== undefined && n >= Number(from) && (to === '*' || n <= Number(to)))) {
            return text.replaceAll(':count', n.toLocaleString());
        }
    }

    return choices[choices.length - 1].replace(/^\s*(\{\d+\}|\[\d+,(\d+|\*)\])\s*/, '').replaceAll(':count', n.toLocaleString());
}

export function formatBytes(bytes) {
    if (bytes === null || bytes === undefined) return '—';
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    let i = 0;
    let v = bytes;
    while (v >= 1024 && i < units.length - 1) { v /= 1024; i++; }
    return `${v.toFixed(v >= 10 || i === 0 ? 0 : 1)} ${units[i]}`;
}

import { esc } from '../escape.js';

const links = JSON.parse(globalThis.document?.getElementById('main')?.dataset.affiliates ?? '{}');

export function affiliateLink(slug, label, className = 'affiliate-link') {
    const url = links[slug];
    if (typeof url !== 'string' || !url.startsWith('https://')) return '';

    return externalLink(url, label + ' ↗', className, true);
}

const sourcePartners = new Map([
    ['altyn.one', 'altyn'],
    ['altyn.in', 'altyn'],
    ['kartli.io', 'kartli'],
    ['zarub.io', 'zarub'],
    ['pipl.io', 'pipl'],
    ['suno.com', 'suno'],
]);

export function sourceLink(url, label, className = '', partners = links) {
    if (!url || !URL.canParse(url)) return '';
    const source = new URL(url);
    if (!['https:', 'http:'].includes(source.protocol)) return '';

    const slug = sourcePartners.get(source.hostname);
    const partner = slug && partners[slug];
    if (!partner?.startsWith('https://')) return externalLink(url, label, className, false);

    // У Kartli и Suno код приглашения находится в пути.
    if (slug === 'kartli' || slug === 'suno') return externalLink(partner, label, className, true);

    const referral = new URL(partner);
    source.protocol = referral.protocol;
    for (const [key, value] of referral.searchParams) source.searchParams.set(key, value);
    return externalLink(source.href, label, className, true);
}

function externalLink(url, label, className, sponsored) {
    const style = className ? ` class="${esc(className)}"` : '';
    const rel = sponsored ? 'sponsored noopener noreferrer' : 'noopener noreferrer';
    return `<a${style} href="${esc(url)}" target="_blank" rel="${rel}">${esc(label)}</a>`;
}

export function cardLinks(service, label, buttonClass) {
    const site = affiliateLink(service, label, buttonClass);
    if (!site) return '';

    const messengerClass = buttonClass ? 'btn btn-secondary btn-full' : 'affiliate-link';
    const telegram = affiliateLink(service + '-telegram', buttonClass ? 'Открыть в Telegram' : 'Telegram', messengerClass);
    const max = affiliateLink(service + '-max', buttonClass ? 'Открыть в MAX' : 'MAX', messengerClass);

    if (buttonClass) return site + telegram + max;
    return `<span class="card-links">${site}${telegram}${max}</span>`;
}

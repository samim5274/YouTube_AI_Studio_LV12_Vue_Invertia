const numbers = new Intl.NumberFormat();
const dateTime = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' });
const dateOnly = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' });

export const formatNumber = (value: number): string => numbers.format(value);
export const count = (value: number, noun: string): string => `${formatNumber(value)} ${noun}${value === 1 ? '' : 's'}`;
export const formatDateTime = (iso: string | null | undefined): string => (iso ? dateTime.format(new Date(iso)) : '–');
export const formatDate = (iso: string | null | undefined): string => (iso ? dateOnly.format(new Date(iso)) : '–');

/** Amounts are stored in the smallest unit; the currency decides how many decimals that means. */
export function formatMoney(minor: number, currency: string): string {
    const format = new Intl.NumberFormat(undefined, { style: 'currency', currency });
    return format.format(minor / 10 ** (format.resolvedOptions().maximumFractionDigits ?? 2));
}

export const formatUsdMicros = (micros: number): string => new Intl.NumberFormat(undefined, { style: 'currency', currency: 'USD' }).format(micros / 1_000_000);

const LABELS: Record<string, string> = {
    past_due: 'Payment due', needs_reconciliation: 'Needs your check', quarantined: 'Held for review', visuals: 'Visuals', quality: 'Safety checks', metadata: 'Video details',
    reauth_required: 'Reconnect needed', private_locked: 'Kept private by YouTube', ok: 'Working',     trialing: 'Trial', pending_review: 'Awaiting review', short: 'Short', long: 'Long video', byok: 'Your key',
};
export function label(value: string | null | undefined): string {
    if (!value) return '–';
    const known = LABELS[value];
    if (known) return known;
    const text = value.replace(/[._]/g, ' ');
    return text.charAt(0).toUpperCase() + text.slice(1);
}

export const toIso = (local: string): string | null => (local ? new Date(local).toISOString() : null);
export const timezones = (): string[] => Intl.supportedValuesOf('timeZone');

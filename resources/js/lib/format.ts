/** Absolute, locale-stable date (UTC) so server and client render the same text. */
export const formatDate = (iso: string | null | undefined, opts: Intl.DateTimeFormatOptions = { year: 'numeric', month: 'short', day: 'numeric' }): string =>
    iso ? new Date(iso).toLocaleDateString('en-US', { ...opts, timeZone: 'UTC' }) : '';

/** Absolute, locale-stable date (UTC) so server and client render the same text. */
export const formatDate = (iso: string | null | undefined, opts: Intl.DateTimeFormatOptions = { year: 'numeric', month: 'short', day: 'numeric' }): string =>
    iso ? new Date(iso).toLocaleDateString('en-US', { ...opts, timeZone: 'UTC' }) : '';

/** Absolute date and time in UTC, labelled as such, for the same reason. */
export const formatDateTime = (iso: string | null | undefined): string =>
    iso ? `${new Date(iso).toLocaleString('en-US', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'UTC' })} UTC` : '';

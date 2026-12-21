/** Letters and digits only, so "New Micro Saas" and "NewMicroSaaS" count as the same name. */
const bare = (s: string) => s.toLowerCase().replace(/[^\p{L}\p{N}]+/gu, '');

/** Append the site name unless the title already carries it. Same rule as SeoMeta::withSiteName (PHP). */
export function withSiteName(title: string, siteName: string): string {
    if (!title) return siteName;
    const name = bare(siteName);
    if (name !== '' && bare(title).includes(name)) return title;
    return `${title} — ${siteName}`;
}

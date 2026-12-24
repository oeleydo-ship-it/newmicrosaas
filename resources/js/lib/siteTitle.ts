/** Longest title search engines show in full. Same limit as PageTitle::MAX (PHP). */
export const TITLE_MAX = 60;

/** Letters and digits only, so "New Micro Saas" and "NewMicroSaaS" count as the same name. */
const bare = (s: string) => s.toLowerCase().replace(/[^\p{L}\p{N}]+/gu, '');

/** Characters a reader sees: Inertia passes titles in HTML form, where "&" is written as "&amp;". */
const visibleLength = (s: string) => [...s.replace(/&(?:amp|lt|gt|quot|#0?39|#x27);/g, '&')].length;

/** Append the site name unless the title carries it or would become too long. Same rule as SeoMeta::withSiteName (PHP). */
export function withSiteName(title: string, siteName: string): string {
    if (!title) return siteName;
    const name = bare(siteName);
    if (name !== '' && bare(title).includes(name)) return title;
    const full = `${title} — ${siteName}`;
    return visibleLength(full) > TITLE_MAX ? title : full;
}

/**
 * "Recently viewed" products, kept only in this browser's localStorage.
 * Nothing is sent to the server, and every read is defensive: storage may be
 * unavailable (SSR, private mode, quota) or hold malformed data from an older build.
 */

export const RECENTLY_VIEWED_KEY = 'recently_viewed_products:v1';
export const RECENTLY_VIEWED_MAX = 8;

export interface RecentProduct {
    slug: string;
    name: string;
    tagline: string | null;
    logo_url: string | null;
    viewed_at: number;
}

function storage(): Storage | null {
    try {
        return typeof window !== 'undefined' && window.localStorage ? window.localStorage : null;
    } catch {
        return null;
    }
}

function isRecentProduct(v: unknown): v is RecentProduct {
    if (!v || typeof v !== 'object') return false;
    const o = v as Record<string, unknown>;
    return (
        typeof o.slug === 'string' &&
        o.slug !== '' &&
        typeof o.name === 'string' &&
        (o.tagline === null || typeof o.tagline === 'string') &&
        (o.logo_url === null || typeof o.logo_url === 'string') &&
        typeof o.viewed_at === 'number'
    );
}

function readAll(): RecentProduct[] {
    const s = storage();
    if (!s) return [];
    try {
        const parsed: unknown = JSON.parse(s.getItem(RECENTLY_VIEWED_KEY) ?? '[]');
        return Array.isArray(parsed) ? parsed.filter(isRecentProduct) : [];
    } catch {
        return [];
    }
}

function writeAll(items: RecentProduct[]): void {
    const s = storage();
    if (!s) return;
    try {
        s.setItem(RECENTLY_VIEWED_KEY, JSON.stringify(items));
    } catch {
        // Quota or privacy mode: the feature silently does nothing.
    }
}

/** Most recent first, optionally leaving out one product (e.g. the page being viewed). */
export function getRecentlyViewed(excludeSlug?: string | null): RecentProduct[] {
    return readAll()
        .sort((a, b) => b.viewed_at - a.viewed_at)
        .filter((p) => p.slug !== excludeSlug);
}

/** Moves the product to the front, de-duplicated by slug, keeping at most RECENTLY_VIEWED_MAX. */
export function recordProductView(
    product: { slug: string; name: string; tagline?: string | null; logo_url?: string | null },
    now: number = Date.now(),
): void {
    if (!product.slug) return;
    const entry: RecentProduct = {
        slug: product.slug,
        name: product.name,
        tagline: product.tagline ?? null,
        logo_url: product.logo_url ?? null,
        viewed_at: now,
    };
    const rest = getRecentlyViewed(product.slug);
    writeAll([entry, ...rest].slice(0, RECENTLY_VIEWED_MAX));
}

export function clearRecentlyViewed(): void {
    const s = storage();
    if (!s) return;
    try {
        s.removeItem(RECENTLY_VIEWED_KEY);
    } catch {
        // ignore
    }
}

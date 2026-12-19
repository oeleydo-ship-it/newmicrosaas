/** Campaign (UTM) URL building. Runs entirely in the browser: nothing is sent to the server. */

export const UTM_FIELDS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id'] as const;
export type UtmField = (typeof UTM_FIELDS)[number];
export type UtmParams = Partial<Record<UtmField, string>>;

export const UTM_REQUIRED: UtmField[] = ['utm_source', 'utm_medium', 'utm_campaign'];

export const UTM_LABELS: Record<UtmField, string> = {
    utm_source: 'campaign source',
    utm_medium: 'campaign medium',
    utm_campaign: 'campaign name',
    utm_term: 'campaign term',
    utm_content: 'campaign content',
    utm_id: 'campaign ID',
};

export type UtmResult = { ok: true; url: string; replaced: UtmField[] } | { ok: false; error: string };

/**
 * Add UTM parameters to a URL. Existing query parameters (and their order), repeated keys and the #fragment are kept;
 * a UTM key that is already present is replaced rather than duplicated. Empty fields are left out.
 */
export function buildUtmUrl(rawUrl: string, params: UtmParams): UtmResult {
    let input = rawUrl.trim();
    if (input === '') return { ok: false, error: 'Enter the page URL you want to track.' };
    // Add https:// to a bare domain ("example.com:8080/x" included), but leave other schemes for the check below.
    if (!/^[a-z][a-z0-9+.-]*:\/\//i.test(input) && !/^(javascript|data|vbscript|mailto|tel|file|blob):/i.test(input)) {
        input = `https://${input}`;
    }

    let url: URL;
    try {
        url = new URL(input);
    } catch {
        return { ok: false, error: "That doesn't look like a valid URL." };
    }
    if (url.protocol !== 'http:' && url.protocol !== 'https:') {
        return { ok: false, error: 'Only http:// and https:// links can carry UTM parameters.' };
    }
    if (!url.hostname.includes('.') && url.hostname !== 'localhost') {
        return { ok: false, error: 'Include the full domain, for example example.com.' };
    }

    const missing = UTM_REQUIRED.filter((k) => !(params[k] ?? '').trim());
    if (missing.length > 0) {
        return { ok: false, error: `Fill in the ${missing.map((k) => UTM_LABELS[k]).join(', ')}.` };
    }

    // Rebuild the query by hand: existing segments are kept byte-for-byte (URLSearchParams would re-encode them,
    // turning %20 into + or "?flag" into "flag="). Only UTM keys we are setting are dropped and re-added.
    const hashAt = input.indexOf('#');
    const hash = hashAt >= 0 ? input.slice(hashAt) : '';
    const beforeHash = hashAt >= 0 ? input.slice(0, hashAt) : input;
    const queryAt = beforeHash.indexOf('?');
    const path = queryAt >= 0 ? beforeHash.slice(0, queryAt) : beforeHash;
    const query = queryAt >= 0 ? beforeHash.slice(queryAt + 1) : '';

    const setting = UTM_FIELDS.filter((k) => (params[k] ?? '').trim() !== '');
    const replaced: UtmField[] = [];
    const kept = query
        .split('&')
        .filter((seg) => seg !== '')
        .filter((seg) => {
            let key = seg.split('=')[0];
            try {
                key = decodeURIComponent(key.replace(/\+/g, ' '));
            } catch {
                // keep undecodable keys untouched
            }
            const hit = setting.find((k) => k === key.toLowerCase());
            if (hit && !replaced.includes(hit)) replaced.push(hit);
            return !hit;
        });

    const added = setting.map((k) => `${k}=${encodeURIComponent((params[k] ?? '').trim())}`);
    const nextQuery = [...kept, ...added].join('&');

    const out = `${path}${nextQuery ? `?${nextQuery}` : ''}${hash}`.replace(/ /g, '%20');

    return { ok: true, url: out, replaced };
}

/** Copy text, falling back to a hidden textarea where the async Clipboard API is unavailable. */
export async function copyText(text: string): Promise<boolean> {
    try {
        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(text);
            return true;
        }
    } catch {
        // fall through to the legacy path
    }
    try {
        const area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        const ok = document.execCommand('copy');
        area.remove();
        return ok;
    } catch {
        return false;
    }
}

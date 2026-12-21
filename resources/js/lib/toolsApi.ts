function xsrfToken(): string {
    const m = typeof document === 'undefined' ? null : document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}

export class ToolError extends Error {}

/** POST a URL to one of the public site tools and return its JSON, or throw a ToolError with a user-safe message. */
export async function runTool<T>(endpoint: string, url: string): Promise<T> {
    let res: Response;
    try {
        res = await fetch(endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            body: JSON.stringify({ url }),
        });
    } catch {
        throw new ToolError('Network error. Check your connection and try again.');
    }

    if (res.status === 429) throw new ToolError('Too many checks. Please wait a minute and try again.');
    if (res.status === 419) throw new ToolError('Your session expired. Reload the page and try again.');

    const data = await res.json().catch(() => null);
    if (!res.ok) {
        const message = data?.errors?.url?.[0] ?? data?.message ?? 'Something went wrong. Please try again.';
        throw new ToolError(String(message));
    }

    return data as T;
}

export const freeTools = [
    {
        slug: 'uptime-checker',
        href: '/tools/uptime-checker',
        name: 'Uptime Checker',
        description: 'Is a website up or down right now? Check status code, response time and redirects instantly.',
    },
    {
        slug: 'seo-checker',
        href: '/tools/seo-checker',
        name: 'SEO Checker',
        description: 'Audit any page: more than 30 checks with a score, a social card preview, and pages built with JavaScript opened in a real browser.',
    },
    {
        slug: 'site-scan',
        href: '/tools/site-scan',
        name: 'Site Scan',
        description: 'Scan up to 25 pages of your website for broken pages, duplicate titles and shared problems, and keep a private report. Free account needed.',
    },
    {
        slug: 'utm-builder',
        href: '/tools/utm-builder',
        name: 'UTM Builder',
        description: 'Build campaign URLs with utm_source, utm_medium and utm_campaign, keeping your existing query string. Copy in one click.',
    },
    {
        slug: 'contrast-checker',
        href: '/tools/contrast-checker',
        name: 'Color Contrast Checker',
        description: 'Check text and background colours against WCAG AA and AAA, with the exact contrast ratio.',
    },
] as const;

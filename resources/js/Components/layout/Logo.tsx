import { Link, usePage } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';

export const appName = import.meta.env.VITE_APP_NAME || 'AI Directory';

export interface PublicBrandingSettings {
    app_name?: string;
    app_tagline?: string;
    app_description?: string;
    app_logo_url?: string | null;
}

export function useBranding(): { name: string; tagline: string; logoUrl: string | null } {
    let settings: PublicBrandingSettings | undefined;
    try {
        const page = usePage();
        settings = (page?.props as unknown as { settings?: PublicBrandingSettings })?.settings;
    } catch {
        settings = undefined;
    }

    const name = typeof settings?.app_name === 'string' && settings.app_name.trim() !== ''
        ? settings.app_name.trim()
        : appName;

    const tagline = typeof settings?.app_tagline === 'string' && settings.app_tagline.trim() !== ''
        ? settings.app_tagline.trim()
        : 'The curated directory of AI and SaaS products, reviewed by people who use them.';

    const logoUrl = typeof settings?.app_logo_url === 'string' && settings.app_logo_url.trim() !== ''
        ? settings.app_logo_url.trim()
        : null;

    return { name, tagline, logoUrl };
}

export function Logo() {
    const { name, logoUrl } = useBranding();

    return (
        <Link href="/" className="flex items-center gap-2 rounded-md font-semibold tracking-tight text-foreground" aria-label={`${name} home`}>
            {logoUrl ? (
                <img src={logoUrl} alt={name} className="h-7 w-7 rounded-md object-contain" />
            ) : (
                <span className="flex h-7 w-7 items-center justify-center rounded-md bg-primary text-primary-foreground">
                    <Sparkles className="h-4 w-4" aria-hidden="true" />
                </span>
            )}
            <span>{name}</span>
        </Link>
    );
}

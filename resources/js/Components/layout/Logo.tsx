import { Link } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';

export const appName = import.meta.env.VITE_APP_NAME || 'AI Directory';

export function Logo() {
    return (
        <Link href="/" className="flex items-center gap-2 rounded-md font-semibold tracking-tight text-foreground" aria-label={`${appName} home`}>
            <span className="flex h-7 w-7 items-center justify-center rounded-md bg-primary text-primary-foreground">
                <Sparkles className="h-4 w-4" aria-hidden="true" />
            </span>
            <span>{appName}</span>
        </Link>
    );
}

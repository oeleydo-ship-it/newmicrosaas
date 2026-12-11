import { useCallback, useEffect, useState } from 'react';

export type Theme = 'light' | 'dark';

const read = (): Theme =>
    typeof document !== 'undefined' && document.documentElement.classList.contains('dark') ? 'dark' : 'light';

/** Light/dark toggle. The initial class is set pre-paint by an inline script in app.blade.php. */
export function useTheme() {
    const [theme, setTheme] = useState<Theme>('light');

    useEffect(() => setTheme(read()), []);

    const toggle = useCallback(() => {
        const next: Theme = read() === 'dark' ? 'light' : 'dark';
        document.documentElement.classList.toggle('dark', next === 'dark');
        try {
            localStorage.setItem('theme', next);
        } catch {
            /* storage unavailable: theme still applies for this page view */
        }
        setTheme(next);
    }, []);

    return { theme, toggle };
}

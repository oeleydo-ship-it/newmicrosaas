import forms from '@tailwindcss/forms';
import type { Config } from 'tailwindcss';
import defaultTheme from 'tailwindcss/defaultTheme';

// Design tokens are CSS variables (see resources/css/app.css) holding RGB
// channels, so utilities like `bg-primary/10` work and light/dark swap by
// toggling the `dark` class on <html>.
const token = (name: string) => `rgb(var(--${name}) / <alpha-value>)`;

export default {
    darkMode: 'class',
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.tsx',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['"Inter Variable"', 'Inter', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                background: token('background'),
                foreground: token('foreground'),
                surface: { DEFAULT: token('surface'), muted: token('surface-muted') },
                muted: { DEFAULT: token('muted'), foreground: token('muted-foreground') },
                border: token('border'),
                ring: token('ring'),
                primary: {
                    DEFAULT: token('primary'),
                    hover: token('primary-hover'),
                    foreground: token('primary-foreground'),
                    soft: token('primary-soft'),
                },
                destructive: { DEFAULT: token('destructive'), foreground: token('destructive-foreground') },
                success: token('success'),
                warning: token('warning'),
            },
            borderRadius: {
                lg: '0.625rem',
                md: '0.5rem',
                sm: '0.375rem',
            },
            boxShadow: {
                card: '0 1px 2px 0 rgb(var(--shadow) / 0.06)',
                pop: '0 8px 24px -8px rgb(var(--shadow) / 0.18)',
            },
            keyframes: {
                shimmer: { '100%': { transform: 'translateX(100%)' } },
            },
        },
    },

    plugins: [forms],
} satisfies Config;

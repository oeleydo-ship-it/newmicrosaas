/** WCAG 2.x colour contrast (relative luminance formula). Pure functions; runs entirely in the browser. */

export interface Rgb {
    r: number;
    g: number;
    b: number;
}

/** Parse #rgb, #rrggbb (with or without #) or rgb(r, g, b). Alpha is not supported: contrast needs opaque colours. */
export function parseColor(input: string): Rgb | null {
    const v = input.trim().toLowerCase();

    const hex = v.replace(/^#/, '');
    if (/^[0-9a-f]{3}$/.test(hex)) {
        const [r, g, b] = hex.split('').map((c) => parseInt(c + c, 16));
        return { r, g, b };
    }
    if (/^[0-9a-f]{6}$/.test(hex)) {
        return { r: parseInt(hex.slice(0, 2), 16), g: parseInt(hex.slice(2, 4), 16), b: parseInt(hex.slice(4, 6), 16) };
    }

    const m = v.match(/^rgb\(\s*(\d{1,3})\s*[,\s]\s*(\d{1,3})\s*[,\s]\s*(\d{1,3})\s*\)$/);
    if (m) {
        const [r, g, b] = [m[1], m[2], m[3]].map(Number);
        if ([r, g, b].every((n) => n <= 255)) return { r, g, b };
    }

    return null;
}

export const toHex = ({ r, g, b }: Rgb) => `#${[r, g, b].map((n) => n.toString(16).padStart(2, '0')).join('')}`;

export function relativeLuminance({ r, g, b }: Rgb): number {
    const lin = (c: number) => {
        const s = c / 255;
        return s <= 0.04045 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
    };
    return 0.2126 * lin(r) + 0.7152 * lin(g) + 0.0722 * lin(b);
}

/** Contrast ratio from 1 to 21. */
export function contrastRatio(a: Rgb, b: Rgb): number {
    const [hi, lo] = [relativeLuminance(a), relativeLuminance(b)].sort((x, y) => y - x);
    return (hi + 0.05) / (lo + 0.05);
}

/**
 * Pass/fail against WCAG 2.x thresholds. The ratio is compared unrounded, as the spec requires
 * (4.499:1 fails AA even though it displays as 4.5:1).
 */
export function wcagResults(ratio: number) {
    return {
        aaNormal: ratio >= 4.5, // 1.4.3, normal text
        aaLarge: ratio >= 3, // 1.4.3, large text (24px, or 18.66px bold)
        aaaNormal: ratio >= 7, // 1.4.6
        aaaLarge: ratio >= 4.5, // 1.4.6
        uiComponents: ratio >= 3, // 1.4.11, icons, borders and focus indicators
    };
}

/** Display value truncated (not rounded up) so a failing ratio never reads as a passing one. */
export const formatRatio = (ratio: number) => `${(Math.floor(ratio * 100) / 100).toFixed(2)}:1`;

import { Fragment } from 'react';

/** [start, end) UTF-16 offsets into `text`, computed by the server. Rendered as <mark> elements, never as HTML. */
export type HighlightRange = [number, number];

function sanitize(ranges: HighlightRange[] | undefined, length: number): HighlightRange[] {
    if (!Array.isArray(ranges)) return [];
    const out: HighlightRange[] = [];
    [...ranges]
        .filter((r) => Array.isArray(r) && Number.isInteger(r[0]) && Number.isInteger(r[1]))
        .sort((a, b) => a[0] - b[0])
        .forEach(([s, e]) => {
            const start = Math.max(0, Math.min(s, length));
            const end = Math.max(start, Math.min(e, length));
            if (end === start) return;
            const last = out[out.length - 1];
            if (last && start <= last[1]) last[1] = Math.max(last[1], end);
            else out.push([start, end]);
        });
    return out;
}

export function Highlight({ text, ranges }: { text: string; ranges?: HighlightRange[] }) {
    const clean = sanitize(ranges, text.length);
    if (clean.length === 0) return <>{text}</>;

    const parts: React.ReactNode[] = [];
    let cursor = 0;
    clean.forEach(([s, e], i) => {
        if (s > cursor) parts.push(<Fragment key={`t${i}`}>{text.slice(cursor, s)}</Fragment>);
        parts.push(
            <mark key={`m${i}`} className="rounded-sm bg-primary-soft px-0.5 font-semibold text-foreground">
                {text.slice(s, e)}
            </mark>,
        );
        cursor = e;
    });
    if (cursor < text.length) parts.push(<Fragment key="tail">{text.slice(cursor)}</Fragment>);
    return <>{parts}</>;
}

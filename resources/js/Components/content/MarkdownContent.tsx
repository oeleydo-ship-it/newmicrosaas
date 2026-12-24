import { Link } from '@inertiajs/react';
import { Fragment, ReactNode } from 'react';

function renderInline(text: string): ReactNode[] {
    const tokens: ReactNode[] = [];
    // Matches [label](url), **bold**, *italic*, `code`
    const regex = /(\[([^\]]+)\]\(([^)]+)\)|\*\*([^*]+)\*\*|\*([^*]+)\*|`([^`]+)`)/g;
    let last = 0;
    let match: RegExpExecArray | null;
    let key = 0;

    while ((match = regex.exec(text)) !== null) {
        if (match.index > last) {
            tokens.push(<Fragment key={key++}>{text.slice(last, match.index)}</Fragment>);
        }

        if (match[2] !== undefined && match[3] !== undefined) {
            const label = match[2];
            const href = match[3].trim();
            const isInternal = href.startsWith('/');
            const isSafeExternal = /^https?:\/\//i.test(href);
            if (isInternal) {
                tokens.push(
                    <Link key={key++} href={href} className="font-medium text-primary underline underline-offset-2 hover:text-primary-hover">
                        {label}
                    </Link>,
                );
            } else if (isSafeExternal) {
                tokens.push(
                    <a
                        key={key++}
                        href={href}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="font-medium text-primary underline underline-offset-2 hover:text-primary-hover"
                    >
                        {label}
                    </a>,
                );
            } else {
                tokens.push(<Fragment key={key++}>{label}</Fragment>);
            }
        } else if (match[4] !== undefined) {
            tokens.push(<strong key={key++} className="font-semibold text-foreground">{match[4]}</strong>);
        } else if (match[5] !== undefined) {
            tokens.push(<em key={key++}>{match[5]}</em>);
        } else if (match[6] !== undefined) {
            tokens.push(
                <code key={key++} className="rounded bg-muted px-1.5 py-0.5 font-mono text-[0.9em] text-foreground">
                    {match[6]}
                </code>,
            );
        }

        last = regex.lastIndex;
    }

    if (last < text.length) {
        tokens.push(<Fragment key={key++}>{text.slice(last)}</Fragment>);
    }

    return tokens;
}

export function MarkdownContent({ content }: { content: string }) {
    const looksLikeHtml = /<(p|h[1-6]|ul|ol|li|div|blockquote|strong|em|b|i|u|a|img|figure|pre|table)\b[^>]*>/i.test(content);

    if (looksLikeHtml) {
        return (
            <div
                className="text-[15.5px] leading-7 text-foreground/90 [&_a]:font-medium [&_a]:text-primary [&_a]:underline [&_a]:underline-offset-2 hover:[&_a]:text-primary-hover [&_blockquote]:my-5 [&_blockquote]:border-l-4 [&_blockquote]:border-primary/40 [&_blockquote]:bg-muted/40 [&_blockquote]:px-4 [&_blockquote]:py-3 [&_blockquote]:italic [&_blockquote]:text-muted-foreground [&_code]:rounded [&_code]:bg-muted [&_code]:px-1.5 [&_code]:py-0.5 [&_code]:font-mono [&_code]:text-[0.9em] [&_figcaption]:mt-2 [&_figcaption]:text-center [&_figcaption]:text-xs [&_figcaption]:text-muted-foreground [&_figure]:my-6 [&_h1]:mt-6 [&_h1]:mb-3 [&_h1]:text-2xl [&_h1]:font-bold [&_h1]:tracking-tight [&_h1]:text-foreground [&_h2]:mt-6 [&_h2]:mb-2.5 [&_h2]:text-2xl [&_h2]:font-semibold [&_h2]:tracking-tight [&_h2]:text-foreground [&_h3]:mt-5 [&_h3]:mb-2 [&_h3]:text-lg [&_h3]:font-semibold [&_h3]:text-foreground [&_hr]:my-6 [&_hr]:border-border [&_img]:max-h-[480px] [&_img]:w-full [&_img]:rounded-xl [&_img]:border [&_img]:border-border [&_img]:bg-surface [&_img]:object-contain [&_li]:my-1.5 [&_ol]:my-4 [&_ol]:list-decimal [&_ol]:pl-6 [&_p]:my-3.5 [&_pre]:my-4 [&_pre]:overflow-x-auto [&_pre]:rounded-lg [&_pre]:bg-muted [&_pre]:p-4 [&_strong]:font-semibold [&_strong]:text-foreground [&_table]:my-5 [&_table]:w-full [&_table]:border-collapse [&_td]:border [&_td]:border-border [&_td]:px-3 [&_td]:py-2 [&_th]:border [&_th]:border-border [&_th]:bg-muted/50 [&_th]:px-3 [&_th]:py-2 [&_th]:text-left [&_ul]:my-4 [&_ul]:list-disc [&_ul]:pl-6"
                // The page title is the only <h1>.
                dangerouslySetInnerHTML={{ __html: content.replace(/<(\/?)h1\b/gi, '<$1h2') }}
            />
        );
    }

    const blocks = content.replace(/\r\n/g, '\n').split(/\n{2,}/);

    return (
        <div className="space-y-5 text-[15.5px] leading-7 text-foreground/90">
            {blocks.map((raw, idx) => {
                const block = raw.trim();
                if (!block) return null;

                if (block.startsWith('### ')) {
                    return (
                        <h3 key={idx} className="pt-2 text-lg font-semibold tracking-tight text-foreground">
                            {renderInline(block.slice(4))}
                        </h3>
                    );
                }
                if (block.startsWith('## ')) {
                    return (
                        <h2 key={idx} className="pt-4 text-2xl font-semibold tracking-tight text-foreground">
                            {renderInline(block.slice(3))}
                        </h2>
                    );
                }
                if (block.startsWith('# ')) {
                    return (
                        <h2 key={idx} className="pt-4 text-2xl font-bold tracking-tight text-foreground">
                            {renderInline(block.slice(2))}
                        </h2>
                    );
                }

                const lines = block.split('\n').map((l) => l.trim());
                if (lines.every((l) => /^[-*]\s+/.test(l))) {
                    return (
                        <ul key={idx} className="list-disc space-y-2 pl-6">
                            {lines.map((l, i) => (
                                <li key={i}>{renderInline(l.replace(/^[-*]\s+/, ''))}</li>
                            ))}
                        </ul>
                    );
                }

                if (lines.every((l) => /^\d+\.\s+/.test(l))) {
                    return (
                        <ol key={idx} className="list-decimal space-y-2 pl-6">
                            {lines.map((l, i) => (
                                <li key={i}>{renderInline(l.replace(/^\d+\.\s+/, ''))}</li>
                            ))}
                        </ol>
                    );
                }

                if (block.startsWith('> ')) {
                    return (
                        <blockquote key={idx} className="border-l-4 border-primary/40 bg-muted/40 px-4 py-3 italic text-muted-foreground">
                            {renderInline(block.replace(/^>\s?/gm, ''))}
                        </blockquote>
                    );
                }

                const imgMatch = block.match(/^!\[([^\]]*)\]\(([^)]+)\)$/);
                if (imgMatch) {
                    const alt = imgMatch[1].trim();
                    const src = imgMatch[2].trim();
                    if (src.startsWith('/') || /^https?:\/\//i.test(src)) {
                        return (
                            <figure key={idx} className="my-6">
                                <img loading="lazy"
                                    src={src}
                                    alt={alt}
                                    className="max-h-[480px] w-full rounded-xl border border-border bg-surface object-contain"
                                />
                                {alt && <figcaption className="mt-2 text-center text-xs text-muted-foreground">{alt}</figcaption>}
                            </figure>
                        );
                    }
                }

                return <p key={idx}>{renderInline(block.replace(/\n/g, ' '))}</p>;
            })}
        </div>
    );
}

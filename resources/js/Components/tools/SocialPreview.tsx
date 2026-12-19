import { ImageOff, Info } from 'lucide-react';

export interface SocialCard {
    title: string | null;
    description: string | null;
    site_name: string | null;
    host: string;
    twitter: { card: string | null; title: string | null; description: string | null };
    image: { url: string; status: 'ok' | 'unreachable' | 'not_checked'; preview: string | null; width: number; height: number } | null;
    notes: string[];
}

/** Only an inline image the server re-encoded is ever shown: never a URL taken from the audited page. */
const safePreview = (card: SocialCard) =>
    card.image?.status === 'ok' && card.image.preview?.startsWith('data:image/webp;base64,') ? card.image.preview : null;

function NoImage({ className }: { className: string }) {
    return (
        <div className={`flex items-center justify-center bg-muted text-muted-foreground ${className}`}>
            <ImageOff className="h-6 w-6" aria-hidden="true" />
            <span className="sr-only">No preview image</span>
        </div>
    );
}

/** Approximate previews of how a link unfurls on Open Graph consumers (Facebook, LinkedIn, Slack…) and on X. */
export function SocialPreview({ card }: { card: SocialCard }) {
    const image = safePreview(card);
    const large = card.twitter.card === 'summary_large_image';
    const xTitle = card.twitter.title ?? card.title;

    return (
        <section className="rounded-xl border border-border bg-surface p-6" aria-labelledby="social-preview-heading">
            <h2 id="social-preview-heading" className="text-sm font-semibold uppercase tracking-wide text-muted-foreground">
                Social card preview
            </h2>
            <p className="mt-1 text-xs text-muted-foreground">
                An approximation built from the page's Open Graph and Twitter tags. Each network crops and caches previews in its own way.
            </p>

            <div className="mt-4 grid gap-6 md:grid-cols-2">
                <figure>
                    <figcaption className="mb-2 text-xs font-medium text-muted-foreground">Open Graph (Facebook, LinkedIn, Slack…)</figcaption>
                    <div className="overflow-hidden rounded-lg border border-border" data-testid="og-card">
                        {image ? (
                            <img src={image} alt="Open Graph image preview" className="aspect-[1.91/1] w-full object-cover" />
                        ) : (
                            <NoImage className="aspect-[1.91/1] w-full" />
                        )}
                        <div className="bg-muted/50 px-3 py-2.5">
                            <p className="truncate text-[11px] uppercase text-muted-foreground">{card.site_name ?? card.host}</p>
                            <p className="mt-0.5 line-clamp-2 text-sm font-semibold text-foreground">{card.title ?? card.host}</p>
                            {card.description && <p className="mt-0.5 line-clamp-2 text-xs text-muted-foreground">{card.description}</p>}
                        </div>
                    </div>
                </figure>

                <figure>
                    <figcaption className="mb-2 text-xs font-medium text-muted-foreground">
                        X ({card.twitter.card ?? 'no twitter:card'}){!large && card.twitter.card ? ': small summary card' : ''}
                    </figcaption>
                    <div
                        className={`overflow-hidden rounded-2xl border border-border ${large ? '' : 'flex items-stretch'}`}
                        data-testid="x-card"
                    >
                        {image ? (
                            <img
                                src={image}
                                alt="X card image preview"
                                className={large ? 'aspect-[2/1] w-full object-cover' : 'h-24 w-24 shrink-0 object-cover'}
                            />
                        ) : (
                            <NoImage className={large ? 'aspect-[2/1] w-full' : 'h-24 w-24 shrink-0'} />
                        )}
                        <div className="min-w-0 px-3 py-2.5">
                            <p className="truncate text-xs text-muted-foreground">{card.host}</p>
                            <p className="mt-0.5 line-clamp-2 text-sm text-foreground">{xTitle ?? card.host}</p>
                            {!large && card.twitter.description && (
                                <p className="mt-0.5 line-clamp-2 text-xs text-muted-foreground">{card.twitter.description}</p>
                            )}
                        </div>
                    </div>
                </figure>
            </div>

            {card.image && (
                <p className="mt-3 break-all text-xs text-muted-foreground">
                    Image: {card.image.url}
                    {card.image.status === 'ok'
                        ? ` · ${card.image.width}×${card.image.height} px`
                        : card.image.status === 'unreachable'
                          ? ' · could not be loaded'
                          : ''}
                </p>
            )}

            {card.notes.length > 0 && (
                <ul className="mt-3 space-y-1.5">
                    {card.notes.map((note) => (
                        <li key={note} className="flex gap-2 text-xs text-muted-foreground">
                            <Info className="mt-0.5 h-3.5 w-3.5 shrink-0 text-warning" aria-hidden="true" />
                            {note}
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

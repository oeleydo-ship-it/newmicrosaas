import { Highlight, HighlightRange } from '@/Components/domain/Highlight';
import { Button } from '@/Components/ui/Button';
import { cn } from '@/lib/utils';
import { PageProps } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { Clock, Search, Sparkles } from 'lucide-react';
import { FormEvent, KeyboardEvent, useEffect, useId, useRef, useState } from 'react';

interface Suggestion {
    name: string;
    slug: string;
    tagline: string | null;
    category: string | null;
    highlight: { name: HighlightRange[] };
}

type Option =
    | { id: string; kind: 'product'; suggestion: Suggestion }
    | { id: string; kind: 'recent'; term: string }
    | { id: string; kind: 'query'; term: string };

const MIN_CHARS = 2;
const DEBOUNCE_MS = 200;

const sizes = {
    nav: 'h-9 text-sm',
    page: 'h-11 text-base',
    hero: 'h-12 text-base',
};

/**
 * Search input with instant suggestions (ARIA combobox/listbox pattern). Debounced 200ms, no request below
 * 2 characters, stale requests are aborted. Logged-in users also get their recent searches on focus.
 */
export function SearchBox({
    variant = 'nav',
    defaultValue = '',
    placeholder = 'Search products...',
    label = 'Search products',
    submitLabel,
    className,
}: {
    variant?: keyof typeof sizes;
    defaultValue?: string;
    placeholder?: string;
    label?: string;
    /** Renders a visible submit button when given. */
    submitLabel?: string;
    className?: string;
}) {
    const { auth, features } = usePage<PageProps>().props;
    const loggedIn = !!auth?.user;
    const aiSearchEnabled = features?.ai_search ?? false;
    const uid = useId();
    const listId = `${uid}-list`;
    const inputRef = useRef<HTMLInputElement>(null);
    const [value, setValue] = useState(defaultValue);
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(-1);
    const [suggestions, setSuggestions] = useState<Suggestion[]>([]);
    const [recent, setRecent] = useState<string[]>([]);
    const [aiMode, setAiMode] = useState(false);
    const [aiBusy, setAiBusy] = useState(false);
    const trimmed = value.trim();

    // Debounced suggestions; each new keystroke aborts the previous in-flight request.
    useEffect(() => {
        if (trimmed.length < MIN_CHARS) {
            setSuggestions([]);
            return;
        }
        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            fetch(`/search/suggest?q=${encodeURIComponent(trimmed.slice(0, 100))}`, {
                signal: controller.signal,
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            })
                .then((r) => (r.ok ? r.json() : { suggestions: [] }))
                .then((data: { suggestions?: Suggestion[] }) => {
                    if (!controller.signal.aborted) {
                        setSuggestions(Array.isArray(data.suggestions) ? data.suggestions : []);
                        setActive(-1);
                    }
                })
                .catch(() => {
                    /* aborted or offline: keep the typed text, show nothing */
                });
        }, DEBOUNCE_MS);
        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [trimmed]);

    const loadRecent = () => {
        if (!loggedIn) return;
        fetch('/search/recent', { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then((r) => (r.ok ? r.json() : { recent: [] }))
            .then((d: { recent?: string[] }) => setRecent(Array.isArray(d.recent) ? d.recent : []))
            .catch(() => undefined);
    };

    const options: Option[] =
        trimmed.length >= MIN_CHARS
            ? [
                  ...suggestions.map((s, i): Option => ({ id: `${uid}-opt-${i}`, kind: 'product', suggestion: s })),
                  { id: `${uid}-opt-query`, kind: 'query', term: trimmed },
              ]
            : trimmed.length === 0
              ? recent.map((term, i): Option => ({ id: `${uid}-opt-r${i}`, kind: 'recent', term }))
              : [];
    const expanded = open && options.length > 0;

    const go = (term: string) => {
        setOpen(false);
        setActive(-1);
        if (aiMode && aiSearchEnabled && term.length >= MIN_CHARS) {
            if (aiBusy) return;
            setAiBusy(true);
            const match = typeof document !== 'undefined' ? document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/) : null;
            const xsrf = match ? decodeURIComponent(match[1]) : '';
            fetch('/search/ai', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': xsrf,
                },
                body: JSON.stringify({ query: term }),
            })
                .then((r) => (r.ok ? r.json() : null))
                .then((data: { search_url?: string } | null) => {
                    if (data?.search_url) {
                        router.visit(data.search_url);
                    } else {
                        router.get('/search', { q: term });
                    }
                })
                .catch(() => router.get('/search', { q: term }))
                .finally(() => setAiBusy(false));
            return;
        }
        router.get('/search', term === '' ? {} : { q: term });
    };

    const choose = (o: Option) => {
        if (o.kind === 'product') {
            setOpen(false);
            router.visit(`/products/${encodeURIComponent(o.suggestion.slug)}`);
        } else {
            setValue(o.term);
            go(o.term);
        }
    };

    const onSubmit = (e: FormEvent) => {
        e.preventDefault();
        go(trimmed);
    };

    const onKeyDown = (e: KeyboardEvent<HTMLInputElement>) => {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            if (options.length === 0) return;
            e.preventDefault();
            setOpen(true);
            const step = e.key === 'ArrowDown' ? 1 : -1;
            setActive((a) => (a === -1 ? (step === 1 ? 0 : options.length - 1) : (a + step + options.length) % options.length));
        } else if (e.key === 'Enter' && expanded && active >= 0) {
            e.preventDefault();
            choose(options[active]);
        } else if (e.key === 'Escape') {
            if (expanded) {
                e.preventDefault();
                setOpen(false);
                setActive(-1);
            }
        }
    };

    const clearRecent = () => {
        setRecent([]);
        router.delete('/search/recent', { preserveScroll: true, preserveState: true, only: ['recent'] });
        inputRef.current?.focus();
    };

    return (
        <div
            className={cn('relative', className)}
            onBlur={(e) => {
                if (!e.currentTarget.contains(e.relatedTarget as Node | null)) {
                    setOpen(false);
                    setActive(-1);
                }
            }}
        >
            <form action="/search" method="get" role="search" aria-label={label} onSubmit={onSubmit} className="flex gap-2">
                <div className="relative flex-1">
                <label htmlFor={`${uid}-input`} className="sr-only">
                    {label}
                </label>
                <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                <input
                    ref={inputRef}
                    id={`${uid}-input`}
                    name="q"
                    type="search"
                    role="combobox"
                    autoComplete="off"
                    aria-autocomplete="list"
                    aria-expanded={expanded}
                    aria-controls={listId}
                    aria-activedescendant={expanded && active >= 0 ? options[active]?.id : undefined}
                    maxLength={100}
                    value={value}
                    placeholder={aiMode ? 'Ask AI (e.g. free open source writing tool)...' : placeholder}
                    onChange={(e) => {
                        setValue(e.target.value);
                        setOpen(true);
                        setActive(-1);
                    }}
                    onFocus={() => {
                        setOpen(true);
                        if (value.trim() === '') loadRecent();
                    }}
                    onKeyDown={onKeyDown}
                    className={cn(
                        'w-full rounded-md border border-border bg-surface pl-9 text-foreground placeholder:text-muted-foreground',
                        aiSearchEnabled ? 'pr-16' : 'pr-3',
                        sizes[variant],
                    )}
                />
                {aiSearchEnabled && (
                    <button
                        type="button"
                        onClick={() => setAiMode((v) => !v)}
                        aria-pressed={aiMode}
                        aria-label="Toggle AI search"
                        title={aiMode ? 'AI natural-language search enabled' : 'Enable AI natural-language search'}
                        className={cn(
                            'absolute right-1.5 top-1/2 inline-flex -translate-y-1/2 items-center gap-1 rounded px-2 py-1 text-xs font-medium transition-colors',
                            aiMode
                                ? 'bg-primary text-primary-foreground'
                                : 'bg-muted text-muted-foreground hover:text-foreground',
                        )}
                    >
                        <Sparkles className="h-3.5 w-3.5" aria-hidden="true" />
                        <span>AI</span>
                    </button>
                )}
                </div>
                {submitLabel && (
                    <Button type="submit" size="lg" className={sizes[variant]}>
                        {submitLabel}
                    </Button>
                )}
            </form>
            <div role="status" aria-live="polite" className="sr-only">
                {expanded && trimmed.length >= MIN_CHARS ? `${suggestions.length} suggestions available` : ''}
            </div>
            <div
                className={cn(
                    'absolute left-0 right-0 top-full z-50 mt-1 overflow-hidden rounded-md border border-border bg-surface text-left shadow-lg',
                    !expanded && 'hidden',
                )}
            >
                {trimmed.length === 0 && options.length > 0 && <p className="px-3 pt-2 text-xs font-medium uppercase text-muted-foreground">Recent searches</p>}
                <ul id={listId} role="listbox" aria-label={trimmed.length === 0 ? 'Recent searches' : 'Suggestions'} className="max-h-96 overflow-auto py-1">
                    {options.map((o, i) => (
                        <li
                            key={o.id}
                            id={o.id}
                            role="option"
                            aria-selected={i === active}
                            onMouseDown={(e) => e.preventDefault()}
                            onMouseMove={() => active !== i && setActive(i)}
                            onClick={() => choose(o)}
                            className={cn('flex cursor-pointer items-center gap-2 px-3 py-2 text-sm', i === active && 'bg-muted')}
                        >
                            {o.kind === 'product' ? (
                                <span className="min-w-0 flex-1">
                                    <span className="block truncate font-medium">
                                        <Highlight text={o.suggestion.name} ranges={o.suggestion.highlight?.name} />
                                    </span>
                                    {o.suggestion.tagline && <span className="block truncate text-xs text-muted-foreground">{o.suggestion.tagline}</span>}
                                </span>
                            ) : o.kind === 'recent' ? (
                                <>
                                    <Clock className="h-4 w-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span className="truncate">{o.term}</span>
                                </>
                            ) : (
                                <>
                                    <Search className="h-4 w-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                    <span className="truncate">
                                        Search for &ldquo;{o.term}&rdquo;
                                    </span>
                                </>
                            )}
                            {o.kind === 'product' && o.suggestion.category && <span className="shrink-0 text-xs text-muted-foreground">{o.suggestion.category}</span>}
                        </li>
                    ))}
                </ul>
                {trimmed.length === 0 && recent.length > 0 && (
                    <button
                        type="button"
                        onMouseDown={(e) => e.preventDefault()}
                        onClick={clearRecent}
                        className="w-full border-t border-border px-3 py-2 text-left text-xs text-muted-foreground hover:text-foreground"
                    >
                        Clear recent searches
                    </button>
                )}
            </div>
        </div>
    );
}

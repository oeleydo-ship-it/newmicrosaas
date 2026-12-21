import { BlogHeader, Mode, modeLabels, money } from '@/Components/blog/BlogAdmin';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError, Input, Label, NativeSelect, Textarea } from '@/Components/ui/Input';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import { FormEvent, ReactNode } from 'react';

interface Provider {
    id: string;
    label: string;
    key_set: boolean;
    default_model: string;
    models: { name: string; input: number; output: number }[];
    image_models: string[];
}

interface SettingsData {
    enabled: boolean;
    mode: Mode;
    provider: string;
    model: string;
    custom_input_price: number | null;
    custom_output_price: number | null;
    image_provider: string;
    image_model: string;
    niche: string;
    audience: string;
    writing_style: string;
    brand_voice: string;
    language: string;
    min_words: number;
    max_words: number;
    target_keywords: string[];
    categories: string[];
    topics_to_avoid: string[];
    seo_enabled: boolean;
    trends_enabled: boolean;
    trend_focus: string;
    articles_per_period: number;
    period: 'day' | 'week';
    week_days: number[];
    generation_time: string;
    publish_times: string[];
    timezone: string;
    monthly_budget: number | null;
    daily_article_limit: number;
    monthly_article_limit: number;
    max_concurrent: number;
    catch_up_enabled: boolean;
    catch_up_max_age_hours: number;
    catch_up_max_articles: number;
}

type TextKey =
    | 'niche'
    | 'trend_focus'
    | 'audience'
    | 'writing_style'
    | 'brand_voice'
    | 'language'
    | 'target_keywords'
    | 'categories'
    | 'topics_to_avoid'
    | 'custom_input_price'
    | 'custom_output_price'
    | 'monthly_budget'
    | 'generation_time';
type NumberKey = 'min_words' | 'max_words' | 'articles_per_period' | 'daily_article_limit' | 'monthly_article_limit' | 'max_concurrent' | 'catch_up_max_age_hours' | 'catch_up_max_articles';

const modeHints: Record<Mode, string> = {
    manual: 'Every article waits for your approval.',
    immediate: 'Articles that pass all checks are published as soon as they are written.',
    scheduled: 'Articles that pass all checks are published at the times below.',
};
const dayNames = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const lines = (text: string) =>
    text
        .split('\n')
        .map((l) => l.trim())
        .filter(Boolean);

function Section({ title, description, children }: { title: string; description?: string; children: ReactNode }) {
    return (
        <Card className="p-6">
            <h2 className="font-semibold">{title}</h2>
            {description && <p className="mt-1 text-sm text-muted-foreground">{description}</p>}
            <div className="mt-4 grid gap-4 sm:grid-cols-2">{children}</div>
        </Card>
    );
}

interface Props {
    settings: SettingsData;
    providers: Provider[];
    timezones: string[];
    trends: { focus: string; outlets: string[] };
}

export default function Settings({ settings, providers, timezones, trends }: Props) {
    const noKeys = Object.fromEntries(providers.map((p) => [p.id, ''])) as Record<string, string>;
    const form = useForm({
        ...settings,
        custom_input_price: settings.custom_input_price?.toString() ?? '',
        custom_output_price: settings.custom_output_price?.toString() ?? '',
        monthly_budget: settings.monthly_budget?.toString() ?? '',
        target_keywords: settings.target_keywords.join('\n'),
        categories: settings.categories.join('\n'),
        topics_to_avoid: settings.topics_to_avoid.join('\n'),
        api_keys: noKeys,
    });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    /** First message for a list field, whichever row it belongs to. */
    const listError = (key: string) => errors[key] ?? Object.entries(errors).find(([k]) => k.startsWith(`${key}.`))?.[1];
    const provider = providers.find((p) => p.id === d.provider) ?? providers[0];
    /** The AI set up for the whole site. Its model, key and address are only changed in the site settings. */
    const isSiteAi = provider.id === 'openai';
    const price = provider.models.find((m) => m.name === ((!isSiteAi && d.model) || provider.default_model));
    const imageProvider = providers.find((p) => p.id === d.image_provider);
    const keyProviders = providers.filter((p) => p.id !== 'openai' && (p.id === d.provider || p.id === d.image_provider));
    const priceText = price ? `${money(price.input)} in and ${money(price.output)} out per million tokens` : 'Unknown model: enter its prices, or a budget cannot be enforced.';

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform(
            (data) =>
                ({
                    ...data,
                    target_keywords: lines(data.target_keywords),
                    categories: lines(data.categories),
                    topics_to_avoid: lines(data.topics_to_avoid),
                    custom_input_price: data.custom_input_price || null,
                    custom_output_price: data.custom_output_price || null,
                    monthly_budget: data.monthly_budget === '' ? null : data.monthly_budget,
                }) as never,
        );
        form.put('/admin/blog/settings', { preserveScroll: true, onSuccess: () => form.setData('api_keys', noKeys) });
    };

    const text = (name: TextKey, label: string, props: React.InputHTMLAttributes<HTMLInputElement> = {}, hint?: string) => (
        <div>
            <Label htmlFor={name}>{label}</Label>
            <Input id={name} value={d[name]} aria-invalid={!!errors[name]} onChange={(e) => form.setData(name, e.target.value)} {...props} />
            {hint && <p className="mt-1 text-xs text-muted-foreground">{hint}</p>}
            <FieldError message={errors[name]} />
        </div>
    );
    const area = (name: TextKey, label: string, placeholder?: string) => (
        <div>
            <Label htmlFor={name}>{label}</Label>
            <Textarea id={name} rows={4} value={d[name]} placeholder={placeholder} onChange={(e) => form.setData(name, e.target.value)} />
            <FieldError message={listError(name)} />
        </div>
    );
    const number = (name: NumberKey, label: string, min: number, max: number, hint?: string) => (
        <div>
            <Label htmlFor={name}>{label}</Label>
            <Input id={name} type="number" min={min} max={max} value={d[name]} aria-invalid={!!errors[name]} onChange={(e) => form.setData(name, Number(e.target.value))} />
            {hint && <p className="mt-1 text-xs text-muted-foreground">{hint}</p>}
            <FieldError message={errors[name]} />
        </div>
    );
    const check = (name: 'enabled' | 'seo_enabled' | 'trends_enabled' | 'catch_up_enabled', label: string, hint: string) => (
        <div className="sm:col-span-2">
            <label className="flex items-start gap-3 text-sm">
                <input type="checkbox" className="mt-0.5 h-4 w-4 rounded border-border" checked={d[name]} onChange={(e) => form.setData(name, e.target.checked)} />
                <span>
                    <span className="font-medium">{label}</span>
                    <span className="block text-muted-foreground">{hint}</span>
                </span>
            </label>
            <FieldError message={errors[name]} />
        </div>
    );

    return (
        <AdminLayout>
            <Head title="AI blog settings" />
            <BlogHeader title="AI blog settings" description="Turn the automation on once. It then plans, writes and publishes on the server, whether or not anyone is signed in." />
            <form onSubmit={submit} className="max-w-4xl space-y-6">
                <Section title="Automation">
                    {check('enabled', 'Write and publish articles automatically', 'Turning this off pauses new articles. Articles that already have a publication date are still published.')}
                    <fieldset className="space-y-2 sm:col-span-2">
                        <legend className="mb-1.5 text-sm font-medium">When an article is finished</legend>
                        {(Object.keys(modeLabels) as Mode[]).map((m) => (
                            <label key={m} className="flex items-start gap-3 text-sm">
                                <input type="radio" name="mode" className="mt-0.5 h-4 w-4" checked={d.mode === m} onChange={() => form.setData('mode', m)} />
                                <span>
                                    <span className="font-medium">{modeLabels[m]}</span>
                                    <span className="block text-muted-foreground">{modeHints[m]}</span>
                                </span>
                            </label>
                        ))}
                        <p className="text-xs text-muted-foreground">An article that fails a quality check is never published by itself. It waits for you in the review queue.</p>
                    </fieldset>
                </Section>

                <Section title="Schedule">
                    {number('articles_per_period', 'Number of articles', 1, d.period === 'week' ? 70 : 10)}
                    <div>
                        <Label htmlFor="period">Per</Label>
                        <NativeSelect id="period" value={d.period} onChange={(e) => form.setData('period', e.target.value as 'day' | 'week')}>
                            <option value="day">Day</option>
                            <option value="week">Week</option>
                        </NativeSelect>
                    </div>
                    {d.period === 'week' && (
                        <fieldset className="sm:col-span-2">
                            <legend className="mb-1.5 text-sm font-medium">Days</legend>
                            <div className="flex flex-wrap gap-2">
                                {dayNames.map((name, i) => {
                                    const day = i + 1;
                                    const on = d.week_days.includes(day);
                                    return (
                                        <Button
                                            key={day}
                                            size="sm"
                                            variant={on ? 'primary' : 'secondary'}
                                            aria-pressed={on}
                                            onClick={() => form.setData('week_days', on ? d.week_days.filter((x) => x !== day) : [...d.week_days, day])}
                                        >
                                            {name}
                                        </Button>
                                    );
                                })}
                            </div>
                            <FieldError message={listError('week_days')} />
                        </fieldset>
                    )}
                    {text('generation_time', 'Start writing at', { type: 'time', required: true })}
                    <div>
                        <Label htmlFor="timezone">Timezone</Label>
                        <Input id="timezone" list="timezones" value={d.timezone} onChange={(e) => form.setData('timezone', e.target.value)} />
                        <datalist id="timezones">
                            {timezones.map((t) => (
                                <option key={t} value={t} />
                            ))}
                        </datalist>
                        <FieldError message={errors.timezone} />
                    </div>
                    <fieldset className="sm:col-span-2">
                        <legend className="mb-1.5 text-sm font-medium">Publish at</legend>
                        <div className="flex flex-wrap items-center gap-2">
                            {d.publish_times.map((t, i) => (
                                <span key={i} className="flex items-center gap-1">
                                    <Input
                                        type="time"
                                        required
                                        aria-label={`Publishing time ${i + 1}`}
                                        className="w-32"
                                        value={t}
                                        onChange={(e) =>
                                            form.setData(
                                                'publish_times',
                                                d.publish_times.map((x, j) => (j === i ? e.target.value : x)),
                                            )
                                        }
                                    />
                                    {d.publish_times.length > 1 && (
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            className="h-8 w-8"
                                            aria-label={`Remove ${t}`}
                                            onClick={() =>
                                                form.setData(
                                                    'publish_times',
                                                    d.publish_times.filter((_, j) => j !== i),
                                                )
                                            }
                                        >
                                            <X className="h-4 w-4" />
                                        </Button>
                                    )}
                                </span>
                            ))}
                            {d.publish_times.length < 10 && (
                                <Button size="sm" variant="secondary" onClick={() => form.setData('publish_times', [...d.publish_times, '12:00'])}>
                                    <Plus className="h-4 w-4" aria-hidden="true" /> Add time
                                </Button>
                            )}
                        </div>
                        <p className="mt-1 text-xs text-muted-foreground">Each article of a day gets a time of its own. A time earlier than the writing time means the next day.</p>
                        <FieldError message={listError('publish_times')} />
                    </fieldset>
                </Section>

                <Section title="AI provider">
                    <div>
                        <Label htmlFor="provider">Provider for text</Label>
                        <NativeSelect
                            id="provider"
                            value={d.provider}
                            onChange={(e) => form.setData((prev) => ({ ...prev, provider: e.target.value, model: '', custom_input_price: '', custom_output_price: '' }))}
                        >
                            {providers.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.id === 'openai' ? 'Site AI (from Super Admin settings)' : p.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    {isSiteAi && (
                        <div>
                            <p className="mb-1.5 text-sm font-medium">Model</p>
                            <p className="flex h-10 items-center break-all text-sm">{provider.default_model}</p>
                            <p className="mt-1 text-xs text-muted-foreground">{priceText}</p>
                            {!provider.key_set && <p className="mt-1 text-xs text-destructive">No API key is saved yet.</p>}
                            <Link href="/admin/settings?tab=ai" className="mt-1 inline-block text-xs font-medium text-primary hover:underline">
                                Change the site AI
                            </Link>
                        </div>
                    )}
                    <div className={isSiteAi ? 'hidden' : undefined}>
                        <Label htmlFor="model">Model</Label>
                        <Input id="model" list="models" value={d.model} placeholder={provider.default_model} onChange={(e) => form.setData('model', e.target.value)} />
                        <datalist id="models">
                            {provider.models.map((m) => (
                                <option key={m.name} value={m.name} />
                            ))}
                        </datalist>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {priceText}
                        </p>
                        <FieldError message={errors.model} />
                    </div>
                    {(!price || (!isSiteAi && d.custom_input_price !== '')) && (
                        <>
                            {text('custom_input_price', 'Input price per million tokens ($)', { type: 'number', step: 'any', min: 0 })}
                            {text('custom_output_price', 'Output price per million tokens ($)', { type: 'number', step: 'any', min: 0 })}
                        </>
                    )}
                    <div>
                        <Label htmlFor="image_provider">Featured images</Label>
                        <NativeSelect
                            id="image_provider"
                            value={d.image_provider}
                            onChange={(e) => {
                                const next = providers.find((p) => p.id === e.target.value);
                                form.setData((prev) => ({ ...prev, image_provider: e.target.value, image_model: next?.image_models[0] ?? '' }));
                            }}
                        >
                            <option value="none">Do not create images</option>
                            {providers
                                .filter((p) => p.image_models.length > 0)
                                .map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.label}
                                    </option>
                                ))}
                        </NativeSelect>
                    </div>
                    {imageProvider && (
                        <div>
                            <Label htmlFor="image_model">Image model</Label>
                            <NativeSelect id="image_model" value={d.image_model} onChange={(e) => form.setData('image_model', e.target.value)}>
                                {imageProvider.image_models.map((m) => (
                                    <option key={m}>{m}</option>
                                ))}
                            </NativeSelect>
                            {imageProvider.id === 'openai' && <p className="mt-1 text-xs text-muted-foreground">Works only if the site AI is OpenAI itself. Otherwise articles are published without an image.</p>}
                            <FieldError message={errors.image_model} />
                        </div>
                    )}
                    {keyProviders.map((p) => (
                        <div key={p.id} className="sm:col-span-2">
                            <Label htmlFor={`key-${p.id}`}>{p.label} API key</Label>
                            <Input
                                id={`key-${p.id}`}
                                type="password"
                                autoComplete="new-password"
                                value={d.api_keys[p.id]}
                                placeholder={p.key_set ? 'A key is saved. Enter a new one to replace it.' : 'No key saved yet'}
                                onChange={(e) => form.setData('api_keys', { ...d.api_keys, [p.id]: e.target.value })}
                            />
                            <p className="mt-1 text-xs text-muted-foreground">Stored encrypted and never shown again.</p>
                            <FieldError message={errors[`api_keys.${p.id}`]} />
                        </div>
                    ))}
                </Section>

                <Section title="Cost and limits" description="A call is only made if its highest possible cost still fits the budget.">
                    {text('monthly_budget', 'Monthly AI budget ($)', { type: 'number', step: '0.01', min: 0 }, 'Leave empty for no limit.')}
                    {number('max_concurrent', 'Articles written at the same time', 1, 5)}
                    {number('daily_article_limit', 'At most per day', 1, 50, 'Including articles you start by hand.')}
                    {number('monthly_article_limit', 'At most per month', 1, 1000)}
                    {check('catch_up_enabled', 'Make up for missed articles after downtime', 'If the server was off at writing time, the missed articles are written later, within these limits.')}
                    {d.catch_up_enabled && (
                        <>
                            {number('catch_up_max_articles', 'Missed articles to make up, at most', 0, 20)}
                            {number('catch_up_max_age_hours', 'Not older than (hours)', 1, 168)}
                        </>
                    )}
                </Section>

                <Section title="Trending topics" description={`Read at least once a day from ${trends.outlets.join(', ')}.`}>
                    {check('trends_enabled', 'Write about what is trending in technology and AI', 'Articles about current news link their sources. Unused trending topics expire after a few days.')}
                    {d.trends_enabled && <div className="sm:col-span-2">{area('trend_focus', 'What to follow', trends.focus)}</div>}
                </Section>

                <Section title="Content">
                    {text('niche', 'What the blog is about')}
                    {text('audience', 'Who reads it')}
                    {text('writing_style', 'Writing style')}
                    {text('language', 'Language')}
                    {number('min_words', 'Minimum words', 300, 4000)}
                    {number('max_words', 'Maximum words', 300, 5000)}
                    <div className="sm:col-span-2">{area('brand_voice', 'Brand voice', 'How the brand speaks, words to use, words to leave out')}</div>
                    {area('target_keywords', 'Target keywords, one per line')}
                    {area('categories', 'Categories, one per line')}
                    {area('topics_to_avoid', 'Topics to avoid, one per line')}
                    {check('seo_enabled', 'Optimize for search engines', 'Titles, descriptions, keywords, internal links and an FAQ.')}
                </Section>

                <div className="sticky bottom-0 flex items-center gap-3 border-t border-border bg-background py-3">
                    <Button type="submit" disabled={form.processing}>
                        {form.processing ? 'Saving…' : 'Save settings'}
                    </Button>
                    {form.hasErrors ? (
                        <p role="alert" className="text-sm text-destructive">
                            {errors.enabled ?? 'Please check the marked fields.'}
                        </p>
                    ) : (
                        form.isDirty && <p className="text-sm text-muted-foreground">Unsaved changes</p>
                    )}
                </div>
            </form>
        </AdminLayout>
    );
}

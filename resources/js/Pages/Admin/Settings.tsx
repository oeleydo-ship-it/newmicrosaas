import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { Input, Label } from '@/Components/ui/Input';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Camera, Code2, CreditCard, ExternalLink, Globe, Image as ImageIcon, KeyRound, Lock, Mail, RefreshCw, Search, Send, Settings as SettingsIcon, Sparkles, Trash2, Upload } from 'lucide-react';
import { FormEvent, useRef, useState } from 'react';

interface SettingRow {
    key: string;
    value: unknown;
    is_secret: boolean;
    is_public: boolean;
}

interface AiPreset {
    id: string;
    label: string;
    provider: string;
    model: string;
    base_url: string;
    pricing_label: string;
    notes: string;
}

interface Props {
    settings_rows?: SettingRow[];
    general?: {
        app_name: string;
        app_tagline: string;
        app_description: string;
        app_logo_url: string | null;
        app_logo_height?: number;
    };
    mail?: {
        smtp_host: string;
        smtp_port: number;
        smtp_username: string;
        smtp_password_set: boolean;
        smtp_encryption: string;
        mail_from_address: string;
        mail_from_name: string;
        require_email_verification: boolean;
    };
    payment?: {
        monetization_enabled: boolean;
        payment_gateway: string;
        stripe_publishable_key: string;
        stripe_secret_set: boolean;
        stripe_webhook_secret_set: boolean;
        monetization_currency: string;
        hero_sponsor_enabled?: boolean;
        hero_sponsor_product_id?: number | '';
        hero_sponsor_name?: string;
        hero_sponsor_tagline?: string;
        hero_sponsor_url?: string;
        hero_sponsor_logo_url?: string;
        hero_sponsor_cta_label?: string;
        hero_sponsor_badge?: string;
        hero_sponsor_dofollow?: boolean;
    };
    published_products?: { id: number; name: string; slug: string }[];
    ai?: {
        ai_driver: string;
        ai_model: string;
        openai_api_key_set: boolean;
        openai_base_url: string;
        ai_temperature: number;
        ai_enrichment_instructions: string;
        screenshot_enabled: boolean;
        screenshot_provider?: string;
        screenshot_api_key_set?: boolean;
        screenshot_service_url: string;
        screenshot_service_token_set: boolean;
    };
    ai_presets?: AiPreset[];
    oauth?: {
        oauth_google_enabled: boolean;
        oauth_google_client_id: string;
        oauth_google_client_secret_set: boolean;
        google_callback_url: string;
        oauth_github_enabled: boolean;
        oauth_github_client_id: string;
        oauth_github_client_secret_set: boolean;
        github_callback_url: string;
    };
    seo?: {
        seo_home_title: string;
        seo_home_description: string;
        seo_default_og_image: string;
        seo_google_site_verification: string;
        seo_bing_site_verification: string;
        seo_google_analytics_id: string;
        seo_google_tag_manager_id: string;
        seo_bing_uet_tag_id: string;
        seo_clarity_id: string;
        seo_custom_head_scripts: string;
        seo_custom_body_scripts: string;
        seo_robots_txt: string;
    };
    is_super_admin?: boolean;
    flags?: {
        maintenance_mode: boolean;
        monetization_enabled: boolean;
        ai_search_enabled: boolean;
        launch_timezone: string;
        analytics_retention_days: number;
    };
}

type TabKey = 'general' | 'seo' | 'ai' | 'oauth' | 'smtp' | 'payment' | 'platform';

export default function Settings({ settings_rows = [], general, mail, payment, published_products = [], ai, ai_presets = [], oauth, seo, is_super_admin = false, flags }: Props) {
    const [tab, setTab] = useState<TabKey>(() => {
        const requested = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('tab') : null;
        const tabs: TabKey[] = ['general', 'seo', 'ai', 'oauth', 'smtp', 'payment', 'platform'];
        return tabs.includes(requested as TabKey) ? (requested as TabKey) : 'general';
    });
    const logoInputRef = useRef<HTMLInputElement | null>(null);
    const { auth } = usePage().props as unknown as { auth?: { user?: { email?: string } } };

    // General form
    const generalForm = useForm({
        app_name: general?.app_name ?? 'AI SaaS Directory',
        app_tagline: general?.app_tagline ?? '',
        app_description: general?.app_description ?? '',
        require_email_verification: mail?.require_email_verification ?? true,
    });

    // OAuth (Google & GitHub) form
    const oauthForm = useForm({
        oauth_google_enabled: oauth?.oauth_google_enabled ?? false,
        oauth_google_client_id: oauth?.oauth_google_client_id ?? '',
        oauth_google_client_secret: '',
        oauth_github_enabled: oauth?.oauth_github_enabled ?? false,
        oauth_github_client_id: oauth?.oauth_github_client_id ?? '',
        oauth_github_client_secret: '',
    });

    // SEO, Verification, Analytics & Custom Scripts form
    const seoForm = useForm({
        seo_home_title: seo?.seo_home_title ?? '',
        seo_home_description: seo?.seo_home_description ?? '',
        seo_default_og_image: seo?.seo_default_og_image ?? '',
        seo_google_site_verification: seo?.seo_google_site_verification ?? '',
        seo_bing_site_verification: seo?.seo_bing_site_verification ?? '',
        seo_google_analytics_id: seo?.seo_google_analytics_id ?? '',
        seo_google_tag_manager_id: seo?.seo_google_tag_manager_id ?? '',
        seo_bing_uet_tag_id: seo?.seo_bing_uet_tag_id ?? '',
        seo_clarity_id: seo?.seo_clarity_id ?? '',
        seo_custom_head_scripts: seo?.seo_custom_head_scripts ?? '',
        seo_custom_body_scripts: seo?.seo_custom_body_scripts ?? '',
        seo_robots_txt: seo?.seo_robots_txt ?? '',
    });
    const [regeneratingSitemap, setRegeneratingSitemap] = useState(false);

    // Logo upload & size forms
    const logoForm = useForm<{ logo: File | null }>({ logo: null });
    const logoSizeForm = useForm({
        app_logo_height: general?.app_logo_height ?? 40,
    });

    // SMTP & Email Verification form
    const mailForm = useForm({
        smtp_host: mail?.smtp_host ?? '',
        smtp_port: mail?.smtp_port ?? 587,
        smtp_username: mail?.smtp_username ?? '',
        smtp_password: '',
        smtp_encryption: mail?.smtp_encryption ?? 'tls',
        mail_from_address: mail?.mail_from_address ?? '',
        mail_from_name: mail?.mail_from_name ?? '',
        require_email_verification: mail?.require_email_verification ?? true,
    });

    const testMailForm = useForm({
        to: auth?.user?.email ?? '',
    });

    // Payment Gateway form
    const paymentForm = useForm({
        monetization_enabled: payment?.monetization_enabled ?? flags?.monetization_enabled ?? false,
        payment_gateway: payment?.payment_gateway ?? 'stripe',
        stripe_publishable_key: payment?.stripe_publishable_key ?? '',
        stripe_secret: '',
        stripe_webhook_secret: '',
        monetization_currency: payment?.monetization_currency ?? 'usd',
    });

    // Homepage Hero Sponsored / Paid Link form
    const heroSponsorForm = useForm({
        hero_sponsor_enabled: payment?.hero_sponsor_enabled ?? false,
        hero_sponsor_product_id: payment?.hero_sponsor_product_id ?? '',
        hero_sponsor_name: payment?.hero_sponsor_name ?? '',
        hero_sponsor_tagline: payment?.hero_sponsor_tagline ?? '',
        hero_sponsor_url: payment?.hero_sponsor_url ?? '',
        hero_sponsor_logo_url: payment?.hero_sponsor_logo_url ?? '',
        hero_sponsor_cta_label: payment?.hero_sponsor_cta_label ?? 'Visit site',
        hero_sponsor_badge: payment?.hero_sponsor_badge ?? 'Sponsored',
        hero_sponsor_dofollow: payment?.hero_sponsor_dofollow ?? false,
    });

    // AI & Screenshot API form (Super Admin only)
    const aiForm = useForm({
        ai_driver: ai?.ai_driver ?? 'fake',
        ai_model: ai?.ai_model ?? 'gpt-4o-mini',
        openai_api_key: '',
        openai_base_url: ai?.openai_base_url ?? '',
        ai_temperature: ai?.ai_temperature ?? 0.2,
        ai_enrichment_instructions: ai?.ai_enrichment_instructions ?? '',
        screenshot_enabled: ai?.screenshot_enabled ?? true,
        screenshot_provider: ai?.screenshot_provider ?? 'auto',
        screenshot_api_key: '',
        screenshot_service_url: ai?.screenshot_service_url ?? 'http://screenshot-service:3000',
        screenshot_service_token: '',
    });

    // Platform flags form
    const flagsForm = useForm({
        maintenance_mode: flags?.maintenance_mode ?? false,
        ai_search_enabled: flags?.ai_search_enabled ?? true,
        launch_timezone: flags?.launch_timezone ?? 'America/Los_Angeles',
        analytics_retention_days: flags?.analytics_retention_days ?? 90,
    });

    const submitGeneral = (e: FormEvent) => {
        e.preventDefault();
        generalForm.put('/admin/settings', { preserveScroll: true });
    };

    const submitLogo = (e: FormEvent) => {
        e.preventDefault();
        if (!logoForm.data.logo) return;
        logoForm.post('/admin/settings/logo', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                logoForm.reset();
                if (logoInputRef.current) logoInputRef.current.value = '';
            },
        });
    };

    const removeLogo = () => {
        router.delete('/admin/settings/logo', { preserveScroll: true });
    };

    const submitLogoSize = (e: FormEvent) => {
        e.preventDefault();
        logoSizeForm.put('/admin/settings', { preserveScroll: true });
    };

    const submitMail = (e: FormEvent) => {
        e.preventDefault();
        mailForm.put('/admin/settings', {
            preserveScroll: true,
            onSuccess: () => mailForm.setData('smtp_password', ''),
        });
    };

    const sendTestMail = (e: FormEvent) => {
        e.preventDefault();
        testMailForm.post('/admin/settings/smtp/test', { preserveScroll: true });
    };

    const submitPayment = (e: FormEvent) => {
        e.preventDefault();
        paymentForm.put('/admin/settings', {
            preserveScroll: true,
            onSuccess: () => {
                paymentForm.setData('stripe_secret', '');
                paymentForm.setData('stripe_webhook_secret', '');
            },
        });
    };

    const submitAi = (e: FormEvent) => {
        e.preventDefault();
        aiForm.put('/admin/settings', {
            preserveScroll: true,
            onSuccess: () => {
                aiForm.setData('openai_api_key', '');
                aiForm.setData('screenshot_api_key', '');
                aiForm.setData('screenshot_service_token', '');
            },
        });
    };

    const submitOauth = (e: FormEvent) => {
        e.preventDefault();
        oauthForm.put('/admin/settings', {
            preserveScroll: true,
            onSuccess: () => {
                oauthForm.setData('oauth_google_client_secret', '');
                oauthForm.setData('oauth_github_client_secret', '');
            },
        });
    };

    const submitFlags = (e: FormEvent) => {
        e.preventDefault();
        flagsForm.put('/admin/settings', { preserveScroll: true });
    };

    const submitSeo = (e: FormEvent) => {
        e.preventDefault();
        const payload = is_super_admin
            ? seoForm.data
            : {
                  seo_home_title: seoForm.data.seo_home_title,
                  seo_home_description: seoForm.data.seo_home_description,
                  seo_default_og_image: seoForm.data.seo_default_og_image,
                  seo_google_site_verification: seoForm.data.seo_google_site_verification,
                  seo_bing_site_verification: seoForm.data.seo_bing_site_verification,
                  seo_google_analytics_id: seoForm.data.seo_google_analytics_id,
                  seo_google_tag_manager_id: seoForm.data.seo_google_tag_manager_id,
                  seo_bing_uet_tag_id: seoForm.data.seo_bing_uet_tag_id,
                  seo_clarity_id: seoForm.data.seo_clarity_id,
                  seo_robots_txt: seoForm.data.seo_robots_txt,
              };
        router.put('/admin/settings', payload, { preserveScroll: true });
    };

    const regenerateSitemap = () => {
        setRegeneratingSitemap(true);
        router.post(
            '/admin/settings/sitemap/regenerate',
            {},
            {
                preserveScroll: true,
                onFinish: () => setRegeneratingSitemap(false),
            },
        );
    };

    const tabs: { key: TabKey; label: string; icon: JSX.Element }[] = [
        { key: 'general', label: 'General & Logo', icon: <Globe className="h-4 w-4" aria-hidden="true" /> },
        { key: 'seo', label: 'SEO & Tracking', icon: <Search className="h-4 w-4" aria-hidden="true" /> },
        { key: 'ai', label: 'AI & Screenshots', icon: <Sparkles className="h-4 w-4" aria-hidden="true" /> },
        { key: 'oauth', label: 'OAuth (Google & GitHub)', icon: <KeyRound className="h-4 w-4" aria-hidden="true" /> },
        { key: 'smtp', label: 'SMTP & Verification', icon: <Mail className="h-4 w-4" aria-hidden="true" /> },
        { key: 'payment', label: 'Payment Gateway', icon: <CreditCard className="h-4 w-4" aria-hidden="true" /> },
        { key: 'platform', label: 'Platform & Raw', icon: <SettingsIcon className="h-4 w-4" aria-hidden="true" /> },
    ];

    return (
        <AdminLayout>
            <Head title="Platform Settings" />
            <div className="mb-6">
                <h1 className="text-2xl font-semibold tracking-tight">Platform Settings</h1>
                <p className="mt-1 text-sm text-muted-foreground">
                    Configure application branding, custom logo, SMTP mail &amp; email verification, payment gateway, and platform flags.
                </p>
            </div>

            {/* Tab bar */}
            <div className="mb-6 flex flex-wrap gap-2 border-b border-border pb-3" role="tablist">
                {tabs.map((t) => (
                    <button
                        key={t.key}
                        type="button"
                        role="tab"
                        aria-selected={tab === t.key}
                        onClick={() => setTab(t.key)}
                        className={`inline-flex items-center gap-2 rounded-md px-3.5 py-2 text-sm font-medium transition-colors ${
                            tab === t.key
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                        }`}
                    >
                        {t.icon}
                        {t.label}
                    </button>
                ))}
            </div>

            {/* General & Custom Logo */}
            {tab === 'general' && (
                <div className="grid max-w-4xl gap-6 lg:grid-cols-2">
                    <Card className="p-6">
                        <h2 className="mb-4 text-base font-semibold">General Information</h2>
                        <form onSubmit={submitGeneral} className="space-y-4">
                            <div>
                                <Label htmlFor="app_name">Application name</Label>
                                <Input
                                    id="app_name"
                                    value={generalForm.data.app_name}
                                    onChange={(e) => generalForm.setData('app_name', e.target.value)}
                                    required
                                />
                                {generalForm.errors.app_name && (
                                    <p className="mt-1 text-xs text-destructive">{generalForm.errors.app_name}</p>
                                )}
                            </div>

                            <div>
                                <Label htmlFor="app_tagline">Tagline (shown in footer)</Label>
                                <Input
                                    id="app_tagline"
                                    value={generalForm.data.app_tagline}
                                    onChange={(e) => generalForm.setData('app_tagline', e.target.value)}
                                />
                            </div>

                            <div>
                                <Label htmlFor="app_description">Meta description</Label>
                                <textarea
                                    id="app_description"
                                    rows={3}
                                    value={generalForm.data.app_description}
                                    onChange={(e) => generalForm.setData('app_description', e.target.value)}
                                    className="w-full rounded-md border border-border bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                                />
                            </div>

                            <label className="flex items-center gap-3 rounded-md border border-border bg-muted/30 p-3">
                                <input
                                    type="checkbox"
                                    checked={generalForm.data.require_email_verification}
                                    onChange={(e) => generalForm.setData('require_email_verification', e.target.checked)}
                                />
                                <span className="text-sm font-medium">
                                    Require email verification (turn off if SMTP is not configured)
                                </span>
                            </label>

                            <Button type="submit" disabled={generalForm.processing}>
                                Save general settings
                            </Button>
                        </form>
                    </Card>

                    <Card className="p-6">
                        <h2 className="mb-4 flex items-center gap-2 text-base font-semibold">
                            <ImageIcon className="h-4 w-4 text-muted-foreground" aria-hidden="true" />
                            Custom App Logo
                        </h2>
                        <p className="mb-4 text-sm text-muted-foreground">
                            Upload a PNG, JPG, WebP, or SVG logo (max 10 MB). It replaces the default icon and brand text in the navbar and footer immediately.
                        </p>

                        <div className="mb-4 flex flex-wrap items-center gap-4 rounded-lg border border-border bg-muted/40 p-4">
                            {general?.app_logo_url ? (
                                <img
                                    src={general.app_logo_url}
                                    alt="Current app logo"
                                    style={{ height: `${logoSizeForm.data.app_logo_height}px`, width: 'auto' }}
                                    className="max-w-[220px] rounded-md object-contain"
                                />
                            ) : (
                                <div className="flex h-12 w-12 items-center justify-center rounded-md border border-dashed border-border text-xs text-muted-foreground">
                                    Default
                                </div>
                            )}
                            <div className="min-w-0 flex-1">
                                <p className="text-sm font-medium">
                                    {general?.app_logo_url ? 'Custom logo active (text hidden)' : 'Using default icon + text'}
                                </p>
                                {general?.app_logo_url && (
                                    <p className="truncate font-mono text-xs text-muted-foreground">{general.app_logo_url}</p>
                                )}
                            </div>
                            {general?.app_logo_url && (
                                <Button type="button" variant="secondary" size="sm" onClick={removeLogo}>
                                    <Trash2 className="h-4 w-4" aria-hidden="true" />
                                    Remove
                                </Button>
                            )}
                        </div>

                        {general?.app_logo_url && (
                            <form onSubmit={submitLogoSize} className="mb-5 space-y-3 rounded-lg border border-border p-4">
                                <div className="flex items-center justify-between">
                                    <Label htmlFor="app_logo_height" className="mb-0">
                                        Logo size ({logoSizeForm.data.app_logo_height}px)
                                    </Label>
                                    <div className="flex items-center gap-1">
                                        {[32, 40, 48, 56].map((px) => (
                                            <button
                                                key={px}
                                                type="button"
                                                onClick={() => logoSizeForm.setData('app_logo_height', px)}
                                                className={`rounded px-2 py-0.5 text-xs font-medium ${
                                                    logoSizeForm.data.app_logo_height === px
                                                        ? 'bg-primary text-primary-foreground'
                                                        : 'bg-muted text-muted-foreground hover:text-foreground'
                                                }`}
                                            >
                                                {px}px
                                            </button>
                                        ))}
                                    </div>
                                </div>
                                <input
                                    id="app_logo_height"
                                    type="range"
                                    min={24}
                                    max={72}
                                    step={2}
                                    value={logoSizeForm.data.app_logo_height}
                                    onChange={(e) => logoSizeForm.setData('app_logo_height', Number(e.target.value))}
                                    className="w-full accent-primary"
                                />
                                <Button type="submit" size="sm" variant="secondary" disabled={logoSizeForm.processing}>
                                    Save logo size
                                </Button>
                            </form>
                        )}

                        <form onSubmit={submitLogo} className="space-y-4">
                            <div>
                                <Label htmlFor="logo_file">Choose logo image</Label>
                                <input
                                    ref={logoInputRef}
                                    id="logo_file"
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp,image/svg+xml,.svg"
                                    onChange={(e) => logoForm.setData('logo', e.target.files?.[0] ?? null)}
                                    className="mt-1 block w-full text-sm text-muted-foreground file:mr-3 file:rounded-md file:border-0 file:bg-primary/10 file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-primary hover:file:bg-primary/20"
                                />
                                {logoForm.errors.logo && (
                                    <p className="mt-1 text-xs text-destructive">{logoForm.errors.logo}</p>
                                )}
                            </div>

                            <Button type="submit" disabled={logoForm.processing || !logoForm.data.logo}>
                                <Upload className="h-4 w-4" aria-hidden="true" />
                                Upload logo
                            </Button>
                        </form>
                    </Card>
                </div>
            )}

            {/* AI & Screenshot API Configuration (Super Admin Only) */}
            {tab === 'ai' && (
                <div className="max-w-3xl space-y-6">
                    {!is_super_admin && (
                        <div className="flex items-center gap-2 rounded-lg border border-border bg-muted/50 px-4 py-3 text-sm text-muted-foreground">
                            <Lock className="h-4 w-4 shrink-0" aria-hidden="true" />
                            Only Super Admins can edit AI API keys and Screenshot Service configuration.
                        </div>
                    )}

                    <Card className="p-6">
                        <div className="mb-4 flex items-center justify-between gap-2">
                            <div>
                                <h2 className="flex items-center gap-2 text-base font-semibold">
                                    <Sparkles className="h-4 w-4 text-primary" aria-hidden="true" />
                                    AI Submission Enrichment API
                                </h2>
                                <p className="mt-0.5 text-sm text-muted-foreground">
                                    Automatically analyzes submitted websites to generate rich descriptions, features, use cases, target audience, tags, and SEO metadata.
                                </p>
                            </div>
                            <Badge variant="default">Super Admin</Badge>
                        </div>

                        <form onSubmit={submitAi} className="space-y-5">
                            {ai_presets.length > 0 && (
                                <div>
                                    <Label>Quick Provider Presets</Label>
                                    <p className="mb-2.5 text-xs text-muted-foreground">
                                        Click a preset to auto-fill the model and OpenAI-compatible API endpoint, then paste your provider API key below.
                                    </p>
                                    <div className="grid gap-2.5 sm:grid-cols-2">
                                        {ai_presets.map((preset) => {
                                            const active =
                                                aiForm.data.ai_driver === 'openai' &&
                                                aiForm.data.ai_model === preset.model;
                                            return (
                                                <button
                                                    key={preset.id}
                                                    type="button"
                                                    disabled={!is_super_admin}
                                                    onClick={() => {
                                                        aiForm.setData({
                                                            ...aiForm.data,
                                                            ai_driver: 'openai',
                                                            ai_model: preset.model,
                                                            openai_base_url: preset.base_url,
                                                        });
                                                    }}
                                                    className={`rounded-lg border p-3 text-left transition-colors disabled:opacity-60 ${
                                                        active
                                                            ? 'border-primary bg-primary-soft'
                                                            : 'border-border bg-background hover:border-foreground/30'
                                                    }`}
                                                >
                                                    <div className="flex items-center justify-between gap-2">
                                                        <span className="text-xs font-semibold text-foreground">{preset.label}</span>
                                                    </div>
                                                    <p className="mt-1 font-mono text-[11px] text-primary">{preset.pricing_label}</p>
                                                    <p className="mt-0.5 text-[11px] text-muted-foreground">{preset.notes}</p>
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>
                            )}

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <Label htmlFor="ai_driver">AI Driver</Label>
                                    <select
                                        id="ai_driver"
                                        disabled={!is_super_admin}
                                        value={aiForm.data.ai_driver}
                                        onChange={(e) => aiForm.setData('ai_driver', e.target.value)}
                                        className="w-full rounded-md border border-border bg-background px-3 py-2 text-sm disabled:opacity-60"
                                    >
                                        <option value="openai">OpenAI / Compatible API (Live AI)</option>
                                        <option value="none">No AI (Website Metadata Only — 0 Tokens)</option>
                                        <option value="fake">Fake (Local Mock)</option>
                                    </select>
                                </div>
                                <div>
                                    <Label htmlFor="ai_model">Model</Label>
                                    <Input
                                        id="ai_model"
                                        disabled={!is_super_admin}
                                        placeholder="gpt-4o-mini"
                                        value={aiForm.data.ai_model}
                                        onChange={(e) => aiForm.setData('ai_model', e.target.value)}
                                    />
                                </div>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <Label htmlFor="openai_api_key">
                                        OpenAI API Key{' '}
                                        {ai?.openai_api_key_set && (
                                            <Badge variant="default" className="ml-1">Configured</Badge>
                                        )}
                                    </Label>
                                    <Input
                                        id="openai_api_key"
                                        type="password"
                                        autoComplete="new-password"
                                        disabled={!is_super_admin}
                                        placeholder={ai?.openai_api_key_set ? '•••••••• (leave blank to keep)' : 'sk-...'}
                                        value={aiForm.data.openai_api_key}
                                        onChange={(e) => aiForm.setData('openai_api_key', e.target.value)}
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="openai_base_url">Custom API Base URL (optional)</Label>
                                    <Input
                                        id="openai_base_url"
                                        type="url"
                                        disabled={!is_super_admin}
                                        placeholder="https://api.openai.com/v1"
                                        value={aiForm.data.openai_base_url}
                                        onChange={(e) => aiForm.setData('openai_base_url', e.target.value)}
                                    />
                                </div>
                            </div>

                            <div>
                                <Label htmlFor="ai_temperature">Temperature ({aiForm.data.ai_temperature})</Label>
                                <Input
                                    id="ai_temperature"
                                    type="number"
                                    step="0.05"
                                    min={0}
                                    max={1}
                                    disabled={!is_super_admin}
                                    value={aiForm.data.ai_temperature}
                                    onChange={(e) => aiForm.setData('ai_temperature', Number(e.target.value))}
                                />
                            </div>

                            <div>
                                <Label htmlFor="ai_enrichment_instructions">
                                    Additional AI Enrichment Instructions (optional)
                                </Label>
                                <textarea
                                    id="ai_enrichment_instructions"
                                    rows={3}
                                    disabled={!is_super_admin}
                                    placeholder="e.g. Highlight key workflows, integrations, target teams, and pricing structure clearly in the description."
                                    value={aiForm.data.ai_enrichment_instructions}
                                    onChange={(e) => aiForm.setData('ai_enrichment_instructions', e.target.value)}
                                    className="w-full rounded-md border border-border bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20 disabled:opacity-60"
                                />
                            </div>

                            <div className="border-t border-border pt-5">
                                <h3 className="mb-2 flex items-center gap-2 text-sm font-semibold">
                                    <Camera className="h-4 w-4 text-primary" aria-hidden="true" />
                                    Automatic Website Screenshot Capture
                                </h3>
                                <p className="mb-4 text-xs text-muted-foreground">
                                    Choose <strong>Auto (Free)</strong> for zero-key capture (Microlink → Thum.io → WordPress mShots → OG Image), or select <strong>ApiFlash</strong> / <strong>ScreenshotOne</strong> / <strong>Microlink Pro</strong> with an API key for guaranteed production capture.
                                </p>

                                <div className="mb-4 grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <Label htmlFor="screenshot_provider">Screenshot Provider</Label>
                                        <select
                                            id="screenshot_provider"
                                            disabled={!is_super_admin}
                                            value={aiForm.data.screenshot_provider}
                                            onChange={(e) => aiForm.setData('screenshot_provider', e.target.value)}
                                            className="mt-1 w-full rounded-md border border-border bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20 disabled:opacity-60"
                                        >
                                            <option value="auto">Auto Free (Playwright → Microlink → Thum.io → mShots)</option>
                                            <option value="apiflash">ApiFlash.com API (100 free/mo — recommended for VPS)</option>
                                            <option value="screenshotone">ScreenshotOne.com API (100 free/mo)</option>
                                            <option value="microlink">Microlink.io API (optional Pro key)</option>
                                            <option value="playwright">Self-Hosted Playwright Service Only</option>
                                        </select>
                                    </div>
                                    <div>
                                        <Label htmlFor="screenshot_api_key">
                                            Screenshot API Key{' '}
                                            {ai?.screenshot_api_key_set && (
                                                <Badge variant="default" className="ml-1">Configured</Badge>
                                            )}
                                        </Label>
                                        <Input
                                            id="screenshot_api_key"
                                            type="password"
                                            autoComplete="new-password"
                                            disabled={!is_super_admin}
                                            placeholder={ai?.screenshot_api_key_set ? '•••••••• (leave blank to keep)' : 'ApiFlash / ScreenshotOne / Microlink key'}
                                            value={aiForm.data.screenshot_api_key}
                                            onChange={(e) => aiForm.setData('screenshot_api_key', e.target.value)}
                                        />
                                    </div>
                                </div>

                                <label className="mb-4 flex items-center gap-3 rounded-md border border-border bg-muted/30 p-3">
                                    <input
                                        type="checkbox"
                                        disabled={!is_super_admin}
                                        checked={aiForm.data.screenshot_enabled}
                                        onChange={(e) => aiForm.setData('screenshot_enabled', e.target.checked)}
                                    />
                                    <span className="text-sm font-medium">
                                        Also enable self-hosted Playwright sidecar (Docker only)
                                    </span>
                                </label>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <Label htmlFor="screenshot_service_url">Self-Hosted Playwright URL (optional)</Label>
                                        <Input
                                            id="screenshot_service_url"
                                            type="url"
                                            disabled={!is_super_admin}
                                            placeholder="http://screenshot-service:3000"
                                            value={aiForm.data.screenshot_service_url}
                                            onChange={(e) => aiForm.setData('screenshot_service_url', e.target.value)}
                                        />
                                    </div>
                                    <div>
                                        <Label htmlFor="screenshot_service_token">
                                            Playwright Service Token{' '}
                                            {ai?.screenshot_service_token_set && (
                                                <Badge variant="default" className="ml-1">Configured</Badge>
                                            )}
                                        </Label>
                                        <Input
                                            id="screenshot_service_token"
                                            type="password"
                                            autoComplete="new-password"
                                            disabled={!is_super_admin}
                                            placeholder={ai?.screenshot_service_token_set ? '•••••••• (leave blank to keep)' : 'Shared secret token'}
                                            value={aiForm.data.screenshot_service_token}
                                            onChange={(e) => aiForm.setData('screenshot_service_token', e.target.value)}
                                        />
                                    </div>
                                </div>
                            </div>

                            <div className="flex flex-wrap items-center gap-3">
                                <Button type="submit" disabled={!is_super_admin || aiForm.processing}>
                                    Save AI &amp; Screenshot configuration
                                </Button>
                                {is_super_admin && (
                                    <>
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            onClick={() => router.post('/admin/settings/ai/test', {}, { preserveScroll: true })}
                                        >
                                            <Send className="h-4 w-4" aria-hidden="true" />
                                            Test AI connection
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            onClick={() => router.post('/admin/settings/screenshot/test', { url: 'https://example.com' }, { preserveScroll: true })}
                                        >
                                            <Camera className="h-4 w-4" aria-hidden="true" />
                                            Test Screenshot
                                        </Button>
                                    </>
                                )}
                            </div>
                        </form>
                    </Card>
                </div>
            )}

            {/* OAuth (Google & GitHub) */}
            {tab === 'oauth' && (
                <Card className="max-w-3xl p-6">
                    <h2 className="mb-1 text-base font-semibold">OAuth Social Login (Google &amp; GitHub)</h2>
                    <p className="mb-5 text-sm text-muted-foreground">
                        Let users sign in or register with their Google (Gmail) or GitHub accounts. Client secrets are encrypted at rest and never sent to the browser.
                    </p>
                    <form onSubmit={submitOauth} className="space-y-6">
                        {/* Google */}
                        <div className="space-y-4 rounded-lg border border-border p-4">
                            <div className="flex items-center justify-between gap-2">
                                <h3 className="text-sm font-semibold">Google (Gmail) OAuth</h3>
                                <label className="flex items-center gap-2 text-sm font-medium">
                                    <input
                                        type="checkbox"
                                        checked={oauthForm.data.oauth_google_enabled}
                                        onChange={(e) => oauthForm.setData('oauth_google_enabled', e.target.checked)}
                                    />
                                    Enable Google Login
                                </label>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <Label htmlFor="oauth_google_client_id">Google Client ID</Label>
                                    <Input
                                        id="oauth_google_client_id"
                                        placeholder="xxxx.apps.googleusercontent.com"
                                        value={oauthForm.data.oauth_google_client_id}
                                        onChange={(e) => oauthForm.setData('oauth_google_client_id', e.target.value)}
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="oauth_google_client_secret">
                                        Google Client Secret{' '}
                                        {oauth?.oauth_google_client_secret_set && <Badge variant="default" className="ml-1">Configured</Badge>}
                                    </Label>
                                    <Input
                                        id="oauth_google_client_secret"
                                        type="password"
                                        autoComplete="new-password"
                                        placeholder={oauth?.oauth_google_client_secret_set ? '•••••••• (leave blank to keep)' : 'GOCSPX-...'}
                                        value={oauthForm.data.oauth_google_client_secret}
                                        onChange={(e) => oauthForm.setData('oauth_google_client_secret', e.target.value)}
                                    />
                                </div>
                            </div>
                            {oauth?.google_callback_url && (
                                <p className="text-xs text-muted-foreground">
                                    Authorized Redirect URI:{' '}
                                    <code className="rounded bg-muted px-1.5 py-0.5 font-mono text-foreground">{oauth.google_callback_url}</code>
                                </p>
                            )}
                        </div>

                        {/* GitHub */}
                        <div className="space-y-4 rounded-lg border border-border p-4">
                            <div className="flex items-center justify-between gap-2">
                                <h3 className="text-sm font-semibold">GitHub OAuth</h3>
                                <label className="flex items-center gap-2 text-sm font-medium">
                                    <input
                                        type="checkbox"
                                        checked={oauthForm.data.oauth_github_enabled}
                                        onChange={(e) => oauthForm.setData('oauth_github_enabled', e.target.checked)}
                                    />
                                    Enable GitHub Login
                                </label>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <Label htmlFor="oauth_github_client_id">GitHub Client ID</Label>
                                    <Input
                                        id="oauth_github_client_id"
                                        placeholder="Ov23li..."
                                        value={oauthForm.data.oauth_github_client_id}
                                        onChange={(e) => oauthForm.setData('oauth_github_client_id', e.target.value)}
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="oauth_github_client_secret">
                                        GitHub Client Secret{' '}
                                        {oauth?.oauth_github_client_secret_set && <Badge variant="default" className="ml-1">Configured</Badge>}
                                    </Label>
                                    <Input
                                        id="oauth_github_client_secret"
                                        type="password"
                                        autoComplete="new-password"
                                        placeholder={oauth?.oauth_github_client_secret_set ? '•••••••• (leave blank to keep)' : 'Enter GitHub Client Secret'}
                                        value={oauthForm.data.oauth_github_client_secret}
                                        onChange={(e) => oauthForm.setData('oauth_github_client_secret', e.target.value)}
                                    />
                                </div>
                            </div>
                            {oauth?.github_callback_url && (
                                <p className="text-xs text-muted-foreground">
                                    Authorization Callback URL:{' '}
                                    <code className="rounded bg-muted px-1.5 py-0.5 font-mono text-foreground">{oauth.github_callback_url}</code>
                                </p>
                            )}
                        </div>

                        <Button type="submit" disabled={oauthForm.processing}>
                            Save OAuth settings
                        </Button>
                    </form>
                </Card>
            )}

            {/* SMTP & Email Verification */}
            {tab === 'smtp' && (
                <div className="grid max-w-4xl gap-6 lg:grid-cols-3">
                    <Card className="p-6 lg:col-span-2">
                        <h2 className="mb-4 text-base font-semibold">SMTP &amp; Email Verification</h2>
                        <p className="mb-4 text-sm text-muted-foreground">
                            Used for outgoing user notifications, launch alerts, and account verification emails.
                        </p>
                        <form onSubmit={submitMail} className="space-y-4">
                            <label className="flex items-center gap-3 rounded-md border border-border bg-muted/30 p-3">
                                <input
                                    type="checkbox"
                                    checked={mailForm.data.require_email_verification}
                                    onChange={(e) => mailForm.setData('require_email_verification', e.target.checked)}
                                />
                                <span className="text-sm font-medium">
                                    Require email verification for new user accounts
                                </span>
                            </label>

                            <div className="grid gap-4 sm:grid-cols-3">
                                <div className="sm:col-span-2">
                                    <Label htmlFor="smtp_host">SMTP host</Label>
                                    <Input
                                        id="smtp_host"
                                        placeholder="smtp.postmarkapp.com"
                                        value={mailForm.data.smtp_host}
                                        onChange={(e) => mailForm.setData('smtp_host', e.target.value)}
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="smtp_port">Port</Label>
                                    <Input
                                        id="smtp_port"
                                        type="number"
                                        min={1}
                                        max={65535}
                                        value={mailForm.data.smtp_port}
                                        onChange={(e) => mailForm.setData('smtp_port', Number(e.target.value))}
                                    />
                                </div>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <Label htmlFor="smtp_username">SMTP username</Label>
                                    <Input
                                        id="smtp_username"
                                        autoComplete="off"
                                        value={mailForm.data.smtp_username}
                                        onChange={(e) => mailForm.setData('smtp_username', e.target.value)}
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="smtp_password">
                                        SMTP password{' '}
                                        {mail?.smtp_password_set && (
                                            <Badge variant="default" className="ml-1">Configured</Badge>
                                        )}
                                    </Label>
                                    <Input
                                        id="smtp_password"
                                        type="password"
                                        autoComplete="new-password"
                                        placeholder={mail?.smtp_password_set ? '•••••••• (leave blank to keep)' : 'Enter SMTP password'}
                                        value={mailForm.data.smtp_password}
                                        onChange={(e) => mailForm.setData('smtp_password', e.target.value)}
                                    />
                                </div>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-3">
                                <div>
                                    <Label htmlFor="smtp_encryption">Encryption</Label>
                                    <select
                                        id="smtp_encryption"
                                        value={mailForm.data.smtp_encryption}
                                        onChange={(e) => mailForm.setData('smtp_encryption', e.target.value)}
                                        className="w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
                                    >
                                        <option value="tls">TLS (STARTTLS)</option>
                                        <option value="ssl">SSL / SMTPS</option>
                                        <option value="none">None</option>
                                    </select>
                                </div>
                                <div>
                                    <Label htmlFor="mail_from_address">From address</Label>
                                    <Input
                                        id="mail_from_address"
                                        type="email"
                                        placeholder="hello@yourdomain.com"
                                        value={mailForm.data.mail_from_address}
                                        onChange={(e) => mailForm.setData('mail_from_address', e.target.value)}
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="mail_from_name">From name</Label>
                                    <Input
                                        id="mail_from_name"
                                        placeholder="AI SaaS Directory"
                                        value={mailForm.data.mail_from_name}
                                        onChange={(e) => mailForm.setData('mail_from_name', e.target.value)}
                                    />
                                </div>
                            </div>

                            <Button type="submit" disabled={mailForm.processing}>
                                Save SMTP &amp; verification settings
                            </Button>
                        </form>
                    </Card>

                    <Card className="h-fit p-6">
                        <h2 className="mb-2 text-base font-semibold">Test SMTP Delivery</h2>
                        <p className="mb-4 text-sm text-muted-foreground">
                            Save your SMTP settings first, then send a test message to verify delivery.
                        </p>
                        <form onSubmit={sendTestMail} className="space-y-4">
                            <div>
                                <Label htmlFor="test_email_to">Recipient email</Label>
                                <Input
                                    id="test_email_to"
                                    type="email"
                                    required
                                    value={testMailForm.data.to}
                                    onChange={(e) => testMailForm.setData('to', e.target.value)}
                                />
                            </div>
                            <Button type="submit" variant="secondary" disabled={testMailForm.processing}>
                                <Send className="h-4 w-4" aria-hidden="true" />
                                Send test email
                            </Button>
                        </form>
                    </Card>
                </div>
            )}

            {/* Payment Gateway & Sponsored Hero Slot */}
            {tab === 'payment' && (
                <div className="max-w-2xl space-y-6">
                <Card className="p-6">
                    <div className="mb-3 flex items-center justify-between gap-2">
                        <div>
                            <h2 className="text-base font-semibold">Homepage Hero Sponsored / Paid Link Slot</h2>
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                Displays 1 featured sponsored product or paid link directly in the homepage hero spotlight. Works with or without Stripe enabled.
                            </p>
                        </div>
                        <Badge variant={heroSponsorForm.data.hero_sponsor_enabled ? 'success' : 'default'}>
                            {heroSponsorForm.data.hero_sponsor_enabled ? 'Active' : 'Empty CTA'}
                        </Badge>
                    </div>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            heroSponsorForm.transform((d) => ({
                                ...d,
                                hero_sponsor_product_id: d.hero_sponsor_product_id === '' ? null : Number(d.hero_sponsor_product_id),
                            }));
                            heroSponsorForm.put('/admin/settings', { preserveScroll: true });
                        }}
                        className="space-y-4"
                    >
                        <label className="flex items-center gap-3 rounded-md border border-border bg-muted/30 p-3">
                            <input
                                type="checkbox"
                                checked={heroSponsorForm.data.hero_sponsor_enabled}
                                onChange={(e) => heroSponsorForm.setData('hero_sponsor_enabled', e.target.checked)}
                            />
                            <span className="text-sm font-medium">Enable Homepage Hero Sponsored Product / Paid Link</span>
                        </label>

                        <div>
                            <Label htmlFor="hero_sponsor_product_id">Pick an existing listed product (optional)</Label>
                            <select
                                id="hero_sponsor_product_id"
                                value={heroSponsorForm.data.hero_sponsor_product_id}
                                onChange={(e) => heroSponsorForm.setData('hero_sponsor_product_id', e.target.value ? Number(e.target.value) : '')}
                                className="mt-1 w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
                            >
                                <option value="">— Custom external paid link (enter details below) —</option>
                                {published_products.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name} (/products/{p.slug})
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <Label htmlFor="hero_sponsor_name">Sponsor / Product Name</Label>
                                <Input
                                    id="hero_sponsor_name"
                                    placeholder="e.g. Acme AI"
                                    value={heroSponsorForm.data.hero_sponsor_name}
                                    onChange={(e) => heroSponsorForm.setData('hero_sponsor_name', e.target.value)}
                                />
                            </div>
                            <div>
                                <Label htmlFor="hero_sponsor_url">Paid Destination URL</Label>
                                <Input
                                    id="hero_sponsor_url"
                                    type="url"
                                    placeholder="https://sponsor-site.com/?ref=newmicrosaas"
                                    value={heroSponsorForm.data.hero_sponsor_url}
                                    onChange={(e) => heroSponsorForm.setData('hero_sponsor_url', e.target.value)}
                                />
                            </div>
                        </div>

                        <div>
                            <Label htmlFor="hero_sponsor_tagline">Short Pitch / Tagline</Label>
                            <Input
                                id="hero_sponsor_tagline"
                                placeholder="One-line pitch shown in the hero card"
                                value={heroSponsorForm.data.hero_sponsor_tagline}
                                onChange={(e) => heroSponsorForm.setData('hero_sponsor_tagline', e.target.value)}
                            />
                        </div>

                        <div className="grid gap-4 sm:grid-cols-3">
                            <div>
                                <Label htmlFor="hero_sponsor_logo_url">Logo URL (optional)</Label>
                                <Input
                                    id="hero_sponsor_logo_url"
                                    placeholder="https://.../logo.png"
                                    value={heroSponsorForm.data.hero_sponsor_logo_url}
                                    onChange={(e) => heroSponsorForm.setData('hero_sponsor_logo_url', e.target.value)}
                                />
                            </div>
                            <div>
                                <Label htmlFor="hero_sponsor_badge">Badge Label</Label>
                                <Input
                                    id="hero_sponsor_badge"
                                    placeholder="Sponsored"
                                    value={heroSponsorForm.data.hero_sponsor_badge}
                                    onChange={(e) => heroSponsorForm.setData('hero_sponsor_badge', e.target.value)}
                                />
                            </div>
                            <div>
                                <Label htmlFor="hero_sponsor_cta_label">Button Label</Label>
                                <Input
                                    id="hero_sponsor_cta_label"
                                    placeholder="Visit site"
                                    value={heroSponsorForm.data.hero_sponsor_cta_label}
                                    onChange={(e) => heroSponsorForm.setData('hero_sponsor_cta_label', e.target.value)}
                                />
                            </div>
                        </div>

                        <label className="flex items-center gap-2.5 text-sm">
                            <input
                                type="checkbox"
                                checked={heroSponsorForm.data.hero_sponsor_dofollow}
                                onChange={(e) => heroSponsorForm.setData('hero_sponsor_dofollow', e.target.checked)}
                            />
                            <span>Use direct <code>dofollow</code> link (unchecked uses <code>rel=&quot;sponsored&quot;</code>)</span>
                        </label>

                        <Button type="submit" disabled={heroSponsorForm.processing}>
                            Save Hero Sponsor Slot
                        </Button>
                    </form>
                </Card>

                <Card className="p-6">
                    <h2 className="mb-2 text-base font-semibold">Payment Gateway (Stripe)</h2>
                    <p className="mb-4 text-sm text-muted-foreground">
                        Configure Stripe keys for sponsored placements and Owner Pro subscriptions. Secrets are encrypted at rest and never exposed to the browser.
                    </p>
                    <form onSubmit={submitPayment} className="space-y-4">
                        <label className="flex items-center gap-3 rounded-md border border-border bg-muted/30 p-3">
                            <input
                                type="checkbox"
                                checked={paymentForm.data.monetization_enabled}
                                onChange={(e) => paymentForm.setData('monetization_enabled', e.target.checked)}
                            />
                            <span className="text-sm font-medium">Enable monetization, billing &amp; sponsored placements</span>
                        </label>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <Label htmlFor="payment_gateway">Active gateway</Label>
                                <select
                                    id="payment_gateway"
                                    value={paymentForm.data.payment_gateway}
                                    onChange={(e) => paymentForm.setData('payment_gateway', e.target.value)}
                                    className="w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
                                >
                                    <option value="stripe">Stripe</option>
                                    <option value="none">Disabled</option>
                                </select>
                            </div>
                            <div>
                                <Label htmlFor="monetization_currency">Currency</Label>
                                <select
                                    id="monetization_currency"
                                    value={paymentForm.data.monetization_currency}
                                    onChange={(e) => paymentForm.setData('monetization_currency', e.target.value)}
                                    className="w-full rounded-md border border-border bg-background px-3 py-2 text-sm"
                                >
                                    <option value="usd">USD ($)</option>
                                    <option value="eur">EUR (€)</option>
                                    <option value="gbp">GBP (£)</option>
                                    <option value="cad">CAD ($)</option>
                                    <option value="aud">AUD ($)</option>
                                </select>
                            </div>
                        </div>

                        <div>
                            <Label htmlFor="stripe_publishable_key">Stripe publishable key</Label>
                            <Input
                                id="stripe_publishable_key"
                                placeholder="pk_live_... or pk_test_..."
                                value={paymentForm.data.stripe_publishable_key}
                                onChange={(e) => paymentForm.setData('stripe_publishable_key', e.target.value)}
                            />
                        </div>

                        <div>
                            <Label htmlFor="stripe_secret">
                                Stripe secret key{' '}
                                {payment?.stripe_secret_set && <Badge variant="default" className="ml-1">Configured</Badge>}
                            </Label>
                            <Input
                                id="stripe_secret"
                                type="password"
                                autoComplete="new-password"
                                placeholder={payment?.stripe_secret_set ? '•••••••• (leave blank to keep)' : 'sk_live_... or sk_test_...'}
                                value={paymentForm.data.stripe_secret}
                                onChange={(e) => paymentForm.setData('stripe_secret', e.target.value)}
                            />
                        </div>

                        <div>
                            <Label htmlFor="stripe_webhook_secret">
                                Stripe webhook signing secret{' '}
                                {payment?.stripe_webhook_secret_set && <Badge variant="default" className="ml-1">Configured</Badge>}
                            </Label>
                            <Input
                                id="stripe_webhook_secret"
                                type="password"
                                autoComplete="new-password"
                                placeholder={payment?.stripe_webhook_secret_set ? '•••••••• (leave blank to keep)' : 'whsec_...'}
                                value={paymentForm.data.stripe_webhook_secret}
                                onChange={(e) => paymentForm.setData('stripe_webhook_secret', e.target.value)}
                            />
                        </div>

                        <Button type="submit" disabled={paymentForm.processing}>
                            Save payment settings
                        </Button>
                    </form>
                </Card>
                </div>
            )}

            {/* SEO, Verification, Analytics, Scripts & Sitemap Tab */}
            {tab === 'seo' && (
                <form onSubmit={submitSeo} className="max-w-3xl space-y-6">
                    {/* Homepage SEO */}
                    <Card className="p-6">
                        <div className="mb-4 flex items-center justify-between gap-2">
                            <div>
                                <h2 className="text-base font-semibold">Homepage SEO &amp; OpenGraph</h2>
                                <p className="mt-0.5 text-xs text-muted-foreground">
                                    Controls the homepage &lt;title&gt;, meta description, OpenGraph, Twitter Card, and Organization/WebSite JSON-LD schema.
                                </p>
                            </div>
                            <Badge variant="success">Schema Active</Badge>
                        </div>

                        <div className="space-y-4">
                            <div>
                                <div className="flex items-center justify-between">
                                    <Label htmlFor="seo_home_title">Homepage SEO Title</Label>
                                    <span className="text-xs text-muted-foreground">{seoForm.data.seo_home_title.length} / 60-70 chars recommended</span>
                                </div>
                                <Input
                                    id="seo_home_title"
                                    value={seoForm.data.seo_home_title}
                                    onChange={(e) => seoForm.setData('seo_home_title', e.target.value)}
                                    placeholder="NewMicroSaaS — Discover the Best Micro-SaaS & AI Tools"
                                    maxLength={160}
                                />
                            </div>

                            <div>
                                <div className="flex items-center justify-between">
                                    <Label htmlFor="seo_home_description">Homepage Meta Description</Label>
                                    <span className="text-xs text-muted-foreground">{seoForm.data.seo_home_description.length} / 150-160 chars recommended</span>
                                </div>
                                <textarea
                                    id="seo_home_description"
                                    rows={3}
                                    maxLength={320}
                                    value={seoForm.data.seo_home_description}
                                    onChange={(e) => seoForm.setData('seo_home_description', e.target.value)}
                                    placeholder="Discover, compare, and launch curated micro-SaaS and AI software products with honest community reviews, deals, and daily launches."
                                    className="mt-1 w-full rounded-md border border-border bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                                />
                            </div>

                            <div>
                                <Label htmlFor="seo_default_og_image">Default OpenGraph / Social Share Image URL (optional)</Label>
                                <Input
                                    id="seo_default_og_image"
                                    value={seoForm.data.seo_default_og_image}
                                    onChange={(e) => seoForm.setData('seo_default_og_image', e.target.value)}
                                    placeholder="https://newmicrosaas.com/og-cover.png (defaults to site logo if blank)"
                                />
                            </div>

                            {/* Live Google SERP Preview */}
                            <div className="rounded-lg border border-border bg-muted/30 p-4">
                                <p className="mb-1 text-[11px] font-medium uppercase tracking-wider text-muted-foreground">Google Search Preview</p>
                                <p className="truncate text-base font-medium text-[#1a0dab] dark:text-blue-400">
                                    {seoForm.data.seo_home_title || `${general?.app_name ?? 'NewMicroSaaS'} — Discover the Best Micro-SaaS & AI Tools`}
                                </p>
                                <p className="text-xs text-emerald-700 dark:text-emerald-400">{typeof window !== 'undefined' ? window.location.origin : 'https://newmicrosaas.com'}/</p>
                                <p className="mt-1 line-clamp-2 text-xs text-muted-foreground">
                                    {seoForm.data.seo_home_description || 'Discover, compare, and launch curated micro-SaaS and AI software products with honest community reviews, deals, and daily launches.'}
                                </p>
                            </div>
                        </div>
                    </Card>

                    {/* Google & Bing Verification + Analytics Tags */}
                    <Card className="p-6">
                        <h2 className="mb-1 text-base font-semibold">Google &amp; Bing Verification and Tags</h2>
                        <p className="mb-4 text-xs text-muted-foreground">
                            Enter your verification tokens and tag IDs. They are automatically injected into every page&apos;s &lt;head&gt; (and &lt;body&gt; noscript for GTM).
                        </p>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <Label htmlFor="seo_google_site_verification">Google Search Console Verification</Label>
                                <Input
                                    id="seo_google_site_verification"
                                    value={seoForm.data.seo_google_site_verification}
                                    onChange={(e) => seoForm.setData('seo_google_site_verification', e.target.value)}
                                    placeholder="google-site-verification content token"
                                />
                                <p className="mt-1 text-[11px] text-muted-foreground">Outputs &lt;meta name=&quot;google-site-verification&quot; content=&quot;...&quot;&gt;</p>
                            </div>

                            <div>
                                <Label htmlFor="seo_bing_site_verification">Bing Webmaster Verification</Label>
                                <Input
                                    id="seo_bing_site_verification"
                                    value={seoForm.data.seo_bing_site_verification}
                                    onChange={(e) => seoForm.setData('seo_bing_site_verification', e.target.value)}
                                    placeholder="msvalidate.01 content token"
                                />
                                <p className="mt-1 text-[11px] text-muted-foreground">Outputs &lt;meta name=&quot;msvalidate.01&quot; content=&quot;...&quot;&gt;</p>
                            </div>

                            <div>
                                <Label htmlFor="seo_google_analytics_id">Google Tag / GA4 Measurement ID</Label>
                                <Input
                                    id="seo_google_analytics_id"
                                    value={seoForm.data.seo_google_analytics_id}
                                    onChange={(e) => seoForm.setData('seo_google_analytics_id', e.target.value)}
                                    placeholder="G-XXXXXXXXXX or AW-XXXXXXXXX"
                                />
                                <p className="mt-1 text-[11px] text-muted-foreground">Injects official Google gtag.js snippet.</p>
                            </div>

                            <div>
                                <Label htmlFor="seo_google_tag_manager_id">Google Tag Manager (GTM) ID</Label>
                                <Input
                                    id="seo_google_tag_manager_id"
                                    value={seoForm.data.seo_google_tag_manager_id}
                                    onChange={(e) => seoForm.setData('seo_google_tag_manager_id', e.target.value)}
                                    placeholder="GTM-XXXXXXX"
                                />
                                <p className="mt-1 text-[11px] text-muted-foreground">Injects GTM head script + body noscript iframe.</p>
                            </div>

                            <div>
                                <Label htmlFor="seo_bing_uet_tag_id">Bing / Microsoft Ads UET Tag ID</Label>
                                <Input
                                    id="seo_bing_uet_tag_id"
                                    value={seoForm.data.seo_bing_uet_tag_id}
                                    onChange={(e) => seoForm.setData('seo_bing_uet_tag_id', e.target.value)}
                                    placeholder="e.g. 123456789"
                                />
                                <p className="mt-1 text-[11px] text-muted-foreground">Injects Microsoft Advertising bat.bing.com UET script.</p>
                            </div>

                            <div>
                                <Label htmlFor="seo_clarity_id">Microsoft Clarity Project ID (optional)</Label>
                                <Input
                                    id="seo_clarity_id"
                                    value={seoForm.data.seo_clarity_id}
                                    onChange={(e) => seoForm.setData('seo_clarity_id', e.target.value)}
                                    placeholder="e.g. abcd1234ef"
                                />
                                <p className="mt-1 text-[11px] text-muted-foreground">Injects Microsoft Clarity heatmaps &amp; session recordings.</p>
                            </div>
                        </div>
                    </Card>

                    {/* External Custom Scripts (Super Admin Only) */}
                    <Card className="p-6">
                        <div className="mb-3 flex items-center justify-between gap-2">
                            <div className="flex items-center gap-2">
                                <Code2 className="h-4 w-4 text-primary" aria-hidden="true" />
                                <h2 className="text-base font-semibold">External Custom Scripts (Analytics, Pixels, Chat)</h2>
                            </div>
                            <Badge variant={is_super_admin ? 'primary' : 'warning'}>
                                <Lock className="mr-1 h-3 w-3" aria-hidden="true" />
                                Super Admin Only
                            </Badge>
                        </div>
                        <p className="mb-4 text-xs text-muted-foreground">
                            Paste external analytics or tracking code (e.g. Plausible, Umami, PostHog, Fathom, Meta Pixel, Ahrefs, Crisp). Rendered verbatim on all pages.
                        </p>

                        <div className="space-y-4">
                            <div>
                                <Label htmlFor="seo_custom_head_scripts">Custom &lt;head&gt; Script Code</Label>
                                <textarea
                                    id="seo_custom_head_scripts"
                                    rows={4}
                                    disabled={!is_super_admin}
                                    value={seoForm.data.seo_custom_head_scripts}
                                    onChange={(e) => seoForm.setData('seo_custom_head_scripts', e.target.value)}
                                    placeholder={'<script defer data-domain="newmicrosaas.com" src="https://plausible.io/js/script.js"></script>'}
                                    className="mt-1 w-full rounded-md border border-border bg-background px-3 py-2 font-mono text-xs focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20 disabled:opacity-60"
                                />
                            </div>

                            <div>
                                <Label htmlFor="seo_custom_body_scripts">Custom Footer (&lt;/body&gt;) Script Code</Label>
                                <textarea
                                    id="seo_custom_body_scripts"
                                    rows={4}
                                    disabled={!is_super_admin}
                                    value={seoForm.data.seo_custom_body_scripts}
                                    onChange={(e) => seoForm.setData('seo_custom_body_scripts', e.target.value)}
                                    placeholder="<!-- Optional scripts loaded before </body> -->"
                                    className="mt-1 w-full rounded-md border border-border bg-background px-3 py-2 font-mono text-xs focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20 disabled:opacity-60"
                                />
                            </div>
                        </div>
                    </Card>

                    {/* Robots.txt, Sitemap.xml & Structured Schema */}
                    <Card className="p-6">
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 className="text-base font-semibold">Robots.txt, Sitemap.xml &amp; Schema</h2>
                                <p className="mt-0.5 text-xs text-muted-foreground">
                                    Chunked XML sitemap covers products, categories, launches, deals, alternatives, blog posts, CMS pages, and forum threads.
                                </p>
                            </div>
                            <Button
                                type="button"
                                size="sm"
                                variant="secondary"
                                disabled={regeneratingSitemap}
                                onClick={regenerateSitemap}
                            >
                                <RefreshCw className={`h-3.5 w-3.5 ${regeneratingSitemap ? 'animate-spin' : ''}`} aria-hidden="true" />
                                {regeneratingSitemap ? 'Regenerating…' : 'Regenerate Sitemap'}
                            </Button>
                        </div>

                        <div className="mb-4 flex flex-wrap gap-3 text-xs">
                            <a href="/robots.txt" target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 rounded-md border border-border px-2.5 py-1.5 font-medium hover:bg-muted">
                                /robots.txt <ExternalLink className="h-3 w-3" />
                            </a>
                            <a href="/sitemap.xml" target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 rounded-md border border-border px-2.5 py-1.5 font-medium hover:bg-muted">
                                /sitemap.xml <ExternalLink className="h-3 w-3" />
                            </a>
                            <a href="/sitemap-all.xml" target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 rounded-md border border-border px-2.5 py-1.5 font-medium hover:bg-muted">
                                /sitemap-all.xml <ExternalLink className="h-3 w-3" />
                            </a>
                            <a href="/llms.txt" target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 rounded-md border border-border px-2.5 py-1.5 font-medium hover:bg-muted">
                                /llms.txt <ExternalLink className="h-3 w-3" />
                            </a>
                        </div>

                        <div>
                            <Label htmlFor="seo_robots_txt">Custom robots.txt (leave blank to use smart default)</Label>
                            <textarea
                                id="seo_robots_txt"
                                rows={6}
                                value={seoForm.data.seo_robots_txt}
                                onChange={(e) => seoForm.setData('seo_robots_txt', e.target.value)}
                                placeholder={"User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /dashboard\nDisallow: /owner\nDisallow: /login\nDisallow: /register\nDisallow: /search"}
                                className="mt-1 w-full rounded-md border border-border bg-background px-3 py-2 font-mono text-xs focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                            />
                            <p className="mt-1 text-[11px] text-muted-foreground">
                                Your <code>Sitemap: .../sitemap.xml</code> line is automatically appended if omitted.
                            </p>
                        </div>
                    </Card>

                    <div className="flex items-center gap-3">
                        <Button type="submit">Save SEO &amp; Tracking Settings</Button>
                    </div>
                </form>
            )}

            {/* Platform Flags & Raw Settings Table */}
            {tab === 'platform' && (
                <div className="space-y-8">
                    <Card className="max-w-2xl p-6">
                        <h2 className="mb-4 text-base font-semibold">Platform &amp; Operations</h2>
                        <form onSubmit={submitFlags} className="space-y-4">
                            <label className="flex items-center gap-3">
                                <input
                                    type="checkbox"
                                    checked={flagsForm.data.maintenance_mode}
                                    onChange={(e) => flagsForm.setData('maintenance_mode', e.target.checked)}
                                />
                                <span className="text-sm font-medium">Maintenance mode (admins stay allowed)</span>
                            </label>

                            <label className="flex items-center gap-3">
                                <input
                                    type="checkbox"
                                    checked={flagsForm.data.ai_search_enabled}
                                    onChange={(e) => flagsForm.setData('ai_search_enabled', e.target.checked)}
                                />
                                <span className="text-sm font-medium">Enable AI natural-language search</span>
                            </label>

                            <div>
                                <Label htmlFor="launch_timezone">Launch timezone</Label>
                                <Input
                                    id="launch_timezone"
                                    value={flagsForm.data.launch_timezone}
                                    onChange={(e) => flagsForm.setData('launch_timezone', e.target.value)}
                                />
                            </div>

                            <div>
                                <Label htmlFor="analytics_retention_days">Analytics raw event retention (days)</Label>
                                <Input
                                    id="analytics_retention_days"
                                    type="number"
                                    min={7}
                                    max={730}
                                    value={flagsForm.data.analytics_retention_days}
                                    onChange={(e) => flagsForm.setData('analytics_retention_days', Number(e.target.value))}
                                />
                            </div>

                            <Button type="submit" disabled={flagsForm.processing}>
                                Save platform flags
                            </Button>
                        </form>
                    </Card>

                    {settings_rows.length > 0 && (
                        <Card className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead>
                                    <tr className="border-b border-border text-muted-foreground">
                                        <th className="p-3 font-medium">Key</th>
                                        <th className="p-3 font-medium">Value</th>
                                        <th className="p-3 font-medium">Visibility</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {settings_rows.map((r) => (
                                        <tr key={r.key}>
                                            <td className="p-3 font-mono text-xs">{r.key}</td>
                                            <td className="p-3 font-mono text-xs">
                                                {r.is_secret ? '••••••••' : JSON.stringify(r.value)}
                                            </td>
                                            <td className="p-3">
                                                <Badge variant="default">
                                                    {r.is_secret ? 'Secret (masked)' : r.is_public ? 'Public' : 'Internal'}
                                                </Badge>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </Card>
                    )}
                </div>
            )}
        </AdminLayout>
    );
}

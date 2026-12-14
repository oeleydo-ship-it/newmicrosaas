import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/Dialog';
import { FieldError, Input, Label, Textarea } from '@/Components/ui/Input';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { PageProps } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { FormEvent, ReactNode, useState } from 'react';

interface Props {
    mustVerifyEmail: boolean;
    status?: string;
    profile: { username: string; display_name: string | null; bio: string | null; website: string | null; is_public: boolean };
    limits: { username_min: number; username_max: number; display_name_max: number; bio_max: number };
    notification_types: { type: string; label: string; description: string; email: boolean }[];
}

function Section({ id, title, description, children }: { id: string; title: string; description: string; children: ReactNode }) {
    return (
        <Card className="p-5" id={id}>
            <section aria-labelledby={`${id}-title`}>
                <h2 id={`${id}-title`} className="text-lg font-semibold">
                    {title}
                </h2>
                <p className="mb-4 mt-1 text-sm text-muted-foreground">{description}</p>
                {children}
            </section>
        </Card>
    );
}

function PublicProfileForm({ profile, limits }: Pick<Props, 'profile' | 'limits'>) {
    const form = useForm({
        username: profile.username,
        display_name: profile.display_name ?? '',
        bio: profile.bio ?? '',
        website: profile.website ?? '',
        is_public: profile.is_public,
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put('/dashboard/settings/profile', { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="space-y-4" aria-label="Public profile">
            <div>
                <Label htmlFor="username">Username</Label>
                <Input id="username" value={form.data.username} onChange={(e) => form.setData('username', e.target.value)} maxLength={limits.username_max} autoCapitalize="none" spellCheck={false} aria-invalid={!!form.errors.username} aria-describedby="username-hint" />
                <p id="username-hint" className="mt-1 text-xs text-muted-foreground">
                    Your profile lives at /u/{form.data.username || 'username'}. Lowercase letters, numbers and underscores, {limits.username_min} to {limits.username_max} characters.
                </p>
                <FieldError message={form.errors.username} />
            </div>
            <div>
                <Label htmlFor="display_name">Display name</Label>
                <Input id="display_name" value={form.data.display_name} onChange={(e) => form.setData('display_name', e.target.value)} maxLength={limits.display_name_max} aria-invalid={!!form.errors.display_name} aria-describedby="display-hint" />
                <p id="display-hint" className="mt-1 text-xs text-muted-foreground">Shown on your reviews and profile. Leave empty to use your username. Your account name and email are never shown publicly.</p>
                <FieldError message={form.errors.display_name} />
            </div>
            <div>
                <Label htmlFor="bio">Bio</Label>
                <Textarea id="bio" rows={3} value={form.data.bio} onChange={(e) => form.setData('bio', e.target.value)} maxLength={limits.bio_max} aria-invalid={!!form.errors.bio} />
                <FieldError message={form.errors.bio} />
            </div>
            <div>
                <Label htmlFor="website">Website</Label>
                <Input id="website" type="url" inputMode="url" placeholder="https://" value={form.data.website} onChange={(e) => form.setData('website', e.target.value)} aria-invalid={!!form.errors.website} />
                <FieldError message={form.errors.website} />
            </div>
            <div className="flex items-start gap-3">
                <input id="private" type="checkbox" className="mt-1 h-4 w-4 rounded border-border" checked={!form.data.is_public} onChange={(e) => form.setData('is_public', !e.target.checked)} />
                <div>
                    <Label htmlFor="private" className="mb-0">
                        Private profile
                    </Label>
                    <p className="text-xs text-muted-foreground">Hides your bio, website and reviews list from guests and other members. Your name and username stay visible.</p>
                </div>
            </div>
            <Button type="submit" disabled={form.processing}>
                Save public profile
            </Button>
        </form>
    );
}

function AccountForm({ mustVerifyEmail, status }: Pick<Props, 'mustVerifyEmail' | 'status'>) {
    const user = usePage<PageProps>().props.auth.user;
    const form = useForm({ name: user.name, email: user.email });
    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.patch('/profile', { preserveScroll: true });
            }}
            className="space-y-4"
            aria-label="Account"
        >
            <div>
                <Label htmlFor="name">Name</Label>
                <Input id="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} autoComplete="name" required aria-invalid={!!form.errors.name} />
                <FieldError message={form.errors.name} />
            </div>
            <div>
                <Label htmlFor="email">Email</Label>
                <Input id="email" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} autoComplete="username" required aria-invalid={!!form.errors.email} />
                <FieldError message={form.errors.email} />
            </div>
            {mustVerifyEmail && user.email_verified_at == null && (
                <p className="text-sm">
                    Your email address is unverified.{' '}
                    <Link href="/email/verification-notification" method="post" as="button" className="font-medium text-primary hover:underline">
                        Resend the verification email.
                    </Link>
                    {status === 'verification-link-sent' && <span className="ml-1 text-success">A new verification link was sent.</span>}
                </p>
            )}
            <Button type="submit" disabled={form.processing}>
                Save account
            </Button>
        </form>
    );
}

function PasswordForm() {
    const form = useForm({ current_password: '', password: '', password_confirmation: '' });
    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.put('/password', { preserveScroll: true, onSuccess: () => form.reset(), onError: () => form.reset('password', 'password_confirmation') });
            }}
            className="space-y-4"
            aria-label="Password"
        >
            <div>
                <Label htmlFor="current_password">Current password</Label>
                <Input id="current_password" type="password" autoComplete="current-password" value={form.data.current_password} onChange={(e) => form.setData('current_password', e.target.value)} />
                <FieldError message={form.errors.current_password} />
            </div>
            <div>
                <Label htmlFor="password">New password</Label>
                <Input id="password" type="password" autoComplete="new-password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} />
                <FieldError message={form.errors.password} />
            </div>
            <div>
                <Label htmlFor="password_confirmation">Confirm new password</Label>
                <Input id="password_confirmation" type="password" autoComplete="new-password" value={form.data.password_confirmation} onChange={(e) => form.setData('password_confirmation', e.target.value)} />
                <FieldError message={form.errors.password_confirmation} />
            </div>
            <Button type="submit" disabled={form.processing}>
                Update password
            </Button>
            {form.recentlySuccessful && <span role="status" className="ml-3 text-sm text-success">Saved.</span>}
        </form>
    );
}

function NotificationForm({ types }: { types: Props['notification_types'] }) {
    const form = useForm<{ email: Record<string, boolean> }>({ email: Object.fromEntries(types.map((t) => [t.type, t.email])) });
    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.put('/dashboard/settings/notifications', { preserveScroll: true });
            }}
            aria-label="Notification emails"
        >
            <ul className="divide-y divide-border">
                {types.map((t) => (
                    <li key={t.type} className="flex items-start gap-3 py-3">
                        <input
                            id={`notify-${t.type}`}
                            type="checkbox"
                            className="mt-1 h-4 w-4 rounded border-border"
                            checked={form.data.email[t.type] ?? true}
                            onChange={(e) => form.setData('email', { ...form.data.email, [t.type]: e.target.checked })}
                        />
                        <div>
                            <Label htmlFor={`notify-${t.type}`} className="mb-0">
                                Email me: {t.label}
                            </Label>
                            <p className="text-xs text-muted-foreground">{t.description}</p>
                        </div>
                    </li>
                ))}
            </ul>
            <p className="mt-2 text-xs text-muted-foreground">You always get these in the dashboard; this only controls email.</p>
            <Button type="submit" className="mt-4" disabled={form.processing}>
                Save preferences
            </Button>
        </form>
    );
}

function DeleteAccount() {
    const [open, setOpen] = useState(false);
    const form = useForm({ password: '' });
    return (
        <>
            <Button variant="destructive" onClick={() => setOpen(true)}>
                Delete account
            </Button>
            <Dialog open={open} onOpenChange={(o) => { setOpen(o); if (!o) form.reset(); }}>
                <DialogContent>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.delete('/profile', { preserveScroll: true, onError: () => form.reset('password') });
                        }}
                    >
                        <DialogHeader>
                            <DialogTitle>Delete your account?</DialogTitle>
                            <DialogDescription>
                                Your reviews stay on the products but are anonymised as "Deleted user". Your votes, bookmarks, notifications and profile are removed. This cannot be undone.
                            </DialogDescription>
                        </DialogHeader>
                        <Label htmlFor="delete-password">Confirm with your password</Label>
                        <Input id="delete-password" type="password" autoComplete="current-password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} />
                        <FieldError message={form.errors.password} />
                        <DialogFooter className="mt-4">
                            <Button type="button" variant="secondary" onClick={() => setOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" variant="destructive" disabled={form.processing}>
                                Delete my account
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

export default function Settings(props: Props) {
    return (
        <DashboardLayout>
            <Head title="Settings" />
            <AdminFlash />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">Settings</h1>
            <div className="max-w-2xl space-y-6">
                <Section id="public-profile" title="Public profile" description="What other people see at your profile page and next to your reviews.">
                    <PublicProfileForm profile={props.profile} limits={props.limits} />
                </Section>
                <Section id="notifications" title="Notification emails" description="Choose which notifications are also sent by email.">
                    <NotificationForm types={props.notification_types} />
                </Section>
                <Section id="account" title="Account" description="Your name and email are private: only you and site admins can see them.">
                    <AccountForm mustVerifyEmail={props.mustVerifyEmail} status={props.status} />
                </Section>
                <Section id="password" title="Password" description="Use a long, random password.">
                    <PasswordForm />
                </Section>
                <Section id="delete" title="Delete account" description="Permanently remove your account and personal data.">
                    <DeleteAccount />
                </Section>
            </div>
        </DashboardLayout>
    );
}

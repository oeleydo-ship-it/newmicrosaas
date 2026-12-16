import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { Input, Label } from '@/Components/ui/Input';
import { Head, useForm } from '@inertiajs/react';
import { Rocket, ShieldCheck } from 'lucide-react';
import { FormEvent } from 'react';

export default function SetupIndex({ default_app_name = 'AI SaaS Directory' }: { default_app_name?: string }) {
    const form = useForm({
        site_name: default_app_name,
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/setup', {
            onFinish: () => form.reset('password', 'password_confirmation'),
        });
    };

    return (
        <div className="flex min-h-screen flex-col items-center justify-center bg-background px-4 py-12 text-foreground">
            <Head title="Initial Setup — Create Super Admin" />

            <div className="mb-6 flex items-center gap-2 text-lg font-bold tracking-tight">
                <Rocket className="h-6 w-6 text-primary" aria-hidden="true" />
                <span>{form.data.site_name || default_app_name}</span>
            </div>

            <Card className="w-full max-w-md p-6 sm:p-8">
                <div className="mb-6">
                    <span className="inline-flex items-center gap-1.5 rounded-full bg-primary-soft px-2.5 py-1 text-xs font-semibold text-primary">
                        <ShieldCheck className="h-3.5 w-3.5" aria-hidden="true" />
                        First-Time Setup
                    </span>
                    <h1 className="mt-3 text-xl font-bold tracking-tight">Create your Super Admin account</h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Set up the primary administrator account for this installation. This page locks automatically once completed.
                    </p>
                </div>

                <form onSubmit={submit} className="space-y-4">
                    <div>
                        <Label htmlFor="site_name">Application name</Label>
                        <Input
                            id="site_name"
                            value={form.data.site_name}
                            onChange={(e) => form.setData('site_name', e.target.value)}
                            placeholder="AI SaaS Directory"
                        />
                        {form.errors.site_name && <p className="mt-1 text-xs text-destructive">{form.errors.site_name}</p>}
                    </div>

                    <div>
                        <Label htmlFor="name">Admin full name</Label>
                        <Input
                            id="name"
                            required
                            autoFocus
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            placeholder="Jane Founder"
                        />
                        {form.errors.name && <p className="mt-1 text-xs text-destructive">{form.errors.name}</p>}
                    </div>

                    <div>
                        <Label htmlFor="email">Admin email</Label>
                        <Input
                            id="email"
                            type="email"
                            required
                            value={form.data.email}
                            onChange={(e) => form.setData('email', e.target.value)}
                            placeholder="admin@yourdomain.com"
                        />
                        {form.errors.email && <p className="mt-1 text-xs text-destructive">{form.errors.email}</p>}
                    </div>

                    <div>
                        <Label htmlFor="password">Password</Label>
                        <Input
                            id="password"
                            type="password"
                            required
                            autoComplete="new-password"
                            value={form.data.password}
                            onChange={(e) => form.setData('password', e.target.value)}
                        />
                        {form.errors.password && <p className="mt-1 text-xs text-destructive">{form.errors.password}</p>}
                    </div>

                    <div>
                        <Label htmlFor="password_confirmation">Confirm password</Label>
                        <Input
                            id="password_confirmation"
                            type="password"
                            required
                            autoComplete="new-password"
                            value={form.data.password_confirmation}
                            onChange={(e) => form.setData('password_confirmation', e.target.value)}
                        />
                    </div>

                    <Button type="submit" className="w-full" disabled={form.processing}>
                        {form.processing ? 'Setting up...' : 'Complete Setup & Sign In'}
                    </Button>
                </form>
            </Card>
        </div>
    );
}

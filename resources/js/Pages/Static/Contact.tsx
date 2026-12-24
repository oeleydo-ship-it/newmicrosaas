import { AdminFlash } from '@/Components/admin/AdminFlash';
import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError, Input, Label, Textarea } from '@/Components/ui/Input';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

export default function Contact() {
    const form = useForm({ name: '', email: '', subject: '', message: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/contact', {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <PublicLayout>
            <Head title="Contact us: questions and feedback" />
            <div className="mx-auto max-w-2xl px-4 py-12 sm:px-6 lg:px-8">
                <AdminFlash />
                <h1 className="text-3xl font-semibold tracking-tight">Contact Us</h1>
                <p className="mt-2 text-sm text-muted-foreground">
                    Have a question about a listing, domain verification, or moderation? Send us a message below.
                </p>

                <Card className="mt-6 p-6">
                    <form onSubmit={submit} className="space-y-4">
                        <div>
                            <Label htmlFor="name">Name</Label>
                            <Input
                                id="name"
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                                required
                                aria-invalid={!!form.errors.name}
                            />
                            <FieldError message={form.errors.name} />
                        </div>
                        <div>
                            <Label htmlFor="email">Email</Label>
                            <Input
                                id="email"
                                type="email"
                                value={form.data.email}
                                onChange={(e) => form.setData('email', e.target.value)}
                                required
                                aria-invalid={!!form.errors.email}
                            />
                            <FieldError message={form.errors.email} />
                        </div>
                        <div>
                            <Label htmlFor="subject">Subject</Label>
                            <Input
                                id="subject"
                                value={form.data.subject}
                                onChange={(e) => form.setData('subject', e.target.value)}
                                required
                                aria-invalid={!!form.errors.subject}
                            />
                            <FieldError message={form.errors.subject} />
                        </div>
                        <div>
                            <Label htmlFor="message">Message</Label>
                            <Textarea
                                id="message"
                                rows={5}
                                value={form.data.message}
                                onChange={(e) => form.setData('message', e.target.value)}
                                required
                                aria-invalid={!!form.errors.message}
                            />
                            <FieldError message={form.errors.message} />
                        </div>
                        <Button type="submit" disabled={form.processing}>
                            Send message
                        </Button>
                    </form>
                </Card>
            </div>
        </PublicLayout>
    );
}

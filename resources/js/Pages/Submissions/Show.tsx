import { Badge } from '@/Components/ui/Badge';
import { Button } from '@/Components/ui/Button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/Card';
import PublicLayout from '@/Layouts/PublicLayout';
import { Head, Link } from '@inertiajs/react';

interface Props {
    submission: { id: number; submitted_url: string; domain: string; status: string; created_at: string | null };
    job: { stage: string; status: string; attempts: number } | null;
    statusText: string;
}

// Task 10 replaces this with the live progress UI.
export default function SubmissionShow({ submission, job, statusText }: Props) {
    return (
        <PublicLayout>
            <Head title="Your submission" />
            <div className="mx-auto max-w-2xl px-4 py-16">
                <h1 className="text-2xl font-semibold tracking-tight">Your submission</h1>
                <Card className="mt-6">
                    <CardHeader>
                        <div className="flex items-center gap-2">
                            <CardTitle>{submission.domain}</CardTitle>
                            <Badge variant={submission.status === 'failed' ? 'destructive' : 'default'}>{submission.status}</Badge>
                        </div>
                        {/* Rendered as text by React: never as HTML. */}
                        <CardDescription className="break-all">{submission.submitted_url}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <p role="status">{statusText}</p>
                        {job && (
                            <p className="mt-2 text-sm text-muted-foreground">
                                Step: {job.stage} ({job.status}), attempts: {job.attempts}
                            </p>
                        )}
                    </CardContent>
                </Card>
                <Button asChild variant="ghost" className="mt-4">
                    <Link href="/submit">Submit another</Link>
                </Button>
            </div>
        </PublicLayout>
    );
}

import { z } from 'zod';

/** Client mirror of App\Http\Requests\Community\ReviewRequest (the server is authoritative). */
export const reviewSchema = (minBody: number) =>
    z.object({
        rating: z.number({ message: 'Choose a rating from 1 to 5 stars.' }).int().min(1, 'Choose a rating from 1 to 5 stars.').max(5),
        title: z.string().trim().max(120, 'Max 120 characters.'),
        body: z.string().trim().min(minBody, `Write at least ${minBody} characters.`).max(5000, 'Max 5,000 characters.'),
    });

export type ReviewFormValues = { rating: number; title: string; body: string };

export const REPORT_REASONS = [
    { value: 'spam', label: 'Spam or advertising' },
    { value: 'abusive', label: 'Abusive or hateful' },
    { value: 'fake', label: 'Fake or misleading' },
    { value: 'off_topic', label: 'Off topic' },
    { value: 'other', label: 'Something else' },
] as const;

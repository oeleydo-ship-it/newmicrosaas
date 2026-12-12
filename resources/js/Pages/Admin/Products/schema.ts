import { z } from 'zod';

/** Client mirror of App\Http\Requests\Admin\ProductRequest (the server is authoritative). */
export const PRICING = ['free', 'freemium', 'paid', 'contact', 'unknown'] as const;
export const TYPES = ['saas', 'app', 'website', 'ai_tool', 'plugin', 'other'] as const;

const httpUrl = (v: string) => {
    try {
        const u = new URL(v);
        return (u.protocol === 'http:' || u.protocol === 'https:') && u.hostname !== '';
    } catch {
        return false;
    }
};

export const productSchema = z.object({
    name: z.string().trim().min(1, 'Name is required.').max(255, 'Max 255 characters.'),
    slug: z
        .string()
        .max(200, 'Max 200 characters.')
        .regex(/^[a-z0-9]+(?:-[a-z0-9]+)*$/, 'Lowercase letters, numbers and single hyphens only.')
        .or(z.literal('')),
    tagline: z.string().max(255, 'Max 255 characters.'),
    description: z.string().max(20000, 'Max 20,000 characters.'),
    website_url: z.string().max(2048).refine((v) => v === '' || httpUrl(v), 'Must be a valid http:// or https:// URL.'),
    pricing_model: z.enum(PRICING),
    product_type: z.enum(TYPES),
    status: z.enum(['draft', 'published']).optional(),
    categories: z.array(z.number()).max(20, 'Max 20 categories.'),
    tags: z.array(z.number()).max(30, 'Max 30 tags.'),
    features: z
        .array(
            z.object({
                id: z.number().optional(),
                title: z.string().trim().min(1, 'Title is required.').max(255, 'Max 255 characters.'),
                description: z.string().max(1000, 'Max 1000 characters.'),
            }),
        )
        .max(30, 'Max 30 features.'),
});

export type ProductFormValues = z.infer<typeof productSchema>;

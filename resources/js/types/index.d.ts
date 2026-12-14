import { Config } from 'ziggy-js';

export interface User {
    id: number;
    name: string;
    email: string;
    email_verified_at?: string;
}

export type PageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    auth: {
        user: User;
        is_admin?: boolean;
        unread_notifications?: number;
        username?: string | null;
    };
    flash?: { newsletter?: string | null };
    features?: { ai_search?: boolean };
    ziggy: Config & { location: string };
};

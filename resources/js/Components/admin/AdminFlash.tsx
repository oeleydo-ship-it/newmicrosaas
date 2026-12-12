import { useToast } from '@/Components/ui/Toast';
import { usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

interface FlashToast {
    id: string;
    message: string;
    variant?: 'success' | 'destructive' | 'default';
}

/** Shows the one-shot `flash.toast` the server attached to the last redirect (deduplicated by its id). */
export function AdminFlash() {
    const { flash } = usePage().props as unknown as { flash?: { toast?: FlashToast | null } };
    const { toast } = useToast();
    const last = useRef<string | null>(null);
    const t = flash?.toast;

    useEffect(() => {
        if (t && t.id !== last.current) {
            last.current = t.id;
            toast({ title: t.message, variant: t.variant ?? 'success' });
        }
    }, [t, toast]);

    return null;
}

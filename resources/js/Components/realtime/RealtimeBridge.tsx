import { useToast } from '@/Components/ui/Toast';
import { useUserChannel } from '@/lib/realtime';
import type { PageProps } from '@/types';
import { router, usePage } from '@inertiajs/react';

/**
 * Site-wide live updates for signed-in users (Reverb): new in-app notifications show a toast and refresh the
 * unread count in the nav and dashboard sidebar without a page load.
 */
export function RealtimeBridge() {
    const { auth, realtime } = usePage<PageProps>().props;
    const { toast } = useToast();

    useUserChannel(realtime, auth?.user?.id, {
        notification: (n) => {
            const message = typeof n.message === 'string' ? n.message : 'You have a new notification.';
            toast({ title: 'New notification', description: message });
            router.reload({ only: ['auth'] });
        },
    });

    return null;
}

import type { RealtimeConfig } from '@/types';
import type Echo from 'laravel-echo';
import { useEffect, useRef } from 'react';

/**
 * One Echo (Reverb / Pusher protocol) connection per tab, created lazily on the first subscription so pages that
 * never listen download nothing extra. Private channels authorize through /broadcasting/auth with the session cookie.
 */
let echo: Promise<Echo<'reverb'>> | null = null;
let echoKey = '';

function xsrf(): string {
    const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
    return m ? decodeURIComponent(m[1]) : '';
}

export function getEcho(config: RealtimeConfig): Promise<Echo<'reverb'>> {
    const key = `${config.scheme}://${config.host}:${config.port}/${config.key}`;
    if (echo && echoKey === key) return echo;
    echoKey = key;
    echo = Promise.all([import('laravel-echo'), import('pusher-js')]).then(([{ default: EchoCtor }, { default: Pusher }]) => {
        (window as unknown as { Pusher: unknown }).Pusher = Pusher;
        return new EchoCtor({
            broadcaster: 'reverb',
            key: config.key,
            wsHost: config.host,
            wsPort: config.port,
            wssPort: config.port,
            forceTLS: config.scheme === 'https',
            enabledTransports: ['ws', 'wss'],
            authEndpoint: '/broadcasting/auth',
            auth: { headers: { 'X-XSRF-TOKEN': xsrf(), Accept: 'application/json' } },
        });
    });
    return echo;
}

/**
 * Listen to events on the signed-in user's private channel. `events` maps broadcast names (e.g. "billing.updated",
 * or "notification" for Laravel notifications) to handlers. No-op when realtime is off.
 */
export function useUserChannel(
    config: RealtimeConfig | null | undefined,
    userId: number | undefined,
    events: Record<string, (payload: Record<string, unknown>) => void>,
) {
    const handlers = useRef(events);
    handlers.current = events;
    const names = Object.keys(events).sort().join(',');

    useEffect(() => {
        if (!config || !userId || typeof window === 'undefined') return;
        let cancelled = false;
        let cleanup = () => {};
        getEcho(config)
            .then((e) => {
                if (cancelled) return;
                const channelName = `App.Models.User.${userId}`;
                const channel = e.private(channelName);
                const bound: string[] = [];
                for (const name of names.split(',').filter(Boolean)) {
                    if (name === 'notification') {
                        channel.notification((p: Record<string, unknown>) => handlers.current.notification?.(p));
                    } else {
                        channel.listen(`.${name}`, (p: Record<string, unknown>) => handlers.current[name]?.(p));
                        bound.push(name);
                    }
                }
                cleanup = () => {
                    for (const name of bound) channel.stopListening(`.${name}`);
                    if (names.includes('notification')) channel.stopListening('.Illuminate\\Notifications\\Events\\BroadcastNotificationCreated');
                };
            })
            .catch(() => {
                /* realtime is a nice-to-have: pages still work by reloading */
            });
        return () => {
            cancelled = true;
            cleanup();
        };
    }, [config, userId, names]);
}

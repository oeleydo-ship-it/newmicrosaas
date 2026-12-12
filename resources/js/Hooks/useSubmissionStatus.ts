import { useEffect, useState } from 'react';

export type StageState = 'done' | 'current' | 'pending' | 'failed';

export interface SubmissionStatusPayload {
    status: string;
    stage: string;
    stage_label: string;
    stages: { key: string; label: string; state: StageState }[];
    failure: { code: string; message: string } | null;
    can_retry: boolean;
    can_edit: boolean;
    can_cancel: boolean;
    preview_url: string | null;
}

/** States the backend will never leave on its own: polling stops. */
export const TERMINAL_STATUSES = ['ready', 'failed', 'submitted', 'approved', 'rejected', 'cancelled'];

const BASE_DELAY_MS = 2000;
const MAX_DELAY_MS = 30000;

/**
 * Polls the status endpoint every 2s while the submission is queued/processing. Honest by construction: it only ever
 * shows what the server last said. Stops on terminal states and on unmount (timer + in-flight request aborted),
 * backs off exponentially on network/server errors, and gives up for good on 401/403/404.
 * `initial` is re-applied whenever it changes (e.g. after a retry/cancel navigation).
 */
export function useSubmissionStatus(url: string, initial: SubmissionStatusPayload) {
    const [status, setStatus] = useState(initial);
    const [trouble, setTrouble] = useState(false);

    useEffect(() => {
        setStatus(initial);
        setTrouble(false);
    }, [initial]);

    const current = status.status;

    useEffect(() => {
        if (TERMINAL_STATUSES.includes(current)) return;

        let stopped = false;
        let timer: ReturnType<typeof setTimeout> | undefined;
        let failures = 0;
        const controller = new AbortController();

        const schedule = () => {
            if (stopped) return;
            const delay = failures === 0 ? BASE_DELAY_MS : Math.min(BASE_DELAY_MS * 2 ** failures, MAX_DELAY_MS);
            timer = setTimeout(tick, delay);
        };

        const tick = async () => {
            if (stopped) return;
            if (typeof document !== 'undefined' && document.hidden) {
                schedule(); // no point hammering the server for a hidden tab
                return;
            }
            try {
                const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: controller.signal });
                if ([401, 403, 404].includes(res.status)) {
                    stopped = true;
                    setTrouble(true);
                    return;
                }
                if (!res.ok) throw new Error(`status ${res.status}`);
                const data = (await res.json()) as SubmissionStatusPayload;
                if (stopped) return;
                failures = 0;
                setTrouble(false);
                setStatus(data);
                if (TERMINAL_STATUSES.includes(data.status)) {
                    stopped = true;
                    return;
                }
            } catch (e) {
                if ((e as Error).name === 'AbortError') return;
                failures += 1;
                setTrouble(true);
            }
            schedule();
        };

        schedule();
        return () => {
            stopped = true;
            if (timer) clearTimeout(timer);
            controller.abort();
        };
    }, [url, current]);

    return { status, trouble };
}

import { cn } from '@/lib/utils';
import { HTMLAttributes } from 'react';

/** Loading placeholder. Decorative: hidden from assistive tech. */
export function Skeleton({ className, ...props }: HTMLAttributes<HTMLDivElement>) {
    return <div aria-hidden="true" className={cn('animate-pulse rounded-md bg-muted', className)} {...props} />;
}

import { PropsWithChildren, ReactNode } from 'react';
import PublicLayout from './PublicLayout';

/** Legacy Breeze wrapper: renders inside the shared site shell. New pages should use Public/Dashboard/AdminLayout directly. */
export default function Authenticated({ header, children }: PropsWithChildren<{ header?: ReactNode }>) {
    return (
        <PublicLayout>
            {header && (
                <div className="border-b border-border bg-surface">
                    <div className="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8 [&_h2]:!text-foreground">{header}</div>
                </div>
            )}
            {children}
        </PublicLayout>
    );
}

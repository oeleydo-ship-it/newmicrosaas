import { PropsWithChildren } from 'react';
import PublicLayout from './PublicLayout';

/**
 * Auth pages. The card stays light in both themes (`bg-white text-gray-900`)
 * because the legacy Breeze form components are light-only; restyle them with
 * the ui/* primitives when the auth pages are next revisited.
 */
export default function Guest({ children }: PropsWithChildren) {
    return (
        <PublicLayout>
            <div className="mx-auto flex w-full max-w-md px-4 py-12 sm:py-16">
                <div className="w-full rounded-lg border border-border bg-white px-6 py-6 text-gray-900 shadow-card">{children}</div>
            </div>
        </PublicLayout>
    );
}

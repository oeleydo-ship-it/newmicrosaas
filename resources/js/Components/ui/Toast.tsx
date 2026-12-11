import { cn } from '@/lib/utils';
import * as ToastPrimitive from '@radix-ui/react-toast';
import { X } from 'lucide-react';
import { createContext, ReactNode, useCallback, useContext, useMemo, useState } from 'react';

export type ToastVariant = 'default' | 'success' | 'destructive';
export interface ToastOptions {
    title: string;
    description?: string;
    variant?: ToastVariant;
}
interface ToastItem extends ToastOptions {
    id: number;
}

const ToastContext = createContext<{ toast: (options: ToastOptions) => void } | null>(null);

export function useToast() {
    const ctx = useContext(ToastContext);
    if (!ctx) throw new Error('useToast must be used within <ToastProvider>');
    return ctx;
}

const variantClasses: Record<ToastVariant, string> = {
    default: 'border-border',
    success: 'border-success/40',
    destructive: 'border-destructive/50',
};

/** Radix Toast renders an aria-live region (polite, assertive for destructive) and an F8 hotkey to focus it. */
export function ToastProvider({ children }: { children: ReactNode }) {
    const [items, setItems] = useState<ToastItem[]>([]);

    const toast = useCallback((options: ToastOptions) => {
        setItems((prev) => [...prev, { ...options, id: Date.now() + Math.random() }]);
    }, []);

    const value = useMemo(() => ({ toast }), [toast]);

    return (
        <ToastContext.Provider value={value}>
            <ToastPrimitive.Provider swipeDirection="right" duration={5000} label="Notifications">
                {children}
                {items.map((item) => (
                    <ToastPrimitive.Root
                        key={item.id}
                        type={item.variant === 'destructive' ? 'foreground' : 'background'}
                        onOpenChange={(open) => {
                            if (!open) setItems((prev) => prev.filter((i) => i.id !== item.id));
                        }}
                        className={cn(
                            'relative rounded-lg border bg-surface p-4 pr-10 text-foreground shadow-pop',
                            variantClasses[item.variant ?? 'default'],
                        )}
                    >
                        <ToastPrimitive.Title className="text-sm font-semibold">{item.title}</ToastPrimitive.Title>
                        {item.description && (
                            <ToastPrimitive.Description className="mt-1 text-sm text-muted-foreground">
                                {item.description}
                            </ToastPrimitive.Description>
                        )}
                        <ToastPrimitive.Close
                            aria-label="Dismiss notification"
                            className="absolute right-3 top-3 rounded-sm p-1 text-muted-foreground hover:text-foreground"
                        >
                            <X className="h-4 w-4" aria-hidden="true" />
                        </ToastPrimitive.Close>
                    </ToastPrimitive.Root>
                ))}
                <ToastPrimitive.Viewport className="fixed bottom-4 right-4 z-[60] flex w-96 max-w-[calc(100vw-2rem)] flex-col gap-2 outline-none" />
            </ToastPrimitive.Provider>
        </ToastContext.Provider>
    );
}

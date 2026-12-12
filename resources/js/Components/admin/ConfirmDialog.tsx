import { Button } from '@/Components/ui/Button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/Dialog';
import { FieldError, Label, Textarea } from '@/Components/ui/Input';
import { ReactNode, useEffect, useId, useState } from 'react';

/**
 * Confirmation dialog. With `reasonLabel` it also collects a required reason (max 1000 chars).
 * `error` is a server-side validation message to show under the field.
 */
export function ConfirmDialog({
    open,
    onOpenChange,
    title,
    description,
    confirmLabel,
    destructive,
    reasonLabel,
    processing,
    confirmDisabled,
    error,
    onConfirm,
    children,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description?: string;
    confirmLabel: string;
    destructive?: boolean;
    reasonLabel?: string;
    processing?: boolean;
    confirmDisabled?: boolean;
    error?: string;
    onConfirm: (reason: string) => void;
    children?: ReactNode;
}) {
    const [reason, setReason] = useState('');
    const [touched, setTouched] = useState(false);
    const id = useId();

    useEffect(() => {
        if (open) {
            setReason('');
            setTouched(false);
        }
    }, [open]);

    const reasonError = reasonLabel && touched && reason.trim() === '' ? 'A reason is required.' : undefined;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        setTouched(true);
                        if (reasonLabel && reason.trim() === '') return;
                        onConfirm(reason.trim());
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>{title}</DialogTitle>
                        {description && <DialogDescription>{description}</DialogDescription>}
                    </DialogHeader>
                    {children}
                    {reasonLabel && (
                        <div>
                            <Label htmlFor={`${id}-reason`}>{reasonLabel}</Label>
                            <Textarea
                                id={`${id}-reason`}
                                value={reason}
                                maxLength={1000}
                                onChange={(e) => setReason(e.target.value)}
                                aria-invalid={!!(reasonError || error)}
                                aria-describedby={`${id}-reason-error`}
                            />
                        </div>
                    )}
                    <FieldError id={`${id}-reason-error`} message={reasonError ?? error} />
                    <DialogFooter>
                        <Button type="button" variant="secondary" onClick={() => onOpenChange(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" variant={destructive ? 'destructive' : 'primary'} disabled={processing || confirmDisabled}>
                            {processing ? 'Working...' : confirmLabel}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

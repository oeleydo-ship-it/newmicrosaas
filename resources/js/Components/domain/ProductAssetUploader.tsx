import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError } from '@/Components/ui/Input';
import axios from 'axios';
import { ImagePlus, Loader2 } from 'lucide-react';
import { useId, useRef, useState } from 'react';

interface SlotProps {
    kind: 'logo' | 'screenshot';
    label: string;
    uploadUrl: string;
    initialUrl: string | null;
    alt: string;
    maxMb: number;
}

function AssetSlot({ kind, label, uploadUrl, initialUrl, alt, maxMb }: SlotProps) {
    const id = useId();
    const input = useRef<HTMLInputElement>(null);
    const [src, setSrc] = useState<string | null>(initialUrl);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | undefined>();

    const pick = async (file: File | undefined) => {
        setError(undefined);
        if (!file) return;
        const allowed = ['image/png', 'image/jpeg', 'image/webp', 'image/gif', 'image/svg+xml'];
        const isSvgExt = file.name.toLowerCase().endsWith('.svg');
        if (!allowed.includes(file.type) && !isSvgExt) {
            setError('Upload a PNG, JPEG, WebP, GIF or SVG image.');
            return;
        }
        if (file.size > maxMb * 1024 * 1024) {
            setError(`Image is too large (max ${maxMb} MB).`);
            return;
        }

        setBusy(true);
        try {
            const fd = new FormData();
            fd.append('file', file);
            const res = await axios.post<{ url?: string | null }>(uploadUrl, fd, {
                headers: { Accept: 'application/json' },
            });
            if (res.data?.url) {
                setSrc(res.data.url);
            }
        } catch (err: unknown) {
            const message =
                axios.isAxiosError(err) && err.response?.data?.errors?.file?.[0]
                    ? String(err.response.data.errors.file[0])
                    : axios.isAxiosError(err) && err.response?.data?.message
                      ? String(err.response.data.message)
                      : 'Upload failed. Please try another image.';
            setError(message);
        } finally {
            setBusy(false);
            if (input.current) input.current.value = '';
        }
    };

    return (
        <div>
            <p className="mb-1.5 text-sm font-medium text-foreground">{label}</p>
            <div
                className={
                    kind === 'logo'
                        ? 'flex h-24 w-24 items-center justify-center overflow-hidden rounded-lg border border-border bg-muted'
                        : 'flex min-h-[7rem] items-center justify-center overflow-hidden rounded-lg border border-border bg-muted'
                }
            >
                {busy ? (
                    <div className="flex flex-col items-center justify-center gap-1.5 p-3 text-xs font-medium text-muted-foreground">
                        <Loader2 className="h-4 w-4 animate-spin text-primary" aria-hidden="true" />
                        <span>Uploading image...</span>
                    </div>
                ) : src ? (
                    <img
                        src={src}
                        alt={alt}
                        className={kind === 'logo' ? 'h-full w-full object-contain' : 'max-h-44 w-full object-cover'}
                    />
                ) : (
                    <span className="p-3 text-xs text-muted-foreground">
                        {kind === 'logo' ? 'No logo' : 'No screenshot'}
                    </span>
                )}
            </div>
            <div className="mt-2">
                <input
                    id={id}
                    ref={input}
                    type="file"
                    accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml,.svg"
                    className="sr-only"
                    onChange={(e) => pick(e.target.files?.[0])}
                />
                <Button type="button" variant="secondary" size="sm" disabled={busy} onClick={() => input.current?.click()}>
                    {busy ? (
                        <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />
                    ) : (
                        <ImagePlus className="h-4 w-4" aria-hidden="true" />
                    )}
                    {busy ? 'Uploading image...' : src ? `Replace ${kind}` : `Upload ${kind}`}
                </Button>
                <p className="mt-1 text-xs text-muted-foreground">PNG, JPEG, WebP, GIF or SVG, max {maxMb} MB.</p>
                <FieldError message={error} />
            </div>
        </div>
    );
}

export function ProductAssetUploader({
    productName,
    logoUrl,
    screenshotUrl,
    logoUploadUrl,
    screenshotUploadUrl,
}: {
    productName: string;
    logoUrl: string | null;
    screenshotUrl: string | null;
    logoUploadUrl: string;
    screenshotUploadUrl: string;
}) {
    return (
        <Card className="mb-6 p-5">
            <h2 className="mb-4 text-sm font-semibold text-foreground">Icon Logo &amp; Screenshot</h2>
            <div className="grid gap-6 sm:grid-cols-[12rem_1fr]">
                <AssetSlot
                    kind="logo"
                    label="Icon Logo"
                    uploadUrl={logoUploadUrl}
                    initialUrl={logoUrl}
                    alt={`${productName} logo`}
                    maxMb={10}
                />
                <AssetSlot
                    kind="screenshot"
                    label="Screenshot"
                    uploadUrl={screenshotUploadUrl}
                    initialUrl={screenshotUrl}
                    alt={`${productName} screenshot`}
                    maxMb={20}
                />
            </div>
        </Card>
    );
}

import { Button } from '@/Components/ui/Button';
import { Card } from '@/Components/ui/Card';
import { FieldError } from '@/Components/ui/Input';
import axios from 'axios';
import { ImagePlus, Loader2, Plus, Trash2 } from 'lucide-react';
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

export interface GalleryImageItem {
    id: number;
    url: string | null;
    alt?: string | null;
}

export function ProductAssetUploader({
    productName,
    logoUrl,
    screenshotUrl,
    logoUploadUrl,
    screenshotUploadUrl,
    images = [],
    galleryUploadUrl,
    deleteImageBaseUrl,
}: {
    productName: string;
    logoUrl: string | null;
    screenshotUrl: string | null;
    logoUploadUrl: string;
    screenshotUploadUrl: string;
    images?: GalleryImageItem[];
    galleryUploadUrl?: string;
    deleteImageBaseUrl?: string;
}) {
    const galleryInput = useRef<HTMLInputElement>(null);
    const [gallery, setGallery] = useState<GalleryImageItem[]>(images);
    const [galleryBusy, setGalleryBusy] = useState(false);
    const [galleryError, setGalleryError] = useState<string | undefined>();

    const uploadGalleryFiles = async (files: FileList | null) => {
        if (!files || files.length === 0 || !galleryUploadUrl) return;
        setGalleryError(undefined);
        setGalleryBusy(true);
        try {
            for (const file of Array.from(files)) {
                const fd = new FormData();
                fd.append('file', file);
                const res = await axios.post<{ id?: number | null; url?: string | null; alt?: string | null }>(galleryUploadUrl, fd, {
                    headers: { Accept: 'application/json' },
                });
                if (res.data?.id && res.data?.url) {
                    setGallery((prev) => [...prev, { id: res.data.id!, url: res.data.url!, alt: res.data.alt }]);
                }
            }
        } catch (err: unknown) {
            const message =
                axios.isAxiosError(err) && err.response?.data?.errors?.file?.[0]
                    ? String(err.response.data.errors.file[0])
                    : axios.isAxiosError(err) && err.response?.data?.message
                      ? String(err.response.data.message)
                      : 'Upload failed. Please try another image.';
            setGalleryError(message);
        } finally {
            setGalleryBusy(false);
            if (galleryInput.current) galleryInput.current.value = '';
        }
    };

    const removeGalleryImage = async (imageId: number) => {
        if (!deleteImageBaseUrl) return;
        setGalleryError(undefined);
        try {
            await axios.delete(`${deleteImageBaseUrl}/${imageId}`, { headers: { Accept: 'application/json' } });
            setGallery((prev) => prev.filter((img) => img.id !== imageId));
        } catch {
            setGalleryError('Could not remove screenshot. Please try again.');
        }
    };

    return (
        <Card className="mb-6 p-5">
            <h2 className="mb-4 text-sm font-semibold text-foreground">Icon Logo &amp; Screenshots</h2>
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
                    label="Primary Screenshot"
                    uploadUrl={screenshotUploadUrl}
                    initialUrl={screenshotUrl}
                    alt={`${productName} screenshot`}
                    maxMb={20}
                />
            </div>

            {galleryUploadUrl && (
                <div className="mt-5 border-t border-border pt-4">
                    <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <p className="text-sm font-medium text-foreground">
                                Screenshot Gallery ({gallery.length} / 8)
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Add extra screenshots to showcase product features, dashboards, and workflows.
                            </p>
                        </div>
                        <div>
                            <input
                                ref={galleryInput}
                                type="file"
                                multiple
                                accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml,.svg"
                                className="sr-only"
                                onChange={(e) => uploadGalleryFiles(e.target.files)}
                            />
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                disabled={galleryBusy || gallery.length >= 8}
                                onClick={() => galleryInput.current?.click()}
                            >
                                {galleryBusy ? (
                                    <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />
                                ) : (
                                    <Plus className="h-4 w-4" aria-hidden="true" />
                                )}
                                {galleryBusy ? 'Uploading...' : 'Add more screenshots'}
                            </Button>
                        </div>
                    </div>

                    {gallery.length > 0 && (
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4">
                            {gallery.map((img, idx) => (
                                <div key={img.id} className="group relative overflow-hidden rounded-lg border border-border bg-muted">
                                    {img.url && (
                                        <img
                                            src={img.url}
                                            alt={img.alt ?? `${productName} screenshot ${idx + 1}`}
                                            className="aspect-[16/10] w-full object-cover"
                                        />
                                    )}
                                    <span className="absolute left-1.5 top-1.5 rounded bg-black/65 px-1.5 py-0.5 text-[10px] font-medium text-white">
                                        {idx === 0 ? 'Primary' : `#${idx + 1}`}
                                    </span>
                                    {deleteImageBaseUrl && (
                                        <button
                                            type="button"
                                            aria-label="Remove screenshot"
                                            onClick={() => removeGalleryImage(img.id)}
                                            className="absolute right-1.5 top-1.5 rounded-full bg-black/70 p-1 text-white opacity-90 transition-opacity hover:bg-destructive"
                                        >
                                            <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                                        </button>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                    <FieldError message={galleryError} />
                </div>
            )}
        </Card>
    );
}

import { Input, Label } from '@/Components/ui/Input';
import axios from 'axios';
import { ImagePlus, Loader2, Video, X } from 'lucide-react';
import { ChangeEvent, useRef, useState } from 'react';

export const FORUM_UPLOAD_URL = '/forum/upload-image';

/**
 * Client-side check of a video link, for instant feedback in the form.
 * The server (App\Domain\Forum\Support\VideoEmbed) makes the real decision.
 */
export function detectVideoProvider(url: string): 'YouTube' | 'Vimeo' | 'Loom' | null {
    let u: URL;
    try {
        u = new URL(url.trim());
    } catch {
        return null;
    }
    if (!/^https?:$/.test(u.protocol)) return null;
    const host = u.hostname.replace(/^(www\.|m\.)/, '').toLowerCase();
    const yt = /^[A-Za-z0-9_-]{11}$/;

    if (['youtube.com', 'youtube-nocookie.com', 'music.youtube.com'].includes(host)) {
        if (u.pathname === '/watch') return yt.test(u.searchParams.get('v') ?? '') ? 'YouTube' : null;
        const m = u.pathname.match(/^\/(embed|shorts|live|v)\/([^/]+)/);
        return m && yt.test(m[2]) ? 'YouTube' : null;
    }
    if (host === 'youtu.be') return yt.test(u.pathname.slice(1)) ? 'YouTube' : null;
    if (host === 'vimeo.com' || host === 'player.vimeo.com') {
        return /^\/(?:video\/)?\d{5,12}(?:\/|$)/.test(u.pathname) ? 'Vimeo' : null;
    }
    if (host === 'loom.com') return /^\/(?:share|embed)\/[a-f0-9]{32}(?:\/|$)/.test(u.pathname) ? 'Loom' : null;
    return null;
}

export async function uploadForumImage(file: File): Promise<string> {
    const fd = new FormData();
    fd.append('file', file);
    const res = await axios.post<{ url: string }>(FORUM_UPLOAD_URL, fd, { headers: { 'Content-Type': 'multipart/form-data' } });
    return res.data.url;
}

function uploadErrorMessage(err: unknown): string {
    const data = (err as { response?: { data?: { message?: string; errors?: { file?: string[] } } } })?.response?.data;
    return data?.errors?.file?.[0] || data?.message || 'Image upload failed.';
}

export function PostMediaFields({
    imageUrl,
    videoUrl,
    onImageChange,
    onVideoChange,
    imageError,
    videoError,
}: {
    imageUrl: string;
    videoUrl: string;
    onImageChange: (url: string) => void;
    onVideoChange: (url: string) => void;
    imageError?: string;
    videoError?: string;
}) {
    const fileRef = useRef<HTMLInputElement>(null);
    const [uploading, setUploading] = useState(false);
    const [uploadError, setUploadError] = useState<string | null>(null);

    const provider = videoUrl.trim() ? detectVideoProvider(videoUrl) : null;
    const videoHint =
        videoError ??
        (videoUrl.trim() === ''
            ? null
            : provider
              ? null
              : 'This link is not a YouTube, Vimeo or Loom video yet.');

    const onPick = async (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (!file) return;
        setUploadError(null);
        setUploading(true);
        try {
            onImageChange(await uploadForumImage(file));
        } catch (err) {
            setUploadError(uploadErrorMessage(err));
        } finally {
            setUploading(false);
            if (fileRef.current) fileRef.current.value = '';
        }
    };

    return (
        <div className="grid gap-4 sm:grid-cols-2">
            <div>
                <Label>Image (optional)</Label>
                <input
                    ref={fileRef}
                    type="file"
                    accept="image/png,image/jpeg,image/webp,image/gif"
                    className="hidden"
                    onChange={onPick}
                    aria-label="Upload image"
                />
                {imageUrl ? (
                    <div className="relative overflow-hidden rounded-lg border border-border bg-muted/40">
                        <img src={imageUrl} alt="Post image preview" className="max-h-48 w-full object-contain" />
                        <button
                            type="button"
                            onClick={() => onImageChange('')}
                            aria-label="Remove image"
                            className="absolute right-2 top-2 inline-flex h-7 w-7 items-center justify-center rounded-full bg-black/70 text-white hover:bg-black"
                        >
                            <X className="h-4 w-4" aria-hidden="true" />
                        </button>
                    </div>
                ) : (
                    <button
                        type="button"
                        disabled={uploading}
                        onClick={() => fileRef.current?.click()}
                        className="flex h-24 w-full flex-col items-center justify-center gap-1 rounded-lg border border-dashed border-border text-sm text-muted-foreground transition-colors hover:border-primary/50 hover:text-foreground disabled:opacity-60"
                    >
                        {uploading ? <Loader2 className="h-5 w-5 animate-spin" aria-hidden="true" /> : <ImagePlus className="h-5 w-5" aria-hidden="true" />}
                        {uploading ? 'Uploading…' : 'Upload an image'}
                        <span className="text-[11px]">PNG, JPG, WebP or GIF, up to 8 MB</span>
                    </button>
                )}
                {(uploadError || imageError) && <p className="mt-1 text-xs text-destructive">{uploadError || imageError}</p>}
            </div>

            <div>
                <Label htmlFor="video_url">Video link (optional)</Label>
                <div className="relative">
                    <Video className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                    <Input
                        id="video_url"
                        type="url"
                        inputMode="url"
                        placeholder="https://youtube.com/watch?v=…"
                        value={videoUrl}
                        onChange={(e) => onVideoChange(e.target.value)}
                        className="pl-9"
                        aria-describedby="video_url_hint"
                    />
                </div>
                <p id="video_url_hint" className={`mt-1 text-xs ${videoHint ? 'text-destructive' : 'text-muted-foreground'}`}>
                    {videoHint ?? (provider ? `${provider} video will be embedded in your post.` : 'YouTube, Vimeo or Loom.')}
                </p>
            </div>
        </div>
    );
}

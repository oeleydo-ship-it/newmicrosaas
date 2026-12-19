import axios from 'axios';
import {
    Bold,
    Code,
    Code2,
    Heading2,
    Heading3,
    ImagePlus,
    Italic,
    Link2,
    List,
    ListOrdered,
    Loader2,
    Minus,
    Quote,
    Redo2,
    RemoveFormatting,
    Strikethrough,
    Underline,
    Undo2,
} from 'lucide-react';
import { ChangeEvent, useEffect, useRef, useState } from 'react';

interface RichTextEditorProps {
    value: string;
    onChange: (html: string) => void;
    uploadUrl?: string;
    placeholder?: string;
    minHeightClass?: string;
    /** 'compact' keeps inline formatting, lists, quote, code and links (for comments). */
    variant?: 'full' | 'compact';
    /** Image upload button (full variant only). */
    allowImages?: boolean;
    /** Add a caption under inserted images, taken from the file name. */
    imageCaptions?: boolean;
    /** Show the raw HTML toggle. */
    allowSource?: boolean;
    id?: string;
    ariaLabel?: string;
    autoFocus?: boolean;
    className?: string;
}

/** Typography for rich text, shared by the editor and wherever the saved HTML is shown. */
export const RICH_TEXT_CLASSES =
    'break-words [&_a]:font-medium [&_a]:text-primary [&_a]:underline [&_blockquote]:my-4 [&_blockquote]:border-l-4 [&_blockquote]:border-primary/40 [&_blockquote]:bg-muted/40 [&_blockquote]:px-4 [&_blockquote]:py-2 [&_blockquote]:italic [&_code]:rounded [&_code]:bg-muted [&_code]:px-1.5 [&_code]:py-0.5 [&_code]:font-mono [&_code]:text-[0.9em] [&_figcaption]:mt-1.5 [&_figcaption]:text-center [&_figcaption]:text-xs [&_figcaption]:text-muted-foreground [&_figure]:my-4 [&_h2]:mt-5 [&_h2]:mb-2 [&_h2]:text-2xl [&_h2]:font-bold [&_h2]:tracking-tight [&_h3]:mt-4 [&_h3]:mb-1.5 [&_h3]:text-lg [&_h3]:font-semibold [&_hr]:my-6 [&_hr]:border-border [&_img]:max-h-[420px] [&_img]:w-full [&_img]:rounded-lg [&_img]:border [&_img]:border-border [&_img]:object-contain [&_li]:my-1 [&_ol]:my-3 [&_ol]:list-decimal [&_ol]:pl-6 [&_p]:my-2.5 [&_pre]:my-3 [&_pre]:overflow-x-auto [&_pre]:rounded-lg [&_pre]:bg-muted [&_pre]:p-3 [&_ul]:my-3 [&_ul]:list-disc [&_ul]:pl-6 [&>*:first-child]:mt-0 [&>*:last-child]:mb-0';

/** True when editor HTML has no readable text and no image (e.g. "<br>" or "<p></p>"). */
export function isRichTextEmpty(html: string): boolean {
    if (/<img\b/i.test(html)) return false;
    return html.replace(/<[^>]*>/g, '').replace(/&nbsp;/g, ' ').trim() === '';
}

function looksLikeHtml(text: string): boolean {
    return /<(p|h[1-6]|ul|ol|li|div|blockquote|strong|em|b|i|u|a|img|figure|pre|table)\b[^>]*>/i.test(text);
}

function escapeHtml(text: string): string {
    return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

function inlineMdToHtml(text: string): string {
    let out = escapeHtml(text);
    out = out.replace(/\[([^\]]+)\]\(([^)]+)\)/g, '<a href="$2">$1</a>');
    out = out.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
    out = out.replace(/\*([^*]+)\*/g, '<em>$1</em>');
    out = out.replace(/`([^`]+)`/g, '<code>$1</code>');
    return out;
}

/** Converts legacy Markdown posts into clean HTML when opening them in the WYSIWYG editor. */
function markdownToHtml(md: string): string {
    const trimmed = md.trim();
    if (!trimmed) return '';
    if (looksLikeHtml(trimmed)) return trimmed;

    return trimmed
        .replace(/\r\n/g, '\n')
        .split(/\n{2,}/)
        .map((raw) => {
            const block = raw.trim();
            if (!block) return '';
            if (block.startsWith('### ')) return `<h3>${inlineMdToHtml(block.slice(4))}</h3>`;
            if (block.startsWith('## ')) return `<h2>${inlineMdToHtml(block.slice(3))}</h2>`;
            if (block.startsWith('# ')) return `<h2>${inlineMdToHtml(block.slice(2))}</h2>`;
            const img = block.match(/^!\[([^\]]*)\]\(([^)]+)\)$/);
            if (img) {
                const alt = escapeHtml(img[1].trim());
                const src = escapeHtml(img[2].trim());
                return `<figure><img src="${src}" alt="${alt}" />${alt ? `<figcaption>${alt}</figcaption>` : ''}</figure>`;
            }
            if (block.startsWith('> ')) {
                return `<blockquote><p>${inlineMdToHtml(block.replace(/^>\s?/gm, ''))}</p></blockquote>`;
            }
            const lines = block.split('\n').map((l) => l.trim());
            if (lines.every((l) => /^[-*]\s+/.test(l))) {
                return `<ul>${lines.map((l) => `<li>${inlineMdToHtml(l.replace(/^[-*]\s+/, ''))}</li>`).join('')}</ul>`;
            }
            if (lines.every((l) => /^\d+\.\s+/.test(l))) {
                return `<ol>${lines.map((l) => `<li>${inlineMdToHtml(l.replace(/^\d+\.\s+/, ''))}</li>`).join('')}</ol>`;
            }
            return `<p>${inlineMdToHtml(block).replace(/\n/g, '<br />')}</p>`;
        })
        .filter(Boolean)
        .join('\n');
}

export function RichTextEditor({
    value,
    onChange,
    uploadUrl = '/admin/blog/upload-image',
    placeholder = 'Write your article here...',
    minHeightClass = 'min-h-[380px]',
    variant = 'full',
    allowImages = true,
    imageCaptions = true,
    allowSource = true,
    id,
    ariaLabel,
    autoFocus = false,
    className = '',
}: RichTextEditorProps) {
    const full = variant === 'full';
    const showImages = full && allowImages;
    const editorRef = useRef<HTMLDivElement>(null);
    const fileInputRef = useRef<HTMLInputElement>(null);
    const [sourceMode, setSourceMode] = useState(false);
    const [uploading, setUploading] = useState(false);
    const [uploadError, setUploadError] = useState<string | null>(null);
    const initializedRef = useRef(false);

    useEffect(() => {
        if (!editorRef.current || sourceMode) return;
        const html = markdownToHtml(value);
        if (!initializedRef.current) {
            editorRef.current.innerHTML = html;
            initializedRef.current = true;
            if (html !== value && html !== '') {
                onChange(html);
            }
            return;
        }
        if (document.activeElement !== editorRef.current && editorRef.current.innerHTML !== html) {
            editorRef.current.innerHTML = html;
        }
    }, [value, sourceMode, onChange]);

    useEffect(() => {
        if (autoFocus) editorRef.current?.focus();
        // Only on mount.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const syncFromDom = () => {
        if (!editorRef.current) return;
        onChange(editorRef.current.innerHTML);
    };

    const exec = (command: string, commandValue?: string) => {
        if (sourceMode || !editorRef.current) return;
        editorRef.current.focus();
        document.execCommand(command, false, commandValue);
        syncFromDom();
    };

    const insertLink = () => {
        if (sourceMode || !editorRef.current) return;
        const url = window.prompt('Enter URL (e.g. https://... or /products/slug):', 'https://');
        if (!url || !url.trim()) return;
        const clean = url.trim();
        if (!clean.startsWith('/') && !/^https?:\/\//i.test(clean) && !clean.startsWith('mailto:')) {
            window.alert('URL must start with https://, http://, or /');
            return;
        }
        exec('createLink', clean);
    };

    const insertInlineCode = () => {
        if (sourceMode || !editorRef.current) return;
        const sel = window.getSelection();
        const text = sel?.toString() || 'code';
        exec('insertHTML', `<code>${escapeHtml(text)}</code>`);
    };

    const onImagePick = async (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (!file) return;
        setUploadError(null);
        setUploading(true);
        const fd = new FormData();
        fd.append('file', file);
        try {
            const res = await axios.post<{ url: string }>(uploadUrl, fd, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            const alt = escapeHtml(file.name.replace(/\.[^.]+$/, '').replace(/[-_]+/g, ' ').trim() || 'Article image');
            const caption = imageCaptions ? `<figcaption>${alt}</figcaption>` : '';
            const imgHtml = `<figure><img src="${escapeHtml(res.data.url)}" alt="${alt}" />${caption}</figure><p><br /></p>`;
            if (sourceMode) {
                onChange((value || '') + '\n' + imgHtml);
            } else {
                exec('insertHTML', imgHtml);
            }
        } catch (err: unknown) {
            const msg =
                (err as { response?: { data?: { message?: string; errors?: { file?: string[] } } } })?.response?.data?.errors?.file?.[0] ||
                (err as { response?: { data?: { message?: string } } })?.response?.data?.message ||
                'Image upload failed.';
            setUploadError(msg);
        } finally {
            setUploading(false);
            if (fileInputRef.current) fileInputRef.current.value = '';
        }
    };

    const btn =
        'inline-flex h-8 w-8 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:opacity-40';
    const sep = <span className="mx-1 h-5 w-px bg-border" />;

    return (
        <div className={`overflow-hidden rounded-lg border border-border bg-surface ${className}`}>
            {/* Toolbar */}
            <div
                role="toolbar"
                aria-label="Formatting"
                className={`flex flex-wrap items-center gap-0.5 border-b border-border bg-muted/30 px-2 ${full ? 'py-1.5' : 'py-1'}`}
            >
                {full && (
                    <>
                        <button type="button" title="Heading 2" disabled={sourceMode} onClick={() => exec('formatBlock', 'H2')} className={btn}>
                            <Heading2 className="h-4 w-4" />
                        </button>
                        <button type="button" title="Heading 3" disabled={sourceMode} onClick={() => exec('formatBlock', 'H3')} className={btn}>
                            <Heading3 className="h-4 w-4" />
                        </button>
                        <button
                            type="button"
                            title="Paragraph"
                            disabled={sourceMode}
                            onClick={() => exec('formatBlock', 'P')}
                            className="inline-flex h-8 items-center justify-center rounded-md px-2 text-xs font-semibold text-muted-foreground hover:bg-muted hover:text-foreground disabled:opacity-40"
                        >
                            P
                        </button>
                        {sep}
                    </>
                )}

                <button type="button" title="Bold (Ctrl+B)" aria-label="Bold" disabled={sourceMode} onClick={() => exec('bold')} className={btn}>
                    <Bold className="h-4 w-4" />
                </button>
                <button type="button" title="Italic (Ctrl+I)" aria-label="Italic" disabled={sourceMode} onClick={() => exec('italic')} className={btn}>
                    <Italic className="h-4 w-4" />
                </button>
                {full && (
                    <button type="button" title="Underline (Ctrl+U)" aria-label="Underline" disabled={sourceMode} onClick={() => exec('underline')} className={btn}>
                        <Underline className="h-4 w-4" />
                    </button>
                )}
                <button type="button" title="Strikethrough" aria-label="Strikethrough" disabled={sourceMode} onClick={() => exec('strikeThrough')} className={btn}>
                    <Strikethrough className="h-4 w-4" />
                </button>

                {sep}

                <button type="button" title="Bulleted list" aria-label="Bulleted list" disabled={sourceMode} onClick={() => exec('insertUnorderedList')} className={btn}>
                    <List className="h-4 w-4" />
                </button>
                <button type="button" title="Numbered list" aria-label="Numbered list" disabled={sourceMode} onClick={() => exec('insertOrderedList')} className={btn}>
                    <ListOrdered className="h-4 w-4" />
                </button>
                <button type="button" title="Blockquote" aria-label="Quote" disabled={sourceMode} onClick={() => exec('formatBlock', 'BLOCKQUOTE')} className={btn}>
                    <Quote className="h-4 w-4" />
                </button>
                <button type="button" title="Inline code" aria-label="Inline code" disabled={sourceMode} onClick={insertInlineCode} className={btn}>
                    <Code className="h-4 w-4" />
                </button>
                {full && (
                    <button type="button" title="Divider" aria-label="Divider" disabled={sourceMode} onClick={() => exec('insertHorizontalRule')} className={btn}>
                        <Minus className="h-4 w-4" />
                    </button>
                )}

                {sep}

                <button type="button" title="Insert link" aria-label="Insert link" disabled={sourceMode} onClick={insertLink} className={btn}>
                    <Link2 className="h-4 w-4" />
                </button>

                {showImages && (
                    <>
                        <input
                            ref={fileInputRef}
                            type="file"
                            accept={
                                allowSource
                                    ? 'image/png,image/jpeg,image/webp,image/gif,image/svg+xml,.svg'
                                    : 'image/png,image/jpeg,image/webp,image/gif'
                            }
                            className="hidden"
                            onChange={onImagePick}
                        />
                        <button
                            type="button"
                            title="Upload & insert image"
                            disabled={uploading}
                            onClick={() => fileInputRef.current?.click()}
                            className="inline-flex h-8 items-center gap-1 rounded-md px-2 text-xs font-medium text-primary hover:bg-primary/10 disabled:opacity-60"
                        >
                            {uploading ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <ImagePlus className="h-4 w-4" />}
                            <span className="hidden sm:inline">{uploading ? 'Uploading...' : 'Image'}</span>
                        </button>
                    </>
                )}

                {full && (
                    <>
                        {sep}
                        <button type="button" title="Undo" aria-label="Undo" disabled={sourceMode} onClick={() => exec('undo')} className={btn}>
                            <Undo2 className="h-4 w-4" />
                        </button>
                        <button type="button" title="Redo" aria-label="Redo" disabled={sourceMode} onClick={() => exec('redo')} className={btn}>
                            <Redo2 className="h-4 w-4" />
                        </button>
                        <button type="button" title="Clear formatting" aria-label="Clear formatting" disabled={sourceMode} onClick={() => exec('removeFormat')} className={btn}>
                            <RemoveFormatting className="h-4 w-4" />
                        </button>
                    </>
                )}

                {allowSource && (
                    <button
                        type="button"
                        onClick={() => {
                            if (!sourceMode) {
                                syncFromDom();
                            } else {
                                initializedRef.current = false;
                            }
                            setSourceMode((v) => !v);
                        }}
                        className={`ml-auto inline-flex h-8 items-center gap-1 rounded-md px-2.5 text-xs font-medium transition-colors ${
                            sourceMode ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                        }`}
                    >
                        <Code2 className="h-3.5 w-3.5" />
                        {sourceMode ? 'Visual' : 'HTML'}
                    </button>
                )}
            </div>

            {uploadError && (
                <div className="border-b border-border bg-destructive/10 px-3 py-1.5 text-xs font-medium text-destructive">
                    {uploadError}
                </div>
            )}

            {sourceMode ? (
                <textarea
                    value={value}
                    onChange={(e) => onChange(e.target.value)}
                    rows={18}
                    className={`w-full resize-y bg-background p-4 font-mono text-xs leading-relaxed text-foreground focus:outline-none ${minHeightClass}`}
                />
            ) : (
                <div
                    ref={editorRef}
                    id={id}
                    role="textbox"
                    aria-multiline="true"
                    aria-label={ariaLabel ?? placeholder}
                    contentEditable
                    suppressContentEditableWarning
                    onInput={syncFromDom}
                    onBlur={syncFromDom}
                    data-placeholder={placeholder}
                    className={`${minHeightClass} max-h-[680px] overflow-y-auto ${full ? 'px-5 py-4 text-[15px] leading-7' : 'px-4 py-3 text-sm leading-6'} text-foreground focus:outline-none [&:empty:before]:pointer-events-none [&:empty:before]:text-muted-foreground [&:empty:before]:content-[attr(data-placeholder)] ${RICH_TEXT_CLASSES}`}
                />
            )}
        </div>
    );
}

import { isRichTextEmpty } from '@/Components/content/RichTextEditor';
import { ForumVideo, PostVideo, RichContent } from '@/Pages/Forum/partials/ForumChrome';
import { detectVideoProvider } from '@/Pages/Forum/partials/PostMediaFields';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...rest }: { href: string; children: ReactNode }) => (
        <a href={href} {...rest}>
            {children}
        </a>
    ),
    usePage: () => ({ props: {} }),
    router: { visit: vi.fn() },
}));

describe('detectVideoProvider (form hint; the server decides)', () => {
    it.each([
        ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'YouTube'],
        ['https://youtu.be/dQw4w9WgXcQ?si=x', 'YouTube'],
        ['https://youtube.com/shorts/dQw4w9WgXcQ', 'YouTube'],
        ['https://vimeo.com/76979871', 'Vimeo'],
        ['https://www.loom.com/share/0123456789abcdef0123456789abcdef', 'Loom'],
    ])('recognises %s', (url, provider) => {
        expect(detectVideoProvider(url)).toBe(provider);
    });

    it.each([
        'not a url',
        'javascript:alert(1)',
        'https://youtube.com.evil.test/watch?v=dQw4w9WgXcQ',
        'https://youtu.be/short',
        'https://vimeo.com/channels/staffpicks',
        'https://example.com/video.mp4',
    ])('rejects %s', (url) => {
        expect(detectVideoProvider(url)).toBeNull();
    });
});

describe('isRichTextEmpty', () => {
    it('treats editor leftovers as empty', () => {
        expect(isRichTextEmpty('')).toBe(true);
        expect(isRichTextEmpty('<br>')).toBe(true);
        expect(isRichTextEmpty('<p>&nbsp;</p><ul><li></li></ul>')).toBe(true);
    });

    it('counts text and images as content', () => {
        expect(isRichTextEmpty('<p>hi</p>')).toBe(false);
        expect(isRichTextEmpty('<figure><img src="/media/forum/img-0123456789abcdef.webp"></figure>')).toBe(false);
    });
});

const video: ForumVideo = {
    provider: 'youtube',
    id: 'dQw4w9WgXcQ',
    embed_url: 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0',
    thumbnail_url: 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg',
    watch_url: 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
};

describe('PostVideo', () => {
    it('shows a thumbnail first and loads the player only when clicked', async () => {
        const { container } = render(<PostVideo video={video} title="My demo" />);

        expect(container.querySelector('iframe')).toBeNull();
        await userEvent.click(screen.getByRole('button', { name: /play youtube video: my demo/i }));

        const iframe = container.querySelector('iframe');
        expect(iframe).not.toBeNull();
        expect(iframe!.getAttribute('src')).toBe('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0&autoplay=1');
        expect(iframe!.getAttribute('title')).toBe('YouTube video: My demo');
    });

    it('embeds straight away on the post page', () => {
        const { container } = render(<PostVideo video={{ ...video, provider: 'vimeo', thumbnail_url: null, embed_url: 'https://player.vimeo.com/video/76979871?dnt=1' }} title="t" clickToPlay={false} />);
        expect(container.querySelector('iframe')?.getAttribute('src')).toBe('https://player.vimeo.com/video/76979871?dnt=1');
    });
});

describe('RichContent', () => {
    it('renders the server-sanitized HTML', () => {
        render(<RichContent html="<p>Hello <strong>world</strong></p>" />);
        expect(screen.getByText('world').tagName).toBe('STRONG');
    });
});

/** "/blog?page=2" for "https://example.com/blog?page=2"; the input unchanged when it is not a URL. */
export const pathOf = (url: string): string => {
    try {
        const u = new URL(url);
        return u.pathname + u.search;
    } catch {
        return url;
    }
};

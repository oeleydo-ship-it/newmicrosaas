export interface NavItem {
    label: string;
    href: string;
}

/** Primary navigation matching the editorial launch layout. */
export const primaryNav: NavItem[] = [
    { label: 'Products', href: '/discover' },
    { label: 'Launch', href: '/launches' },
    { label: 'Deals', href: '/deals' },
    { label: 'Blog', href: '/blog' },
    { label: 'Community', href: '/forum' },
];

/** "Tools" dropdown in the top navigation (free public tools). */
export const toolsNav: (NavItem & { description: string })[] = [
    { label: 'Uptime Checker', href: '/tools/uptime-checker', description: 'Is a website up or down?' },
    { label: 'SEO Checker', href: '/tools/seo-checker', description: 'Audit on-page SEO with a score' },
    { label: 'Site Scan', href: '/tools/site-scan', description: 'Scan your whole website and keep the report' },
    { label: 'UTM Builder', href: '/tools/utm-builder', description: 'Tag campaign links with UTM parameters' },
    { label: 'Contrast Checker', href: '/tools/contrast-checker', description: 'WCAG AA/AAA colour contrast' },
];

export const searchHref = '/search';
export const submitHref = '/submit';

export const footerGroups: { title: string; links: NavItem[] }[] = [
    {
        title: 'Explore',
        links: [
            { label: 'Discover', href: '/discover' },
            { label: 'Launches', href: '/launches' },
            { label: 'Categories', href: '/categories' },
            { label: 'Alternatives', href: '/alternatives' },
            { label: 'Deals & Perks', href: '/deals' },
            { label: 'Collections', href: '/collections' },
        ],
    },
    {
        title: 'Community',
        links: [
            { label: 'Blog', href: '/blog' },
            { label: 'Forum', href: '/forum' },
            { label: 'Submit a product', href: '/submit' },
            { label: 'Search', href: '/search' },
        ],
    },
    {
        title: 'Free tools',
        links: [
            { label: 'Uptime Checker', href: '/tools/uptime-checker' },
            { label: 'SEO Checker', href: '/tools/seo-checker' },
            { label: 'Site Scan', href: '/tools/site-scan' },
            { label: 'UTM Builder', href: '/tools/utm-builder' },
            { label: 'All tools', href: '/tools' },
        ],
    },
    {
        title: 'Company',
        links: [
            { label: 'About', href: '/about' },
            { label: 'Pricing', href: '/pricing' },
            { label: 'Contact', href: '/contact' },
        ],
    },
    {
        title: 'Legal',
        links: [
            { label: 'Privacy', href: '/privacy' },
            { label: 'Terms', href: '/terms' },
        ],
    },
];

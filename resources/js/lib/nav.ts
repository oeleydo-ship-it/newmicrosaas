export interface NavItem {
    label: string;
    href: string;
}

/** Primary navigation (spec §5.1). Targets are added by later tasks. */
export const primaryNav: NavItem[] = [
    { label: 'Discover', href: '/discover' },
    { label: 'Launches', href: '/launches' },
    { label: 'Categories', href: '/categories' },
    { label: 'Alternatives', href: '/alternatives' },
    { label: 'Collections', href: '/collections' },
    { label: 'Forum', href: '/forum' },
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
            { label: 'Collections', href: '/collections' },
        ],
    },
    {
        title: 'Community',
        links: [
            { label: 'Forum', href: '/forum' },
            { label: 'Submit a product', href: '/submit' },
            { label: 'Search', href: '/search' },
        ],
    },
    {
        title: 'Company',
        links: [
            { label: 'About', href: '/about' },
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

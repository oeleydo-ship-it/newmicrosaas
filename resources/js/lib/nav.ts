export interface NavItem {
    label: string;
    href: string;
}

/** Primary navigation matching the editorial launch layout. */
export const primaryNav: NavItem[] = [
    { label: 'Products', href: '/discover' },
    { label: 'Launch', href: '/launches' },
    { label: 'Community', href: '/forum' },
    { label: 'Newsletter', href: '/#newsletter' },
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

export interface FounderBadgeDef {
    key: string;
    label: string;
    className: string;
}

export const FOUNDER_BADGES: FounderBadgeDef[] = [
    {
        key: 'beta_testers',
        label: 'Looking for Beta Testers',
        className: 'border-blue-500/30 bg-blue-500/10 text-blue-700 dark:text-blue-300',
    },
    {
        key: 'roast_landing',
        label: 'Roast My Landing Page',
        className: 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300',
    },
    {
        key: 'open_affiliates',
        label: 'Open to Affiliates',
        className: 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    },
    {
        key: 'open_acquisition',
        label: 'Open to Acquisition Offers',
        className: 'border-purple-500/30 bg-purple-500/10 text-purple-700 dark:text-purple-300',
    },
];

export const FOUNDER_BADGE_MAP: Record<string, FounderBadgeDef> = Object.fromEntries(
    FOUNDER_BADGES.map((b) => [b.key, b]),
);

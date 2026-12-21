import { describe, expect, it } from 'vitest';
import { daysBetween, duration, inZone, money, shiftMonth, wallTime } from '@/Components/blog/BlogAdmin';

describe('blog admin helpers', () => {
    it('moves between months across a year', () => {
        expect(shiftMonth('2026-12', 1)).toBe('2027-01');
        expect(shiftMonth('2026-01', -1)).toBe('2025-12');
    });

    it('lists every calendar day once, also when the clocks change', () => {
        const days = daysBetween('2026-03-23', '2026-04-05');
        expect(days).toHaveLength(14);
        expect(new Set(days).size).toBe(14);
    });

    it('shows times in the timezone of the blog', () => {
        expect(inZone('2026-12-21T22:30:00Z', 'Asia/Dubai')).toContain('02:30');
        expect(inZone('2026-12-21T22:30:00Z', 'Asia/Dubai')).toContain('22 Dec');
        expect(wallTime('2026-12-22T09:00')).toBe('22 Dec, 09:00');
        expect(inZone(null, 'UTC')).toBe('');
    });

    it('keeps small amounts readable', () => {
        expect(money(0)).toBe('$0.00');
        expect(money(0.0123)).toBe('$0.0123');
        expect(money(12.5)).toBe('$12.50');
        expect(money(null)).toBe('–');
        expect(duration(45)).toBe('45 s');
        expect(duration(300)).toBe('5 min');
    });
});

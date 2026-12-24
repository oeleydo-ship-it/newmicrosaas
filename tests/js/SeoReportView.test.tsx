import { SeoReport, SeoReportView } from '@/Components/tools/SeoReportView';
import { formatDateTime } from '@/lib/format';
import { withSiteName } from '@/lib/siteTitle';
import { pathOf } from '@/lib/urlPath';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';

const report: SeoReport = {
    url: 'https://acme.test/',
    score: 72,
    response_ms: 120,
    summary: { title: '<b>Acme</b>', description: null, h1: 'Acme', words: 10, images: 0, status_code: 200, html_kb: 12 },
    checks: [
        { id: 'title', group: 'Content', label: 'Title tag', status: 'pass', detail: 'Good length.' },
        { id: 'h1', group: 'Content', label: 'H1 heading', status: 'fail', detail: 'No <h1>.' },
        { id: 'canonical', group: 'Indexing', label: 'Canonical URL', status: 'warn', detail: 'None.' },
        { id: 'old', label: 'Saved before sections existed', status: 'pass', detail: 'Ok.' },
    ],
    rendering: { level: 'rendered', words: 0, signals: [], message: 'We opened it in a browser.' },
};

describe('SeoReportView', () => {
    it('groups checks by section with problems first, and shows page text as text', () => {
        render(<SeoReportView report={report} />);

        expect(screen.getAllByRole('heading', { level: 3 }).map((h) => h.textContent)).toEqual(['Indexing', 'Content', 'Technical']);
        const text = document.body.textContent ?? '';
        expect(text.indexOf('H1 heading')).toBeLessThan(text.indexOf('Title tag'));
        expect(screen.getByText('<b>Acme</b>')).toBeTruthy();
        expect(screen.getByText('Checked in a real browser')).toBeTruthy();
        expect(screen.getByText('1 failed')).toBeTruthy();
    });

    it('can show only the problems', async () => {
        render(<SeoReportView report={report} />);
        await userEvent.click(screen.getByLabelText('Only show problems'));

        expect(screen.queryByText('Title tag')).toBeNull();
        expect(screen.getByText('H1 heading')).toBeTruthy();
    });
});

describe('helpers', () => {
    it('adds the site name once, whatever its spelling', () => {
        expect(withSiteName('New Micro Saas — Tools', 'NewMicroSaaS')).toBe('New Micro Saas — Tools');
        expect(withSiteName('Pricing', 'NewMicroSaaS')).toBe('Pricing — NewMicroSaaS');
        expect(withSiteName('', 'NewMicroSaaS')).toBe('NewMicroSaaS');
        // Left out when the title would pass 60 characters; "&amp;" counts as one.
        expect(withSiteName('a'.repeat(45), 'NewMicroSaaS')).toBe(`${'a'.repeat(45)} — NewMicroSaaS`);
        expect(withSiteName('a'.repeat(46), 'NewMicroSaaS')).toBe('a'.repeat(46));
        expect(withSiteName(`${'a'.repeat(44)}&amp;`, 'NewMicroSaaS')).toBe(`${'a'.repeat(44)}&amp; — NewMicroSaaS`);
    });

    it('writes times the same way on the server and in every browser timezone', () => {
        expect(formatDateTime('2026-12-21T07:37:57Z').replace(/\s/g, ' ')).toBe('Dec 21, 2026, 7:37 AM UTC');
        expect(formatDateTime(null)).toBe('');
    });

    it('shortens addresses to their path', () => {
        expect(pathOf('https://acme.test/blog?page=2')).toBe('/blog?page=2');
        expect(pathOf('nope')).toBe('nope');
    });
});

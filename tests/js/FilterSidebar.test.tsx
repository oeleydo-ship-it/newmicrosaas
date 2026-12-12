import { FilterSidebar } from '@/Components/domain/FilterSidebar';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const get = vi.fn();
vi.mock('@inertiajs/react', () => ({ router: { get: (...a: unknown[]) => get(...a) } }));

const options = { pricing: ['free', 'paid'], types: ['saas', 'ai_tool'], sorts: ['recent', 'popular'] };
const categories = [{ name: 'Writing', slug: 'writing' }];

beforeEach(() => get.mockReset());

describe('FilterSidebar', () => {
    it('renders labelled controls with the current filters selected', () => {
        render(<FilterSidebar action="/products" filters={{ q: 'mail', pricing: 'free' }} sort="popular" options={options} categories={categories} />);

        expect(screen.getByRole('search', { name: 'Filter products' })).toBeInTheDocument();
        expect(screen.getByLabelText('Search')).toHaveValue('mail');
        expect(screen.getByLabelText('Pricing')).toHaveValue('free');
        expect(screen.getByLabelText('Sort by')).toHaveValue('popular');
        expect(screen.getByRole('option', { name: 'Writing' })).toBeInTheDocument();
    });

    it('does not navigate on change (only on Apply)', async () => {
        render(<FilterSidebar action="/products" filters={{}} sort="recent" options={options} categories={categories} />);

        await userEvent.selectOptions(screen.getByLabelText('Pricing'), 'paid');
        expect(get).not.toHaveBeenCalled();

        await userEvent.click(screen.getByRole('button', { name: 'Apply' }));
        expect(get).toHaveBeenCalledWith('/products', { pricing: 'paid' }, expect.any(Object));
    });

    it('omits empty values and the default sort from the query', async () => {
        render(<FilterSidebar action="/products" filters={{ tag: 'ai' }} sort="recent" options={options} />);

        await userEvent.click(screen.getByRole('button', { name: 'Apply' }));

        expect(get).toHaveBeenCalledWith('/products', { tag: 'ai' }, expect.any(Object));
    });

    it('hides the category select when categories are not provided and Clear resets', async () => {
        render(<FilterSidebar action="/categories/writing" filters={{ pricing: 'free' }} sort="recent" options={options} showSearch={false} />);

        expect(screen.queryByLabelText('Category')).not.toBeInTheDocument();
        expect(screen.queryByLabelText('Search')).not.toBeInTheDocument();

        await userEvent.click(screen.getByRole('button', { name: 'Clear' }));
        expect(get).toHaveBeenCalledWith('/categories/writing', {});
    });
});

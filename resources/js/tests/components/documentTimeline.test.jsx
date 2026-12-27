import React from 'react';
import { describe, it, expect, vi, afterEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import DocumentTimeline, { groupByMonth } from '../../components/timeline/DocumentTimeline.jsx';

const TYPES = {
    quote: { color: '#007bff', bg: '#e8f0fe', icon: 'fas fa-file-alt' },
    order: { color: '#fd7e14', bg: '#fff3e0', icon: 'fas fa-shopping-cart' },
};
const ITEMS = [
    { id: 1, type: 'quote', code: 'DV-1', label: 'Capot', statu: 1, date: '2026-03-10', url: '/quotes/1' },
    { id: 2, type: 'order', code: 'CM-1', label: 'Capot', statu: 2, date: '2026-03-02', url: '/orders/1' },
    { id: 3, type: 'quote', code: 'DV-2', label: null,    statu: 9, date: null,         url: '/quotes/2' },
];

const setup = () => render(
    <DocumentTimeline
        endpoint="/timeline"
        types={['quote', 'order']}
        typeConfig={TYPES}
        typeLabel={t => ({ quote: 'Devis', order: 'Commande' })[t]}
        statusOf={item => ({ label: `S${item.statu}`, badge: 'text-bg-info' })}
        texts={{ empty: 'Rien', unknownDate: 'Sans date' }}
    />
);

afterEach(() => vi.restoreAllMocks());

describe('DocumentTimeline', () => {
    it('regroupe par mois, dans l\'ordre reçu', () => {
        const grouped = groupByMonth(ITEMS);
        expect(grouped.map(e => e.type === 'separator' ? e.month : e.item.id)).toEqual(['2026-03', 1, 2, 'unknown', 3]);
    });

    it('affiche les documents, et filtre par type avec les pastilles', async () => {
        vi.spyOn(global, 'fetch').mockResolvedValue({ ok: true, json: async () => ITEMS });
        setup();
        await waitFor(() => expect(screen.getByText('DV-1')).toBeTruthy());

        expect(screen.getByText('Devis (2)')).toBeTruthy();
        expect(screen.getByText('Commande (1)')).toBeTruthy();
        expect(screen.getByText('Sans date')).toBeTruthy();
        expect(screen.getByText('S2').className).toBe('badge text-bg-info');

        fireEvent.click(screen.getByText('Devis (2)'));
        expect(screen.queryByText('DV-1')).toBeNull();
        expect(screen.getByText('CM-1')).toBeTruthy();

        fireEvent.click(screen.getByText('Commande (1)'));
        expect(screen.getByText('Rien')).toBeTruthy();
    });

    it("affiche l'erreur de chargement", async () => {
        vi.spyOn(global, 'fetch').mockResolvedValue({ ok: false, statusText: 'Forbidden' });
        setup();
        await waitFor(() => expect(screen.getByText('Forbidden')).toBeTruthy());
    });
});

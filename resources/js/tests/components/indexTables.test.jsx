import React from 'react';
import { describe, it, expect, vi, afterEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import TasksIndex from '../../components/TasksIndex.jsx';
import ProformasIndex from '../../components/ProformasIndex.jsx';

// Les deux écrans passent par le DataTable commun (rendu tableau sur PC).
const desktop = () => {
    window.matchMedia = q => ({ matches: false, media: q, addEventListener() {}, removeEventListener() {}, addListener() {}, removeListener() {} });
};

afterEach(() => { vi.restoreAllMocks(); delete window.matchMedia; localStorage.clear(); });

describe('TasksIndex', () => {
    const tasks = [
        { id: 7, label: 'Pliage', type: 1, status_id: 1, status: { title: 'Open' }, order_lines_id: 3,
          order_lines: { orders_id: 2, qty: 2, label: 'Capot', order: { code: 'CM-2' } }, qty: 1,
          methods_services_id: 5, service: { label: 'PLI', color: '#ff0000' }, formatted_end_date: '2000-01-01', resources: [] },
        { id: 8, label: 'Laser', type: 1, status_id: 2, status: { title: 'Finished' }, order_lines_id: 4,
          order_lines: { orders_id: 2, qty: 1, label: 'Patte', order: { code: 'CM-2' } }, qty: 1,
          formatted_end_date: 'NULL', resources: [] },
    ];

    it('affiche les tâches, leurs couleurs et filtre par statut', () => {
        desktop();
        render(<TasksIndex tasks={tasks} services={[]} resources={[]} statuses={[{ id: 1, title: 'Open' }, { id: 2, title: 'Finished' }]}
                           defaultStatusIds={[1, 2]} trans={{ no_data_trans_key: 'Aucune tâche' }} />);
        const rowOf = text => [...document.querySelectorAll('tbody tr')].find(tr => tr.textContent.includes(text));
        const row = rowOf('Pliage');
        expect(row.cells[row.cells.length - 1].className).toBe('bg-danger color-palette');
        expect(screen.getByText('PLI').closest('td').style.backgroundColor).toBe('rgb(255, 0, 0)');
        // Sans date de fin : pas de couleur d'échéance
        expect(rowOf('Laser').cells[row.cells.length - 1].className).toBe('color-palette');

        fireEvent.click(screen.getByRole('button', { name: 'Finished' }));
        expect(rowOf('Laser')).toBeUndefined();
        expect(rowOf('Pliage')).toBeTruthy();
    });
});

describe('ProformasIndex', () => {
    it('liste les proformas et envoie le filtre de statut', async () => {
        desktop();
        const fetchMock = vi.spyOn(global, 'fetch').mockResolvedValue({
            json: async () => ({
                data: [{ id: 1, code: 'PF-1', label: 'Essai', statu: 2, created_at: '01/03/2026', companie: { label: 'Acme' },
                         contact: null, invoice_lines_count: 2, total_amount: 150, url: '/proformas/1', url_pdf: '/pdf/1' }],
                meta: { total: 1, current_page: 1, last_page: 1 },
            }),
        });
        render(<ProformasIndex endpoints={{ list: '/proformas/json', request: '/proformas/new' }} trans={{}} />);
        await waitFor(() => expect(screen.getByText('PF-1')).toBeTruthy());
        expect(screen.getAllByText('Envoyée').some(el => el.className === 'badge text-bg-primary')).toBe(true);
        expect(screen.getByTitle('PDF').getAttribute('href')).toBe('/pdf/1');

        fireEvent.click(screen.getByRole('button', { name: 'Brouillon' }));
        await waitFor(() => expect(fetchMock.mock.calls.at(-1)[0]).toContain('statuses%5B%5D=1'));
    });
});

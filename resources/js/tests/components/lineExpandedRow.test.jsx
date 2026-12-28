import React from 'react';
import { describe, it, expect, vi, afterEach } from 'vitest';
import { render, screen, waitFor, fireEvent } from '@testing-library/react';
import LineExpandedRow from '../../components/lines/LineExpandedRow.jsx';
import ExpandToggle from '../../components/lines/ExpandToggle.jsx';

afterEach(() => { vi.restoreAllMocks(); });

const payload = {
    detail: { internal_comment: 'Alu 2017', external_comment: 'Certificat 3.1', material: 'S355', thickness: 20, finishing: null },
    files: [{ id: 7, name: 'plan.pdf', extension: 'PDF', view_url: '/files/7/raw' }],
    tasks: [
        { id: 1, ordre: 10, label: 'Fraisage', group: 'operations', service: { label: 'Fraisage', color: '#f00' }, total_time: 1.5, qty: 1, part_cost: '90,00 €' },
        { id: 2, ordre: 20, label: 'Tôle', group: 'materials', service: { label: 'Matière', color: '#00f' }, total_time: 0, qty: 0.5, part_cost: '36,80 €' },
    ],
    part_totals: { cost: '126,80 €', price: '150,00 €' },
    task_url: '/tasks/manage',
};

function renderRow() {
    return render(<table><tbody><LineExpandedRow line={{ id: 42 }} colSpan={15} endpoint="/lines/__ID__/tasks" /></tbody></table>);
}

describe('LineExpandedRow', () => {
    it('charge la ligne visée et affiche note interne puis note client, matière, fichiers et gamme', async () => {
        const fetchMock = vi.spyOn(global, 'fetch').mockResolvedValue({ ok: true, json: async () => payload });
        const { container } = renderRow();

        expect(fetchMock).toHaveBeenCalledWith('/lines/42/tasks', expect.anything());
        await screen.findByText('Alu 2017');

        const text = container.textContent;
        expect(text.indexOf('Note interne')).toBeLessThan(text.indexOf('Note client'));
        expect(screen.getByText('Certificat 3.1')).toBeTruthy();
        expect(screen.getByText('S355 · ép. 20')).toBeTruthy();
        expect(screen.getByText('plan.pdf').closest('a').getAttribute('href')).toBe('/files/7/raw');
        expect(screen.getByText('Fraisage', { selector: '.fw-semibold' })).toBeTruthy();
        expect(screen.getByText('126,80 €')).toBeTruthy();
        const card = screen.getByText('Fraisage', { selector: '.fw-semibold' }).parentElement;
        expect(card.style.borderTop).toContain('rgb(255, 0, 0)');
        expect(card.classList.contains('border')).toBe(false);
        expect(screen.getByText('Gérer les tâches').closest('a').getAttribute('href')).toBe('/tasks/manage');
        expect(container.querySelector('td').getAttribute('colspan')).toBe('15');
    });

    it("prend la vignette renvoyée par l'endpoint quand la ligne n'en porte pas (sous-ensemble)", async () => {
        vi.spyOn(global, 'fetch').mockResolvedValue({ ok: true, json: async () => ({
            ...payload, plan_file: { id: 9, kind: 'image', name: 'vue.png', view_url: '/files/9/raw', thumbnail_url: '/files/9/thumb' },
        }) });
        const { container } = renderRow();
        await screen.findByText('Alu 2017');
        expect(container.querySelector('a[title="vue.png"]').getAttribute('href')).toBe('/files/9/raw');
    });

    it('affiche toujours les deux notes, avec un tiret quand la note client est vide', async () => {
        vi.spyOn(global, 'fetch').mockResolvedValue({ ok: true, json: async () => ({
            ...payload, detail: { ...payload.detail, external_comment: null },
        }) });
        const { container } = renderRow();
        await screen.findByText('Alu 2017');
        expect(container.textContent).toContain('Note interne : Alu 2017');
        expect(container.textContent).toContain('Note client : —');
    });

    it("signale une erreur de chargement", async () => {
        vi.spyOn(global, 'fetch').mockResolvedValue({ ok: false, json: async () => ({}) });
        renderRow();
        await waitFor(() => expect(screen.getByText('Erreur')).toBeTruthy());
    });
});

describe('ExpandToggle', () => {
    it('donne le bon titre et appelle onClick', () => {
        const onClick = vi.fn();
        const { rerender } = render(<ExpandToggle expanded={false} onClick={onClick} />);
        fireEvent.click(screen.getByLabelText('Déplier le détail'));
        expect(onClick).toHaveBeenCalledTimes(1);
        rerender(<ExpandToggle expanded all onClick={onClick} />);
        expect(screen.getByLabelText('Tout replier').getAttribute('aria-expanded')).toBe('true');
    });
});

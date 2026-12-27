import React from 'react';
import { describe, it, expect, vi, afterEach } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import Drawer from '../../components/ui/Drawer.jsx';

afterEach(() => { document.body.style.overflow = ''; });

describe('Drawer', () => {
    it('glisse hors écran fermé, entre ouvert', () => {
        const { rerender } = render(<Drawer open={false} onClose={() => {}} title="T">corps</Drawer>);
        const panel = screen.getByRole('dialog');
        expect(panel.style.transform).toBe('translateX(100%)');
        rerender(<Drawer open onClose={() => {}} title="T">corps</Drawer>);
        expect(panel.style.transform).toBe('translateX(0px)');
        expect(panel.style.width).toBe('460px');
    });

    it("rend titre, corps et pied avec les classes données", () => {
        render(
            <Drawer open onClose={() => {}} title={<span>Titre</span>} width={520} headerClassName="text-bg-teal" lightClose
                    footer={<button>OK</button>} footerClassName="border-top x" footerStyle={{ gap: 8 }}>
                corps
            </Drawer>
        );
        const panel = screen.getByRole('dialog');
        expect(panel.style.width).toBe('520px');
        const header = panel.firstChild;
        expect(header.className).toBe('d-flex align-items-center justify-content-between px-3 py-2 text-bg-teal');
        expect(header.querySelector('strong').textContent).toBe('Titre');
        expect(screen.getByLabelText('Close').className).toBe('btn btn-sm btn-outline-light');
        expect(panel.querySelector('.flex-grow-1').textContent).toBe('corps');
        expect(screen.getByText('OK').parentElement.className).toBe('border-top x');
    });

    it('sans pied quand footer est faux', () => {
        render(<Drawer open onClose={() => {}} title="T" footer={false}>corps</Drawer>);
        expect(screen.getByRole('dialog').children).toHaveLength(2);
    });

    it('ferme par le bouton et par le fond', () => {
        const onClose = vi.fn();
        const { container } = render(<Drawer open onClose={onClose} title="T">corps</Drawer>);
        fireEvent.click(screen.getByLabelText('Close'));
        fireEvent.click(container.firstChild);
        expect(onClose).toHaveBeenCalledTimes(2);
    });

    it('bloque le défilement tant qu\'un tiroir est ouvert', () => {
        const { rerender } = render(
            <>
                <Drawer open onClose={() => {}} title="A">a</Drawer>
                <Drawer open={false} onClose={() => {}} title="B">b</Drawer>
            </>
        );
        expect(document.body.style.overflow).toBe('hidden');
        rerender(
            <>
                <Drawer open onClose={() => {}} title="A">a</Drawer>
                <Drawer open onClose={() => {}} title="B">b</Drawer>
            </>
        );
        rerender(
            <>
                <Drawer open onClose={() => {}} title="A">a</Drawer>
                <Drawer open={false} onClose={() => {}} title="B">b</Drawer>
            </>
        );
        expect(document.body.style.overflow).toBe('hidden');
        rerender(
            <>
                <Drawer open={false} onClose={() => {}} title="A">a</Drawer>
                <Drawer open={false} onClose={() => {}} title="B">b</Drawer>
            </>
        );
        expect(document.body.style.overflow).toBe('');
    });
});

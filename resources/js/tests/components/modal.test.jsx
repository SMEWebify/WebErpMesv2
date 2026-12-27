import React from 'react';
import { describe, it, expect, vi } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import Modal from '../../components/ui/Modal.jsx';

describe('Modal', () => {
    it('rend le balisage Bootstrap attendu', () => {
        render(
            <Modal onClose={() => {}} title="Titre" icon="fas fa-ban" headerClassName="text-bg-danger" lightClose
                   size="lg" centered scrollable zIndex={1070} footer={<button>OK</button>}>
                Corps
            </Modal>
        );
        const dialog = screen.getByRole('dialog');
        expect(dialog.className).toBe('modal show d-block');
        expect(dialog.style.zIndex).toBe('1070');
        expect(document.querySelector('.modal-backdrop').style.zIndex).toBe('1069');
        expect(dialog.querySelector('.modal-dialog').className)
            .toBe('modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable');
        expect(dialog.querySelector('.modal-header').className).toBe('modal-header text-bg-danger');
        expect(dialog.querySelector('.btn-close').className).toBe('btn-close btn-close-white');
        expect(dialog.getAttribute('aria-labelledby')).toBe(dialog.querySelector('.modal-title').id);
        expect(dialog.querySelector('.modal-body').textContent).toBe('Corps');
        expect(dialog.querySelector('.modal-footer').textContent).toBe('OK');
    });

    it('sans pied quand footer est absent, children bruts avec withBody=false', () => {
        render(<Modal onClose={() => {}} title="T" withBody={false}><form className="f" /></Modal>);
        expect(document.querySelector('.modal-body')).toBeNull();
        expect(document.querySelector('.modal-footer')).toBeNull();
        expect(document.querySelector('.modal-content > form.f')).not.toBeNull();
    });

    it('ferme par la croix ; par Échap seulement si demandé', () => {
        const onClose = vi.fn();
        const { rerender } = render(<Modal onClose={onClose} title="T">x</Modal>);
        fireEvent.keyDown(document, { key: 'Escape' });
        expect(onClose).not.toHaveBeenCalled();
        fireEvent.click(screen.getByLabelText('Close'));
        expect(onClose).toHaveBeenCalledTimes(1);
        rerender(<Modal onClose={onClose} title="T" closeOnEscape>x</Modal>);
        fireEvent.keyDown(document, { key: 'Escape' });
        expect(onClose).toHaveBeenCalledTimes(2);
    });

    it("Échap ne ferme que la fenêtre du dessus", () => {
        const below = vi.fn();
        const above = vi.fn();
        const { rerender } = render(
            <>
                <Modal onClose={below} title="Dessous" closeOnEscape>a</Modal>
                <Modal onClose={above} title="Dessus" closeOnEscape>b</Modal>
            </>
        );
        fireEvent.keyDown(document, { key: 'Escape' });
        expect(above).toHaveBeenCalledTimes(1);
        expect(below).not.toHaveBeenCalled();

        rerender(<Modal onClose={below} title="Dessous" closeOnEscape>a</Modal>);
        fireEvent.keyDown(document, { key: 'Escape' });
        expect(below).toHaveBeenCalledTimes(1);
    });

    it('Échap sans effet pendant un envoi', () => {
        const onClose = vi.fn();
        render(<Modal onClose={onClose} title="T" closeOnEscape closeDisabled>x</Modal>);
        fireEvent.keyDown(document, { key: 'Escape' });
        expect(onClose).not.toHaveBeenCalled();
        expect(screen.getByLabelText('Close')).toBeDisabled();
    });

    it('le clic sur le fond ne ferme que si demandé, jamais un clic dans la fenêtre', () => {
        const onClose = vi.fn();
        const { rerender } = render(<Modal onClose={onClose} title="T">x</Modal>);
        fireEvent.mouseDown(screen.getByRole('dialog'));
        expect(onClose).not.toHaveBeenCalled();

        rerender(<Modal onClose={onClose} title="T" closeOnBackdrop>x</Modal>);
        fireEvent.mouseDown(document.querySelector('.modal-body'));
        expect(onClose).not.toHaveBeenCalled();
        fireEvent.mouseDown(screen.getByRole('dialog'));
        expect(onClose).toHaveBeenCalledTimes(1);
    });

    it("donne le focus à la fenêtre et le rend à la fermeture", () => {
        const opener = document.createElement('button');
        document.body.appendChild(opener);
        opener.focus();
        const { unmount } = render(<Modal onClose={() => {}} title="T">x</Modal>);
        expect(document.activeElement).toBe(screen.getByRole('dialog'));
        unmount();
        expect(document.activeElement).toBe(opener);
        opener.remove();
    });

    it("laisse le focus au champ autoFocus", () => {
        render(<Modal onClose={() => {}} title="T"><input aria-label="champ" autoFocus /></Modal>);
        expect(document.activeElement).toBe(screen.getByLabelText('champ'));
    });
});

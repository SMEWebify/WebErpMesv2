import { describe, expect, it } from 'vitest';
import { distinctValues, filterProducts, formatSize, partsToSend, pieceValue, proposedPieceValue, remnantsToSend } from '../../lib/cutDeclaration.js';

describe('cutDeclaration', () => {
    it('builds the option of the proposed piece', () => {
        expect(proposedPieceValue({ stock_line_id: 4, piece: '1|3000|1500' })).toBe('4|1|3000|1500');
        expect(proposedPieceValue({ stock_line_id: null, piece: null, reason: 'no_stock' })).toBe('');
        expect(pieceValue(2, 'k')).toBe('2|k');
    });

    it('sends the parts with a positive quantity, with or without a task', () => {
        expect(partsToSend([
            { task_id: 3, reference: 'P1', qty: '4' },
            { task_id: null, reference: ' P2 ', qty: 2 },
            { task_id: null, reference: '', qty: 2 },
            { task_id: 5, qty: '' },
            { task_id: 6, qty: 0 },
        ])).toEqual([
            { task_id: 3, reference: 'P1', qty: 4 },
            { task_id: null, reference: 'P2', qty: 2 },
        ]);
    });

    it('sends the kept remnants with both sizes, the length alone for a bar', () => {
        const rows = [
            { x_size: '1200', y_size: '800', qty: '2', keep: true },
            { x_size: '500', y_size: '300', qty: 1, keep: false },
            { x_size: '400', y_size: '', qty: 1, keep: true },
        ];
        expect(remnantsToSend(rows)).toEqual([{ x_size: 1200, y_size: 800, qty: 2 }]);
        expect(remnantsToSend(rows, true)).toEqual([{ x_size: 1200, qty: 2 }, { x_size: 400, qty: 1 }]);
    });

    it('formats a sheet size', () => {
        expect(formatSize(3000, 1500)).toBe('3000 × 1500');
        expect(formatSize(null, 1500)).toBe('');
    });
});

describe('product picker filters', () => {
    const products = [
        { id: 1, code: 'TOL-S235-3', label: 'Tôle 3000x1500', material: 'S235', thickness: 3, matches: false, stock_full: 4, stock_remnant: 0 },
        { id: 2, code: 'TOL-S235-10', label: 'Tôle 3000x1500', material: 'S235', thickness: 10, matches: true, stock_full: 0, stock_remnant: 2 },
        { id: 3, code: 'TOL-304-2', label: 'Inox brossé', material: '304L', thickness: 2, matches: false, stock_full: 0, stock_remnant: 0 },
    ];
    const ids = (rows) => rows.map((p) => p.id);

    it('filters on text, material, thickness, stock and program match', () => {
        expect(ids(filterProducts(products, { search: 's235 10' }))).toEqual([2]);
        expect(ids(filterProducts(products, { search: 'brossé' }))).toEqual([3]);
        expect(ids(filterProducts(products, { material: 'S235' }))).toEqual([1, 2]);
        expect(ids(filterProducts(products, { thickness: '3' }))).toEqual([1]);
        expect(ids(filterProducts(products, { inStock: true }))).toEqual([1, 2]);
        expect(ids(filterProducts(products, { matchesOnly: true }))).toEqual([2]);
        expect(ids(filterProducts(products))).toEqual([1, 2, 3]);
    });

    it('lists the distinct values of a filter, sorted', () => {
        expect(distinctValues(products, 'material')).toEqual(['304L', 'S235']);
        expect(distinctValues(products, 'thickness')).toEqual([2, 3, 10]);
    });
});

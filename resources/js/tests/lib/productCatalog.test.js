import { describe, it, expect } from 'vitest';
import { familiesFor, defaultChecked, canCheck, filterItems, addFormat } from '../../lib/productCatalog.js';

describe('productCatalog', () => {
    const families = [
        { id: 1, label: 'Tôles', nest_type: 'sheet' },
        { id: 2, label: 'Tubes', nest_type: 'bar' },
        { id: 3, label: 'Visserie', nest_type: null },
    ];

    it('propose les familles d\'imbrication de l\'onglet', () => {
        expect(familiesFor('sheet', families).map((f) => f.id)).toEqual([1]);
        expect(familiesFor('tube', families).map((f) => f.id)).toEqual([2]);
        expect(familiesFor('article', families)).toHaveLength(3);
    });

    it('ne coche que les nouveaux articles', () => {
        const rows = [{ code: 'A', status: 'new' }, { code: 'B', status: 'exists' }, { code: 'C', status: 'similar' }];
        expect([...defaultChecked(rows)]).toEqual(['A']);
        expect(canCheck(rows[1])).toBe(false);
        expect(canCheck(rows[2])).toBe(true);
    });

    it('filtre par catégorie et recherche', () => {
        const items = [
            { cat: 'iso_rhs', ref: 'RHS-40x20x2', name: 'RHS 40×20×2' },
            { cat: 'iso_shs', ref: 'SHS-20x20x2', name: 'SHS 20×20×2' },
        ];
        expect(filterItems(items, 'iso_rhs', '')).toHaveLength(1);
        expect(filterItems(items, '', 'shs')).toHaveLength(1);
        expect(filterItems(items, '', '')).toHaveLength(2);
    });

    it('ajoute un format saisi, grand côté d\'abord, sans doublon', () => {
        const f = addFormat([], 1500, 3000);
        expect(f).toEqual([{ w: 3000, h: 1500 }]);
        expect(addFormat(f, 3000, 1500)).toBe(f);
        expect(addFormat(f, 0, 1500)).toBe(f);
    });
});

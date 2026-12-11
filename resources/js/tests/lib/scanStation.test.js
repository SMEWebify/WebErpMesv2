import { describe, expect, it } from 'vitest';
import { aimedCode, confirmRead, formatWorked, operatorExpired, parseQty, pushHistory, resultStyle } from '../../lib/scanStation.js';

describe('scanStation', () => {
    it('donne une couleur à chaque résultat, rouge par défaut', () => {
        expect(resultStyle('started').tone).toBe('success');
        expect(resultStyle('finished').tone).toBe('primary');
        expect(resultStyle('refused').tone).toBe('danger');
        expect(resultStyle('inconnu').tone).toBe('danger');
    });

    it('affiche le temps passé en minutes puis en heures', () => {
        expect(formatWorked(0)).toBe('0 min');
        expect(formatWorked(300)).toBe('5 min');
        expect(formatWorked(3900)).toBe('1 h 05');
    });

    it('n\'accepte que des quantités entières positives', () => {
        expect(parseQty('8')).toBe(8);
        expect(parseQty('')).toBe(0);
        expect(parseQty('2,5')).toBeNull();
        expect(parseQty('-1')).toBeNull();
    });

    it('oublie le badge après 15 min sans scan', () => {
        const operator = { name: 'Arnaud', badge: 'AB12', lastAt: 0 };
        expect(operatorExpired(null, 0, 15)).toBe(false);
        expect(operatorExpired(operator, 14 * 60 * 1000, 15)).toBe(false);
        expect(operatorExpired(operator, 16 * 60 * 1000, 15)).toBe(true);
    });

    it('retient le code le plus proche du centre de la zone', () => {
        const codes = [
            { rawValue: 'N2P:1*1*LAS*1', boundingBox: { x: 0, y: 0, width: 100, height: 20 } },
            { rawValue: 'N2P:1*1*PLI*2', boundingBox: { x: 250, y: 90, width: 100, height: 20 } },
            { rawValue: '' },
        ];
        expect(aimedCode(codes, 600, 200).rawValue).toBe('N2P:1*1*PLI*2');
        expect(aimedCode([], 600, 200)).toBeNull();
    });

    it('confirme un code-barres lu deux fois, un QR code dès la première lecture', () => {
        const bar = { rawValue: 'N2P:1*1*LAS*1', format: 'code_128' };
        let state = confirmRead(null, bar);
        expect(state.accepted).toBeNull();
        state = confirmRead(state.previous, bar);
        expect(state.accepted).toBe('N2P:1*1*LAS*1');
        expect(confirmRead('autre', bar).accepted).toBeNull();
        expect(confirmRead(null, { rawValue: 'N2P-B:AB12', format: 'qr_code' }).accepted).toBe('N2P-B:AB12');
        expect(confirmRead('x', null)).toEqual({ accepted: null, previous: null });
    });

    it('garde les 5 derniers scans, le plus récent en tête', () => {
        let history = [];
        for (let i = 1; i <= 7; i++) history = pushHistory(history, i);
        expect(history).toEqual([7, 6, 5, 4, 3]);
    });
});

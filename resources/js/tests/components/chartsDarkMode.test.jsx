import React from 'react';
import fs from 'node:fs';
import path from 'node:path';
import { describe, it, expect, vi } from 'vitest';
import { render, fireEvent } from '@testing-library/react';
import StatusDonutChart from '../../components/charts/StatusDonutChart.jsx';
import ValuesDonutChart from '../../components/charts/ValuesDonutChart.jsx';
import DonutChart from '../../components/dashboard/primitives/DonutChart.jsx';
import { TimelineItem } from '../../components/timeline/DocumentTimeline.jsx';
import ChatWidget from '../../components/ai/ChatWidget.jsx';

// Mode sombre : fonds, séparateurs et textes neutres suivent les variables Bootstrap
// (--bs-body-bg, --bs-body-color…) au lieu d'un blanc ou d'un gris écrit en dur.
const NEUTRALS = /#(fff|ffffff|eee|eeeeee|bbb|999|666|444|333|343a40|6c757d|aaa|adb5bd|f8f9fa)\b|\bwhite\b/i;

const neutralColorsIn = (container) => {
    const found = [];
    container.querySelectorAll('*').forEach((el) => {
        ['fill', 'stroke', 'style'].forEach((attr) => {
            const value = el.getAttribute(attr);
            if (value && NEUTRALS.test(value)) {
                found.push(`<${el.tagName.toLowerCase()} ${attr}="${value}">`);
            }
        });
    });
    return found;
};

describe('graphiques et frise en mode sombre', () => {
    it('anneau par statut, plein et vide', () => {
        const props = { trans: {}, config: { 1: { label: 'a' } }, colors: { 1: '#0d6efd' } };
        expect(neutralColorsIn(render(<StatusDonutChart data={[{ statu: 1, count: 3 }]} {...props} />).container)).toEqual([]);
        expect(neutralColorsIn(render(<StatusDonutChart data={[]} {...props} />).container)).toEqual([]);
    });

    it('anneau de valeurs, plein et vide', () => {
        expect(neutralColorsIn(render(<ValuesDonutChart data={[2, 1]} colors={['#198754', '#dc3545']} labels={['a', 'b']} />).container)).toEqual([]);
        expect(neutralColorsIn(render(<ValuesDonutChart data={[0]} colors={['#198754']} labels={['a']} />).container)).toEqual([]);
    });

    it('anneau du tableau de bord', () => {
        const data = [{ label: 'a', value: 2, color: '#198754' }, { label: 'b', value: 1, color: '#dc3545' }];
        expect(neutralColorsIn(render(<DonutChart data={data} centerLabel="Total" />).container)).toEqual([]);
    });

    it('pastille de la frise teintée par la couleur du type', () => {
        const { container } = render(
            <TimelineItem item={{ id: 1, type: 'quote', code: 'DV-1', date: null }} config={{ color: '#0d6efd', icon: 'fas fa-file' }} />
        );
        expect(neutralColorsIn(container)).toEqual([]);
        expect(container.innerHTML).toContain('color-mix(in srgb, #0d6efd 14%, var(--bs-body-bg))');
    });

    // Graphiques SVG écrits dans les index (anneaux, courbes, barres) : un fill / stroke
    // neutre en dur reste clair en mode sombre. Relu dans le code, sans monter l'écran.
    it.each([
        'OrdersIndex', 'InvoicesIndex', 'PurchasesIndex', 'QuotesIndex', 'QualityIndex',
        'PurchaseReceiptIndex', 'PurchaseInvoicesIndex', 'CompaniesIndex', 'ProductsIndex',
        'DeliverysIndex', 'CreditNotesIndex',
    ])('graphiques de %s', (name) => {
        const file = path.resolve(__dirname, `../../components/${name}.jsx`);
        const source = fs.readFileSync(file, 'utf8');
        const svgAttribute = new RegExp(`\\b(fill|stroke)="(${NEUTRALS.source.replace(/\\b/g, '')})"`, 'gi');
        expect(source.match(svgAttribute) ?? []).toEqual([]);
    });

    // Assistant IA : ses gris venaient d'une autre palette (#f3f4f6, #e5e7eb, #374151…).
    // Seuls le bleu et le rouge d'accent, avec leur texte blanc, restent écrits en dur.
    it('assistant IA ouvert', () => {
        Element.prototype.scrollIntoView = vi.fn();
        const { container } = render(<ChatWidget locale="fr" permissions={[]} />);
        fireEvent.click(container.querySelector('button[title]'));

        const light = /#(f3f4f6|f9fafb|e5e7eb|d1d5db|9ca3af|6b7280|374151|111827|eff6ff|bfdbfe|fef2f2|fca5a5|3b82f6)\b|:\s*white\b|rgb\((243, 244, 246|249, 250, 251|229, 231, 235|209, 213, 219|156, 163, 175|107, 114, 128|55, 65, 81|17, 24, 39|255, 255, 255)\)/i;
        const found = [...container.querySelectorAll('[style]')]
            .map(el => el.getAttribute('style'))
            .filter(style => light.test(style.replace(/color: rgb\(255, 255, 255\)/g, '')));
        expect(found).toEqual([]);
        expect(container.querySelector('textarea').getAttribute('style')).toContain('var(--bs-body-bg)');
    });
});

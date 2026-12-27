import React from 'react';
import { fmt } from '../lib/i18n.js';
import DocumentTimeline from './timeline/DocumentTimeline.jsx';

// Textes de l'écran (resources/lang/*/stock_ui.php), posés par le composant principal
// avant le rendu de ses enfants ; repli sur le texte français.
let L = {};

// ---------------------------------------------------------------------------
// Config per document type
// ---------------------------------------------------------------------------
const TYPE_CONFIG = {
    quote: {
        get label() { return L.type_quote ?? 'Devis'; },
        color:   '#007bff',
        bg:      '#e8f0fe',
        icon:    'fas fa-file-alt',
        statuses: {
            1: { get label() { return L.draft ?? 'Brouillon'; },   badge: 'text-bg-secondary' },
            2: { get label() { return L.sent_m ?? 'Envoyé'; },      badge: 'text-bg-info' },
            3: { get label() { return L.under_review ?? 'En révision'; }, badge: 'text-bg-warning' },
            4: { get label() { return L.accepted ?? 'Accepté'; },     badge: 'text-bg-success' },
            5: { get label() { return L.refused ?? 'Refusé'; },      badge: 'text-bg-danger' },
            6: { get label() { return L.expired ?? 'Expiré'; },      badge: 'text-bg-dark' },
        },
    },
    order: {
        get label() { return L.order ?? 'Commande'; },
        color:   '#fd7e14',
        bg:      '#fff3e0',
        icon:    'fas fa-shopping-cart',
        statuses: {
            1: { get label() { return L.new_f ?? 'Nouvelle'; },  badge: 'text-bg-info' },
            2: { get label() { return L.in_progress ?? 'En cours'; },  badge: 'text-bg-primary' },
            3: { get label() { return L.finished_f ?? 'Terminée'; }, badge: 'text-bg-success' },
            4: { get label() { return L.canceled_f ?? 'Annulée'; },  badge: 'text-bg-danger' },
        },
    },
    purchase: {
        get label() { return L.type_purchase ?? 'Achat'; },
        color:   '#6f42c1',
        bg:      '#f3eeff',
        icon:    'fas fa-cart-arrow-down',
        statuses: {
            1: { get label() { return L.draft ?? 'Brouillon'; }, badge: 'text-bg-secondary' },
            2: { get label() { return L.sent_m ?? 'Envoyé'; },   badge: 'text-bg-info' },
            3: { get label() { return L.received ?? 'Reçu'; },     badge: 'text-bg-success' },
            4: { get label() { return L.canceled_m ?? 'Annulé'; },   badge: 'text-bg-danger' },
        },
    },
    // Lot reçu : le libellé porte la coulée, le lot fournisseur et le certificat
    batch: {
        get label() { return L.type_batch ?? 'Lot'; },
        color:   '#20c997',
        bg:      'var(--bs-tertiary-bg)',
        icon:    'fas fa-fire',
        statuses: {
            1: { get label() { return L.open ?? 'Ouvert'; },   badge: 'text-bg-success' },
            2: { get label() { return L.closed ?? 'Clôturé'; }, badge: 'text-bg-secondary' },
        },
    },
};

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------
function statusInfo(type, statu, trans = {}) {
    const cfg = TYPE_CONFIG[type]?.statuses?.[statu];
    const label = trans[`${type}_statu_${statu}`];
    if (cfg && label) return { ...cfg, label };
    return cfg ?? { label: fmt(L.status_n ?? 'Statut :status', { status: statu }), badge: 'text-bg-secondary' };
}

// ---------------------------------------------------------------------------
// ProductHistory
// ---------------------------------------------------------------------------
export default function ProductHistory({ endpoint, canPurchases = true, trans = {} }) {
    L = trans?.ui ?? {};
    const types = canPurchases
        ? Object.keys(TYPE_CONFIG)
        : Object.keys(TYPE_CONFIG).filter(t => t !== 'purchase');

    return (
        <DocumentTimeline
            endpoint={endpoint}
            types={types}
            typeConfig={TYPE_CONFIG}
            typeLabel={type => trans[`type_${type}`] ?? TYPE_CONFIG[type]?.label}
            statusOf={item => statusInfo(item.type, item.statu, trans)}
            texts={{
                loading:     L.loading ?? 'Chargement…',
                empty:       L.no_document ?? 'Aucun document pour ce produit.',
                unknownDate: L.unknown_date ?? 'Date inconnue',
            }}
        />
    );
}

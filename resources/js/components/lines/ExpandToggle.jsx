import React from 'react';

// Chevron qui déplie / replie le détail sous une ligne de devis ou de commande
// (`all` : bouton d'en-tête qui agit sur toutes les lignes article).
export default function ExpandToggle({ expanded, onClick, all = false, L = {} }) {
    const title = all
        ? (expanded ? (L.collapse_all ?? 'Tout replier') : (L.expand_all ?? 'Tout déplier'))
        : (expanded ? (L.collapse_detail ?? 'Replier le détail') : (L.expand_detail ?? 'Déplier le détail'));
    return (
        <button type="button" className="btn btn-link btn-sm p-0 me-1 text-body-secondary"
            style={{ width: 16, lineHeight: 1 }}
            aria-expanded={expanded} title={title} aria-label={title}
            onClick={(e) => { e.stopPropagation(); onClick(); }}>
            <i className={`fas ${all ? (expanded ? 'fa-angles-down' : 'fa-angles-right') : (expanded ? 'fa-chevron-down' : 'fa-chevron-right')}`} />
        </button>
    );
}

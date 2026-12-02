// Déclarer une découpe (components/stock/CutDeclarationApp.jsx) : fonctions pures.

/** Valeur d'option d'une pièce : ligne de stock et clé de pièce (la clé peut contenir « | »). */
export function pieceValue(stockLineId, pieceKey) {
    return `${stockLineId}|${pieceKey}`;
}

/** Option présélectionnée d'après la proposition du serveur, vide sans proposition. */
export function proposedPieceValue(proposal) {
    return proposal?.stock_line_id && proposal?.piece ? pieceValue(proposal.stock_line_id, proposal.piece) : '';
}

/**
 * Pièces envoyées : quantité positive, et une tâche ou une référence (pièce du
 * programme sans tâche, gardée sur l'imbrication sans commande).
 */
export function partsToSend(parts) {
    return (parts ?? [])
        .filter((p) => Number(p.qty) > 0 && (p.task_id || (p.reference ?? '').trim() !== ''))
        .map((p) => ({
            task_id: p.task_id ? Number(p.task_id) : null,
            reference: (p.reference ?? '').trim() || null,
            qty: Number(p.qty),
        }));
}

/**
 * Chutes envoyées : cochées et cotées. Barre / tube : longueur seule (le serveur
 * reprend le profil de l'article).
 */
export function remnantsToSend(remnants, isBar = false) {
    return (remnants ?? [])
        .filter((r) => r.keep !== false && Number(r.x_size) > 0 && (isBar || Number(r.y_size) > 0))
        .map((r) => ({
            x_size: Number(r.x_size),
            ...(isBar ? {} : { y_size: Number(r.y_size) }),
            qty: Number(r.qty) > 0 ? Math.round(Number(r.qty)) : 1,
        }));
}

/** « 3000 × 1500 », vide si une cote manque. */
export function formatSize(x, y) {
    const n = (v) => (Number(v) > 0 ? String(Math.round(Number(v) * 10) / 10) : null);
    return n(x) && n(y) ? `${n(x)} × ${n(y)}` : '';
}

/**
 * Articles tôle / barre du tableau de choix, filtrés : texte (code, désignation,
 * matière), matière, épaisseur, en stock seulement, matière et épaisseur du programme.
 */
export function filterProducts(products, { search = '', material = '', thickness = '', inStock = false, matchesOnly = false } = {}) {
    const words = search.toLowerCase().split(/\s+/).filter(Boolean);
    return (products ?? []).filter((p) => {
        if (matchesOnly && !p.matches) return false;
        if (inStock && !(p.stock_full > 0 || p.stock_remnant > 0)) return false;
        if (material && (p.material ?? '') !== material) return false;
        if (thickness !== '' && Number(p.thickness) !== Number(thickness)) return false;
        const haystack = `${p.code ?? ''} ${p.label ?? ''} ${p.material ?? ''}`.toLowerCase();
        return words.every((w) => haystack.includes(w));
    });
}

/** Valeurs distinctes non vides d'un champ, triées (listes de filtres). */
export function distinctValues(products, key) {
    const values = [...new Set((products ?? []).map((p) => p[key]).filter((v) => v !== null && v !== undefined && v !== ''))];
    return values.sort((a, b) => (typeof a === 'number' && typeof b === 'number' ? a - b : String(a).localeCompare(String(b))));
}

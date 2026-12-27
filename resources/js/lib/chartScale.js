// Échelle et libellés d'axe des petits graphiques des index (devis, commandes,
// factures, achats, sociétés) et des primitives du tableau de bord.

/** Montant court pour un axe : 1,2M / 35k / 480. */
export function shortAmount(v) {
    if (v >= 1_000_000) return `${(v / 1_000_000).toFixed(1)}M`;
    if (v >= 1_000)     return `${(v / 1_000).toFixed(0)}k`;
    return String(Math.round(v));
}

/** Haut d'axe « rond » au-dessus de la valeur (870 → 900, 0 → 100). */
export function niceMax(value) {
    if (value <= 0) return 100;
    const exp = Math.pow(10, Math.floor(Math.log10(value)));
    return Math.ceil(value / exp) * exp;
}

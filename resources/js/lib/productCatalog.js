// Catalogues standard (products/catalog) : règles de l'écran, testées par Vitest.

/** Famille d'imbrication exigée par onglet (null = toute famille). */
export const NEST_TYPE_BY_KIND = { sheet: 'sheet', tube: 'bar', article: null };

/** Familles proposées pour un onglet. */
export function familiesFor(kind, families) {
    const type = NEST_TYPE_BY_KIND[kind] ?? null;
    return (families || []).filter((f) => type === null || f.nest_type === type);
}

/** Codes cochés par défaut : seulement les nouveaux (ni existants, ni semblables). */
export function defaultChecked(rows) {
    return new Set((rows || []).filter((r) => r.status === 'new').map((r) => r.code));
}

/** Une ligne existante ne se coche jamais. */
export function canCheck(row) {
    return row?.status !== 'exists';
}

/** Profilés / articles visibles : catégorie puis recherche (réf. ou désignation). */
export function filterItems(items, category, search) {
    const q = String(search || '').trim().toLowerCase();
    return (items || []).filter((i) => (!category || i.cat === category)
        && (!q || i.ref.toLowerCase().includes(q) || String(i.name || '').toLowerCase().includes(q)));
}

/** Format saisi à la main : deux cotes positives, grand côté d'abord, sans doublon. */
export function addFormat(formats, w, h) {
    const a = Number(w), b = Number(h);
    if (!(a > 0) || !(b > 0)) return formats;
    const f = { w: Math.max(a, b), h: Math.min(a, b) };
    return formats.some((x) => x.w === f.w && x.h === f.h) ? formats : [...formats, f];
}

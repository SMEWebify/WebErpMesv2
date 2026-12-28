import React from 'react';
import { fmt } from '../../lib/i18n.js';

// Couleur par famille de fichier (classes Bootstrap 5.3 « subtle » : suivent le mode sombre).
const KIND_COLORS = {
    doc: 'danger',
    cad2d: 'primary',
    vector: 'info',
    brep: 'success',
    mesh: 'success',
    nc: 'warning',
};

/**
 * Pastilles des types de fichier de la GED d'une ligne de devis / commande
 * (PDF, DXF, SVG, STEP…), fichiers de la ligne et de son article confondus.
 * `types` = `file_types` du JSON des lignes (LineThumbnailFile::types()).
 */
export default function FileTypeBadges({ types, L = {} }) {
    if (!Array.isArray(types) || types.length === 0) return null;
    const sourceLabel = { line: L.file_types_line ?? 'ligne', product: L.file_types_product ?? 'article' };
    return (
        <>
            {types.map((t) => {
                const color = KIND_COLORS[t.kind] ?? 'secondary';
                const sources = (t.sources ?? []).map((s) => sourceLabel[s] ?? s).join(', ');
                const title = fmt(L.file_types_title ?? ':count fichier(s) :ext (:sources)', {
                    count: t.count, ext: t.extension.toUpperCase(), sources,
                }) + (t.names?.length ? `\n${t.names.join('\n')}` : '');
                return (
                    <span key={t.extension}
                        className={`badge bg-${color}-subtle text-${color}-emphasis border border-${color}-subtle ms-1`}
                        style={{ fontSize: '0.65rem' }}
                        title={title}>
                        {t.extension.toUpperCase()}{t.count > 1 ? ` ×${t.count}` : ''}
                    </span>
                );
            })}
        </>
    );
}

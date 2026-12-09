import React from 'react';
import { fmt } from '../../lib/i18n.js';

/**
 * Pastille « sous-ensembles » d'une ligne de devis / commande : nombre total
 * (toutes profondeurs) et niveaux, lien vers l'arbre de la gamme.
 * Après une modification de ligne, le serveur ne renvoie que les enfants
 * directs (`sub_assembly_count`) : on s'en contente jusqu'au rechargement.
 */
export default function SubAssemblyBadge({ line, L = {} }) {
    const total = line.sub_assembly_total || line.sub_assembly_count || 0;
    if (total <= 0) return null;
    const depth = line.sub_assembly_total ? line.sub_assembly_depth : 0;

    const title = depth > 0
        ? fmt(L.sub_assembly_badge_title ?? ':count sous-ensemble(s) · :depth niveau(x)', { count: total, depth })
        : fmt(L.sub_assembly_badge_title_short ?? ':count sous-ensemble(s)', { count: total });

    const content = (
        <>
            <i className="fas fa-sitemap me-1" />
            {total}{depth > 1 ? ` · ${depth}n` : ''}
        </>
    );

    return line.task_url
        ? (
            <a href={`${line.task_url}?tree=1`} target="_blank" rel="noreferrer"
               className="badge text-bg-warning ms-1" style={{ textDecoration: 'none' }} title={title}>
                {content}
            </a>
        )
        : <span className="badge text-bg-warning ms-1" title={title}>{content}</span>;
}

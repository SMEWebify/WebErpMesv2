// Écran de scan atelier (docs/pointage-scan.md) : présentation d'un résultat de scan.

// Couleur Bootstrap (text-bg-*) et icône Font Awesome par résultat renvoyé par le serveur.
const RESULT_STYLES = {
    started:          { tone: 'success',   icon: 'fa-play' },
    resumed:          { tone: 'warning',   icon: 'fa-rotate-right' },
    finished:         { tone: 'primary',   icon: 'fa-flag-checkered' },
    needs_qty:        { tone: 'info',      icon: 'fa-keyboard' },
    opened:           { tone: 'secondary', icon: 'fa-up-right-from-square' },
    already_finished: { tone: 'secondary', icon: 'fa-circle-check' },
    ignored:          { tone: 'secondary', icon: 'fa-clone' },
    refused:          { tone: 'danger',    icon: 'fa-ban' },
    not_found:        { tone: 'danger',    icon: 'fa-circle-question' },
    badge:            { tone: 'info',      icon: 'fa-id-badge' },
    badge_unknown:    { tone: 'danger',    icon: 'fa-id-badge' },
    badge_required:   { tone: 'warning',   icon: 'fa-id-badge' },
    error:            { tone: 'danger',    icon: 'fa-triangle-exclamation' },
};

export function resultStyle(result) {
    return RESULT_STYLES[result] ?? RESULT_STYLES.error;
}

// Durée lisible : 5 min, 1 h 05.
export function formatWorked(seconds) {
    const minutes = Math.max(0, Math.round((Number(seconds) || 0) / 60));
    if (minutes < 60) return `${minutes} min`;
    return `${Math.floor(minutes / 60)} h ${String(minutes % 60).padStart(2, '0')}`;
}

// Quantité saisie dans la fenêtre de fin : entier >= 0, sinon null (refusée).
export function parseQty(value) {
    const text = String(value ?? '').trim();
    if (text === '') return 0;
    return /^\d+$/.test(text) ? parseInt(text, 10) : null;
}

// Badge du poste périmé : aucun scan depuis `minutes` (15 dans le contrat ERP / MES).
export function operatorExpired(operator, now, minutes) {
    if (!operator) return false;
    return now - operator.lastAt > minutes * 60 * 1000;
}

// Zone de visée de la caméra, en proportion de l'image : bande centrale, assez large
// pour un Code128 de la fiche suiveuse, assez basse pour n'en couvrir qu'un.
export const AIM_ZONE = { width: 0.8, height: 0.3 };

// Code visé parmi ceux lus dans la zone (une fiche suiveuse en porte plusieurs) : celui
// dont le centre est le plus proche du centre de l'image analysée.
export function aimedCode(codes, width, height) {
    let best = null;
    let bestDistance = Infinity;
    for (const code of codes ?? []) {
        if (!code?.rawValue) continue;
        const box = code.boundingBox;
        const distance = box
            ? Math.hypot(box.x + box.width / 2 - width / 2, box.y + box.height / 2 - height / 2)
            : Infinity;
        if (best === null || distance < bestDistance) {
            best = code;
            bestDistance = distance;
        }
    }
    return best;
}

// Un code-barres (1D) mal cadré peut être mal décodé : il n'est retenu que lu deux fois
// de suite à l'identique. Un QR code (correction d'erreur) l'est dès la première lecture.
export function confirmRead(previous, code) {
    if (!code) return { accepted: null, previous: null };
    if (code.format === 'qr_code' || code.rawValue === previous) {
        return { accepted: code.rawValue, previous: null };
    }
    return { accepted: null, previous: code.rawValue };
}

// Garde les derniers scans, le plus récent en tête.
export function pushHistory(history, entry, size = 5) {
    return [entry, ...history].slice(0, size);
}

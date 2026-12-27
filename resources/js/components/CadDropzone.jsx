import React, { useRef, useState } from 'react';
import { canRenderThumbnail, fileThumbnail } from '../lib/files/fileThumbnail';
import { commonText, fmt } from '../lib/i18n.js';

// ---------------------------------------------------------------------------
// CadDropzone — drag and drop of CAD files to create quote or order lines
//
// Shared by QuoteLinesPage and OrderLinesPage: both post the same multipart
// payload and get back { lines: [...], errors: [...] }.
// ---------------------------------------------------------------------------

// Kept in sync with App\Services\Cad\CadParserFactory, which is the authority:
// anything else is rejected server side with an explicit message. A .zip is
// only read when it is a .bvc or an .lxds renamed (CadImportService).
const ACCEPTED = ['sym', 'drg', 'bvc', 'lxds', 'nc', 'cnc', 'lst', 'zip', 'geo', 'dxf', 'step', 'stp', 'svg', 'pdf'];

const ACCEPT_ATTRIBUTE = ACCEPTED.map((extension) => `.${extension}`).join(',');

/**
 * Lance la miniature des plans déposés depuis les fichiers encore en mémoire,
 * avant que les lignes s'affichent : la vignette de la ligne reprend ce rendu
 * au lieu de retélécharger le fichier (un STEP lourd n'est dessiné qu'ici).
 * Le contour SVG tiré d'un .geo n'a pas de fichier local et suit la voie normale.
 */
function prerenderThumbnails(lines, uploads) {
    lines.forEach((line) => {
        const plan = line.plan_file;
        if (!plan || plan.thumbnail_url) return;

        const local = uploads.find((upload) => upload.name === plan.name);
        if (local && canRenderThumbnail(plan, true)) {
            fileThumbnail(plan, local).catch(() => {});
        }
    });
}

export default function CadDropzone({ endpoint, disabled = false, onImported }) {
    const [dragging, setDragging] = useState(false);
    const [status,   setStatus]   = useState(null); // null | 'uploading' | 'done' | 'error'
    const [results,  setResults]  = useState([]);
    const inputRef = useRef(null);

    if (!endpoint || disabled) return null;

    const upload = async (files) => {
        if (status === 'uploading') return;

        const accepted = Array.from(files).filter((file) =>
            ACCEPTED.includes(file.name.split('.').pop()?.toLowerCase()));

        if (accepted.length === 0) {
            setStatus('error');
            setResults([{ ok: false, msg: fmt(commonText('cad_no_file', 'Aucun fichier reconnu (:formats).'), { formats: ACCEPT_ATTRIBUTE }) }]);
            return;
        }

        setStatus('uploading');
        setResults([]);

        const body = new FormData();
        accepted.forEach((file) => body.append('files[]', file));

        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                    Accept: 'application/json',
                },
                body,
            });

            const data = await response.json();

            if (!response.ok) {
                setStatus('error');
                setResults([{ ok: false, msg: data.error ?? (commonText('cad_import_error', 'Erreur lors de l\'import.')) }]);
                return;
            }

            const imported = (data.lines  ?? []).map((line) => ({ ok: true,  msg: line.label ?? line.code }));
            const failed   = (data.errors ?? []).map((error) => ({ ok: false, msg: error }));

            setStatus(failed.length > 0 && imported.length === 0 ? 'error' : 'done');
            setResults([...imported, ...failed]);

            if (imported.length > 0) {
                prerenderThumbnails(data.lines, accepted);
                onImported(data.lines);
            }
        } catch {
            setStatus('error');
            setResults([{ ok: false, msg: (commonText('cad_network_error', 'Erreur réseau lors de l\'envoi.')) }]);
        }
    };

    const onDrop = (event) => {
        event.preventDefault();
        setDragging(false);
        upload(event.dataTransfer.files);
    };

    const borderColor = dragging  ? 'var(--bs-primary)'
        : status === 'done'       ? 'var(--bs-success)'
        : status === 'error'      ? 'var(--bs-danger)'
        : 'var(--bs-border-color)';

    return (
        <div className="mt-3">
            <div
                onDragOver={(event) => { event.preventDefault(); setDragging(true); }}
                onDragLeave={() => setDragging(false)}
                onDrop={onDrop}
                onClick={() => inputRef.current?.click()}
                style={{
                    border: `2px dashed ${borderColor}`,
                    borderRadius: 6,
                    padding: '1.25rem',
                    textAlign: 'center',
                    cursor: 'pointer',
                    background: dragging ? 'rgba(var(--bs-primary-rgb), .08)' : 'var(--bs-tertiary-bg)',
                    transition: 'border-color .2s, background .2s',
                    userSelect: 'none',
                }}
            >
                <input
                    ref={inputRef}
                    type="file"
                    accept={ACCEPT_ATTRIBUTE}
                    multiple
                    style={{ display: 'none' }}
                    onChange={(event) => upload(event.target.files)}
                />
                {status === 'uploading' ? (
                    <span className="text-muted">
                        <i className="fas fa-spinner fa-spin me-2" />
                        {commonText('cad_importing', 'Import en cours…')}
                    </span>
                ) : (
                    <>
                        <div className="text-muted small">
                            <i className="fas fa-file-import me-2 text-primary" />
                            {commonText('cad_drop', 'Déposer des fichiers')} <strong>{ACCEPT_ATTRIBUTE.replace(/,/g, ' ')}</strong>{' '}{commonText('cad_drop_help', 'ici pour créer les lignes automatiquement  — ou cliquer pour sélectionner')}
                        </div>
                        <div className="text-muted mt-1" style={{ fontSize: '0.75rem' }}>
                            {commonText('cad_help', 'Le plan déposé est rattaché à la ligne dans la GED (hors .sym, .drg, .bvc et .lxds, entièrement lus à l\'import). Un .geo produit en plus un SVG exploitable par l\'imbrication. Une imbrication RADAN (.drg) crée une ligne par pièce, quantité = pièces par tôle × nombre de tôles. Un job BySoft (.bvc) crée une ligne par pièce avec son contour en SVG, quantité = quantité du job. Un projet CypCut (.lxds) fait de même, quantité = quantité demandée dans le projet. Un programme machine de découpe (.lst TRUMPF, .nc / .cnc Mazak, Amada ou ISO plasma) crée une ligne par pièce de la tôle, programme rangé sur chaque ligne en rôle FAO, quantité = pièces sur la tôle × nombre de passages ; Amada et ISO plasma ne nomment pas les pièces (lignes numérotées, deux pièces symétriques donnent une seule ligne). Un plan .pdf est lu par l\'IA (Intégrations → IA) : cartouche à vérifier sur la ligne créée.')}
                        </div>
                    </>
                )}
            </div>

            {results.length > 0 && (
                <ul className="list-group list-group-flush mt-2" style={{ fontSize: '0.85rem' }}>
                    {results.map((result, index) => (
                        <li
                            key={index}
                            className={`list-group-item py-1 px-2 ${result.ok ? 'list-group-item-success' : 'list-group-item-danger'}`}
                        >
                            <i className={`fas ${result.ok ? 'fa-check' : 'fa-times'} me-2`} />
                            {result.msg}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

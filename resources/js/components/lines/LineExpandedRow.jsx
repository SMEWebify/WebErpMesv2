import React, { useEffect, useState } from 'react';
import { formatQty } from '../../utils';
import { formatDuration } from '../../lib/duration.js';
import FileThumbnail from '../files/FileThumbnail.jsx';

// Détail déplié sous une ligne de devis ou de commande (lecture seule) :
// notes interne et client, matière, fichiers de la ligne, vignette du plan,
// puis la gamme en cartes dans l'ordre avec les totaux pour une pièce.
// Données : endpoint des tâches de la ligne (LineTasksSummary + LineExpandedDetail),
// chargé au premier dépliage seulement.

// Libellé et texte sur la même ligne (« Note interne : … »). `always` : affiché
// même vide, avec un tiret, pour que les deux notes soient toujours visibles.
function Note({ icon, label, text, always = false }) {
    if (!text && !always) return null;
    return (
        <div className="small mb-1" style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}>
            <span className="fw-semibold text-body-secondary">
                <i className={`fas ${icon} me-1`} />{label} :
            </span>{' '}
            {text || <span className="text-body-secondary">—</span>}
        </div>
    );
}

function TaskCard({ task, L }) {
    const isOperation = (task.group ?? 'operations') === 'operations';
    const time = isOperation && task.total_time ? formatDuration(task.total_time) : null;
    return (
        // Bordure posée en style et non par la classe `border` de Bootstrap
        // (`!important`), qui écraserait la couleur du poste en haut de la carte.
        <div className="rounded-2 bg-body px-2 py-1 flex-shrink-0"
            style={{
                minWidth: 120, maxWidth: 180,
                border: '1px solid var(--bs-border-color)',
                borderTop: `4px solid ${task.service?.color || 'var(--bs-secondary-bg)'}`,
            }}
            title={task.service?.label ?? ''}>
            <div className="small text-body-secondary">{task.ordre}</div>
            <div className="fw-semibold small text-truncate">{task.label || task.service?.label || '—'}</div>
            {task.service?.label && task.label && task.label !== task.service.label && (
                <div className="small text-body-secondary text-truncate">{task.service.label}</div>
            )}
            <div className="small text-body-secondary mt-1">
                {time && <div><i className="far fa-clock me-1" />{time}</div>}
                {!isOperation && task.qty != null && <div>{L.qty ?? 'Qté'} {formatQty(task.qty)}</div>}
                {task.part_cost && <div>{task.part_cost} {L.per_part_suffix ?? '/ pièce'}</div>}
            </div>
        </div>
    );
}

export default function LineExpandedRow({ line, colSpan, endpoint, L = {} }) {
    const [data, setData] = useState(null);
    const [error, setError] = useState(false);

    useEffect(() => {
        if (!endpoint) return;
        let cancelled = false;
        setData(null);
        setError(false);
        fetch(endpoint.replace('__ID__', line.id), { headers: { Accept: 'application/json' } })
            .then((r) => (r.ok ? r.json() : Promise.reject(r)))
            .then((d) => { if (!cancelled) setData(d); })
            .catch(() => { if (!cancelled) setError(true); });
        return () => { cancelled = true; };
    }, [line.id, endpoint]);

    const detail = data?.detail ?? {};
    const files = data?.files ?? [];
    const tasks = data?.tasks ?? [];
    const totals = data?.part_totals;
    // Vignette : celle de la ligne (écran des lignes), sinon celle renvoyée par l'endpoint (sous-ensembles).
    const planFile = line.plan_file ?? data?.plan_file ?? null;
    const material = [detail.material, detail.thickness ? `${L.thickness_short ?? 'ép.'} ${formatQty(detail.thickness)}` : null, detail.finishing]
        .filter(Boolean).join(' · ');

    return (
        <tr className="line-expanded">
            <td colSpan={colSpan} className="bg-body-tertiary px-3 py-2">
                {data === null && !error ? (
                    <div className="small text-body-secondary py-2">
                        <i className="fas fa-spinner fa-spin me-2" />{L.loading ?? 'Chargement…'}
                    </div>
                ) : error ? (
                    <div className="small text-danger py-2">{L.error ?? 'Erreur'}</div>
                ) : (
                    <div className="d-flex flex-wrap align-items-start" style={{ gap: '1rem' }}>
                        {/* Notes, matière, fichiers */}
                        <div style={{ flex: '1 1 260px', maxWidth: 420, minWidth: 0 }}>
                            <Note icon="fa-lock" label={L.internal_note ?? 'Note interne'} text={detail.internal_comment} always />
                            <Note icon="fa-user" label={L.customer_note ?? 'Note client'} text={detail.external_comment} always />
                            <Note icon="fa-layer-group" label={L.material ?? 'Matière'} text={material} />
                            {files.length > 0 && (
                                <div className="small">
                                    {files.map((f) => (
                                        <div key={f.id} className="text-truncate">
                                            <a href={f.view_url} target="_blank" rel="noreferrer">
                                                <i className="fas fa-paperclip me-1" />{f.name}
                                            </a>
                                            {f.extension && <span className="badge text-bg-light border ms-1">{f.extension}</span>}
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>

                        {/* Vignette du plan */}
                        {(line.picture || planFile) && (
                            <div className="flex-shrink-0">
                                {line.picture ? (
                                    <img src={`/images/quote-lines/${line.picture}`} alt=""
                                        style={{ width: 180, height: 180, objectFit: 'contain', background: 'var(--bs-body-bg)', border: '1px solid var(--bs-border-color)', borderRadius: 4, display: 'block' }} />
                                ) : planFile.view_url ? (
                                    <a href={planFile.view_url} target="_blank" rel="noreferrer" title={planFile.name}>
                                        <FileThumbnail file={planFile} size={180} />
                                    </a>
                                ) : (
                                    <FileThumbnail file={planFile} size={180} />
                                )}
                            </div>
                        )}

                        {/* Gamme */}
                        <div style={{ flex: '2 1 360px', minWidth: 0 }}>
                            {tasks.length === 0 ? (
                                <div className="small text-body-secondary">{L.no_task ?? 'Aucune tâche pour cette ligne.'}</div>
                            ) : (
                                <div className="d-flex align-items-stretch overflow-auto pb-1" style={{ gap: '0.35rem' }}>
                                    {tasks.map((task, i) => (
                                        <React.Fragment key={task.id}>
                                            {i > 0 && <i className="fas fa-chevron-right text-body-secondary align-self-center small" />}
                                            <TaskCard task={task} L={L} />
                                        </React.Fragment>
                                    ))}
                                </div>
                            )}
                            <div className="d-flex flex-wrap align-items-center mt-2 small" style={{ gap: '1rem' }}>
                                {totals && tasks.length > 0 && (
                                    <>
                                        <span>{L.cost_short ?? 'Coût'} : <strong>{totals.cost}</strong> {L.per_part_suffix ?? '/ pièce'}</span>
                                        <span>{L.part_price_total ?? "Prix d'une pièce"} : <strong>{totals.price}</strong></span>
                                    </>
                                )}
                                {data.task_url && (
                                    <a href={data.task_url}>
                                        <i className="fas fa-folder me-1" />{L.manage_tasks ?? 'Gérer les tâches'}
                                    </a>
                                )}
                            </div>
                        </div>
                    </div>
                )}
            </td>
        </tr>
    );
}

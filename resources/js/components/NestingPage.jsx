import { useState, useMemo, useCallback, useEffect } from 'react';
import { formatQty } from '../utils';

const DEFAULT_BAR_LENGTHS = [
    { id: 'b1', label: '3000 mm', length: 3000, selected: true },
    { id: 'b2', label: '6000 mm', length: 6000, selected: true },
    { id: 'b3', label: '12000 mm', length: 12000, selected: false },
];

const DEFAULT_KERF_MM = 3;

// Clé de matière calculée par le serveur (« 304L » = « Inox 304L ») ;
// à défaut, casse et espaces ignorés.
const materialKey = (key, material) => key ?? String(material ?? '').toLowerCase().replace(/\s+/g, '');

const profileLabel = g => {
    if (!g.y_size) return '—';
    return g.z_size ? `${g.y_size} × ${g.z_size}` : `Ø ${g.y_size}`;
};

// ─── Palette ────────────────────────────────────────────────────────────────
const COLORS = [
    '#4e79a7', '#f28e2b', '#e15759', '#76b7b2', '#59a14f',
    '#edc948', '#b07aa1', '#ff9da7', '#9c755f', '#bab0ac',
];
const pieceColor = i => COLORS[i % COLORS.length];

// ─── 1D packing (barres / tubes) — First-Fit Decreasing avec kerf ──────────
// Pour chaque nouvelle barre, on choisit la longueur standard la plus courte
// qui accepte encore la pièce en cours (moins de chutes qu'un choix par défaut
// systématiquement sur 6000 mm).
function nestBars(pieces, barLengths, kerf) {
    if (!barLengths.length) return [];

    const items = [];
    pieces.forEach((p, pi) => {
        for (let i = 0; i < p.qty; i++) {
            items.push({
                id: p.line_id,
                pieceIndex: pi,
                label: p.label,
                code: p.product_code,
                length: p.length,
                colorIdx: pi,
            });
        }
    });
    items.sort((a, b) => b.length - a.length);

    const maxBarLen = Math.max(...barLengths.map(b => b.length));
    const bars = [];

    for (const item of items) {
        if (item.length > maxBarLen) continue; // trop long pour toute barre dispo

        let placed = false;
        for (const bar of bars) {
            const needsKerf = bar.placements.length > 0;
            const extra = needsKerf ? kerf : 0;
            if (bar.used + extra + item.length <= bar.length) {
                bar.placements.push({ ...item, px: bar.used + extra });
                bar.used += extra + item.length;
                placed = true;
                break;
            }
        }

        if (!placed) {
            const fitting = barLengths.filter(b => item.length <= b.length);
            const best = fitting.reduce((a, b) => a.length <= b.length ? a : b);
            bars.push({
                length: best.length,
                label: best.label,
                used: item.length,
                placements: [{ ...item, px: 0 }],
            });
        }
    }

    return bars.map(b => ({
        length: b.length,
        label: b.label,
        placements: b.placements,
        usedLength: b.used,
    }));
}

// Lien vers le détail de la ligne de commande : matière, épaisseur, cotes et
// fichiers propres à la ligne (lus avant ceux de l'article) — là où se corrige
// une pièce en erreur.
function LineDetailLink({ url }) {
    if (!url) return null;
    return (
        <a href={url} target="_blank" rel="noreferrer" className="ms-1"
            title="Détail de la ligne : matière, épaisseur, cotes, DXF">
            <i className="fas fa-pen-to-square" />
        </a>
    );
}

// Pièce d'un groupe envoyé à NestEngine mais laissée hors du job.
const EXCLUDED_REASONS = {
    no_file:      'ni DXF ni SVG attaché',
    not_dxf:      'SVG seulement, que le moteur installé ne lit pas : joindre le DXF ou mettre NestEngine à jour',
    file_missing: 'fichier DXF introuvable sur le serveur',
};

// Fichier rendu par le moteur : une tôle (v1) ou un schéma de découpe répété
// `repeat` fois (v2, stock multi-formats). En v2, `stockId` dit ce qui est
// consommé : la tôle entière (FULL_SHEET_STOCK_ID) ou une chute (R1, R2…).
const FULL_SHEET_STOCK_ID = 'sheet';
const fileSheets = f => f.repeat || 1;
const isRemnantFile = f => !!f.stockId && f.stockId !== FULL_SHEET_STOCK_ID;
const fileNumber = (f, i) => f.sheetIdx != null
    ? f.sheetIdx + 1
    : (Number(String(f.patternId || '').replace(/^\D+/, '')) || i + 1);

// État d'un job NestEngine, relu toutes les 2 s tant qu'il tourne. Sans jobId : rien.
function useEngineJob(jobId) {
    const [meta, setMeta] = useState({ status: 'pending', files: [] });

    useEffect(() => {
        if (!jobId) return;
        let cancelled = false;
        setMeta({ status: 'pending', files: [] });

        const poll = async () => {
            try {
                const res = await window.axios.get(`/nesting/engine/status/${jobId}`);
                if (cancelled) return;
                setMeta(res.data);
                if (res.data.status === 'pending' || res.data.status === 'running') {
                    setTimeout(poll, 2000);
                }
            } catch (e) {
                if (cancelled) return;
                setMeta({ status: 'error', error: e.response?.data?.error || e.message });
            }
        };
        poll();

        return () => { cancelled = true; };
    }, [jobId]);

    return meta;
}

const isBusy = status => status === 'pending' || status === 'running';

// ─── Groupe rendu par NestEngine (forme exacte, calcul serveur asynchrone) ──
// « Chutes d'abord » (group.remnants_first) : 1re passe sur les chutes seules,
// puis le serveur lance le reliquat sur tôle standard (2e job, v1).
function NestEngineGroupPanel({ group, service, onResult }) {
    const [expanded, setExpanded] = useState(false);
    const jobId = group.job_id;
    const twoPass = !!group.remnants_first;
    const first = useEngineJob(jobId);
    const [follow, setFollow] = useState({ status: 'idle' });
    const second = useEngineJob(follow.jobId || null);
    const remnantById = useMemo(
        () => new Map((group.remnants || []).map(r => [r.id, r])),
        [group.remnants]
    );

    useEffect(() => {
        if (!twoPass || first.status !== 'done' || follow.status !== 'idle') return;
        setFollow({ status: 'loading' });
        window.axios.post(`/nesting/engine/follow-up/${jobId}`)
            .then(res => setFollow({ status: 'done', jobId: res.data.job_id, parts: res.data.parts }))
            .catch(e => setFollow({ status: 'error', error: e.response?.data?.message || e.message }));
    }, [twoPass, first.status, follow.status, jobId]);

    // Statut d'ensemble des une ou deux passes.
    let status = first.status;
    let error = first.error;
    if (twoPass && status === 'done') {
        if (follow.status === 'error') { status = 'error'; error = follow.error; }
        else if (follow.status !== 'done') status = 'running';
        else if (follow.jobId) { status = second.status; error = second.error; }
    }
    const isRunning = isBusy(status);
    const inSecondPass = twoPass && first.status === 'done' && isRunning;

    const doneFiles = useMemo(() => [
        ...(first.files || []).map(f => ({ ...f, job: jobId, pass: 1 })),
        ...(twoPass && follow.jobId ? (second.files || []) : []).map(f => ({ ...f, job: follow.jobId, pass: 2 })),
    ], [first.files, second.files, jobId, twoPass, follow.jobId]);
    const unplaced = twoPass ? (follow.jobId ? second.unplaced : []) : first.unplaced;

    const sheetsCount = doneFiles.reduce((s, f) => s + fileSheets(f), 0);
    const remnantSheets = doneFiles.filter(isRemnantFile).reduce((s, f) => s + fileSheets(f), 0);
    const fullSheets = sheetsCount - remnantSheets;
    const avgUsage = sheetsCount
        ? Math.round(doneFiles.reduce((s, f) => s + (f.efficiency || 0) * fileSheets(f), 0) / sheetsCount)
        : 0;
    const remnantsOffered = (group.remnants || []).reduce((s, r) => s + r.qty, 0);
    const totalPieces = (group.pieces || []).reduce((s, p) => s + p.qty, 0);

    // Tôles entières et chutes consommées : le tableau « Besoin tôles » de la
    // page ne compte que les tôles entières (les chutes sont déjà en stock).
    useEffect(() => {
        if (status !== 'done') return;
        onResult(jobId, { full: fullSheets, remnants: remnantSheets });
    }, [status, fullSheets, remnantSheets, jobId, onResult]);

    // Les fichiers transmis au moteur sont nommés « {line_id}_{libellé}.dxf » :
    // une erreur qui cite un fichier désigne donc sa ligne de commande.
    const failedLineId = Number(/[\\/](\d+)_[^\\/]*\.(?:dxf|svg)/i.exec(error || '')?.[1]);
    const failedPiece = failedLineId
        ? (group.pieces || []).find(p => p.line_id === failedLineId)
        : null;

    return (
        <div className="mb-3 border rounded">
            <div className="d-flex align-items-center p-2 bg-body-tertiary" style={{ cursor: 'pointer' }} onClick={() => setExpanded(!expanded)}>
                <i className={`fas fa-chevron-${expanded ? 'down' : 'right'} me-2`} />
                <strong className="me-2">{group.material}</strong>
                <span className="badge text-bg-secondary me-2">{group.thickness} mm</span>
                {service && (
                    <span className="badge me-2" style={{ background: service.service_color || '#6c757d', color: '#fff' }}>
                        {service.service_label}
                    </span>
                )}
                <span className="badge text-bg-info me-2">{formatQty(totalPieces)} pièce(s)</span>
                {twoPass && (
                    <span className="badge text-bg-light border me-2" title="Chutes du stock d'abord, puis tôle standard">
                        <i className="fas fa-recycle me-1 text-success" />Chutes d'abord
                    </span>
                )}
                {isRunning ? (
                    <span className="badge text-bg-warning me-2">
                        <i className="fas fa-spinner fa-spin me-1" />{inSecondPass ? 'tôle standard' : status}
                    </span>
                ) : status === 'done' ? (
                    <>
                        <span className="badge text-bg-primary me-2">{fullSheets} tôle(s)</span>
                        {remnantSheets > 0 && (
                            <span className="badge text-bg-success me-2" title="Chutes du stock utilisées">
                                <i className="fas fa-recycle me-1" />{remnantSheets} chute(s)
                            </span>
                        )}
                        <span className={`badge me-2 ${avgUsage < 40 ? 'text-bg-warning' : 'text-bg-success'}`}>{avgUsage}%</span>
                    </>
                ) : status === 'error' ? (
                    <span className="badge text-bg-danger me-2">Erreur</span>
                ) : null}
                <span className="ms-auto badge text-bg-dark">
                    <i className="fas fa-star me-1" />Forme exacte
                </span>
            </div>

            {expanded && (
                <div className="p-2">
                    {status === 'error' && (
                        <div className="alert alert-danger py-1 px-2 small mb-2">
                            NestEngine : {error || 'erreur inconnue'}
                            {failedPiece && (
                                <div className="mt-1">
                                    Pièce en cause : {failedPiece.order_code} — {failedPiece.label}
                                    <LineDetailLink url={failedPiece.detail_url} />
                                </div>
                            )}
                        </div>
                    )}

                    {group.excluded_pieces?.length > 0 && (
                        <div className="alert alert-warning py-1 px-2 small mb-2">
                            <div className="mb-1">
                                {group.excluded_pieces.length} pièce(s) écartée(s) de l'imbrication :
                            </div>
                            <ul className="mb-0 ps-3">
                                {group.excluded_pieces.map(p => (
                                    <li key={p.line_id}>
                                        <a href={`/orders/${p.order_id}`} target="_blank" rel="noreferrer">{p.order_code}</a>
                                        {' '}— {p.product_code && <code>{p.product_code}</code>} {p.label} (×{formatQty(p.qty)}) :
                                        {' '}{EXCLUDED_REASONS[p.reason] || p.reason}
                                        <LineDetailLink url={p.detail_url} />
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}

                    <RemnantsNotice group={group} remnantsOffered={remnantsOffered}
                        remnantSheets={status === 'done' ? remnantSheets : null} />

                    {status === 'done' && group.order_colors?.length > 0 && (
                        <div className="d-flex flex-wrap gap-2 small mb-2">
                            {group.order_colors.map(o => (
                                <a key={o.order_id} href={`/orders/${o.order_id}`} target="_blank" rel="noreferrer"
                                    className="d-inline-flex align-items-center text-decoration-none">
                                    <span className="d-inline-block me-1 rounded-1 border"
                                        style={{ width: 14, height: 14, background: o.color }} />
                                    {o.order_code}
                                </a>
                            ))}
                        </div>
                    )}

                    {status === 'done' && unplaced?.length > 0 && (
                        <div className="alert alert-warning py-1 px-2 small mb-2">
                            {unplaced.length} pièce(s) non placée(s) : {unplaced.slice(0, 8).join(', ')}
                            {unplaced.length > 8 && ` … et ${unplaced.length - 8} de plus`}
                        </div>
                    )}

                    {isRunning && (
                        <div className="text-center py-3 text-muted">
                            <i className="fas fa-spinner fa-spin fa-2x" />
                            <div className="mt-2 small">
                                {inSecondPass ? (
                                    <>
                                        Chutes faites ({remnantSheets} utilisée(s)) — reliquat
                                        {follow.parts ? ` de ${follow.parts} pièce(s)` : ''} sur tôle standard {group.sheet_format?.x} × {group.sheet_format?.y} mm
                                    </>
                                ) : twoPass ? (
                                    <>Imbrication sur {remnantsOffered} chute(s) du stock ({group.parts_prepared || '?'} pièce(s)), tôle standard ensuite</>
                                ) : (
                                    <>
                                        Imbrication en cours ({group.parts_prepared || '?'} pièce(s), format {group.sheet_format?.x} × {group.sheet_format?.y} mm
                                        {remnantsOffered > 0 && ` + ${remnantsOffered} chute(s) du stock`})
                                    </>
                                )}
                            </div>
                        </div>
                    )}

                    {status === 'done' && twoPass && !doneFiles.some(f => f.pass === 1) && (
                        <div className="small text-muted mb-2">Aucune pièce ne rentre dans les chutes proposées.</div>
                    )}

                    {status === 'done' && doneFiles.map((f, i) => {
                        const num = fileNumber(f, i);
                        const remnant = isRemnantFile(f) ? remnantById.get(f.stockId) : null;
                        const passTitle = twoPass && (i === 0 || doneFiles[i - 1].pass !== f.pass)
                            ? (f.pass === 1 ? '1. Sur chutes du stock' : `2. Reliquat sur tôle standard ${formatQty(group.sheet_format?.x)} × ${formatQty(group.sheet_format?.y)}`)
                            : null;
                        return (
                            <div key={`${f.job}-${num}`}>
                                {passTitle && <h6 className="mt-2 mb-1 small fw-bold">{passTitle}</h6>}
                                <div className={`mb-2 border p-1 bg-body ${remnant ? 'border-success' : ''}`}>
                                    <div className="d-flex justify-content-between align-items-center px-1 mb-1">
                                        <small>
                                            {f.patternId ? (
                                                <>
                                                    <strong>Schéma {f.patternId}</strong>
                                                    {fileSheets(f) > 1 && <span className="badge text-bg-primary ms-2">× {fileSheets(f)}</span>}
                                                    {isRemnantFile(f) ? (
                                                        <span className="badge text-bg-success ms-2">
                                                            <i className="fas fa-recycle me-1" />Chute {formatQty(f.w)} × {formatQty(f.h)}
                                                            {remnant?.product_code && ` · ${remnant.product_code}`}
                                                            {remnant?.batch_code && ` · lot ${remnant.batch_code}`}
                                                            {remnant?.location && ` · ${remnant.location}`}
                                                        </span>
                                                    ) : (
                                                        <span className="text-muted ms-2">Tôle {formatQty(f.w)} × {formatQty(f.h)}</span>
                                                    )}
                                                </>
                                            ) : (
                                                <strong>Tôle {num}</strong>
                                            )}
                                            {f.placed != null && (
                                                <span className="text-muted ms-2">
                                                    {f.placed} pièce(s){f.patternId && ' par tôle'}
                                                </span>
                                            )}
                                        </small>
                                        <div>
                                            <small className={f.efficiency < 40 ? 'text-warning' : 'text-success'}>
                                                Utilisation {Math.round(f.efficiency)}%
                                            </small>
                                            <a
                                                className="btn btn-sm btn-outline-secondary ms-2 py-0"
                                                href={`/nesting/engine/download/${f.job}/${num}`}
                                                title="Télécharger le DXF"
                                            >
                                                <i className="fas fa-download" />
                                            </a>
                                        </div>
                                    </div>
                                    <img
                                        src={`/nesting/engine/preview/${f.job}/${num}`}
                                        alt={`Tôle ${num}`}
                                        style={{ width: '100%', maxWidth: 720, background: '#f6f6f6', border: '1px solid #999' }}
                                    />
                                </div>
                            </div>
                        );
                    })}
                </div>
            )}
        </div>
    );
}

// Chutes du stock proposées au moteur pour ce groupe (option NESTENGINE_USE_REMNANTS).
function RemnantsNotice({ group, remnantsOffered, remnantSheets }) {
    const notes = [];
    if (remnantsOffered > 0) {
        notes.push(remnantSheets == null
            ? `${remnantsOffered} chute(s) du stock proposée(s) au moteur.`
            : group.remnants_first
                ? `Chutes d'abord : ${remnantSheets} chute(s) utilisée(s) sur ${remnantsOffered} proposée(s), le reste des pièces sur tôle standard.`
                : `${remnantSheets} chute(s) utilisée(s) sur ${remnantsOffered} proposée(s). Le moteur prend d'abord le format qui place le plus de pièces : les chutes servent surtout à finir le groupe.`);
    }
    if (group.remnants_none) {
        notes.push(`Aucune chute de ${group.material} ép. ${group.thickness} mm en stock${group.remnants_with_drawing > 0 ? ' sans dessin de contour' : ''} : calcul fait sur la tôle standard seulement.`);
    }
    if (group.remnants_unsupported) {
        notes.push('Des chutes sont en stock, mais le moteur installé ne sait imbriquer que sur un format (NestEngine 1.1.0 ou plus récent requis) : calcul fait sur la tôle entière seulement.');
    }
    if (group.remnants_already_offered) {
        notes.push('Les chutes de cette matière et épaisseur sont déjà proposées à l\'imbrication d\'un autre moyen de débit.');
    }
    if (group.remnants_with_drawing > 0) {
        notes.push(`${group.remnants_with_drawing} chute(s) avec un dessin de contour non proposée(s) : le moteur n'imbrique que sur des rectangles.`);
    }
    if (!notes.length) return null;

    return (
        <div className="alert alert-light border py-1 px-2 small mb-2">
            <i className="fas fa-recycle me-1 text-success" />
            {notes.map((n, i) => <div key={i} className="d-inline">{i > 0 && ' '}{n}</div>)}
        </div>
    );
}

// ─── Groupe tôle non envoyé à NestEngine ────────────────────────────────────
// Plus de calcul local de repli : le groupe est listé avec la raison.
const SKIPPED_REASONS = {
    no_cad_file:      'Aucun fichier DXF / SVG attaché à ces pièces : NestEngine imbrique sur le contour réel, les cotes de la ligne ne suffisent pas.',
    no_dxf_file:      'Aucune de ces pièces n\'a de fichier DXF, et le moteur installé ne lit pas les SVG : joindre le DXF de la pièce (article ou ligne de commande) ou mettre NestEngine à jour.',
    files_unreadable: 'Les fichiers DXF / SVG n\'ont pas pu être transmis au moteur d\'imbrication.',
    job_failed:       'Le moteur d\'imbrication a refusé le calcul de ce groupe (voir le journal Laravel).',
};

function SkippedGroupPanel({ group, service }) {
    const [expanded, setExpanded] = useState(false);
    const pieces = group.pieces;
    const totalPieces = pieces.reduce((s, p) => s + p.qty, 0);

    return (
        <div className="mb-3 border rounded border-warning">
            <div
                className="d-flex align-items-center p-2 bg-body-tertiary"
                style={{ cursor: 'pointer' }}
                onClick={() => setExpanded(!expanded)}
            >
                <i className={`fas fa-chevron-${expanded ? 'down' : 'right'} me-2`} />
                <strong className="me-2">{group.material}</strong>
                <span className="badge text-bg-secondary me-2">{group.thickness} mm</span>
                {service && (
                    <span
                        className="badge me-2"
                        style={{
                            background: service.service_color || '#6c757d',
                            color: '#fff',
                        }}
                    >
                        {service.service_label}
                    </span>
                )}
                <span className="badge text-bg-info me-2">{formatQty(totalPieces)} pièce(s)</span>
                <span className="badge text-bg-warning me-2">Non imbriqué</span>
            </div>

            {expanded && (
                <div className="p-2">
                    <div className="alert alert-warning py-1 px-2 small">
                        {SKIPPED_REASONS[group.engine_skipped] || SKIPPED_REASONS.files_unreadable}
                    </div>
                    <table className="table table-sm table-striped mb-0" style={{ fontSize: '0.82em' }}>
                        <thead className="table-light">
                            <tr>
                                <th>Article</th>
                                <th>Commande</th>
                                <th className="text-end">X mm</th>
                                <th className="text-end">Y mm</th>
                                <th className="text-end">Qté</th>
                            </tr>
                        </thead>
                        <tbody>
                            {pieces.map(p => (
                                <tr key={p.line_id}>
                                    <td><code>{p.product_code}</code> - {p.label}<LineDetailLink url={p.detail_url} /></td>
                                    <td><a href={`/orders/${p.order_id}`} target="_blank" rel="noreferrer">{p.order_code}</a></td>
                                    <td className="text-end">{p.x_line > 0 ? Math.round(p.x_line) : '—'}</td>
                                    <td className="text-end">{p.y_line > 0 ? Math.round(p.y_line) : '—'}</td>
                                    <td className="text-end">{formatQty(p.qty)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </div>
    );
}

// ─── Écran « disponible dans la version commerciale » ──────────────────────
// Même présentation que l'outillage presse plieuse (styles partagés :
// include/commercial-feature-styles.blade.php), textes fournis par la vue.
function CommercialFeature({ t }) {
    const points = [
        { icon: 'fa-shapes',         key: 'shape' },
        { icon: 'fa-th-large',       key: 'sheets' },
        { icon: 'fa-shopping-cart',  key: 'stock' },
    ];

    return (
        <div className="commercial-feature mt-0">
            <div className="commercial-feature__hero">
                <span className="commercial-feature__badge"><i className="fas fa-star me-1" />{t.badge}</span>
                <div className="commercial-feature__icon"><i className="fas fa-th" /></div>
                <h2 className="commercial-feature__title">{t.title}</h2>
                <p className="commercial-feature__lead">{t.lead}</p>
            </div>

            <div className="commercial-feature__body">
                <div className="row">
                    {points.map(p => (
                        <div key={p.key} className="col-md-4 mb-3">
                            <div className="commercial-feature__point">
                                <i className={`fas ${p.icon}`} />
                                <h5>{t[`${p.key}_title`]}</h5>
                                <p>{t[`${p.key}_text`]}</p>
                            </div>
                        </div>
                    ))}
                </div>

                <div className="text-center mt-2">
                    <a href="https://nest2prod.com/" target="_blank" rel="noopener" className="btn btn-primary btn-lg commercial-feature__cta">
                        <i className="fas fa-envelope me-2" />{t.contact}
                    </a>
                    <div className="text-muted small mt-2">
                        <i className="fas fa-external-link-alt me-1" />nest2prod.com
                    </div>
                </div>
            </div>
        </div>
    );
}

// ─── Rendu SVG d'une barre imbriquée (horizontal 1D) ───────────────────────
function BarSvg({ bar, index, kerf }) {
    const { length, placements, usedLength, label } = bar;
    const displayW = 640;
    const barH    = 26;
    const scale   = displayW / length;
    const usage   = Math.round(usedLength / length * 100);
    const waste   = length - usedLength;

    return (
        <div className="mb-2 border p-1 bg-body">
            <div className="d-flex justify-content-between align-items-center px-1 mb-1">
                <small>
                    <strong>Barre {index + 1}</strong> - {label}
                    <span className="text-muted ms-2">chute {Math.round(waste)} mm</span>
                </small>
                <small className={usage < 60 ? 'text-warning' : 'text-success'}>
                    Utilisation {usage}%
                </small>
            </div>
            <svg width={displayW} height={barH + 4} style={{ background: '#f6f6f6', border: '1px solid #999' }}>
                {placements.map((p, i) => {
                    const wPx = p.length * scale;
                    const xPx = p.px * scale;
                    return (
                        <g key={i}>
                            <rect
                                x={xPx}
                                y={2}
                                width={wPx}
                                height={barH}
                                fill={pieceColor(p.colorIdx)}
                                fillOpacity="0.7"
                                stroke="#222"
                                strokeWidth="0.5"
                            />
                            {wPx > 30 && (
                                <text
                                    x={xPx + wPx / 2}
                                    y={barH / 2 + 6}
                                    fontSize="9"
                                    fill="#111"
                                    textAnchor="middle"
                                    style={{ pointerEvents: 'none' }}
                                >
                                    {Math.round(p.length)}
                                </text>
                            )}
                        </g>
                    );
                })}
                {/* chute finale (visuelle) */}
                {waste > 0 && (
                    <rect
                        x={usedLength * scale}
                        y={2}
                        width={waste * scale}
                        height={barH}
                        fill="url(#hatch)"
                        fillOpacity="0.15"
                    />
                )}
                <defs>
                    <pattern id="hatch" width="6" height="6" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
                        <rect width="6" height="6" fill="#666" />
                        <line x1="0" y1="0" x2="0" y2="6" stroke="#fff" strokeWidth="2" />
                    </pattern>
                </defs>
            </svg>
        </div>
    );
}

// ─── Groupe barre (matière + profil) ────────────────────────────────────────
function BarGroupPanel({ group, barLengths, kerf, service }) {
    const [expanded, setExpanded] = useState(false);
    const pieces  = group.pieces;
    const results = useMemo(
        () => (pieces.length && barLengths.length) ? nestBars(pieces, barLengths, kerf) : [],
        [pieces, barLengths, kerf]
    );

    const totalPieces = pieces.reduce((s, p) => s + p.qty, 0);
    const totalLength = pieces.reduce((s, p) => s + p.length * p.qty, 0);
    const byLength = results.reduce((acc, r) => {
        acc[r.label] = (acc[r.label] || 0) + 1;
        return acc;
    }, {});
    const avgUsage = results.length
        ? Math.round(results.reduce((s, r) => s + r.usedLength / r.length, 0) / results.length * 100)
        : 0;

    return (
        <div className="mb-3 border rounded">
            <div
                className="d-flex align-items-center p-2 bg-body-tertiary"
                style={{ cursor: 'pointer' }}
                onClick={() => setExpanded(!expanded)}
            >
                <i className={`fas fa-chevron-${expanded ? 'down' : 'right'} me-2`} />
                <i className="fas fa-grip-lines-vertical me-2 text-muted" title="Nesting barre / tube" />
                <strong className="me-2">{group.material}</strong>
                <span className="badge text-bg-secondary me-2">{profileLabel(group)}</span>
                {service && (
                    <span
                        className="badge me-2"
                        style={{ background: service.service_color || '#6c757d', color: '#fff' }}
                    >
                        {service.service_label}
                    </span>
                )}
                <span className="badge text-bg-info me-2">{formatQty(totalPieces)} pièce(s)</span>
                <span className="badge text-bg-primary me-2">{results.length} barre(s)</span>
                {results.length > 0 && (
                    <span className={`badge me-2 ${avgUsage < 60 ? 'text-bg-warning' : 'text-bg-success'}`}>
                        {avgUsage}%
                    </span>
                )}
                <span className="ms-auto text-muted small">
                    {Object.entries(byLength).map(([l, n]) => `${n}× ${l}`).join('  |  ')}
                    {totalLength > 0 && <span className="ms-2">total débit {Math.round(totalLength)} mm</span>}
                </span>
            </div>

            {expanded && (
                <div className="p-2">
                    <table className="table table-sm table-striped mb-2" style={{ fontSize: '0.82em' }}>
                        <thead className="table-light">
                            <tr>
                                <th>Article</th>
                                <th>Commande</th>
                                <th className="text-end">Longueur mm</th>
                                <th className="text-end">Qté</th>
                            </tr>
                        </thead>
                        <tbody>
                            {pieces.map((p, i) => (
                                <tr key={p.line_id}>
                                    <td>
                                        <span style={{
                                            display: 'inline-block',
                                            width: 8, height: 8,
                                            background: pieceColor(i),
                                            borderRadius: 2,
                                            marginRight: 4,
                                        }} />
                                        <code>{p.product_code}</code> - {p.label}
                                    </td>
                                    <td><a href={`/orders/${p.order_id}`} target="_blank" rel="noreferrer">{p.order_code}</a></td>
                                    <td className="text-end">{Math.round(p.length)}</td>
                                    <td className="text-end">{formatQty(p.qty)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>

                    {results.length === 0 && (
                        <div className="alert alert-warning py-1 px-2 small">
                            Aucune longueur de barre sélectionnée ne peut accueillir ces pièces.
                        </div>
                    )}

                    {results.map((b, i) => <BarSvg key={i} bar={b} index={i} kerf={kerf} />)}
                </div>
            )}
        </div>
    );
}

// ─── Animation de nesting (illustration pendant le loading) ─────────────────
function NestingAnimation() {
    const SHEET_W = 480;
    const SHEET_H = 240;

    // A curated palette of "pieces" — varied enough that shelf packing looks alive.
    const CANDIDATES = useMemo(() => [
        { w: 120, h: 80 }, { w: 90, h: 60 }, { w: 60, h: 60 }, { w: 140, h: 40 },
        { w: 100, h: 100 }, { w: 50, h: 80 }, { w: 70, h: 50 }, { w: 160, h: 30 },
        { w: 80, h: 40 }, { w: 40, h: 40 }, { w: 110, h: 55 }, { w: 45, h: 90 },
    ], []);

    const [placed, setPlaced] = useState([]);
    const stateRef = useMemo(() => ({ rowX: 0, rowY: 0, rowH: 0, idx: 0 }), []);

    useEffect(() => {
        const id = setInterval(() => {
            setPlaced(prev => {
                const c = CANDIDATES[stateRef.idx % CANDIDATES.length];
                stateRef.idx++;

                // fits on current row
                if (stateRef.rowX + c.w <= SHEET_W) {
                    const placement = {
                        x: stateRef.rowX, y: stateRef.rowY, w: c.w, h: c.h,
                        color: pieceColor(stateRef.idx),
                    };
                    stateRef.rowX += c.w;
                    stateRef.rowH = Math.max(stateRef.rowH, c.h);
                    return [...prev, placement];
                }

                // new row
                const newRowY = stateRef.rowY + stateRef.rowH;
                if (newRowY + c.h <= SHEET_H) {
                    stateRef.rowY = newRowY;
                    stateRef.rowH = c.h;
                    stateRef.rowX = c.w;
                    const placement = {
                        x: 0, y: newRowY, w: c.w, h: c.h,
                        color: pieceColor(stateRef.idx),
                    };
                    return [...prev, placement];
                }

                // sheet full — reset and start over
                stateRef.rowX = 0;
                stateRef.rowY = 0;
                stateRef.rowH = 0;
                return [];
            });
        }, 220);

        return () => clearInterval(id);
    }, [CANDIDATES, stateRef]);

    return (
        <svg
            width={SHEET_W}
            height={SHEET_H}
            style={{
                background: '#f6f6f6',
                border: '2px solid #444',
                borderRadius: 4,
                maxWidth: '100%',
            }}
        >
            {placed.map((p, i) => (
                <rect
                    key={i}
                    x={p.x}
                    y={p.y}
                    width={p.w}
                    height={p.h}
                    fill={p.color}
                    fillOpacity="0.8"
                    stroke="#222"
                    strokeWidth="0.8"
                    style={{
                        animation: 'nesting-drop 0.25s ease-out',
                        transformOrigin: `${p.x + p.w / 2}px ${p.y + p.h / 2}px`,
                    }}
                />
            ))}
            <style>{`
                @keyframes nesting-drop {
                    0%   { opacity: 0; transform: scale(0.6); }
                    100% { opacity: 1; transform: scale(1); }
                }
            `}</style>
        </svg>
    );
}

// ─── Composant principal ────────────────────────────────────────────────────
/** Ouvre l'écran de réapprovisionnement pré-rempli (nouvel onglet : le résultat reste affiché). */
function PurchaseNeedsButton({ needs, pending }) {
    if (!needs.url && !needs.unmatched) return null;
    return (
        <span className="ms-auto d-flex align-items-center gap-2">
            {needs.unmatched > 0 && (
                <small className="text-danger" title="Créez l'article de stock correspondant pour pouvoir le commander">
                    <i className="fas fa-exclamation-triangle me-1" />{needs.unmatched} sans article de stock
                </small>
            )}
            {needs.url && (
                pending ? (
                    <button type="button" className="btn btn-sm btn-warning" disabled title="Attendez la fin des imbrications">
                        <i className="fas fa-cart-plus me-1" />Commander
                    </button>
                ) : (
                    <a href={needs.url} target="_blank" rel="noreferrer" className="btn btn-sm btn-warning"
                        title="Préparer les commandes d'achat (brouillon) avec les quantités à commander">
                        <i className="fas fa-cart-plus me-1" />Commander
                    </a>
                )
            )}
        </span>
    );
}

const REMNANTS_FIRST_KEY = 'nesting_remnants_first';
const SPACING_KEY = 'nesting_spacing';

export default function NestingPage({ engineEnabled = false, remnantsEnabled = false, defaultSpacing = 5, commercial = {}, reorderUrl = null }) {
    // Écart entre pièces (et au bord de la tôle) envoyé au moteur, mémorisé par
    // navigateur ; vide = valeur de l'instance (NESTENGINE_SPACING).
    const [spacing, setSpacingState] = useState(() => {
        try { return window.localStorage.getItem(SPACING_KEY) ?? ''; } catch { return ''; }
    });
    const setSpacing = value => {
        setSpacingState(value);
        try {
            if (value === '') window.localStorage.removeItem(SPACING_KEY);
            else window.localStorage.setItem(SPACING_KEY, value);
        } catch { /* stockage indisponible */ }
    };
    // « Chutes d'abord », mémorisé par navigateur.
    const [remnantsFirst, setRemnantsFirstState] = useState(() => {
        try { return window.localStorage.getItem(REMNANTS_FIRST_KEY) === '1'; } catch { return false; }
    });
    const setRemnantsFirst = value => {
        setRemnantsFirstState(value);
        try { window.localStorage.setItem(REMNANTS_FIRST_KEY, value ? '1' : '0'); } catch { /* stockage indisponible */ }
    };
    const [barLengths, setBarLengths] = useState(DEFAULT_BAR_LENGTHS);
    const [kerf, setKerf]             = useState(DEFAULT_KERF_MM);
    const [includeOpen, setIncludeOpen] = useState(false);
    // Plage sur la date de livraison des lignes ; vide = toutes les commandes.
    const [deliveryFrom, setDeliveryFrom] = useState('');
    const [deliveryTo, setDeliveryTo]     = useState('');
    const [services, setServices]     = useState([]);
    const [serviceIds, setServiceIds] = useState(new Set());
    const [sheetStock, setSheetStock] = useState([]);
    const [barStock, setBarStock]     = useState([]);
    const [data, setData]             = useState(null);
    const [loading, setLoading]       = useState(false);
    const [error, setError]           = useState(null);
    const [showCommercial, setShowCommercial] = useState(false);
    // Tôles entières et chutes rendues par chaque job NestEngine terminé, par job_id.
    const [engineResults, setEngineResults] = useState({});

    const activeBarLengths = barLengths.filter(b => b.selected);

    const handleEngineResult = useCallback((jobId, result) => {
        setEngineResults(prev => (
            prev[jobId]?.full === result.full && prev[jobId]?.remnants === result.remnants
                ? prev
                : { ...prev, [jobId]: result }
        ));
    }, []);

    const toggleBarLength = id => setBarLengths(bs =>
        bs.map(b => b.id === id ? { ...b, selected: !b.selected } : b)
    );

    const toggleService = id => setServiceIds(prev => {
        const next = new Set(prev);
        if (next.has(id)) next.delete(id); else next.add(id);
        return next;
    });

    useEffect(() => {
        window.axios.get('/nesting/services')
            .then(r => {
                setServices(r.data);
                setServiceIds(new Set(r.data.map(s => s.id)));
            })
            .catch(err => {
                console.error('Chargement services nesting échoué', err);
                setError('Impossible de charger les moyens de débit. '
                    + (err.response?.status === 404
                        ? 'La route /nesting/services n\'existe pas côté serveur (déploiement backend requis).'
                        : 'Vérifie la console.'));
                setServices([]);
            });

        // Sans moteur d'imbrication il n'y a pas de besoin à croiser avec le stock.
        if (!engineEnabled) return;

        window.axios.get('/nesting/sheet-stock')
            .then(r => setSheetStock(r.data))
            .catch(err => {
                console.warn('Chargement stock tôles échoué', err);
                setSheetStock([]);
            });

        window.axios.get('/nesting/bar-stock')
            .then(r => setBarStock(r.data))
            .catch(err => {
                console.warn('Chargement stock barres échoué', err);
                setBarStock([]);
            });
    }, [engineEnabled]);

    // Index the raw material stock by (material|thickness|format) for O(1) lookup.
    // Format matching is non-oriented: 3000×1500 also matches 1500×3000.
    const stockIndex = useMemo(() => {
        const map = new Map();
        for (const s of sheetStock) {
            const mat = materialKey(s.material_key, s.material);
            const th  = s.thickness.toFixed(3);
            const dims = [s.x_size, s.y_size].sort((a, b) => b - a);
            const key = `${mat}|${th}|${dims[0]}x${dims[1]}`;
            const cur = map.get(key) || { stock_qty: 0, incoming_qty: 0, products: [] };
            cur.stock_qty += s.stock_qty;
            cur.incoming_qty += s.incoming_qty || 0;
            cur.products.push({ id: s.id, code: s.code, label: s.label });
            map.set(key, cur);
        }
        return map;
    }, [sheetStock]);

    const lookupStock = useCallback((matKey, thickness, formatLabel) => {
        const mat = matKey;
        const th  = Number(thickness).toFixed(3);
        // formatLabel comes in like "3000 × 1500" — parse and sort
        const parts = formatLabel.split(/\s*×\s*/).map(Number);
        if (parts.length !== 2 || parts.some(isNaN)) return null;
        const dims = parts.sort((a, b) => b - a);
        return stockIndex.get(`${mat}|${th}|${dims[0]}x${dims[1]}`) || null;
    }, [stockIndex]);

    const handleCompute = useCallback(async () => {
        // Version open source : pas de calcul, le bouton présente l'offre.
        if (!engineEnabled) {
            setShowCommercial(true);
            return;
        }

        setLoading(true);
        setError(null);
        setData(null);
        setEngineResults({});

        try {
            // Le serveur regroupe les pièces et envoie chaque groupe tôle à
            // NestEngine ; la géométrie est lue côté moteur, pas ici.
            const res = await window.axios.post('/nesting/compute', {
                include_open: includeOpen,
                remnants_first: remnantsEnabled && remnantsFirst,
                spacing: spacing === '' ? null : Number(spacing),
                service_ids: Array.from(serviceIds),
                delivery_from: deliveryFrom || null,
                delivery_to: deliveryTo || null,
            });
            setData(res.data);
        } catch (e) {
            setError(e.response?.data?.message || 'Erreur serveur.');
        } finally {
            setLoading(false);
        }
    }, [engineEnabled, remnantsEnabled, remnantsFirst, spacing, includeOpen, serviceIds, deliveryFrom, deliveryTo]);

    // Raccourci « jusqu'à J+n » : la borne de début reste vide pour garder les
    // lignes en retard, qui sont toujours à débiter.
    const setHorizon = days => {
        const d = new Date();
        d.setDate(d.getDate() + days);
        const pad = n => String(n).padStart(2, '0');
        setDeliveryFrom('');
        setDeliveryTo(`${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`);
    };

    // Sheet summary — sheets returned by NestEngine per (material, thickness,
    // sheet format). Groups still computing are counted apart.
    // Les chutes consommées (v2) sont déjà en stock : comptées à part, jamais
    // dans le besoin à commander.
    const { summary, pendingJobs, remnantsUsed } = useMemo(() => {
        if (!data) return { summary: null, pendingJobs: 0, remnantsUsed: 0 };
        const counter = new Map();
        let pending = 0;
        let remnants = 0;
        for (const svc of data.services) {
            for (const g of svc.groups) {
                if (!g.job_id) continue;
                const result = engineResults[g.job_id];
                if (result === undefined) { pending++; continue; }
                remnants += result.remnants;
                const count = result.full;
                if (!count) continue;
                const format = `${g.sheet_format.x} × ${g.sheet_format.y}`;
                const matKey = materialKey(g.material_key, g.material);
                const key = `${matKey}|${g.thickness}|${format}`;
                const cur = counter.get(key) || {
                    material: g.material, material_key: matKey, thickness: g.thickness,
                    format, count: 0,
                };
                cur.count += count;
                counter.set(key, cur);
            }
        }
        const rows = Array.from(counter.values()).sort((a, b) =>
            a.material.localeCompare(b.material)
            || a.thickness - b.thickness
            || a.format.localeCompare(b.format)
        );
        return { summary: rows, pendingJobs: pending, remnantsUsed: remnants };
    }, [data, engineResults]);

    // Bar summary — total bars per (material, profile, standard length)
    const barSummary = useMemo(() => {
        if (!data) return null;
        const counter = new Map();
        for (const svc of data.services) {
            for (const g of svc.groups) {
                if (g.nest_type !== 'bar' || !g.pieces?.length) continue;
                const results = nestBars(g.pieces, activeBarLengths, kerf);
                for (const r of results) {
                    const profile = profileLabel(g);
                    const matKey = materialKey(g.material_key, g.material);
                    const key = `${matKey}|${profile}|${r.label}`;
                    const cur = counter.get(key) || {
                        material: g.material,
                        material_key: matKey,
                        profile,
                        y_size: g.y_size,
                        z_size: g.z_size,
                        bar_label: r.label,
                        bar_length: r.length,
                        count: 0,
                    };
                    cur.count += 1;
                    counter.set(key, cur);
                }
            }
        }
        return Array.from(counter.values()).sort((a, b) =>
            a.material.localeCompare(b.material)
            || a.profile.localeCompare(b.profile)
            || a.bar_length - b.bar_length
        );
    }, [data, activeBarLengths, kerf]);

    // Index bar stock by (material|profile) — unlike sheets the standard length
    // is not part of the identity: a "20×20 S235" article covers 3m and 6m stock.
    const barStockIndex = useMemo(() => {
        const map = new Map();
        for (const s of barStock) {
            const mat = materialKey(s.material_key, s.material);
            const profileKey = s.z_size
                ? `${s.y_size}x${s.z_size}`
                : `d${s.y_size}`;
            const key = `${mat}|${profileKey}|${s.x_size}`;
            const cur = map.get(key) || { stock_qty: 0, incoming_qty: 0, products: [] };
            cur.stock_qty += s.stock_qty;
            cur.incoming_qty += s.incoming_qty || 0;
            cur.products.push({ id: s.id, code: s.code, label: s.label });
            map.set(key, cur);
        }
        return map;
    }, [barStock]);

    const lookupBarStock = useCallback((matKey, profile, barLength) => {
        const mat = matKey;
        // profile arrives as "20 × 20" or "Ø 20" — normalise to match the index
        const clean = profile.replace(/\s+/g, '');
        const profileKey = clean.startsWith('Ø')
            ? `d${clean.slice(1)}`
            : clean.replace('×', 'x');
        return barStockIndex.get(`${mat}|${profileKey}|${barLength}`) || null;
    }, [barStockIndex]);

    // Quantités « À commander » par article de stock, pour pré-remplir l'écran de
    // réapprovisionnement (une commande d'achat brouillon par fournisseur).
    // Une ligne sans article correspondant ne peut pas être commandée : comptée à part.
    const purchaseNeeds = useCallback((rows, lookup) => {
        const qty = new Map();
        let unmatched = 0;
        (rows || []).forEach((row) => {
            const match = lookup(row);
            if (!match) { unmatched += row.count; return; }
            const toBuy = Math.max(0, row.count - match.stock_qty - match.incoming_qty);
            if (toBuy <= 0 || !match.products.length) return;
            const id = match.products[0].id;
            qty.set(id, (qty.get(id) || 0) + toBuy);
        });
        let url = null;
        if (qty.size > 0 && reorderUrl) {
            const params = new URLSearchParams({ from: 'nesting' });
            qty.forEach((n, id) => params.set(`qty[${id}]`, n));
            url = `${reorderUrl}?${params}`;
        }
        return { url, unmatched };
    }, [reorderUrl]);

    return (
        <div className="row">
            {/* ═══════ Panneau paramètres ═══════ */}
            <div className="col-lg-3">
                <div className="card card-primary card-outline mb-3">
                    <div className="card-header">
                        <h3 className="card-title">
                            <i className="fas fa-cut me-1" />Paramètres
                        </h3>
                    </div>
                    <div className="card-body">

                        <p className="small text-muted mb-3">
                            <i className="fas fa-info-circle me-1" />
                            Le format tôle est choisi d'après les articles matière en stock.
                        </p>

                        <label className="small fw-bold mb-1" htmlFor="spacing-input">
                            Écart entre pièces (tôle)
                        </label>
                        <div className="input-group input-group-sm">
                            <input
                                id="spacing-input"
                                type="number"
                                min="0"
                                max="50"
                                step="0.5"
                                className="form-control"
                                placeholder={String(defaultSpacing)}
                                value={spacing}
                                onChange={e => setSpacing(e.target.value === '' ? '' : String(Math.min(50, Math.max(0, Number(e.target.value) || 0))))}
                            />
                            <span className="input-group-text">mm</span>
                        </div>
                        <div className="form-text small mt-0 mb-3">
                            Sert aussi de marge au bord de la tôle. Vide : {defaultSpacing} mm (réglage de l'instance).
                        </div>

                        <label className="small fw-bold mb-1">Longueurs de barre</label>
                        <div className="mb-3">
                            {barLengths.map(b => (
                                <div key={b.id} className="form-check">
                                    <input
                                        type="checkbox"
                                        className="form-check-input"
                                        id={`bar-${b.id}`}
                                        checked={b.selected}
                                        onChange={() => toggleBarLength(b.id)}
                                    />
                                    <label className="form-check-label" htmlFor={`bar-${b.id}`}>
                                        {b.label}
                                    </label>
                                </div>
                            ))}
                        </div>

                        <label className="small fw-bold mb-1" htmlFor="kerf-input">
                            Trait de scie (kerf)
                        </label>
                        <div className="input-group input-group-sm mb-3">
                            <input
                                id="kerf-input"
                                type="number"
                                min="0"
                                step="0.5"
                                className="form-control"
                                value={kerf}
                                onChange={e => setKerf(Math.max(0, Number(e.target.value) || 0))}
                            />
                            <span className="input-group-text">mm</span>
                        </div>

                        <div className="form-check mb-3">
                            <input
                                type="checkbox"
                                className="form-check-input"
                                id="include-open"
                                checked={includeOpen}
                                onChange={e => setIncludeOpen(e.target.checked)}
                            />
                            <label className="form-check-label small" htmlFor="include-open">
                                Inclure les commandes <strong>ouvertes</strong>
                            </label>
                        </div>

                        {remnantsEnabled && (
                            <div className="form-check mb-3">
                                <input
                                    type="checkbox"
                                    className="form-check-input"
                                    id="remnants-first"
                                    checked={remnantsFirst}
                                    onChange={e => setRemnantsFirst(e.target.checked)}
                                />
                                <label className="form-check-label small" htmlFor="remnants-first">
                                    <i className="fas fa-recycle me-1 text-success" />
                                    Commencer par les <strong>chutes</strong> du stock
                                </label>
                                <div className="form-text small mt-0">
                                    Les pièces sont d'abord imbriquées sur les chutes, le reste sur le format standard.
                                    Décoché : le moteur choisit tôle par tôle le format qui place le plus de pièces.
                                </div>
                            </div>
                        )}

                        <div className="mb-3">
                            <label className="small fw-bold mb-1">Date de livraison des lignes</label>
                            <div className="input-group input-group-sm mb-1">
                                <span className="input-group-text">Du</span>
                                <input
                                    type="date"
                                    className="form-control"
                                    value={deliveryFrom}
                                    max={deliveryTo || undefined}
                                    onChange={e => setDeliveryFrom(e.target.value)}
                                />
                            </div>
                            <div className="input-group input-group-sm mb-1">
                                <span className="input-group-text">Au</span>
                                <input
                                    type="date"
                                    className="form-control"
                                    value={deliveryTo}
                                    min={deliveryFrom || undefined}
                                    onChange={e => setDeliveryTo(e.target.value)}
                                />
                            </div>
                            <div className="d-flex flex-wrap gap-1">
                                {[[14, '2 sem.'], [30, '1 mois'], [90, '3 mois']].map(([days, label]) => (
                                    <button key={days} type="button" className="btn btn-sm py-0 btn-outline-secondary"
                                        title={`Lignes à livrer d'ici ${label}, retards compris`}
                                        onClick={() => setHorizon(days)}>
                                        {label}
                                    </button>
                                ))}
                                {(deliveryFrom || deliveryTo) && (
                                    <button type="button" className="btn btn-sm py-0 btn-outline-secondary"
                                        title="Toutes les dates"
                                        onClick={() => { setDeliveryFrom(''); setDeliveryTo(''); }}>
                                        <i className="fas fa-times" />
                                    </button>
                                )}
                            </div>
                            <small className="text-muted d-block mt-1">
                                Vide = toutes les dates. Les lignes sans date sont écartées dès qu'une borne est posée.
                            </small>
                        </div>

                        {services.length > 0 && (
                            <div className="mb-3">
                                <label className="small fw-bold mb-1">Moyens de débit</label>
                                {services.map(s => (
                                    <div key={s.id} className="form-check">
                                        <input
                                            type="checkbox"
                                            className="form-check-input"
                                            id={`svc-${s.id}`}
                                            checked={serviceIds.has(s.id)}
                                            onChange={() => toggleService(s.id)}
                                        />
                                        <label className="form-check-label" htmlFor={`svc-${s.id}`}>
                                            {s.color && (
                                                <span style={{
                                                    display: 'inline-block',
                                                    width: 10, height: 10,
                                                    background: s.color,
                                                    border: '1px solid #999',
                                                    borderRadius: 2,
                                                    marginRight: 6,
                                                    verticalAlign: 'middle',
                                                }} />
                                            )}
                                            {s.label}
                                        </label>
                                    </div>
                                ))}
                            </div>
                        )}

                        <button
                            className="btn btn-primary w-100"
                            onClick={handleCompute}
                            disabled={loading || (engineEnabled && !serviceIds.size)}
                        >
                            {loading
                                ? <><i className="fas fa-spinner fa-spin me-1" />Calcul…</>
                                : <><i className="fas fa-calculator me-1" />Calculer le besoin</>
                            }
                        </button>

                        {engineEnabled && !serviceIds.size && (
                            <small className="text-dark d-block mt-2">
                                <i className="fas fa-info-circle me-1" />Sélectionne au moins un moyen de débit.
                            </small>
                        )}

                        {data && (
                            <div className="mt-3 pt-3 border-top small">
                                <div className="text-muted">
                                    {data.stats.orders_included} commande(s) analysée(s)<br />
                                    {data.stats.lines_scanned} ligne(s) parcourue(s)
                                </div>
                                {data.stats.lines_without_date > 0 && (
                                    <div className="text-warning-emphasis mt-1">
                                        <i className="fas fa-exclamation-triangle me-1" />
                                        {data.stats.lines_without_date} ligne(s) sans date de livraison écartée(s)
                                    </div>
                                )}
                            </div>
                        )}
                    </div>
                </div>
            </div>

            {/* ═══════ Zone résultats ═══════ */}
            <div className="col-lg-9">
                {error && (
                    <div className="alert alert-danger">
                        <i className="fas fa-exclamation-triangle me-1" />{error}
                    </div>
                )}

                {showCommercial && <CommercialFeature t={commercial} />}

                {!data && !loading && !showCommercial && (
                    <div className="text-center text-muted mt-5 pt-5">
                        <i className="fas fa-th" style={{ fontSize: 48, opacity: 0.2 }} />
                        <p className="mt-3">Sélectionne les moyens de débit et lance le calcul.</p>
                    </div>
                )}

                {loading && (
                    <div className="card mb-3">
                        <div className="card-body text-center py-4">
                            <NestingAnimation />
                            <h5 className="mb-3 mt-3">Envoi au moteur d'imbrication…</h5>
                            <div className="progress mx-auto" style={{ maxWidth: 480, height: 20 }}>
                                <div
                                    className="progress-bar progress-bar-striped progress-bar-animated bg-primary"
                                    role="progressbar"
                                    style={{ width: '100%' }}
                                />
                            </div>
                        </div>
                    </div>
                )}

                {data && (summary?.length > 0 || pendingJobs > 0 || remnantsUsed > 0) && (
                    <div className="card mb-3">
                        <div className="card-header py-2 d-flex align-items-center">
                            <h3 className="card-title h5 mb-0">
                                <i className="fas fa-shopping-cart me-1" />
                                Besoin tôles
                                {sheetStock.length > 0 && (
                                    <small className="text-muted ms-2">
                                        (croisement stock — {sheetStock.length} article(s) tôle matière)
                                    </small>
                                )}
                                {pendingJobs > 0 && (
                                    <small className="text-muted ms-2">
                                        <i className="fas fa-spinner fa-spin me-1" />{pendingJobs} imbrication(s) en cours
                                    </small>
                                )}
                                {remnantsUsed > 0 && (
                                    <small className="text-success ms-2" title="Déjà en stock : non comptées dans le besoin">
                                        <i className="fas fa-recycle me-1" />{remnantsUsed} chute(s) du stock utilisée(s)
                                    </small>
                                )}
                            </h3>
                            {reorderUrl && (
                                <PurchaseNeedsButton
                                    pending={pendingJobs > 0}
                                    needs={purchaseNeeds(summary, (r) => lookupStock(r.material_key, r.thickness, r.format))}
                                />
                            )}
                        </div>
                        <div className="card-body p-0">
                            <table className="table table-sm table-striped mb-0">
                                <thead className="table-light">
                                    <tr>
                                        <th>Matière</th>
                                        <th className="text-end">Épaisseur</th>
                                        <th>Format</th>
                                        <th className="text-end">Besoin</th>
                                        <th>Article stock</th>
                                        <th className="text-end">Stock</th>
                                        <th className="text-end" title="Commandes d'achat émises non encore réceptionnées">
                                            En attente
                                        </th>
                                        <th className="text-end">À commander</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {summary.map((row, i) => {
                                        const match = lookupStock(row.material_key, row.thickness, row.format);
                                        const stockQty = match ? match.stock_qty : 0;
                                        const incomingQty = match ? match.incoming_qty : 0;
                                        const toBuy = Math.max(0, row.count - stockQty - incomingQty);
                                        const covered = (stockQty + incomingQty) >= row.count;
                                        return (
                                            <tr key={i}>
                                                <td><strong>{row.material}</strong></td>
                                                <td className="text-end">{row.thickness} mm</td>
                                                <td>{row.format} mm</td>
                                                <td className="text-end">
                                                    <span className="badge text-bg-primary">{row.count}</span>
                                                </td>
                                                <td>
                                                    {match ? (
                                                        match.products.map((p, j) => (
                                                            <span key={p.id}>
                                                                {j > 0 && ', '}
                                                                <code>{p.code}</code>
                                                            </span>
                                                        ))
                                                    ) : (
                                                        <span className="text-muted small">— aucun article correspondant —</span>
                                                    )}
                                                </td>
                                                <td className="text-end">
                                                    {match ? (
                                                        <span className={stockQty > 0 ? 'text-dark' : 'text-muted'}>
                                                            {stockQty}
                                                        </span>
                                                    ) : (
                                                        <span className="text-muted">—</span>
                                                    )}
                                                </td>
                                                <td className="text-end">
                                                    {match && incomingQty > 0 ? (
                                                        <span className="badge text-bg-info">{incomingQty}</span>
                                                    ) : (
                                                        <span className="text-muted">—</span>
                                                    )}
                                                </td>
                                                <td className="text-end">
                                                    {match ? (
                                                        <span className={`badge ${covered ? 'text-bg-success' : 'text-bg-warning'}`}>
                                                            {toBuy}
                                                        </span>
                                                    ) : (
                                                        <span className="badge text-bg-danger">{row.count}</span>
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                                <tfoot className="table-light">
                                    <tr>
                                        <th colSpan="7" className="text-end">Total à commander</th>
                                        <th className="text-end">
                                            <span className="badge text-bg-dark">
                                                {summary.reduce((s, row) => {
                                                    const match = lookupStock(row.material_key, row.thickness, row.format);
                                                    const stockQty = match ? match.stock_qty : 0;
                                                    const incomingQty = match ? match.incoming_qty : 0;
                                                    return s + Math.max(0, row.count - stockQty - incomingQty);
                                                }, 0)}
                                            </span>
                                        </th>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                )}

                {data && barSummary && barSummary.length > 0 && (
                    <div className="card mb-3">
                        <div className="card-header py-2 d-flex align-items-center">
                            <h3 className="card-title h5 mb-0">
                                <i className="fas fa-grip-lines-vertical me-1" />
                                Besoin barres / tubes
                                {barStock.length > 0 && (
                                    <small className="text-muted ms-2">
                                        (croisement stock — {barStock.length} article(s) barre matière)
                                    </small>
                                )}
                            </h3>
                            {reorderUrl && (
                                <PurchaseNeedsButton
                                    pending={false}
                                    needs={purchaseNeeds(barSummary, (r) => lookupBarStock(r.material_key, r.profile, r.bar_length))}
                                />
                            )}
                        </div>
                        <div className="card-body p-0">
                            <table className="table table-sm table-striped mb-0">
                                <thead className="table-light">
                                    <tr>
                                        <th>Matière</th>
                                        <th>Profil</th>
                                        <th>Longueur barre</th>
                                        <th className="text-end">Besoin</th>
                                        <th>Article stock</th>
                                        <th className="text-end">Stock</th>
                                        <th className="text-end" title="Commandes d'achat émises non encore réceptionnées">
                                            En attente
                                        </th>
                                        <th className="text-end">À commander</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {barSummary.map((row, i) => {
                                        const match = lookupBarStock(row.material_key, row.profile, row.bar_length);
                                        const stockQty = match ? match.stock_qty : 0;
                                        const incomingQty = match ? match.incoming_qty : 0;
                                        const toBuy = Math.max(0, row.count - stockQty - incomingQty);
                                        const covered = (stockQty + incomingQty) >= row.count;
                                        return (
                                            <tr key={i}>
                                                <td><strong>{row.material}</strong></td>
                                                <td>{row.profile}</td>
                                                <td>{row.bar_label}</td>
                                                <td className="text-end">
                                                    <span className="badge text-bg-primary">{row.count}</span>
                                                </td>
                                                <td>
                                                    {match ? (
                                                        match.products.map((p, j) => (
                                                            <span key={p.id}>
                                                                {j > 0 && ', '}
                                                                <code>{p.code}</code>
                                                            </span>
                                                        ))
                                                    ) : (
                                                        <span className="text-muted small">— aucun article correspondant —</span>
                                                    )}
                                                </td>
                                                <td className="text-end">
                                                    {match ? (
                                                        <span className={stockQty > 0 ? 'text-dark' : 'text-muted'}>
                                                            {stockQty}
                                                        </span>
                                                    ) : (
                                                        <span className="text-muted">—</span>
                                                    )}
                                                </td>
                                                <td className="text-end">
                                                    {match && incomingQty > 0 ? (
                                                        <span className="badge text-bg-info">{incomingQty}</span>
                                                    ) : (
                                                        <span className="text-muted">—</span>
                                                    )}
                                                </td>
                                                <td className="text-end">
                                                    {match ? (
                                                        <span className={`badge ${covered ? 'text-bg-success' : 'text-bg-warning'}`}>
                                                            {toBuy}
                                                        </span>
                                                    ) : (
                                                        <span className="badge text-bg-danger">{row.count}</span>
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                                <tfoot className="table-light">
                                    <tr>
                                        <th colSpan="7" className="text-end">Total à commander</th>
                                        <th className="text-end">
                                            <span className="badge text-bg-dark">
                                                {barSummary.reduce((s, row) => {
                                                    const match = lookupBarStock(row.material_key, row.profile, row.bar_length);
                                                    const stockQty = match ? match.stock_qty : 0;
                                                    const incomingQty = match ? match.incoming_qty : 0;
                                                    return s + Math.max(0, row.count - stockQty - incomingQty);
                                                }, 0)}
                                            </span>
                                        </th>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                )}

                {data && data.services.map(svc => (
                    <div key={svc.service_id} className="card mb-3">
                        <div className="card-header py-2" style={{
                            borderLeft: `4px solid ${svc.service_color || '#666'}`,
                        }}>
                            <h3 className="card-title h6 mb-0">
                                <i className="fas fa-cog me-1" />{svc.service_label}
                            </h3>
                        </div>
                        <div className="card-body p-2">
                            {svc.groups.map(g => g.nest_type === 'bar' ? (
                                <BarGroupPanel
                                    key={`bar|${g.material}|${g.y_size}|${g.z_size}`}
                                    group={g}
                                    barLengths={activeBarLengths}
                                    kerf={kerf}
                                    service={svc}
                                />
                            ) : g.job_id ? (
                                <NestEngineGroupPanel
                                    key={`ne|${g.material}|${g.thickness}|${g.job_id}`}
                                    group={g}
                                    service={svc}
                                    onResult={handleEngineResult}
                                />
                            ) : (
                                <SkippedGroupPanel
                                    key={`sheet|${g.material}|${g.thickness}`}
                                    group={g}
                                    service={svc}
                                />
                            ))}
                        </div>
                    </div>
                ))}

                {data && data.missing_geometry.length > 0 && (
                    <AnomalyList
                        title="Sans géométrie ou longueur"
                        subtitle="Tôles : ni fichier vectoriel ni cotes x/y sur la ligne. Barres : longueur (x_size) non renseignée."
                        rows={data.missing_geometry}
                        showMaterial
                    />
                )}

                {data && data.missing_material.length > 0 && (
                    <AnomalyList
                        title="Sans matière / profil"
                        subtitle="Ces pièces n'ont pas de composant matière associé (nest_type sheet ou bar)."
                        rows={data.missing_material}
                    />
                )}

                {data && data.missing_service?.length > 0 && (
                    <AnomalyList
                        title="Sans moyen de débit"
                        subtitle="Ces pièces n'ont aucune tâche associée à un service de débit (is_nesting = true). Elles sont exclues du nesting."
                        rows={data.missing_service}
                        hideService
                    />
                )}
            </div>
        </div>
    );
}

// ─── Liste anomalies ────────────────────────────────────────────────────────
function AnomalyList({ title, subtitle, rows, showMaterial = false, hideService = false }) {
    const [expanded, setExpanded] = useState(false);

    return (
        <div className="card mb-3 border-warning">
            <div
                className="card-header py-2 bg-warning-subtle"
                style={{ cursor: 'pointer' }}
                onClick={() => setExpanded(!expanded)}
            >
                <h3 className="card-title h6 mb-0">
                    <i className={`fas fa-chevron-${expanded ? 'down' : 'right'} me-2`} />
                    <i className="fas fa-exclamation-triangle me-1 text-warning" />
                    {title}
                    <span className="badge text-bg-warning ms-2">{rows.length}</span>
                </h3>
            </div>
            {expanded && (
                <div className="card-body p-0">
                    <p className="p-2 mb-0 small text-muted">{subtitle}</p>
                    <table className="table table-sm mb-0" style={{ fontSize: '0.82em' }}>
                        <thead className="table-light">
                            <tr>
                                <th>Article</th>
                                <th>Commande</th>
                                {!hideService && <th>Moyen de débit</th>}
                                {showMaterial && <>
                                    <th>Matière</th>
                                    <th className="text-end">Épaisseur</th>
                                </>}
                                <th className="text-end">Qté</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map(r => (
                                <tr key={r.line_id}>
                                    <td>
                                        <code>{r.product_code}</code> - {r.label}
                                        <LineDetailLink url={r.detail_url} />
                                    </td>
                                    <td>
                                        <a href={`/orders/${r.order_id}`} target="_blank" rel="noreferrer">
                                            {r.order_code}
                                        </a>
                                    </td>
                                    {!hideService && <td>{r.service_label}</td>}
                                    {showMaterial && <>
                                        <td>{r.material}</td>
                                        <td className="text-end">{r.thickness} mm</td>
                                    </>}
                                    <td className="text-end">{formatQty(r.qty)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </div>
    );
}

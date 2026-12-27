import React, { useState, useEffect, useCallback } from 'react';
import { DataTable, Pagination, StatusBadge, StatusFilter, RowOpenLink } from './table';

// Textes de l'écran (resources/lang/*/billing_ui.php), posés par le composant principal
// avant le rendu de ses enfants ; repli sur le texte français.
let L = {};

const LS_COL_ORDER   = 'proformas_col_order';
const LS_HIDDEN_COLS = 'proformas_hidden_cols';

// { [statu]: { badge, label } } attendu par StatusBadge / StatusFilter ; `label` est
// déjà le texte affiché (aucune clé de traduction : `trans` vide).
const STATUSES = {
    1: { badge: 'text-bg-secondary', get label() { return L.draft ?? 'Brouillon'; } },
    2: { badge: 'text-bg-primary',   get label() { return L.proforma_sent ?? 'Envoyée'; } },
    3: { badge: 'text-bg-warning',   get label() { return L.accepted ?? 'Acceptée'; } },
    4: { badge: 'text-bg-danger',    get label() { return L.refused ?? 'Refusée'; } },
    5: { badge: 'text-bg-success',   get label() { return L.converted ?? 'Convertie'; } },
};
const NO_TRANS = {};

const formatAmount = value => value?.toLocaleString('fr-FR', { style: 'currency', currency: 'EUR' });

function proformaColumns() {
    return [
        { key: 'code',       label: L.code ?? 'Code',       sortable: true,
          render: r => <a href={r.url}>{r.code}</a>, filter: 'text', mobile: 'title', mobileRender: r => r.code },
        { key: 'label',      label: L.label ?? 'Libellé',   sortable: true, filter: 'text', mobile: 'subtitle' },
        { key: 'companie',   label: L.customer ?? 'Client', sortable: true,
          render: r => r.companie?.label, filterValue: r => r.companie?.label, filter: 'text',
          mobile: 'subtitle', mobileOrder: 1 },
        { key: 'contact',    label: L.contact ?? 'Contact', render: r => r.contact?.name },
        { key: 'created_at', label: L.date ?? 'Date',       sortable: true, filter: 'date', mobile: 'subtitle' },
        { key: 'invoice_lines_count', label: L.lines ?? 'Lignes' },
        { key: 'total_amount', label: L.amount_ht ?? 'Montant HT', align: 'right',
          render: r => formatAmount(r.total_amount), mobile: 'amount' },
        { key: 'statu',      label: L.status ?? 'Statut',
          render: r => (STATUSES[r.statu] ? <StatusBadge statu={r.statu} config={STATUSES} trans={NO_TRANS} /> : null),
          mobile: 'badge' },
    ];
}

function ProformaActions({ row }) {
    return (
        <>
            <a href={row.url_pdf} className="btn btn-sm btn-secondary" title="PDF" target="_blank" rel="noreferrer">
                <i className="fas fa-file-pdf" />
            </a>
            <RowOpenLink href={row.url} title={L.view ?? 'Voir'} />
        </>
    );
}

export default function ProformasIndex({ endpoints, trans = {} }) {
    L = trans?.ui ?? {};
    const [rows,        setRows]        = useState([]);
    const [meta,        setMeta]        = useState(null);
    const [search,      setSearch]      = useState('');
    const [statuses,    setStatuses]    = useState([]);
    const [page,        setPage]        = useState(1);
    const [sort,        setSort]        = useState('created_at');
    const [asc,         setAsc]         = useState(false);
    const [loading,     setLoading]     = useState(false);

    const fetchData = useCallback(() => {
        setLoading(true);
        const params = new URLSearchParams({ search, sort, asc: asc ? '1' : '0', page });
        statuses.forEach(s => params.append('statuses[]', s));

        fetch(`${endpoints.list}?${params}`)
            .then(r => r.json())
            .then(d => { setRows(d.data ?? []); setMeta(d.meta ?? null); })
            .finally(() => setLoading(false));
    }, [search, statuses, page, sort, asc, endpoints.list]);

    useEffect(() => { fetchData(); }, [fetchData]);

    function toggleStatus(val) {
        setStatuses(prev => prev.includes(val) ? prev.filter(s => s !== val) : [...prev, val]);
        setPage(1);
    }

    function handleSort(field) {
        if (sort === field) setAsc(a => !a);
        else { setSort(field); setAsc(true); }
    }

    const tableTrans = {
        view:       L.view ?? 'Voir',
        total:      L.total ?? 'Total',
        sort_by:    L.sort_by,
        sort_asc:   L.sort_asc,
        sort_desc:  L.sort_desc,
    };

    return (
        <div>
            {/* Header */}
            <div className="d-flex flex-wrap justify-content-between align-items-center mb-3" style={{ gap: '0.5rem' }}>
                <StatusFilter config={STATUSES} selected={statuses} onToggle={toggleStatus} trans={NO_TRANS} />
                <a href={endpoints.request} className="btn btn-success btn-sm">
                    <i className="fas fa-plus me-1" /> {L.new_proforma ?? 'Nouvelle proforma'}
                </a>
            </div>

            {/* Search */}
            <div className="mb-3">
                <input
                    type="text"
                    className="form-control"
                    placeholder={L.search ?? 'Rechercher...'}
                    value={search}
                    onChange={e => { setSearch(e.target.value); setPage(1); }}
                />
            </div>

            <DataTable
                rows={rows}
                columns={proformaColumns()}
                loading={loading}
                trans={tableTrans}
                sortField={sort}
                sortAsc={asc}
                onSort={handleSort}
                storage={{ order: LS_COL_ORDER, hidden: LS_HIDDEN_COLS }}
                unsortableIcon={false}
                emptyText={L.no_result ?? 'Aucun résultat'}
                rowHref={r => r.url}
                rowActions={row => <ProformaActions row={row} />}
                actionsWidth={70}
                actionsCellStyle={{ whiteSpace: 'nowrap' }}
                mobileActions={row => (
                    <a href={row.url_pdf} className="btn btn-outline-secondary" style={{ minHeight: 44, lineHeight: '30px' }} target="_blank" rel="noreferrer">
                        <i className="fas fa-file-pdf me-1" />PDF
                    </a>
                )}
            />

            <Pagination
                meta={meta}
                around={2}
                boundaries
                showTotal
                navClassName="d-flex justify-content-between align-items-center mt-2"
                ulClassName="pagination pagination-sm mb-0"
                onPage={setPage}
            />
        </div>
    );
}

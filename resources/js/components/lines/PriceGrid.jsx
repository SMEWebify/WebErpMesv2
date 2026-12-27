import React from 'react';

// Grille tarifaire du client dans le tiroir des lignes de devis et de commande :
// la tranche qui couvre la quantité saisie est surlignée, « Appliquer » reprend son prix.

export default function PriceGrid({ priceList, currentQty, onApplyPrice, L = {} }) {
    if (!priceList || priceList.length === 0) return null;

    const qty  = parseFloat(currentQty) || 0;
    const rows = priceList.map((e) => ({
        ...e,
        matches: qty >= e.min_qty && (e.max_qty === null || qty <= e.max_qty),
    }));

    return (
        <div className="mt-3">
            <div className="card card-outline card-info mb-0">
                <div className="card-header py-2">
                    <h6 className="card-title mb-0">
                        <i className="fas fa-tag me-1 text-info" />
                        {L.price_grid_title ?? 'Grille tarifaire client'}
                    </h6>
                </div>
                <div className="card-body p-0">
                    <table className="table table-sm table-striped mb-0">
                        <thead>
                            <tr>
                                <th>{L.source ?? 'Source'}</th><th>{L.qty_min ?? 'Qté min'}</th><th>{L.qty_max ?? 'Qté max'}</th><th>{L.price ?? 'Prix'}</th><th />
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((e) => (
                                <tr key={e.id} className={e.matches ? 'table-success' : ''}>
                                    <td>{e.scope_label}</td>
                                    <td>{e.min_qty}</td>
                                    <td>{e.max_qty ?? '∞'}</td>
                                    <td>{e.formatted_price}</td>
                                    <td>
                                        <button
                                            type="button"
                                            className="btn btn-sm btn-outline-primary"
                                            onClick={() => onApplyPrice(e.price)}
                                        >
                                            {L.apply ?? 'Appliquer'}
                                        </button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    );
}

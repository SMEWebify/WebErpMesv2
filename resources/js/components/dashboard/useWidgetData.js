import { useState, useEffect } from 'react';

/** Lecture JSON d'un widget du tableau de bord : { data, loading, error }. */
export default function useWidgetData(endpoint) {
    const [data,    setData]    = useState(null);
    const [loading, setLoading] = useState(!!endpoint);
    const [error,   setError]   = useState(null);

    useEffect(() => {
        if (!endpoint) { setLoading(false); return; }
        let cancelled = false;
        setLoading(true);
        fetch(endpoint, {
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
            credentials: 'same-origin',
        })
            .then(r => { if (!r.ok) throw new Error(`HTTP ${r.status}`); return r.json(); })
            .then(d => { if (!cancelled) { setData(d); setLoading(false); } })
            .catch(e => { if (!cancelled) { setError(e.message); setLoading(false); } });
        return () => { cancelled = true; };
    }, [endpoint]);

    return { data, loading, error };
}

export function formatMoney(value, currency = 'EUR', locale = 'fr-FR') {
    try {
        return new Intl.NumberFormat(locale, { style: 'currency', currency, maximumFractionDigits: 0 }).format(value ?? 0);
    } catch {
        return `${Math.round(value ?? 0)} ${currency}`;
    }
}

export function formatDate(iso, locale = 'fr-FR') {
    if (!iso) return '—';
    const d = new Date(`${String(iso).slice(0, 10)}T00:00:00`);
    return isNaN(d) ? iso : d.toLocaleDateString(locale, { day: '2-digit', month: '2-digit' });
}

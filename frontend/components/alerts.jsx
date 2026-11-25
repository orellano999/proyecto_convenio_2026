import React, { useEffect, useState } from 'react';
import { api } from './offline';

export function Alerts({ session, online, open }) {
    const [result, setResult] = useState(null);
    const [error, setError] = useState('');
    const [page, setPage] = useState(1);
    useEffect(() => {
        let active = true;
        setResult(null);
        async function refresh() {
            if (!online) return;
            try { const data = await api(session, `/alerts?page=${page}`); if (active) { setResult(data); setError(''); } }
            catch (err) { if (active) setError(err.message); }
        }
        refresh();
        const timer = setInterval(refresh, 30000);
        return () => { active = false; clearInterval(timer); };
    }, [session, online, page]);
    return <section className="panel"><h2>Avisos</h2><p>Revisiones, cambios de estado y vencimientos. Se actualizan cada 30 segundos mientras esta pantalla está abierta.</p>{!online ? <p>Conectate para consultar los avisos actuales.</p> : error ? <p role="alert">{error}</p> : !result ? <p>Cargando…</p> : <>{!result.data.length && <p>Sin avisos en esta página de convenios.</p>}{result.data.map((item, index) => <article className="pending-row" key={`${item.agreement_id}-${index}`}><div><strong>{item.code} · {item.title}</strong><p>{item.instrument_type} · {item.message}</p>{item.relevant_date && <p>{item.relevant_date}</p>}</div><button onClick={() => open(item.agreement_id)}>Abrir convenio</button></article>)}<div className="pagination"><span>Página de convenios {page} de {result.last_page}</span><button disabled={page <= 1} onClick={() => setPage(page - 1)}>Anterior</button><button disabled={page >= result.last_page} onClick={() => setPage(page + 1)}>Siguiente</button></div></>}</section>;
}

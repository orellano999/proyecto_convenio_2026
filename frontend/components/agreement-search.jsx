import { useEffect, useState } from 'react';
import { api, cacheValue, cachedValue } from './offline';

const states = { draft: 'Borrador', review: 'En revisión', approved: 'Aprobado', signed: 'Firmado', completed: 'Finalizado', abandoned: 'Abandonado', rescinded: 'Rescindido', archived: 'Archivado' };

export function AgreementSearch({ session, online, query, apply }) {
    const [catalogs, setCatalogs] = useState({ units: [], types: [] });
    const [error, setError] = useState('');
    const values = new URLSearchParams(query);

    useEffect(() => {
        let current = true;
        async function load() {
            const key = 'agreement-search-options';
            const options = online ? await api(session, '/catalogs') : await cachedValue(session.user.id, key);
            if (online) await cacheValue(session.user.id, key, options);
            if (current && options) setCatalogs(options);
        }
        load().catch(err => { if (current) setError(err.message); });
        return () => { current = false; };
    }, [session, online]);

    function submit(event) {
        event.preventDefault();
        const params = new URLSearchParams();
        for (const [field, raw] of new FormData(event.currentTarget)) {
            if (raw.trim()) params.set(field, raw.trim());
        }
        if (params.has('expires_from') && params.has('expires_to') && params.get('expires_from') > params.get('expires_to')) {
            setError('La fecha final debe ser igual o posterior a la inicial.');
            return;
        }
        setError('');
        apply(params.toString());
    }

    return <form className="agreement-search" onSubmit={submit}>
        <label>Buscar convenio<input name="search" type="search" maxLength={255} defaultValue={values.get('search') || ''} placeholder="Código, título, objeto, resolución o expediente" /></label>
        <label>Estado<select name="status" defaultValue={values.get('status') || ''}><option value="">Todos</option>
            {Object.entries(states).map(([id, name]) => <option key={id} value={id}>{name}</option>)}
        </select></label>
        {[['type_id', 'Tipo', catalogs.types], ['unit_id', 'Unidad', catalogs.units]].map(([field, label, options]) =>
            <label key={field}>{label}<select name={field} key={options.length} defaultValue={values.get(field) || ''}><option value="">Todos</option>
                {options.map(item => <option key={item.id} value={item.id}>{item.name}</option>)}
            </select></label>)}
        <label>Vence desde<input type="date" name="expires_from" defaultValue={values.get('expires_from') || ''} /></label>
        <label>Vence hasta<input type="date" name="expires_to" defaultValue={values.get('expires_to') || ''} /></label>
        <div className="actions"><button className="primary">Buscar</button>
            <button type="button" onClick={e => { for (const input of e.currentTarget.form.querySelectorAll('input,select')) input.value = ''; setError(''); apply(''); }}>Limpiar</button>
        </div>
        {error && <p role="alert">{error}</p>}
    </form>;
}

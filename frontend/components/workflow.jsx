import React, { useEffect, useRef, useState } from 'react';
import { api, cachedValue, cacheValue } from './offline';

const linkNames = { especifico_de: 'Específico de', adenda_de: 'Adenda de', renovacion_de: 'Renovación de', sustituye_a: 'Sustituye a' };
const states = { draft: 'Borrador', review: 'En revisión', approved: 'Aprobado', signed: 'Firmado', completed: 'Finalizado', abandoned: 'Abandonado', rescinded: 'Rescindido', archived: 'Archivado' };

function FormDialog({ title, close, error, children }) {
    const dialog = useRef(null);
    useEffect(() => { dialog.current.showModal(); }, []);
    return <dialog className="modal" ref={dialog} aria-label={title} onCancel={e => { e.preventDefault(); close(); }}><header><h2>{title}</h2><button aria-label="Cerrar" onClick={close}>×</button></header>{error && <p className="error-box" role="alert">{error}</p>}{children}</dialog>;
}

export function WorkflowPanel({ record, session, online, revision, refresh, onError, refreshing, notify }) {
    const [data, setData] = useState({ parties: [], links: [], transitions: [] });
    const [people, setPeople] = useState([]);
    const [targets, setTargets] = useState([]);
    const [search, setSearch] = useState('');
    const [modal, setModal] = useState(null);
    const [person, setPerson] = useState('');
    const [targetStatus, setTargetStatus] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [loading, setLoading] = useState(true);
    const operations = useRef(new Map());
    const connected = online && session.token && Date.parse(session.expires_at) > Date.now();
    const editable = ['admin', 'gestor'].includes(session.user.role) && record.status === 'draft';
    const path = `/agreements/${record.id}`;
    useEffect(() => {
        let active = true; setLoading(true); setError('');
        (async () => {
            const result = connected ? await api(session, `${path}/workflow`) : await cachedValue(session.user.id, `workflow:${record.id}`);
            if (connected) await cacheValue(session.user.id, `workflow:${record.id}`, result);
            if (active) setData(result || { parties: [], links: [], transitions: [] });
        })().catch(err => { if (active) { setError(err.message); onError(err); } }).finally(() => active && setLoading(false));
        return () => { active = false; };
    }, [record.id, revision, connected, session.token]);
    async function open(kind) {
        setError(''); setPerson(''); setTargetStatus(record.allowed_transitions?.[0]?.value || '');
        setModal(kind);
        if (kind === 'representative') {
            setBusy(true);
            try {
                const first = await api(session, `${path}/candidates`); const values = [...first.data];
                for (let page = 2; page <= first.last_page; page++) values.push(...(await api(session, `${path}/candidates?page=${page}`)).data);
                setPeople(values);
            } catch (err) { setError(err.message); onError(err); }
            finally { setBusy(false); }
        }
    }
    async function findTargets() {
        setBusy(true); setError('');
        try { const result = await api(session, `/agreements?search=${encodeURIComponent(search)}`); setTargets(result.data.filter(item => item.id !== record.id)); }
        catch (err) { setError(err.message); onError(err); }
        finally { setBusy(false); }
    }
    async function submit(event) {
        event.preventDefault(); const fields = Object.fromEntries(new FormData(event.currentTarget));
        let body = fields;
        let suffix = modal === 'party' ? '/parties' : modal === 'representative' ? '/representatives' : modal === 'link' ? '/links' : '/status';
        if (modal === 'party') body = { ...fields, is_unlpam: fields.is_unlpam === 'on' };
        if (modal === 'representative') body = { party_id: Number(fields.party_id), role_title: fields.role_title, ...(person ? { person_id: Number(person) } : { person: { first_name: fields.first_name, last_name: fields.last_name } }) };
        if (modal === 'link') body.linked_agreement_id = Number(body.linked_agreement_id);
        if (modal === 'status' && targetStatus !== 'signed') delete body.signed_at;
        if (modal === 'status' && !['completed', 'abandoned'].includes(targetStatus)) delete body.effective_at;
        body.version = record.version;
        const key = JSON.stringify({ suffix, body });
        if (!operations.current.has(key)) operations.current.set(key, crypto.randomUUID());
        setBusy(true); setError('');
        try {
            await api(session, `${path}${suffix}`, { method: modal === 'status' ? 'PATCH' : 'POST', body: { ...body, operation_id: operations.current.get(key) } });
            setModal(null); refresh(); notify("Cambio registrado correctamente.");
        } catch (err) { setError(err.message); onError(err); }
        finally { setBusy(false); }
    }
    return <><section className="panel"><div className="panel-toolbar"><div><h2>Circuito del convenio</h2><p className="small muted">Las decisiones requieren conexión y quedan registradas con su fundamento.</p></div>{!!record.allowed_transitions?.length && <button className="primary" disabled={!connected || refreshing || busy || loading} onClick={() => open('status')}>Cambiar estado</button>}</div>{error && !modal && <p className="error-box" role="alert">{error}</p>}{loading ? <p className="loading">Cargando circuito…</p> : <>
        <div className="panel-toolbar"><h3>Instituciones y firmantes</h3>{editable && <div className="actions"><button disabled={!connected || refreshing || busy} onClick={() => open('party')}>Agregar institución</button><button disabled={!connected || refreshing || busy || !data.parties.length} onClick={() => open('representative')}>Agregar firmante</button></div>}</div>
        {!data.parties.length && <p className="empty">No hay instituciones registradas en esta ficha.</p>}{data.parties.map(party => <article className="pending-row" key={party.id}><div><strong>{party.institution_name}</strong>{party.is_unlpam && <span className="badge approved">UNLPam</span>}<p>{party.cuit ? `Identificación: ${party.cuit}` : 'Sin identificación registrada'}</p>{party.representatives.map(rep => <p key={rep.id}>{rep.person.last_name}, {rep.person.first_name} · {rep.role_title}</p>)}</div></article>)}
        <div className="panel-toolbar"><h3>Antecedente</h3>{editable && !data.links.length && <button disabled={!connected || refreshing || busy} onClick={() => { setTargets([]); setSearch(''); open('link'); }}>Vincular antecedente</button>}</div>{data.links.length ? data.links.map(link => <article className="pending-row" key={link.id}><div><strong>{linkNames[link.link_type]} {link.code}</strong><p>{link.title}</p></div></article>) : <p className="panel-note">El antecedente es opcional. Vincularlo no cambia su estado, fechas ni documentación.</p>}
        <div className="panel-toolbar"><h3>Historial de estados</h3></div>{!data.transitions.length && <p className="panel-note">Sin transiciones registradas.</p>}{data.transitions.map(item => <article className="pending-row" key={item.id}><div><strong>{states[item.from_status]} → {states[item.to_status]}</strong><p>{item.reason}</p>{item.effective_at && <p>Fecha efectiva: {item.effective_at}</p>}<p>{new Date(item.created_at).toLocaleString('es-AR')}</p></div></article>)}
        </>}</section>
        {modal && <FormDialog title={{ party: 'Agregar institución', representative: 'Agregar firmante', link: 'Vincular antecedente', status: 'Cambiar estado' }[modal]} error={error} close={() => !busy && setModal(null)}>
            {modal === 'link' && <div><label>Buscar por código o título<input value={search} onChange={e => setSearch(e.target.value)} /></label><button disabled={busy || refreshing || !connected} onClick={findTargets}>Buscar antecedentes</button><p className="small muted">Se muestran hasta 15 resultados autorizados. Refiná la búsqueda si no encontrás el instrumento.</p></div>}
            <form onSubmit={submit}>
            {modal === 'party' && <><label>Institución<input name="institution_name" required maxLength={255} /></label><label><input type="checkbox" name="is_unlpam" style={{ width: 'auto', marginRight: 8 }} /> Representa a UNLPam</label><label>CUIT o identificación institucional (opcional)<input name="cuit" maxLength={20} /></label><label>Dirección<input name="address" maxLength={255} /></label><label>Correo de contacto<input type="email" name="contact_email" maxLength={255} /></label></>}
            {modal === 'representative' && <><label>Institución representada<select name="party_id" required>{data.parties.map(p => <option key={p.id} value={p.id}>{p.institution_name}</option>)}</select></label><label>Persona<select value={person} onChange={e => setPerson(e.target.value)}><option value="">Registrar nueva persona</option>{people.map(p => <option key={p.id} value={p.id}>{p.last_name}, {p.first_name} (#{p.id})</option>)}</select></label>{!person && <><label>Nombre<input name="first_name" required maxLength={255} /></label><label>Apellido<input name="last_name" required maxLength={255} /></label></>}<label>Cargo al firmar<input name="role_title" required maxLength={255} /></label></>}
            {modal === 'link' && <><label>Instrumento antecedente<select name="linked_agreement_id" required><option value="">Seleccioná un resultado</option>{targets.map(item => <option key={item.id} value={item.id}>{item.code} · {item.title}</option>)}</select></label><label>Relación<select name="link_type">{Object.entries(linkNames).map(([value, name]) => <option key={value} value={value}>{name}</option>)}</select></label></>}
            {modal === 'status' && <><label>Nuevo estado<select name="status" value={targetStatus} onChange={e => setTargetStatus(e.target.value)}>{record.allowed_transitions.map(item => <option key={item.value} value={item.value}>{item.label}</option>)}</select></label>{targetStatus === 'signed' && <label>Fecha de firma<input name="signed_at" type="date" required defaultValue={record.signed_at || ''} /></label>}{['completed', 'abandoned'].includes(targetStatus) && <><label>Fecha efectiva<input name="effective_at" type="date" required /></label><p className="small muted">La graduación no implica incumplimiento. Registrá el hecho y su motivo sin modificar antecedentes.</p></>}<label>Fundamento<textarea name="reason" required maxLength={10000} /></label><p className="small muted">Aprobar el convenio y aprobar sus archivos son decisiones independientes. La API verifica los requisitos de esta transición.</p></>}
            <button className="primary wide" disabled={busy || refreshing || !connected}>Confirmar</button></form>
        </FormDialog>}
    </>;
}

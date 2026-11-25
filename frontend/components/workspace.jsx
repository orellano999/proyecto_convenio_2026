import React, { useEffect, useRef, useState } from 'react';
import { api, cachedValue, cacheValue } from './offline';

function Dialog({ title, close, children, error }) {
    const ref = useRef(null);
    useEffect(() => { ref.current.showModal(); }, []);
    return <dialog className="modal" ref={ref} aria-label={title} onCancel={event => { event.preventDefault(); close(); }}><header><h2>{title}</h2><button type="button" aria-label="Cerrar" onClick={close}>×</button></header>{error && <p role="alert" className="error-box">{error}</p>}{children}</dialog>;
}

export function CreateAgreement({ session, online, created, onError }) {
    const [open, setOpen] = useState(false);
    const [catalogs, setCatalogs] = useState(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    if (!['admin', 'gestor'].includes(session.user.role)) return null;
    async function start() {
        setOpen(true); setError(''); setBusy(true);
        try { setCatalogs(await api(session, '/catalogs')); }
        catch (err) { setError(err.message); onError(err); }
        finally { setBusy(false); }
    }
    async function submit(event) {
        event.preventDefault(); setBusy(true); setError('');
        const body = Object.fromEntries(new FormData(event.currentTarget));
        if (body.notice_days !== '') { if (!body.expires_at) { setError('El preaviso requiere vencimiento.'); setBusy(false); return; } const start = new Date(body.expires_at + 'T12:00:00Z'); start.setUTCDate(start.getUTCDate() - Number(body.notice_days)); body.notice_at = start.toISOString().slice(0, 10); } delete body.notice_days;
        for (const key of ['started_at', 'expires_at']) if (!body[key]) delete body[key];
        try { const result = await api(session, '/agreements', { method: 'POST', body }); setOpen(false); created(result.data); }
        catch (err) { setError(err.message); onError(err); }
        finally { setBusy(false); }
    }
    return <><button className="primary" disabled={!online || busy} onClick={start}>+ Nuevo convenio</button>{open && <Dialog title="Nuevo convenio" error={error} close={() => !busy && setOpen(false)}>{!catalogs ? <p>Cargando unidades y tipos…</p> : <form onSubmit={submit}><label>Código único<input name="code" required maxLength={50} /></label><label>Título<input name="title" required maxLength={255} /></label><label>Tipo de instrumento<select name="type_id" required><option value="">Seleccioná un tipo</option>{catalogs.types.map(item => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label><label>Unidad responsable<select name="unit_id" required><option value="">Seleccioná una unidad</option>{catalogs.units.map(item => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label><label>Objeto<textarea name="object" /></label><label>Alcance<textarea name="scope" /></label><label>Inicio de vigencia<input type="date" name="started_at" /></label><label>Vencimiento (opcional)<input type="date" name="expires_at" /></label><label>Preaviso (días antes del vencimiento)<input type="number" name="notice_days" min="1" max="3650" step="1" /></label><p className="small muted">Se crea como borrador. El alta requiere conexión. Si un envío queda sin confirmar, buscá el código antes de repetirlo.</p><button className="primary wide" disabled={busy}>Crear borrador</button></form>}</Dialog>}</>;
}

async function pages(session, path) {
    const first = await api(session, path);
    const rows = [...first.data];
    for (let page = 2; page <= first.last_page; page++) rows.push(...(await api(session, `${path}?page=${page}`)).data);
    return rows;
}

export function WorkspacePanel({ kind, record, session, online, revision, submitPending, refresh, onError }) {
    const [rows, setRows] = useState([]);
    const [candidates, setCandidates] = useState([]);
    const [loading, setLoading] = useState(true);
    const [busy, setBusy] = useState(false);
    const [open, setOpen] = useState(false);
    const [resolving, setResolving] = useState(null);
    const [personId, setPersonId] = useState('');
    const [error, setError] = useState('');
    const operationIds = useRef(new Map());
    const people = kind === 'people';
    const admin = session.user.role === 'admin';
    const edit = admin || session.user.role === 'gestor';
    const review = admin || (session.user.role === 'revisor' && record.status === 'review');
    const canAdd = people ? edit && record.status === 'draft' : review && ['draft', 'review'].includes(record.status);
    const canResolve = review || (edit && ['draft', 'review'].includes(record.status));
    const connected = online && !!session.token && Date.parse(session.expires_at) > Date.now();
    useEffect(() => {
        let active = true;
        const key = `${kind}:${record.id}`;
        setLoading(true); setError('');
        (async () => {
            let data;
            if (connected) {
                const values = await pages(session, `/agreements/${record.id}/${kind}`);
                const choices = people && canAdd ? await pages(session, `/agreements/${record.id}/candidates`) : [];
                data = { values, choices };
                await cacheValue(session.user.id, key, data);
            } else data = await cachedValue(session.user.id, key);
            if (active) { setRows(data?.values || []); setCandidates(data?.choices || []); }
        })().catch(err => { if (active) { setRows([]); setError(err.message); onError(err); } }).finally(() => active && setLoading(false));
        return () => { active = false; };
    }, [kind, record.id, revision, connected, session.token, canAdd]);
    async function submit(event) {
        event.preventDefault(); const form = Object.fromEntries(new FormData(event.currentTarget));
        setBusy(true); setError('');
        try {
            if (resolving) {
                const body = { ...form, version: record.version };
                const key = JSON.stringify({ id: resolving.id, ...body });
                if (!operationIds.current.has(key)) operationIds.current.set(key, crypto.randomUUID());
                await api(session, `/agreements/${record.id}/observations/${resolving.id}/resolve`, { method: 'POST', body: { ...body, operation_id: operationIds.current.get(key) } });
                setResolving(null); refresh();
            } else {
                let payload = form;
                if (people) {
                    payload = { role: form.role };
                    if (personId) payload.person_id = Number(personId);
                    else payload.person = { first_name: form.first_name, last_name: form.last_name };
                    for (const field of ['start_date', 'end_date', 'career', 'academic_tutor', 'company_tutor', 'tasks']) if (form[field]) payload[field] = form[field];
                }
                await submitPending(record, people ? 'participation' : 'observation', payload);
                setOpen(false);
            }
        } catch (err) { setError(err.message); onError(err); }
        finally { setBusy(false); }
    }
    return <section className="panel"><div className="panel-toolbar"><div><h2>{people ? 'Participaciones' : 'Observaciones de revisión'}</h2><p className="small muted">{people ? 'Una persona puede participar más de una vez.' : 'Cada observación conserva su autor y la respuesta de resolución.'}</p></div>{canAdd && <button className="primary" disabled={busy || loading} onClick={() => { setError(''); setPersonId(candidates.length ? String(candidates[0].id) : ''); setOpen(true); }}>{people ? '+ Agregar participación' : '+ Agregar observación'}</button>}</div>{error && <p className="error-box" role="alert">{error}</p>}{loading ? <p className="loading">Cargando…</p> : !rows.length ? <p className="empty">{connected ? 'No hay registros todavía.' : 'No hay registros guardados en este dispositivo para esta sección.'}</p> : rows.map(row => <article className="pending-row" key={row.id}><div>{people ? <><strong>{row.person?.last_name}, {row.person?.first_name}</strong><p>{row.role}{row.career ? ` · ${row.career}` : ''}</p><p>{row.start_date?.slice(0, 10) || 'Sin fecha de inicio'} → {row.end_date?.slice(0, 10) || 'Sin fecha de fin'}</p>{row.tasks && <p>{row.tasks}</p>}</> : <><strong>{row.author?.name || 'Autor registrado'}</strong><p className="observation-content">{row.content}</p><span className={`badge ${row.status === 'resolved' ? 'approved' : 'pending'}`}>{row.status === 'resolved' ? 'Resuelta' : 'Pendiente'}</span>{row.resolution_response && <p>Respuesta: {row.resolution_response} · {row.resolver?.name}</p>}</>}</div>{!people && row.status === 'pending' && canResolve && <button disabled={!connected || busy} onClick={() => { setError(''); setResolving(row); }}>Responder y resolver</button>}</article>)}
        {(open || resolving) && <Dialog title={resolving ? 'Resolver observación' : people ? 'Agregar participación' : 'Agregar observación'} error={error} close={() => { if (!busy) { setOpen(false); setResolving(null); } }}><form onSubmit={submit}>{resolving ? <><p>{resolving.content}</p><label>Respuesta de resolución<textarea name="resolution_response" required maxLength={10000} /></label></> : people ? <><label>Persona<select value={personId} onChange={event => setPersonId(event.target.value)}><option value="">Registrar nueva persona</option>{candidates.map(person => <option key={person.id} value={person.id}>{person.last_name}, {person.first_name} (#{person.id})</option>)}</select></label>{!personId && <><p className="small muted">Reutilizá la persona existente cuando esté disponible para evitar registros duplicados.</p><label>Nombre<input name="first_name" required maxLength={255} /></label><label>Apellido<input name="last_name" required maxLength={255} /></label></>}<label>Rol en el convenio<input name="role" required maxLength={50} placeholder="Pasante, tutor, representante…" /></label><label>Fecha de inicio<input type="date" name="start_date" /></label><label>Fecha de fin<input type="date" name="end_date" /></label><label>Carrera<input name="career" maxLength={255} /></label><label>Tutor académico<input name="academic_tutor" maxLength={255} /></label><label>Tutor de la organización<input name="company_tutor" maxLength={255} /></label><label>Tareas<textarea name="tasks" /></label></> : <label>Observación<textarea name="content" required maxLength={10000} /></label>}<button className="primary wide" disabled={busy}>{resolving ? 'Confirmar resolución' : connected ? 'Guardar y enviar' : 'Guardar pendiente'}</button></form></Dialog>}
    </section>;
}


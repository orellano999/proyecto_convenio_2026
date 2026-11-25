import { AgreementSearch } from './agreement-search';
import { Users } from './users';
import { Alerts } from './alerts';
import React, { useEffect, useRef, useState } from 'react';

import { CreateAgreement, WorkspacePanel } from './workspace';
import { WorkflowPanel } from './workflow';
import { api, cachedValue, cacheValue, enqueue, readQueue, syncQueue, discardItem, forgetCache } from './offline';

const statusNames = { draft: 'Borrador', review: 'En revisión', approved: 'Aprobado', signed: 'Firmado', completed: 'Finalizado', abandoned: 'Abandonado', rescinded: 'Rescindido', archived: 'Archivado', pending: 'Pendiente', rejected: 'Rechazado', applied: 'Propuesta aplicada', kept_current: 'Se conservó la actual' };
const typeNames = { principal: 'Principal', anexo: 'Anexo', dictamen: 'Dictamen', resolucion: 'Resolución', otro: 'Otro' };
const roleNames = { admin: 'Administración', gestor: 'Gestión', revisor: 'Revisión', consulta: 'Consulta' };
const date = value => value ? new Date(value.length === 10 ? `${value}T12:00:00` : value).toLocaleDateString('es-AR') : 'Sin registrar';
const sessionKey = 'convenios-session';
const readSession = () => { try { return JSON.parse(sessionStorage.getItem(sessionKey)); } catch { return null; } };
const validSession = session => !!session?.token && Date.parse(session.expires_at) > Date.now();
const argentinaDate = new Intl.DateTimeFormat('sv-SE', { timeZone: 'America/Argentina/Buenos_Aires', year: 'numeric', month: '2-digit', day: '2-digit' });
const badge = value => <span className={`badge ${value}`}>{statusNames[value] || value}</span>;
function saveBlob(blob, name) {
    const url = URL.createObjectURL(blob);
    const anchor = document.createElement('a'); anchor.href = url; anchor.download = name; anchor.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function Login({ onLogin, cancel }) {
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    async function submit(event) {
        event.preventDefault(); setBusy(true); setError('');
        const fields = new FormData(event.currentTarget);
        try {
            const response = await fetch('/api/v1/auth/login', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ email: fields.get('email'), password: fields.get('password') }), signal: AbortSignal.timeout(20000) });
            const data = await response.json();
            if (!response.ok) throw new Error(Object.values(data.errors || {}).flat().join(' ') || data.message || 'No se pudo iniciar sesión.');
            onLogin(data);
        } catch (err) { setError(navigator.onLine ? err.message : 'Necesitás conexión para iniciar sesión.'); }
        finally { setBusy(false); }
    }
    return <div className="login-wrap"><aside className="login-story"><span className="brand-mark">C</span><p className="eyebrow">UNIVERSIDAD NACIONAL DE LA PAMPA</p><h1>Acuerdos que<br />nos conectan.</h1><p>Un espacio para organizar convenios, presentar documentación y acompañar cada revisión.</p><div className="login-foot">Gestión institucional · Facultad de Ingeniería</div></aside><main className="login-main"><form onSubmit={submit} className="login-card"><p className="eyebrow">GESTIÓN DE CONVENIOS</p><h2>Ingresá a tu espacio</h2><p className="muted">Usá tu cuenta institucional para continuar.</p><label>Correo electrónico<input name="email" type="email" autoComplete="username" required placeholder="nombre@unlpam.edu.ar" /></label><label>Contraseña<input name="password" type="password" autoComplete="current-password" required /></label>{error && <p role="alert" className="error-box">{error}</p>}<button className="primary wide" disabled={busy}>{busy ? 'Ingresando…' : 'Iniciar sesión →'}</button>{cancel && <button type="button" className="text-button" onClick={cancel}>Volver a las fichas guardadas</button>}<p className="small muted">Tus pendientes se conservan en este dispositivo y se recuperan al ingresar con la misma cuenta.</p></form></main></div>;
}

export default function App() {
    useEffect(() => {
        if (process.env.NODE_ENV !== 'production' || !('serviceWorker' in navigator)) return;
        navigator.serviceWorker.register('/sw.js').then(() => navigator.serviceWorker.ready).then(async registration => {
            const response = await fetch('/frontend-assets.json', { cache: 'no-store' });
            if (!response.ok) throw new Error('No se pudo preparar la caché');
            registration.active?.postMessage({ type: 'CACHE_ASSETS', urls: await response.json() });
        }).catch(() => {});
    }, []);
    const [session, setSession] = useState(readSession);
    const sessionRef = useRef(session); sessionRef.current = session;
    const [authOpen, setAuthOpen] = useState(false);
    const [online, setOnline] = useState(navigator.onLine);
    const [screen, setScreen] = useState('agreements');
    const [selected, setSelected] = useState(null);
    const [agreements, setAgreements] = useState([]);
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [search, setSearch] = useState('');
    const [queue, setQueue] = useState([]);
    const [busy, setBusy] = useState(false);
    const [loading, setLoading] = useState(false);
    const [revision, setRevision] = useState(0);
    const [message, setMessage] = useState(null);
    const [theme, setTheme] = useState(() => localStorage.getItem('convenios-theme') || 'light');

    const syncRef = useRef(false);
    const user = session?.user;
    useEffect(() => { document.documentElement.dataset.theme = theme; localStorage.setItem('convenios-theme', theme); }, [theme]);
    useEffect(() => {
        const change = () => setOnline(navigator.onLine);
        window.addEventListener('online', change); window.addEventListener('offline', change);
        return () => { window.removeEventListener('online', change); window.removeEventListener('offline', change); };
    }, []);
    const notify = (text, error = false) => setMessage({ text, error });
    const handleError = err => {
        if (err.status === 401) { setSession(current => { if (!current) return null; const next = { ...current, token: null }; sessionStorage.setItem(sessionKey, JSON.stringify(next)); return next; }); }
        notify(err.message || 'No se pudo completar la operación.', true);
    };
    function login(data) {
        sessionStorage.setItem(sessionKey, JSON.stringify(data));
        setSession(data); setAuthOpen(false); setSelected(null); setAgreements([]); setQueue([]); setScreen('agreements'); setPage(1); setSearch(''); setMessage(null); setRevision(v => v + 1);
    }
    async function logout() {
        if (syncRef.current) { notify('Esperá a que termine el envío en curso.', true); return; }
        const old = sessionRef.current;
        if (online && validSession(old)) {
            try { await api(old, '/auth/logout', { method: 'POST' }); }
            catch (err) { if (err.status !== 401) { handleError(err); return; } }
        }
        sessionStorage.removeItem(sessionKey); setSession(null); sessionRef.current = null;
        setSelected(null); setAgreements([]); setQueue([]); setMessage(null);
    }
    async function refreshQueue() {
        const owner = sessionRef.current?.user.id;
        if (!owner) return;
        const values = await readQueue(owner);
        if (sessionRef.current?.user.id === owner) setQueue(values);
    }
    async function synchronize() {
        if (syncRef.current || !sessionRef.current) return;
        const current = sessionRef.current;
        if (!validSession(current)) { setAuthOpen(true); return; }
        syncRef.current = true; setBusy(true);
        try {
            await syncQueue(current, () => sessionRef.current?.token === current.token && sessionRef.current?.user.id === current.user.id, refreshQueue);
            if (sessionRef.current?.user.id === current.user.id) { setRevision(v => v + 1); await refreshQueue(); }
        } catch (err) { if (sessionRef.current?.user.id === current.user.id) handleError(err); }
        finally { syncRef.current = false; setBusy(false); }
    }
    useEffect(() => {
        if (!user) return;
        refreshQueue().catch(handleError);
        if (online && validSession(session)) synchronize();
    }, [user?.id, session?.token, session?.expires_at, online]);
    useEffect(() => {
        if (!user || selected || screen !== 'agreements') return;
        let active = true;
        const current = session;
        const suffix = search ? `&${search}` : '';
        const key = `list:${page}${suffix}`;
        async function showCachedPage() {
            let saved = await cachedValue(user.id, key);
            if (!saved && search) {
                const unfiltered = await cachedValue(user.id, `list:${page}`);
                const filters = new URLSearchParams(search);
                const term = (filters.get('search') || '').toLocaleLowerCase();
                const data = (unfiltered?.data || []).filter(row => {
                    const text = [row.code, row.title, row.object, row.resolution, row.file_reference].join(' ').toLocaleLowerCase();
                    return text.includes(term)
                        && (!filters.has('status') || row.status === filters.get('status'))
                        && (!filters.has('type_id') || String(row.type.id) === filters.get('type_id'))
                        && (!filters.has('unit_id') || String(row.unit.id) === filters.get('unit_id'))
                        && (!filters.has('expires_from') || (row.expires_at && row.expires_at >= filters.get('expires_from')))
                        && (!filters.has('expires_to') || (row.expires_at && row.expires_at <= filters.get('expires_to')));
                });
                saved = { data, meta: unfiltered?.meta };
            }
            if (active) { setAgreements(saved?.data || []); setLastPage(saved?.meta?.last_page || 1); }
        }
        setLoading(true);
        (async () => {
            if (!online || !validSession(current)) {
                await showCachedPage();
                return;
            }
            try {
                const result = await api(current, `/agreements?page=${page}${suffix}`);
                await cacheValue(user.id, key, result);
                if (active) { setAgreements(result.data); setLastPage(result.meta.last_page); }
            } catch (err) {
                if (active) {
                    if (!err.status) { await showCachedPage(); }
                    else setAgreements([]);
                    handleError(err);
                }
            }
        })().catch(err => active && handleError(err)).finally(() => active && setLoading(false));
        return () => { active = false; };
    }, [user?.id, session?.token, selected, screen, page, search, revision, online]);

    const [exporting, setExporting] = useState(false);
    async function exportCsv() {
        setExporting(true);
        try {
            const blob = await api(session, `/agreements/export/csv?${search}`, { blob: true });
            if (sessionRef.current?.token === session.token) saveBlob(blob, 'convenios.csv');
        } catch (err) {
            handleError(err);
        } finally {
            setExporting(false);
        }
    }

    async function submitPending(agreement, action, payload, file) {
        await enqueue(user.id, agreement, action, payload, file);
        await refreshQueue();
        notify(online ? 'Guardado en pendientes. Enviando al servidor…' : 'Guardado en este dispositivo. Se enviará al recuperar conexión.');
        if (navigator.onLine && validSession(sessionRef.current)) await synchronize();
    }

    if (!user || authOpen) return <Login onLogin={login} cancel={user ? () => setAuthOpen(false) : null} />;
    
    const today = argentinaDate.format(new Date());
    return <div className="shell"><aside className="sidebar"><a href="#" className="brand" onClick={e => { e.preventDefault(); setSelected(null); setScreen('agreements'); }}><span>Convenios<small>UNLPam</small></span></a><div className="workspace">ESPACIO DE TRABAJO</div><nav aria-label="Principal"><button className="nav-item" onClick={() => { setSelected(null); setScreen("alerts"); }}>Avisos</button><button className={screen === 'agreements' ? 'nav-item active' : 'nav-item'} onClick={() => { setScreen('agreements'); setSelected(null); }}><span>Convenios</span></button><button className={screen === 'pending' ? 'nav-item active' : 'nav-item'} onClick={() => { setScreen('pending'); setSelected(null); refreshQueue().catch(handleError); }}><span>Pendientes</span><b>{queue.length}</b></button>{user.role === 'admin' && <button className={screen === 'users' ? 'nav-item active' : 'nav-item'} onClick={() => { setSelected(null); setScreen('users'); }}>Usuarios</button>}</nav><div className="sidebar-bottom"><div className={`connection ${online ? '' : 'offline'}`}>{online ? 'Con conexión' : 'Sin conexión'}</div><p>Los cambios pendientes se guardan en este dispositivo.</p><button className="theme-button" onClick={() => setTheme(theme === 'light' ? 'dark' : 'light')}>{theme === 'light' ? 'Modo oscuro' : 'Modo claro'}</button></div></aside><div className="workspace-main"><header className="topbar"><span className="muted">Gestión institucional <span className="slash">/</span> {selected ? 'Ficha del convenio' : screen === 'users' ? 'Usuarios' : screen === 'pending' ? 'Pendientes' : 'Convenios'}</span><div className="user-menu"><span className="avatar">{user.name.slice(0, 1)}</span><span className="user-text">{user.name}<small>{roleNames[user.role]}</small></span><button className="text-button" onClick={logout} disabled={busy}>Salir</button></div></header><main className="content">
        {message && <div className={message.error ? 'notice error-box' : 'notice'} role={message.error ? 'alert' : 'status'}><span>{message.text}</span><button aria-label="Cerrar aviso" onClick={() => setMessage(null)}>×</button></div>}
        {!validSession(session) && <div className="notice warning"><span>Tu sesión venció. Tus pendientes siguen guardados.</span><button onClick={() => setAuthOpen(true)}>Volver a ingresar</button></div>}
        {!online && <div className="notice warning">Estás trabajando sin conexión. Solo se muestran las fichas consultadas en este dispositivo.</div>}
        {selected ? <AgreementDetail key={`${user.id}:${selected}`} id={selected} session={session} online={online} revision={revision} onBack={() => setSelected(null)} onError={handleError} notify={notify} submitPending={submitPending} refresh={() => { setRevision(v => v + 1); refreshQueue().catch(handleError); }} /> : screen === 'users' && user.role === 'admin' ? (online && validSession(session) ? <Users key={user.id} session={session} /> : <p>Para administrar usuarios, conectate con una sesión vigente.</p>) : screen === 'alerts' ? <Alerts session={session} online={online} open={setSelected} /> : screen === 'pending' ? <><div className="page-heading"><div><p className="eyebrow">TU DISPOSITIVO</p><h1>Cambios pendientes</h1><p>Revisá qué falta enviar y qué necesita una decisión.</p></div><button className="primary" disabled={busy || !online || !queue.length} onClick={synchronize}>{busy ? 'Sincronizando…' : 'Sincronizar ahora'}</button></div><section className="panel">{!queue.length ? <Empty title="Todo está al día" text="Los cambios que guardes sin conexión aparecerán acá." /> : queue.map(item => <article className="pending-row" key={item.id}><div><strong>{item.agreementTitle}</strong><p>{item.action === 'document' ? `Documento · ${item.file?.name || item.payload.type}` : ({ participation: 'Participación', observation: 'Observación de revisión' }[item.action] || 'Edición de borrador')}</p><span className={`badge ${item.state === 'error' ? 'rejected' : 'pending'}`}>{item.state === 'conflict' ? 'Requiere administración' : item.state === 'error' ? 'Revisar envío' : item.dependsOn ? 'Espera un envío anterior' : 'Por enviar'}</span>{item.message && <p className="small">{item.message}</p>}</div><div className="actions">{item.file && <button onClick={() => saveBlob(item.file, item.file.name)}>Descargar copia</button>}<button onClick={() => { setScreen('agreements'); setSelected(item.agreementId); }}>Abrir convenio</button><button disabled={busy || (item.sent && item.state === 'queued')} onClick={async () => { if (!confirm('¿Quitar este pendiente del dispositivo? Una propuesta ya enviada seguirá disponible en el servidor.')) return; try { await discardItem(user.id, item.id); await refreshQueue(); } catch (err) { handleError(err); } }}>Quitar</button></div></article>)}</section></> : <><div className="page-heading"><div><p className="eyebrow">VINCULACIÓN INSTITUCIONAL</p><h1>Convenios</h1><p>Documentación y seguimiento, en un mismo lugar.</p></div><div className="actions"><button disabled={exporting || !online || !validSession(session) || loading} onClick={exportCsv}>Exportar a CSV</button><CreateAgreement session={session} online={online} onError={handleError} created={record => { setSelected(record.id); setRevision(v => v + 1); notify("Convenio creado como borrador."); }} /><button disabled={busy || !online} onClick={() => setRevision(v => v + 1)}>↻ Actualizar</button></div></div><div className="stats"><div><span>En esta página</span><strong>{agreements.length}</strong><small>convenios accesibles</small></div><div><span>En preparación</span><strong>{agreements.filter(a => ['draft', 'review'].includes(a.status)).length}</strong><small>borradores y revisiones</small></div><div><span>Pendientes locales</span><strong>{queue.length}</strong><small>guardados en este dispositivo</small></div></div><section className="panel"><div className="panel-toolbar"><div><h2>Registro de convenios</h2><p className="small muted">{user.unit?.name || 'Todas las unidades autorizadas'}</p></div></div><AgreementSearch key={user.id} session={session} online={online} query={search} apply={query => { setSearch(query); setPage(1); }} />{loading ? <p className="loading" role="status">Cargando convenios…</p> : !agreements.length ? <Empty title="No hay convenios para mostrar" text={search ? 'Probá otra búsqueda en esta página.' : online ? 'Los convenios disponibles para tu cuenta aparecerán acá.' : 'Conectate y abrí un convenio para poder consultarlo luego sin conexión.'} /> : <div className="table-wrap"><table><thead><tr><th>Convenio</th><th>Unidad</th><th>Estado</th><th>Vencimiento</th><th><span className="sr-only">Abrir</span></th></tr></thead><tbody>{agreements.map(a => <tr key={a.id}><td><button className="table-link" onClick={() => setSelected(a.id)}>{a.title}</button><small className="record-code">{a.code}</small></td><td>{a.unit.code}</td><td>{badge(a.status)}</td><td>{a.expires_at ? date(a.expires_at) : 'Sin vencimiento'} {a.expires_at && a.expires_at < today && <strong className="badge rejected">Vencido</strong>}</td><td><button className="arrow" aria-label={`Abrir ${a.title}`} onClick={() => setSelected(a.id)}>↗</button></td></tr>)}</tbody></table></div>}<div className="pagination"><span>Página {page} de {lastPage}</span><div><button disabled={page <= 1} onClick={() => setPage(v => v - 1)}>Anterior</button><button disabled={page >= lastPage} onClick={() => setPage(v => v + 1)}>Siguiente</button></div></div></section></>}
        <footer>UNLPam · Gestión de convenios<span>Facultad de Ingeniería</span></footer>
    </main></div></div>;
}

function Empty({ title, text }) { return <div className="empty"><span className="empty-icon">▤</span><h3>{title}</h3><p>{text}</p></div>; }

async function allPages(session, path) {
    const first = await api(session, path);
    const result = [...first.data];
    for (let page = 2; page <= first.last_page; page++) result.push(...(await api(session, `${path}?page=${page}`)).data);
    return result;
}

function AgreementDetail({ id, session, online, revision, onBack, onError, notify, submitPending, refresh }) {
    const [record, setRecord] = useState(null);
    const [documents, setDocuments] = useState([]);
    const [conflicts, setConflicts] = useState([]);
    const [tab, setTab] = useState('documents');
    const [loading, setLoading] = useState(true);
    const [busy, setBusy] = useState(false);
    const [uploading, setUploading] = useState(false);
    const [reviewing, setReviewing] = useState(null);
    const [conflict, setConflict] = useState(null);
    const [editing, setEditing] = useState(false);
    const [error, setError] = useState('');
    const requestIds = useRef(new Map());
    const operationId = (body) => { const key = JSON.stringify(body); if (!requestIds.current.has(key)) requestIds.current.set(key, crypto.randomUUID()); return requestIds.current.get(key); };
    const admin = session.user.role === 'admin';
    const canConnect = online && validSession(session);
    useEffect(() => {
        let active = true; setLoading(true); setError('');
        const owner = session.user.id;
        (async () => {
            if (!canConnect) {
                const saved = await cachedValue(owner, `agreement:${id}`);
                if (active) { setRecord(saved?.record || null); setDocuments(saved?.documents || []); setConflicts(saved?.conflicts || []); }
                return;
            }
            try {
                const [value, docs, proposals] = await Promise.all([api(session, `/agreements/${id}`), allPages(session, `/agreements/${id}/documents`), allPages(session, `/agreements/${id}/conflicts`)]);
                await cacheValue(owner, `agreement:${id}`, { record: value.data, documents: docs, conflicts: proposals });
                if (active) { setRecord(value.data); setDocuments(docs); setConflicts(proposals); }
            } catch (err) {
                if (err.status === 403 || err.status === 404) await forgetCache(owner, `agreement:${id}`);
                if (active) {
                    if (!err.status) { const saved = await cachedValue(owner, `agreement:${id}`); if (active) { setRecord(saved?.record || null); setDocuments(saved?.documents || []); setConflicts(saved?.conflicts || []); } }
                    else setRecord(null);
                    setError(err.message); onError(err);
                }
            }
        })().catch(err => active && onError(err)).finally(() => active && setLoading(false));
        return () => { active = false; };
    }, [id, revision, canConnect, session.token]);
    async function run(action) { setBusy(true); setError(''); try { await action(); } catch (err) { setError(err.message); onError(err); } finally { setBusy(false); } }
    async function download(document) {
        await run(async () => {
            let blob;
            if (canConnect) {
                blob = await api(session, `/agreements/${id}/documents/${document.id}/download`, { blob: true });
                await cacheValue(session.user.id, `file:${document.id}`, blob);
            } else blob = await cachedValue(session.user.id, `file:${document.id}`);
            if (!blob) throw new Error('Este archivo no está guardado en el dispositivo. Descargalo cuando tengas conexión.');
            saveBlob(blob, document.original_name);
        });
    }
    if (loading && !record) return <p className="loading" role="status">Cargando ficha…</p>;
    if (!record) return <><button onClick={onBack}>← Volver</button><Empty title="Ficha no disponible" text={error || 'Abrí esta ficha con conexión para guardarla en el dispositivo.'} /></>;
    const currentDocuments = documents.filter(d => d.review_status === 'approved' && !documents.some(other => other.review_status === 'approved' && other.supersedes_id === d.id));
    return <><button className="back-link" onClick={onBack}>← Volver a convenios</button><button disabled={busy || !canConnect} onClick={refresh}>Actualizar ficha</button><div className="page-heading detail-heading"><div><p className="eyebrow">{record.code} · {record.type.name}</p><h1>{record.title}</h1><p>{record.unit.name}</p></div>{badge(record.status)}</div><div className="detail-meta">{record.ended_at && <div><span>Finalización efectiva</span><strong>{date(record.ended_at)}</strong></div>}<div><span>Inicio</span><strong>{date(record.started_at)}</strong></div><div><span>Vencimiento</span><strong>{record.expires_at ? date(record.expires_at) : 'Sin vencimiento'}</strong></div><div><span>Última versión</span><strong>{record.version}</strong></div></div>{record.awaiting_completion && <p className="notice warning">El plazo venció. Administración debe confirmar la finalización o registrar el hecho que corresponda.</p>}<div className="tabs" role="tablist" aria-label="Ficha del convenio">{[['documents', 'Documentos', documents.length], ['info', 'Información', null], ['workflow', 'Circuito', null], ['people', 'Participaciones', null], ['observations', 'Observaciones', null], ['conflicts', 'Conflictos', conflicts.filter(c => c.status === 'pending').length]].map(([key, title, count]) => <button role="tab" aria-selected={tab === key} key={key} className={tab === key ? 'selected' : ''} onClick={() => setTab(key)}>{title}{count !== null && <span>{count}</span>}</button>)}</div>{error && <p className="error-box" role="alert">{error}</p>}
        {tab === 'workflow' && <WorkflowPanel notify={notify} refreshing={loading} record={record} session={session} online={online} revision={revision} refresh={refresh} onError={onError} />}
        {['people', 'observations'].includes(tab) && <WorkspacePanel key={tab} kind={tab} record={record} session={session} online={online} revision={revision} submitPending={submitPending} refresh={refresh} onError={onError} />}
        {tab === 'documents' && <section className="panel"><div className="panel-toolbar"><div><h2>Documentación del convenio</h2><p className="small muted">Cada archivo presentado requiere aprobación administrativa.</p></div><button className="primary" disabled={busy} onClick={() => setUploading(true)}>+ Presentar archivo</button></div>{!documents.length ? <Empty title="El expediente empieza acá" text="Presentá el documento principal, anexos o resoluciones en formato PDF." /> : <div className="document-list">{documents.map(doc => <article key={doc.id} className="document-row"><span className="file-icon">PDF</span><div className="document-name"><strong>{doc.original_name}</strong><p>{typeNames[doc.type]} · {(doc.size_bytes / 1024).toFixed(0)} KB · {date(doc.created_at)}{doc.supersedes_id ? ' · Nueva versión' : ''}</p>{doc.review_reason && <p className="small">Revisión: {doc.review_reason}</p>}</div>{badge(doc.review_status)}<div className="actions">{doc.review_status !== 'rejected' && <button disabled={busy} onClick={() => download(doc)}>Descargar</button>}{admin && doc.review_status === 'pending' && <button disabled={busy || !canConnect} onClick={() => setReviewing(doc)}>Revisar</button>}</div></article>)}</div>}<div className="panel-note">Los archivos descargados quedan disponibles sin conexión para esta cuenta. Los aprobados se conservan; los rechazados mantienen la constancia de revisión.</div></section>}
        {tab === 'info' && <section className="panel info-panel"><div className="panel-toolbar"><h2>Información general</h2>{['admin', 'gestor'].includes(session.user.role) && record.status === 'draft' && <button disabled={busy} onClick={() => setEditing(true)}>Editar borrador</button>}</div><dl><dt>Objeto</dt><dd>{record.object || 'Sin completar'}</dd><dt>Alcance</dt><dd>{record.scope || 'Sin completar'}</dd><dt>Notas</dt><dd>{record.notes || 'Sin completar'}</dd><dt>Fecha de firma</dt><dd>{date(record.signed_at)}</dd></dl></section>}
        {tab === 'conflicts' && <section className="panel"><div className="panel-toolbar"><div><h2>Propuestas para revisar</h2><p className="small muted">{admin ? 'Compará la propuesta con la ficha actual antes de decidir.' : 'Administración resolverá las diferencias de tus envíos.'}</p></div></div>{!conflicts.length ? <Empty title="Sin conflictos" text="Las propuestas desactualizadas aparecerán acá, sin sobrescribir la ficha." /> : conflicts.map(c => <article className="pending-row" key={c.id}><div><strong>{c.action === 'document_submit' ? c.payload.original_name : 'Cambio de información'}</strong><p>Presentado el {date(c.created_at)} · versión de origen {c.base_version}</p>{badge(c.status)}{c.reason && <p>{c.reason}</p>}</div><button disabled={!canConnect || busy} onClick={() => run(async () => setConflict(await api(session, `/agreements/${id}/conflicts/${c.id}`)))}>Ver alternativas</button></article>)}</section>}
        {uploading && <Modal error={error} title="Presentar documento" onClose={() => !busy && setUploading(false)}><form onSubmit={event => { event.preventDefault(); const form = new FormData(event.currentTarget); const file = form.get('file'); run(async () => { if (!file.size || file.size > 20 * 1024 * 1024 || !file.name.toLowerCase().endsWith('.pdf')) throw new Error('Elegí un PDF de hasta 20 MB.'); const payload = { type: form.get('type'), supersedes_id: form.get('supersedes_id') || null }; await submitPending(record, 'document', payload, file); setUploading(false); }); }}><label>Archivo PDF<input type="file" name="file" accept="application/pdf,.pdf" required /></label><label>Categoría<select name="type">{Object.entries(typeNames).map(([key, value]) => <option key={key} value={key}>{value}</option>)}</select></label><label>Versión anterior<select name="supersedes_id"><option value="">Es un documento independiente</option>{currentDocuments.map(d => <option value={d.id} key={d.id}>{d.original_name}</option>)}</select></label><p className="small muted">Elegí una versión anterior solo si este archivo la reemplaza. Un anexo diferente es un documento independiente.</p><button className="primary wide" disabled={busy}>{busy ? 'Guardando…' : online ? 'Guardar y enviar' : 'Guardar pendiente'}</button></form></Modal>}
        {editing && <Modal error={error} title="Editar borrador" onClose={() => !busy && setEditing(false)}><form onSubmit={event => { event.preventDefault(); const data = Object.fromEntries(new FormData(event.currentTarget)); run(async () => { await submitPending(record, 'update', data); setEditing(false); }); }}><label>Título<input name="title" defaultValue={record.title} required maxLength={255} /></label><label>Objeto<textarea name="object" defaultValue={record.object || ''} /></label><label>Alcance<textarea name="scope" defaultValue={record.scope || ''} /></label><label>Notas<textarea name="notes" defaultValue={record.notes || ''} /></label><button className="primary wide" disabled={busy}>Guardar cambios</button></form></Modal>}
        {reviewing && <Modal error={error} title="Revisar documento" onClose={() => !busy && setReviewing(null)}><p>{reviewing.original_name}</p><button disabled={busy} onClick={() => download(reviewing)}>Descargar para revisar</button><form onSubmit={event => { event.preventDefault(); const form = Object.fromEntries(new FormData(event.currentTarget)); run(async () => { await api(session, `/agreements/${id}/documents/${reviewing.id}/review`, { method: 'PATCH', body: { ...form, version: record.version, operation_id: operationId({ ...form, version: record.version, target: reviewing.id }) } }); setReviewing(null); refresh(); notify('Revisión registrada.'); }); }}><label>Decisión<select name="decision"><option value="approved">Aprobar</option><option value="rejected">Rechazar</option></select></label><label>Fundamento<textarea name="reason" required maxLength={10000} /></label><p className="small muted">Al rechazar se elimina el archivo y se conserva el motivo de la decisión.</p><button className="primary wide" disabled={busy || !canConnect}>Confirmar revisión</button></form></Modal>}
        {conflict && <Modal error={error} title="Resolver diferencias" onClose={() => !busy && setConflict(null)} wide><div className="compare"><div><p className="eyebrow">FICHA ACTUAL · V{conflict.current.version}</p><h3>{conflict.current.title}</h3><p>{conflict.current.object || 'Sin objeto registrado'}</p><p>{conflict.current.scope}</p><p>{conflict.current.notes}</p>{conflict.documents.filter(d => d.review_status === 'approved').map(d => <button key={d.id} disabled={busy} onClick={() => download(d)}>{d.original_name} ↓</button>)}</div><div><p className="eyebrow">PROPUESTA · ORIGEN V{conflict.conflict.base_version}</p>{conflict.conflict.action === 'document_submit' ? <><h3>{conflict.conflict.payload.original_name}</h3>{conflict.conflict.status === 'pending' && <button disabled={busy || !canConnect} onClick={() => run(async () => saveBlob(await api(session, `/agreements/${id}/conflicts/${conflict.conflict.id}/file`, { blob: true }), conflict.conflict.payload.original_name))}>Descargar propuesta ↓</button>}</> : <dl>{Object.entries(conflict.conflict.payload).map(([key, value]) => <React.Fragment key={key}><dt>{{ title: 'Título', object: 'Objeto', scope: 'Alcance', notes: 'Notas' }[key] || key}</dt><dd>{typeof value === 'object' && value !== null ? Object.values(value).join(' ') : String(value ?? 'Sin completar')}</dd></React.Fragment>)}</dl>}</div></div>{admin && conflict.conflict.status === 'pending' ? <form onSubmit={event => { event.preventDefault(); const form = Object.fromEntries(new FormData(event.currentTarget)); run(async () => { await api(session, `/agreements/${id}/conflicts/${conflict.conflict.id}/resolve`, { method: 'POST', body: { ...form, version: conflict.current.version, operation_id: operationId({ ...form, version: conflict.current.version, conflict: conflict.conflict.id }) } }); setConflict(null); refresh(); notify('Conflicto resuelto. Si aplicaste un archivo, queda pendiente de revisión documental.'); }); }}><label>Decisión<select name="decision"><option value="keep_current">Conservar la información actual</option><option value="apply_proposal">Aplicar la propuesta</option></select></label><label>Fundamento<textarea name="reason" required maxLength={10000} /></label><button className="primary wide" disabled={busy || !canConnect}>Confirmar resolución</button></form> : <p className="notice">{conflict.conflict.status === 'pending' ? 'La resolución corresponde a administración.' : `Resolución: ${statusNames[conflict.conflict.status]}. ${conflict.conflict.reason || ''}`}</p>}</Modal>}
    </>;
}

function Modal({ title, children, onClose, error, wide = false }) {
    const ref = useRef(null);
    useEffect(() => { const dialog = ref.current; dialog.showModal(); return () => dialog.close(); }, []);
    return <dialog ref={ref} className={wide ? 'modal modal-wide' : 'modal'} onCancel={event => { event.preventDefault(); onClose(); }} aria-label={title}><header><h2>{title}</h2><button aria-label="Cerrar" onClick={onClose}>×</button></header>{error && <p role="alert" className="error-box">{error}</p>}{children}</dialog>;
}



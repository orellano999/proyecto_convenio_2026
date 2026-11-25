import { useEffect, useState } from 'react';
import { api } from './offline';

const roles = { admin: 'Administración', gestor: 'Gestión', revisor: 'Revisión', consulta: 'Consulta' };

function CreateUser({ session, onCreated, onCancel }) {
    const [role, setRole] = useState('gestor');
    const [units, setUnits] = useState(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        let current = true;
        api(session, '/catalogs')
            .then(result => { if (current) setUnits(result.units); })
            .catch(err => { if (current) setError(err.message); });
        return () => { current = false; };
    }, [session]);

    async function submit(event) {
        event.preventDefault();
        const body = Object.fromEntries(new FormData(event.currentTarget));
        body.unit_id = body.unit_id === 'global' ? null : Number(body.unit_id);
        setError('');
        setBusy(true);
        try {
            const { data } = await api(session, '/users', { method: 'POST', body });
            onCreated(data);
        } catch (err) {
            setError(err.message);
            setBusy(false);
        }
    }

    return <section className="panel">
        <h2>Crear usuario</h2>
        <form onSubmit={submit}>
            <fieldset disabled={busy}>
                <label>Nombre<input name="name" required maxLength={255} /></label>
                <label>Correo electrónico<input name="email" type="email" required maxLength={255} /></label>
                <label>Rol<select name="role" value={role} onChange={event => setRole(event.target.value)}>
                    <option value="gestor">Gestor</option>
                    <option value="revisor">Revisor</option>
                    <option value="consulta">Consulta</option>
                </select></label>
                <label>Unidad y alcance<select key={role} name="unit_id" required defaultValue="">
                    <option value="" disabled>Seleccioná el alcance</option>
                    {role === 'revisor' && <option value="global">Global · todas las unidades</option>}
                    {units?.map(unit => <option key={unit.id} value={unit.id}>{unit.name}</option>)}
                </select></label>
                <label>Contraseña (mínimo 8 caracteres)<input name="password" type="password" autoComplete="new-password" minLength={8} maxLength={72} required /></label>
                <label>Confirmar contraseña<input name="password_confirmation" type="password" autoComplete="new-password" required /></label>
                {error && <p role="alert" className="error-box">{error}</p>}
                <div className="actions">
                    <button type="submit" className="primary" disabled={!units}>Crear cuenta</button>
                    <button type="button" onClick={onCancel}>Cancelar</button>
                </div>
            </fieldset>
        </form>
    </section>;
}

export function Users({ session }) {
    const [page, setPage] = useState(1);
    const [revision, setRevision] = useState(0);
    const [directory, setDirectory] = useState(null);
    const [creating, setCreating] = useState(false);
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');

    useEffect(() => {
        let current = true;
        setDirectory(null);
        setError('');
        api(session, `/users?page=${page}`)
            .then(result => { if (current) setDirectory(result); })
            .catch(err => { if (current) setError(err.message); });
        return () => { current = false; };
    }, [session, page, revision]);

    function created(user) {
        setMessage(`Cuenta creada: ${user.email}.`);
        setCreating(false);
        if (directory) setPage(Math.ceil((directory.meta.total + 1) / directory.meta.per_page));
        setRevision(value => value + 1);
    }

    return <>
        <div className="page-heading"><h1>Usuarios</h1>
            {!creating && <button className="primary" onClick={() => { setMessage(''); setCreating(true); }}>Nuevo usuario</button>}
        </div>
        {message && <p className="notice" role="status">{message}</p>}
        {creating && <CreateUser session={session} onCreated={created} onCancel={() => setCreating(false)} />}
        <section className="panel">
            {error ? <div role="alert">{error} <button onClick={() => setRevision(value => value + 1)}>Reintentar</button></div>
                : !directory ? <p role="status">Cargando usuarios…</p> : <>
                    <div className="table-wrap"><table>
                        <thead><tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Alcance</th><th>Estado</th></tr></thead>
                        <tbody>{directory.data.map(user => <tr key={user.id}>
                            <td>{user.name}</td><td>{user.email}</td><td>{roles[user.role]}</td>
                            <td>{user.has_global_scope ? 'Global' : user.unit?.name || 'Sin unidad'}</td>
                            <td>{user.active ? 'Activo' : 'Inactivo'}</td>
                        </tr>)}</tbody>
                    </table></div>
                    <div className="pagination"><span>Página {page} de {directory.meta.last_page}</span><div>
                        <button disabled={page <= 1} onClick={() => setPage(page - 1)}>Anterior</button>
                        <button disabled={page >= directory.meta.last_page} onClick={() => setPage(page + 1)}>Siguiente</button>
                    </div></div>
                </>}
        </section>
    </>;
}

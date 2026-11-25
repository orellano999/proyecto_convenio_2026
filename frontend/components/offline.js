const DATABASE = 'convenios-offline-v1';
const openDatabase = () => new Promise((resolve, reject) => {
    const request = indexedDB.open(DATABASE, 1);
    request.onupgradeneeded = () => {
        request.result.createObjectStore('queue', { keyPath: 'id' });
        request.result.createObjectStore('cache', { keyPath: 'id' });
    };
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error);
});

async function transaction(store, mode, action) {
    const db = await openDatabase();
    return new Promise((resolve, reject) => {
        const tx = db.transaction(store, mode);
        const request = action(tx.objectStore(store));
        let result;
        request.onsuccess = () => { result = request.result; };
        tx.oncomplete = () => { db.close(); resolve(result); };
        tx.onerror = tx.onabort = () => { db.close(); reject(tx.error ?? new Error('No se pudo guardar en este dispositivo.')); };
    });
}

export const readQueue = async (userId) => (await transaction('queue', 'readonly', s => s.getAll()))
    .filter(item => item.userId === userId).sort((a, b) => a.createdAt - b.createdAt);
export const saveItem = item => transaction('queue', 'readwrite', s => s.put(item));
export const removeItem = id => transaction('queue', 'readwrite', s => s.delete(id));
export const cacheValue = (userId, key, value) => transaction('cache', 'readwrite', s => s.put({ id: `${userId}:${key}`, value, savedAt: Date.now() }));
export const cachedValue = async (userId, key) => (await transaction('cache', 'readonly', s => s.get(`${userId}:${key}`)))?.value;
export const forgetCache = async (userId, key) => transaction('cache', 'readwrite', s => s.delete(`${userId}:${key}`));

export async function enqueue(userId, agreement, action, payload, file = null) {
    return navigator.locks.request(`convenios-sync-${userId}`, () => enqueueLocked(userId, agreement, action, payload, file));
}

async function enqueueLocked(userId, agreement, action, payload, file) {
    const pending = (await readQueue(userId)).filter(item => item.agreementId === agreement.id);
    if (pending.some(item => ['error', 'conflict'].includes(item.state))) {
        throw new Error('Primero revisá los pendientes de este convenio.');
    }
    const previous = pending.at(-1);
    const item = {
        id: crypto.randomUUID(), userId, agreementId: agreement.id, agreementTitle: agreement.title,
        action, payload, file, version: agreement.version, state: 'queued', sent: false,
        dependsOn: previous?.id ?? null, createdAt: Date.now(), message: '',
    };
    await saveItem(item);
    return item;
}

export class ApiError extends Error {
    constructor(status, data) {
        super(Object.values(data?.errors ?? {}).flat().join(' ') || data?.message || `No se pudo completar la solicitud (${status}).`);
        this.status = status;
        this.data = data;
    }
}

export async function api(session, path, options = {}) {
    if (!session?.token || Date.parse(session.expires_at) <= Date.now()) {
        throw new ApiError(401, { message: 'Iniciá sesión para conectar con el servidor. Tus pendientes están guardados.' });
    }
    const { body, ...rest } = options;
    const response = await fetch(`/api/v1${path}`, {
        ...rest, signal: options.signal ?? AbortSignal.timeout(20000),
        headers: { Accept: 'application/json', Authorization: `Bearer ${session.token}`, ...(body instanceof FormData ? {} : { 'Content-Type': 'application/json' }) },
        ...(body === undefined ? {} : { body: body instanceof FormData ? body : JSON.stringify(body) }),
    });
    if (!response.ok) {
        let data;
        try { data = await response.json(); } catch { data = { message: `El servidor respondió ${response.status}.` }; }
        throw new ApiError(response.status, data);
    }
    return options.blob ? response.blob() : response.json();
}

export async function syncQueue(session, isCurrent, changed = () => {}) {
    if (!navigator.locks) throw new Error('Para sincronizar, usá una versión actual de Chrome, Edge o Firefox.');
    return navigator.locks.request(`convenios-sync-${session.user.id}`, { ifAvailable: true }, async lock => {
        if (!lock) throw new Error('Otra pestaña está sincronizando. Esperá a que termine.');
        if (!isCurrent() || !navigator.onLine) return;
        await api(session, '/auth/me');
        const items = await readQueue(session.user.id);
        const blocked = new Set();
        for (const oldItem of items) {
            if (!isCurrent()) return;
            const item = (await readQueue(session.user.id)).find(row => row.id === oldItem.id);
            if (!item || blocked.has(item.agreementId)) continue;
            if (item.state !== 'queued' || item.dependsOn) { blocked.add(item.agreementId); continue; }
            item.sent = true;
            await saveItem(item);
            try {
                let body = { ...item.payload, version: item.version, operation_id: item.id };
                let suffix = { participation: '/people', observation: '/observations' }[item.action] || '';
                if (item.action === 'document') {
                    body = new FormData();
                    body.append('version', String(item.version));
                    body.append('operation_id', item.id);
                    body.append('type', item.payload.type);
                    if (item.payload.supersedes_id) body.append('supersedes_id', item.payload.supersedes_id);
                    body.append('file', item.file, item.file.name || 'documento.pdf');
                    suffix = '/documents';
                }
                const result = await api(session, `/agreements/${item.agreementId}${suffix}`, { method: suffix ? 'POST' : 'PATCH', body });
                const dependents = (await readQueue(session.user.id)).filter(row => row.dependsOn === item.id && !row.sent);
                for (const dependent of dependents) {
                    await saveItem({ ...dependent, dependsOn: null, version: result.version });
                }
                await removeItem(item.id);
                changed();
            } catch (error) {
                if (error.status === 401) throw error;
                if (error.status === 409 && error.data?.conflict_id) {
                    await saveItem({ ...item, state: 'conflict', conflictId: error.data.conflict_id, file: null, message: 'La propuesta está guardada en el servidor para revisión administrativa.' });
                } else if ([403, 404, 409, 422, 413].includes(error.status)) {
                    await saveItem({ ...item, state: 'error', message: error.message });
                } else {
                    await saveItem({ ...item, message: 'No se confirmó el envío. Se reintentará con la misma identificación.' });
                    throw error;
                }
                blocked.add(item.agreementId);
                changed();
            }
        }
    });
}

export async function discardItem(userId, id) {
    return navigator.locks.request(`convenios-sync-${userId}`, () => discardLocked(userId, id));
}

async function discardLocked(userId, id) {
    const item = (await readQueue(userId)).find(row => row.id === id);
    if (!item) return;
    if (item.sent && item.state === 'queued') throw new Error('Primero reintentá el envío para confirmar si el servidor ya lo recibió.');
    await removeItem(id);
    for (const dependent of (await readQueue(userId)).filter(row => row.dependsOn === id)) {
        await saveItem({ ...dependent, state: 'error', dependsOn: null, message: 'La operación anterior se descartó. Descargá el archivo si corresponde y prepará un nuevo envío desde la ficha actualizada.' });
    }
}

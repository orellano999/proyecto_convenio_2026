import { test, expect } from '@playwright/test';

async function setup(page, context, overrides = {}) {
    const agreement = { id: 1, code: 'CON-2026-001', title: 'Cooperación académica y prácticas profesionales', status: 'draft', version: 1, unit: { id: 1, code: 'FI', name: 'Facultad de Ingeniería' }, type: { id: 1, name: 'Convenio marco' }, object: 'Cooperación para la formación de estudiantes.', scope: 'Actividades de vinculación institucional.', notes: '', started_at: '2026-11-01', expires_at: null };
    Object.assign(agreement, overrides);
    const documents = [];
    const people = [];
    const observations = [];
    const requests = [];
    let conflict = false;
    await context.route('**/api/v1/**', async route => {
        const request = route.request();
        const path = new URL(request.url()).pathname.replace('/api/v1', '');
        let result = {};
        if (path === '/auth/login') {
            const second = request.postDataJSON().email.startsWith('otra');
            result = { token: second ? 'second' : 'test', expires_at: new Date(Date.now() + 28800000).toISOString(), user: { id: second ? 2 : 1, name: second ? 'Otra cuenta' : 'Administración de prueba', role: 'admin' } };
        } else if (path === '/auth/me') result = { id: 1 };
        else if (path === '/catalogs') result = { units: [{ id: 1, name: 'Facultad de Ingeniería' }], types: [{ id: 1, name: 'Convenio marco' }] };
        else if (path === '/agreements' && request.method() === 'POST') { requests.push(request.postDataJSON()); Object.assign(agreement, request.postDataJSON()); result = { data: agreement }; agreement.unit = { id: 1, code: 'FI', name: 'Facultad de Ingeniería' }; agreement.type = { id: 1, name: 'Convenio marco' }; }
        else if (path === '/agreements') result = { data: [agreement], meta: { last_page: 1 } };
        else if (path.endsWith('/candidates')) result = { data: people.map(row => ({ id: row.id, ...row.person })), last_page: 1 };
        else if (path.endsWith('/people')) {
            if (request.method() === 'POST') { const body = request.postDataJSON(); requests.push(body); people.push({ id: people.length + 1, ...body }); agreement.version++; result = { version: agreement.version }; }
            else result = { data: people, last_page: 1 };
        }
        else if (path.endsWith('/observations/1/resolve')) { requests.push(request.postDataJSON()); Object.assign(observations[0], request.postDataJSON(), { status: 'resolved', resolver: { name: 'Administración de prueba' } }); agreement.version++; result = { version: agreement.version }; }
        else if (path.endsWith('/observations')) {
            if (request.method() === 'POST') { const body = request.postDataJSON(); requests.push(body); observations.push({ id: 1, ...body, status: 'pending', author: { name: 'Administración de prueba' } }); agreement.version++; result = { version: agreement.version }; }
            else result = { data: observations, last_page: 1 };
        }
        else if (path.endsWith('/review')) { requests.push(request.postDataJSON()); documents[0].review_status = 'approved'; agreement.version++; result = { version: agreement.version }; }
        else if (request.method() === 'POST' && path.endsWith('/documents')) {
            requests.push(request.postData());
            if (conflict) { await route.fulfill({ status: 409, json: { conflict_id: 8, message: 'Conflicto de versión' } }); return; }
            documents.push({ id: 1, original_name: 'anexo.pdf', type: 'principal', size_bytes: 32, review_status: 'pending', created_at: new Date().toISOString() }); agreement.version++; result = { version: agreement.version };
        } else if (path.endsWith('/documents')) result = { data: documents, last_page: 1 };
        else if (path.endsWith('/conflicts')) result = { data: [], last_page: 1 };
        else if (path === '/agreements/1' && request.method() === 'PATCH') { requests.push(request.postDataJSON()); Object.assign(agreement, request.postDataJSON(), { version: agreement.version + 1 }); result = { version: agreement.version }; }
        else if (path === '/agreements/1') result = { data: agreement };
        await route.fulfill({ json: result });
    });
    await page.goto('/');
    await login(page);
    await page.getByRole('button', { name: agreement.title, exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Documentación del convenio' })).toBeVisible();
    await page.evaluate(async () => { await navigator.serviceWorker.ready; });
    await expect.poll(() => page.evaluate(async () => (await (await caches.open('convenios-shell-next-v2')).keys()).length)).toBeGreaterThan(2);
    return { requests, setConflict: () => { conflict = true; } };
}

async function login(page, email = 'admin@example.test') {
    await page.getByLabel('Correo electrónico').fill(email);
    await page.getByLabel('Contraseña', { exact: true }).fill('test-password');
    await page.getByRole('button', { name: 'Iniciar sesión' }).click();
}

async function upload(page) {
    await page.getByRole('button', { name: 'Presentar archivo' }).click();
    await page.getByLabel('Archivo PDF').setInputFiles({ name: 'anexo.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\nTest document\n%%EOF') });
    await page.getByRole('button', { name: /Guardar y enviar|Guardar pendiente/ }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
}

test('presentación y aprobación administrativa', async ({ page, context }, testInfo) => {
    const state = await setup(page, context);
    await upload(page);
    await page.getByRole('button', { name: 'Revisar', exact: true }).click();
    await page.getByLabel('Fundamento').fill('Documento revisado correctamente.');
    await page.getByRole('button', { name: 'Confirmar revisión' }).click();
    await expect(page.locator('.document-row .badge')).toHaveText('Aprobado');
    expect(state.requests).toHaveLength(2);
    await page.screenshot({ path: testInfo.outputPath('frontend-desktop.png'), fullPage: true });
    await page.setViewportSize({ width: 390, height: 844 });
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.screenshot({ path: testInfo.outputPath('frontend-mobile.png'), fullPage: true });
});

test('archivo offline sobrevive recarga y se envía al reconectar', async ({ page, context }) => {
    const state = await setup(page, context);
    await context.setOffline(true);
    await upload(page);
    await page.reload();
    await page.getByRole('button', { name: /Pendientes/ }).click();
    await expect(page.getByText('Documento · anexo.pdf')).toBeVisible();
    await context.setOffline(false);
    await expect(page.getByRole('heading', { name: 'Todo está al día' })).toBeVisible();
    expect(state.requests).toHaveLength(1);
    expect(state.requests[0]).toContain('%PDF-1.4');
});

test('un conflicto bloquea dependientes y las cuentas no comparten pendientes', async ({ page, context }) => {
    const state = await setup(page, context);
    await context.setOffline(true);
    await upload(page);
    await upload(page);
    state.setConflict();
    await context.setOffline(false);
    await page.getByRole('button', { name: /Pendientes/ }).click();
    await expect(page.getByText('Requiere administración')).toBeVisible();
    expect(state.requests).toHaveLength(1);
    await page.getByRole('button', { name: 'Salir', exact: true }).click();
    await login(page, 'otra@example.test');
    await page.getByRole('button', { name: /Pendientes/ }).click();
    await expect(page.getByRole('heading', { name: 'Todo está al día' })).toBeVisible();
});

test('sesión vencida conserva archivos y exige login antes de sincronizar', async ({ page, context }) => {
    const state = await setup(page, context);
    await context.setOffline(true);
    await upload(page);
    await page.evaluate(() => {
        const session = JSON.parse(sessionStorage.getItem('convenios-session'));
        session.expires_at = new Date(0).toISOString();
        sessionStorage.setItem('convenios-session', JSON.stringify(session));
    });
    await page.reload();
    await context.setOffline(false);
    await page.getByRole('button', { name: /Pendientes/ }).click();
    await expect(page.getByText('Documento · anexo.pdf')).toBeVisible();
    expect(state.requests).toHaveLength(0);
    await page.getByRole('button', { name: 'Sincronizar ahora' }).click();
    await login(page);
    await page.getByRole('button', { name: /Pendientes/ }).click();
    await expect(page.getByRole('heading', { name: 'Todo está al día' })).toBeVisible();
    expect(state.requests).toHaveLength(1);
});

test('alta de convenio y participaciones y observaciones offline', async ({ page, context }, testInfo) => {
    const state = await setup(page, context);
    await page.getByRole('button', { name: 'Volver a convenios' }).click();
    await page.getByRole('button', { name: 'Nuevo convenio' }).click();
    await page.getByLabel('Código único').fill('NUEVO-001');
    await page.getByLabel('Título', { exact: true }).fill('Convenio creado desde la web');
    await page.getByLabel('Tipo de instrumento').selectOption('1');
    await page.getByLabel('Unidad responsable').selectOption('1');
    await page.getByRole('button', { name: 'Crear borrador' }).click();
    await expect(page.getByRole('heading', { name: 'Convenio creado desde la web' })).toBeVisible();
    await page.getByRole('tab', { name: 'Participaciones' }).click();
    await expect(page.getByRole('button', { name: 'Agregar participación' })).toBeEnabled();
    await context.setOffline(true);
    await page.getByRole('button', { name: 'Agregar participación' }).click();
    await page.getByLabel('Nombre', { exact: true }).fill('Ana');
    await page.getByLabel('Apellido').fill('Prueba');
    await page.getByLabel('Rol en el convenio').fill('Pasante');
    await page.getByRole('button', { name: 'Guardar pendiente' }).click();
    await page.getByRole('tab', { name: 'Observaciones' }).click();
    await page.getByRole('button', { name: 'Agregar observación' }).click();
    await page.getByLabel('Observación', { exact: true }).fill('Verificar las fechas de la práctica.');
    await page.getByRole('button', { name: 'Guardar pendiente' }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await context.setOffline(false);
    await expect(page.getByText('Verificar las fechas de la práctica.', { exact: true })).toBeVisible();
    expect(state.requests[1].version).toBe(1);
    expect(state.requests[2].version).toBe(2);
    await page.getByRole('button', { name: 'Responder y resolver' }).click();
    await page.getByLabel('Respuesta de resolución').fill('Fechas verificadas.');
    await page.getByRole('button', { name: 'Confirmar resolución' }).click();
    await expect(page.getByText('Resuelta', { exact: true })).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath('frontend-observations.png'), fullPage: true });
    await page.getByRole('tab', { name: 'Participaciones' }).click();
    await expect(page.getByText('Prueba, Ana', { exact: true })).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath('frontend-participations.png'), fullPage: true });
});


test('la lista distingue el vencimiento inclusivo del estado del trámite', async ({ page, context }) => {
    const midnight = new Date(Date.now() - 86400000);
    midnight.setUTCHours(3, 0, 0, 0);
    const lastValidDay = new Date(midnight.getTime() - 86400000).toISOString().slice(0, 10);
    await page.clock.setFixedTime(new Date(midnight.getTime() - 60000));
    await setup(page, context, { expires_at: lastValidDay });
    await page.getByRole('button', { name: /Volver a convenios/ }).click();
    const row = page.getByRole('row').filter({ hasText: 'CON-2026-001' });
    await expect(row).toContainText('Borrador');
    await expect(row.getByText('Vencido', { exact: true })).toHaveCount(0);
    await page.clock.setFixedTime(new Date(midnight.getTime() + 60000));
    await page.getByRole('button', { name: /Actualizar/ }).click();
    await expect(row.getByText('Vencido', { exact: true })).toBeVisible();
    await expect(row).toContainText('Borrador');
});

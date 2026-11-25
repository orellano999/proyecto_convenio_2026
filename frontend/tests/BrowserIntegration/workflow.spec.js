import { test, expect } from '@playwright/test';

test('React + API + SQLite: instituciones, firmantes, antecedente, firma, finalización y archivo', async ({ page, request }, testInfo) => {
    const login = await request.post('/api/v1/auth/login', { data: { email: 'admin@unlpam.edu.ar', password: 'Password123!' } });
    expect(login.ok()).toBe(true);
    const session = await login.json();
    const headers = { Authorization: `Bearer ${session.token}`, Accept: 'application/json' };
    const catalogs = await (await request.get('/api/v1/catalogs', { headers })).json();
    const type = catalogs.types.find(item => item.name.toLowerCase().includes('marco'));
    const unit = catalogs.units[0];
    const ancestorResponse = await request.post('/api/v1/agreements', { headers, data: { code: 'E2E-ANTECEDENTE', title: 'Marco de referencia de prueba', type_id: type.id, unit_id: unit.id } });
    expect(ancestorResponse.status()).toBe(201);
    const ancestor = (await ancestorResponse.json()).data;
    await page.goto('/');
    await page.getByLabel('Correo electrónico').fill('admin@unlpam.edu.ar');
    await page.getByLabel('Contraseña', { exact: true }).fill('Password123!');
    await page.getByRole('button', { name: 'Iniciar sesión' }).click();
    await page.getByRole('button', { name: 'Nuevo convenio' }).click();
    await page.getByLabel('Código único').fill('E2E-CIRCUITO');
    await page.getByLabel('Título', { exact: true }).fill('Convenio de prueba integral');
    await page.getByLabel('Tipo de instrumento').selectOption(String(type.id));
    await page.getByLabel('Unidad responsable').selectOption(String(unit.id));
    await page.getByRole('button', { name: 'Crear borrador' }).click();
    await page.getByRole('tab', { name: 'Circuito', exact: true }).click();
    async function changeStatus(value, reason, date, effective) {
        await page.getByRole('button', { name: 'Cambiar estado', exact: true }).click();
        await page.getByLabel('Nuevo estado').selectOption(value);
        await page.getByLabel('Fundamento').fill(reason);
        if (date) await page.getByLabel('Fecha de firma', { exact: true }).fill(date);
        if (effective) await page.getByLabel('Fecha efectiva', { exact: true }).fill(effective);
        await page.getByRole('button', { name: 'Confirmar', exact: true }).click();
    }
    await changeStatus('review', 'Comenzar revisión');
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await changeStatus('approved', 'Intento incompleto');
    await expect(page.getByRole('dialog').getByRole('alert')).toContainText('dos instituciones');
    await page.getByRole('button', { name: 'Cerrar', exact: true }).click();
    await changeStatus('draft', 'Completar partes');
    await expect(page.getByRole('dialog')).toHaveCount(0);
    for (const [name, university] of [['Universidad Nacional de La Pampa', true], ['Organización de Prueba', false]]) {
        await page.getByRole('button', { name: 'Agregar institución', exact: true }).click();
        await page.getByLabel('Institución', { exact: true }).fill(name);
        if (university) await page.getByLabel('Representa a UNLPam').check();
        await page.getByRole('button', { name: 'Confirmar', exact: true }).click();
        await expect(page.getByRole('dialog')).toHaveCount(0);
        await expect(page.getByText(name, { exact: true })).toBeVisible();
    }
    await page.getByRole('button', { name: 'Agregar firmante', exact: true }).click();
    await page.getByLabel('Nombre', { exact: true }).fill('Ana');
    await page.getByLabel('Apellido', { exact: true }).fill('Prueba');
    await page.getByLabel('Cargo al firmar').fill('Representante');
    await page.getByRole('button', { name: 'Confirmar', exact: true }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(page.getByText('Prueba, Ana · Representante')).toBeVisible();
    await page.getByRole('button', { name: 'Vincular antecedente', exact: true }).click();
    await page.getByLabel('Buscar por código o título').fill('E2E-ANTECEDENTE');
    await page.getByRole('button', { name: 'Buscar antecedentes' }).click();
    await page.getByLabel('Instrumento antecedente').selectOption(String(ancestor.id));
    await page.getByLabel('Relación').selectOption('renovacion_de');
    await page.getByRole('button', { name: 'Confirmar', exact: true }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(page.getByText('Renovación de E2E-ANTECEDENTE')).toBeVisible();
    await changeStatus('review', 'Partes completas');
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await changeStatus('approved', 'Requisitos verificados');
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await changeStatus('signed', 'Firma registrada', '2026-11-16');
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(page.locator('.detail-heading .badge')).toHaveText('Firmado');
    await expect(page.getByRole('status')).toContainText('Cambio registrado correctamente.');
    await expect(page.locator('.shell').getByRole('alert')).toHaveCount(0);
    await changeStatus('completed', 'Graduación; objetivos cumplidos', undefined, '2026-11-15');
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(page.locator('.detail-heading .badge')).toHaveText('Finalizado');
    await expect(page.getByText('Fecha efectiva: 2026-11-15')).toBeVisible();
    await changeStatus('archived', 'Archivo administrativo');
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(page.locator('.detail-heading .badge')).toHaveText('Archivado');
    const unchanged = (await (await request.get(`/api/v1/agreements/${ancestor.id}`, { headers })).json()).data;
    expect(unchanged.version).toBe(1);
    expect(unchanged.status).toBe('draft');
    await page.screenshot({ path: testInfo.outputPath('frontend-real-workflow.png'), fullPage: true });
});

test('una edición offline sobrevive a la recarga y se sincroniza con Laravel', async ({ page, context, request }) => {
    const credentials = { email: 'admin@unlpam.edu.ar', password: 'Password123!' };
    const login = await request.post('/api/v1/auth/login', { data: credentials });
    expect(login.ok()).toBe(true);
    const session = await login.json();
    const headers = { Authorization: `Bearer ${session.token}`, Accept: 'application/json' };
    const catalogsResponse = await request.get('/api/v1/catalogs', { headers });
    expect(catalogsResponse.ok()).toBe(true);
    const { types, units } = await catalogsResponse.json();
    const title = 'Borrador para sincronización offline';
    const created = await request.post('/api/v1/agreements', {
        headers,
        data: { code: 'E2E-OFFLINE', title, type_id: types[0].id, unit_id: units[0].id },
    });
    expect(created.status()).toBe(201);
    const { data: agreement } = await created.json();
    const notes = 'Edición guardada sin conexión.';

    await page.goto('/');
    await page.getByLabel('Correo electrónico').fill(credentials.email);
    await page.getByLabel('Contraseña', { exact: true }).fill(credentials.password);
    await page.getByRole('button', { name: 'Iniciar sesión' }).click();
    await page.getByRole('button', { name: title, exact: true }).click();
    await page.getByRole('tab', { name: 'Información' }).click();
    await expect(page.getByRole('heading', { name: 'Información general' })).toBeVisible();
    await expect.poll(() => page.evaluate(async () => {
        const cache = await caches.open('convenios-shell-next-v2');
        return Boolean(navigator.serviceWorker.controller) && (await cache.keys()).length > 2;
    })).toBe(true);

    try {
        await context.setOffline(true);
        await page.getByRole('button', { name: 'Editar borrador' }).click();
        await page.getByLabel('Notas', { exact: true }).fill(notes);
        await page.getByRole('button', { name: 'Guardar cambios' }).click();
        await expect(page.getByRole('dialog')).toHaveCount(0);
        await page.reload();
        await page.getByRole('button', { name: /Pendientes/ }).click();
        await expect(page.getByText(title, { exact: false })).toBeVisible();
        const before = await request.get(`/api/v1/agreements/${agreement.id}`, { headers });
        expect((await before.json()).data.version).toBe(agreement.version);
    } finally {
        await context.setOffline(false);
    }

    await expect(page.getByRole('heading', { name: 'Todo está al día' })).toBeVisible();
    const after = await request.get(`/api/v1/agreements/${agreement.id}`, { headers });
    expect((await after.json()).data).toMatchObject({ notes, version: agreement.version + 1 });
});


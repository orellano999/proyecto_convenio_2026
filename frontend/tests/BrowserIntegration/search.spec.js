import { test, expect } from '@playwright/test';
import { readFile } from 'node:fs/promises';

test('buscar por objeto y exportar la selección a CSV', async ({ page, request }) => {
    const credentials = { email: 'admin@unlpam.edu.ar', password: 'Password123!' };
    const login = await request.post('/api/v1/auth/login', { data: credentials });
    const headers = { Authorization: `Bearer ${(await login.json()).token}` };
    const { units, types } = await (await request.get('/api/v1/catalogs', { headers })).json();
    for (const code of ['EXP-A', 'EXP-B']) {
        const created = await request.post('/api/v1/agreements', { headers, data: {
            code, title: `Convenio ${code}`, object: `TRAMITE-${code}`, unit_id: units[0].id, type_id: types[0].id,
        } });
        expect(created.status()).toBe(201);
    }
    await page.goto('/');
    await page.getByLabel('Correo electrónico').fill(credentials.email);
    await page.getByLabel('Contraseña', { exact: true }).fill(credentials.password);
    await page.getByRole('button', { name: 'Iniciar sesión' }).click();
    await page.getByLabel('Buscar convenio').fill('TRAMITE-EXP-A');
    await page.getByRole('button', { name: 'Buscar', exact: true }).click();
    await expect(page.locator('tbody tr')).toHaveCount(1);
    await expect(page.locator('tbody')).toContainText('Convenio EXP-A');
    const downloaded = page.waitForEvent('download');
    await page.getByRole('button', { name: 'Exportar a CSV' }).click();
    const file = await downloaded;
    expect(file.suggestedFilename()).toBe('convenios.csv');
    const csv = await readFile(await file.path(), 'utf8');
    expect(csv).toContain('Convenio EXP-A');
    expect(csv).not.toContain('Convenio EXP-B');
});

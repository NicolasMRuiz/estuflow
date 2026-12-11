import { test, expect, chromium } from '@playwright/test';
import { readFile, writeFile, mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { account, register, capturedLink, openSecurityLink, assertNoHorizontalScroll, cleanScreenshot } from './support/auth.js';
import { configureAcademic, confirmDraft } from './support/academic.js';

async function ready(page, request, name) {
    const person = await register(page, account(name));
    await openSecurityLink(page, await capturedLink(request, person.email, '/verificar-email/'), '/configuracion-academica');
    await configureAcademic(page);
    return person;
}
async function captures(page, name, path) {
    for (const width of [320, 390, 1440, 2560, 3840]) {
        await page.setViewportSize({ width, height: width >= 2560 ? 1440 : width >= 1440 ? 900 : 844 });
        await page.goto(path); await page.evaluate(() => scrollTo(0, 0));
        await assertNoHorizontalScroll(page);
        await cleanScreenshot(page, `docs/evidence/v1.0/${name}-${width}.png`, { fullPage: true });
        if (width === 1440) await cleanScreenshot(page, `docs/evidence/v1.0/${name}-presentacion.png`);
    }
}
function day(offset) { return new Date(Date.now() + offset * 86400000).toISOString().slice(0, 10); }

test('V1 foto privada, acceso único al perfil y descarga real del avance', async ({ page, request }) => {
    await ready(page, request, 'Valentina Demostración');
    await expect(page.locator('.account-badge')).toHaveCount(0);
    await page.goto('/mi-perfil');
    await expect(page.locator('#personal-title')).toHaveText('Datos personales');
    await expect(page.locator('#personal-title .account-avatar')).toHaveCount(0);
    await page.getByLabel('Elegir foto', { exact: true }).setInputFiles('tests/Fixtures/profile-photo.png');
    await page.getByRole('button', { name: 'Guardar foto', exact: true }).click();
    await expect(page.getByRole('status')).toContainText('Guardamos tu foto');
    const photo = page.locator('.header-actions .account-avatar img');
    await expect.poll(() => photo.evaluate(img => img.complete && img.naturalWidth === 256)).toBe(true);
    const response = await page.request.get('/mi-perfil/foto');
    expect(response.headers()['content-type']).toContain('image/jpeg');
    expect(response.headers()['cache-control']).toContain('private');
    await captures(page, 'perfil', '/mi-perfil');
    await page.goto('/mi-carrera');
    const downloadPromise = page.waitForEvent('download');
    await page.getByRole('link', { name: 'Descargar avance (PDF)', exact: true }).click();
    const download = await downloadPromise;
    expect(download.suggestedFilename()).toMatch(/^estuflow-avance-\d{4}-\d{2}-\d{2}\.pdf$/);
    const destination = 'docs/evidence/v1.0/avance-estuflow.pdf'; await download.saveAs(destination);
    expect((await readFile(destination)).subarray(0, 5).toString()).toBe('%PDF-');
    await captures(page, 'mi-carrera', '/mi-carrera');
    await page.goto('/mi-perfil'); await page.getByRole('button', { name: 'Quitar foto', exact: true }).click();
    await expect(page.locator('.header-actions .account-avatar')).toHaveText('V');
    await expect(page.locator('.header-actions .account-avatar img')).toHaveCount(0);
    expect((await page.request.get('/mi-perfil/foto')).status()).toBe(404);
});

test('V1 PDF personal: lectura, cancelación, revisión y cambio explícito sin perder el plan anterior', async ({ page, request }) => {
    test.setTimeout(120000);
    await ready(page, request, 'Camila Plan Personal');
    async function upload() {
        await page.goto('/configuracion-academica/importar');
        await page.getByLabel('PDF del plan de estudios', { exact: true }).setInputFiles('tests/Fixtures/personal-plan.pdf');
        await page.getByRole('button', { name: 'Leer PDF', exact: true }).click();
        await expect(page.getByRole('heading', { name: 'Revisá tu plan', exact: true })).toBeVisible();
    }
    await upload(); await page.getByRole('button', { name: 'Cancelar importación', exact: true }).click();
    await page.goto('/dashboard'); await expect(page.getByText('0 de 23 materias aprobadas')).toBeVisible();
    await upload();
    const reviewPath = new URL(page.url()).pathname;
    await expect(page.locator('.import-course')).toHaveCount(2);
    await page.getByLabel('Carrera', { exact: true }).fill('Mi carrera personal revisada');
    await page.locator('#import-year-1').selectOption('4');
    await page.getByRole('button', { name: 'Guardar revisión', exact: true }).click();
    await expect(page.getByRole('status')).toContainText('Todavía no creamos ni activamos una carrera');
    await captures(page, 'revision-pdf', reviewPath);
    await page.goto('/dashboard'); await expect(page.getByText('0 de 23 materias aprobadas')).toBeVisible();
    await page.goto(reviewPath);
    await page.getByRole('checkbox', { name: /^Revisé los datos\. Entiendo/ }).check();
    await page.getByRole('button', { name: 'Confirmar plan y cargar mi avance', exact: true }).click();
    await expect.poll(() => new URL(page.url()).pathname).toBe('/configuracion-academica/materias');
    await page.goto('/dashboard'); await expect(page.getByText('0 de 23 materias aprobadas')).toBeVisible();
    await page.goto('/configuracion-academica/materias'); await confirmDraft(page);
    await expect(page.getByText('0 de 2 materias aprobadas')).toBeVisible();
    await page.goto('/mi-carrera');
    await expect(page.getByRole('option', { name: 'Año 4', exact: true })).toHaveCount(1);
    await expect(page.getByText('Mi carrera personal revisada', { exact: true })).toBeVisible();
    await page.getByRole('link', { name: /^Ver detalle de/ }).last().click();
    await expect(page.getByText('Sin información sobre correlativas', { exact: false }).first()).toBeVisible();
    await cleanScreenshot(page, 'docs/evidence/v1.0/materia-personal.png', { fullPage: true });
    await page.goto('/configuracion-academica');
    await page.getByRole('radio', { name: /Análisis de Sistemas/ }).check();
    await page.getByRole('button', { name: 'Continuar', exact: true }).click();
    await confirmDraft(page); await expect(page.getByText('0 de 23 materias aprobadas')).toBeVisible();
});

test('V1 alternativas del Planificador y compromiso idempotente sin cambiar avance', async ({ page, request }) => {
    await ready(page, request, 'Martín Planificador');
    await page.getByRole('link', { name: 'Planificador', exact: true }).click();
    await page.getByRole('link', { name: 'Nueva alternativa', exact: true }).click();
    await page.getByLabel('Nombre de la alternativa', { exact: true }).fill('Un paso posible');
    await page.getByLabel('Nombre del período', { exact: true }).fill('Mi próximo período');
    await page.getByLabel('Desde', { exact: true }).fill(day(1));
    await page.getByLabel('Hasta', { exact: true }).fill(day(90));
    await page.getByLabel('Horas personales disponibles por semana (opcional)', { exact: true }).fill('8');
    await page.locator('.planner-course-label input').nth(0).check();
    await page.locator('.planner-course-label input').nth(1).check();
    await page.getByRole('button', { name: 'Guardar alternativa', exact: true }).click();
    const alternativePath = new URL(page.url()).pathname;
    await expect(page.getByRole('heading', { name: 'Un paso posible', exact: true })).toBeVisible();
    await captures(page, 'planificador', alternativePath);
    await page.getByRole('link', { name: 'Editar alternativa', exact: true }).click();
    await page.getByLabel('Nombre de la alternativa', { exact: true }).fill('Cambio que cancelo');
    await page.getByRole('link', { name: 'Cancelar', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Un paso posible', exact: true })).toBeVisible();
    await page.getByRole('link', { name: 'Crear un compromiso', exact: true }).click();
    await page.getByLabel('Materia', { exact: true }).selectOption({ index: 1 });
    await page.getByLabel('Título del compromiso', { exact: true }).fill('Repaso planificado de prueba');
    await page.getByLabel('Fecha', { exact: true }).fill(day(2));
    await page.getByLabel('Hora de inicio', { exact: true }).fill('18:00');
    await page.getByRole('checkbox', { name: /^Confirmo que quiero crear/ }).check();
    const form = page.locator('form[action$="/calendario"]');
    const fields = await form.evaluate(element => Array.from(new FormData(element).entries()));
    const action = await form.getAttribute('action');
    await page.getByRole('button', { name: 'Crear en mi calendario', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Repaso planificado de prueba', exact: true })).toBeVisible();
    const eventPath = new URL(page.url()).pathname;
    const duplicate = await page.request.post(action, { form: Object.fromEntries(fields), maxRedirects: 0 });
    expect(duplicate.status()).toBe(302); expect(new URL(duplicate.headers().location).pathname).toBe(eventPath);
    await page.goto('/dashboard'); await expect(page.getByText('0 de 23 materias aprobadas')).toBeVisible();
    await page.goto(alternativePath); await page.getByRole('link', { name: 'Eliminar alternativa', exact: true }).click();
    await page.getByRole('link', { name: 'Cancelar', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Un paso posible', exact: true })).toBeVisible();
    await page.getByRole('link', { name: 'Eliminar alternativa', exact: true }).click();
    await page.getByRole('button', { name: 'Sí, eliminar alternativa', exact: true }).click();
    await page.goto(eventPath); await expect(page.getByRole('heading', { name: 'Repaso planificado de prueba', exact: true })).toBeVisible();
});

test('V1 reflow con zoom real 200 % en perfil, importación y Planificador', async ({ request }) => {
    const directory = await mkdtemp(join(tmpdir(), 'estuflow-v1-zoom-')); let context;
    try {
        await writeFile(join(directory, 'manifest.json'), JSON.stringify({ manifest_version: 3, name: 'EstuFlow zoom check', version: '1.0', permissions: ['tabs'], background: { service_worker: 'worker.js' } }));
        await writeFile(join(directory, 'worker.js'), 'chrome.runtime.onInstalled.addListener(() => {});');
        context = await chromium.launchPersistentContext('', { headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH, args: [`--disable-extensions-except=${directory}`, `--load-extension=${directory}`, '--no-proxy-server'], baseURL: 'http://test-app:8000', viewport: { width: 1280, height: 720 } });
        const worker = context.serviceWorkers()[0] || await context.waitForEvent('serviceworker');
        const page = await context.newPage(); await ready(page, request, 'Persona Zoom V1');
        const zoom = await worker.evaluate(async () => { const tabs = await chrome.tabs.query({}); const tab = tabs.find(tab => tab.url.startsWith('http://test-app:8000/')); await chrome.tabs.setZoom(tab.id, 2); return chrome.tabs.getZoom(tab.id); });
        expect(zoom).toBe(2); await expect.poll(() => page.evaluate(() => innerWidth)).toBe(640);
        for (const [name, path] of Object.entries({ perfil: '/mi-perfil', importar: '/configuracion-academica/importar', alternativa: '/planificador/nuevo' })) {
            await page.goto(path); await assertNoHorizontalScroll(page);
            const cdp = await context.newCDPSession(page);
            for (const position of ['superior', 'final']) {
                await page.evaluate(end => scrollTo(0, end ? document.documentElement.scrollHeight : 0), position === 'final');
                const shot = await cdp.send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
                await writeFile(`docs/evidence/v1.0/${name}-zoom200-${position}.png`, Buffer.from(shot.data, 'base64'));
            }
            await cdp.detach();
        }
        await writeFile('docs/evidence/v1.0/zoom.json', JSON.stringify({ zoom, viewport: { width: 1280, height: 720 }, cssViewport: { width: 640, height: 360 }, method: 'Chromium tabs.setZoom/getZoom y capturas de viewport CDP' }, null, 2) + '\n');
    } finally { await context?.close(); await rm(directory, { recursive: true, force: true }); }
});

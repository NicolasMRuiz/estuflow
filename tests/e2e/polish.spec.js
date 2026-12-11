import { test, expect, chromium } from '@playwright/test';
import { writeFile, mkdtemp, rm } from 'node:fs/promises';
import { join } from 'node:path';
import { tmpdir } from 'node:os';
import { account, register, capturedLink, openSecurityLink, assertNoHorizontalScroll, cleanScreenshot } from './support/auth.js';
import { configureAcademic } from './support/academic.js';
import { control } from './support/control.js';

async function ready(page, request, name) {
    const person = await register(page, account(name));
    await openSecurityLink(page, await capturedLink(request, person.email, '/verificar-email/'), '/configuracion-academica');
    await configureAcademic(page);
    return person;
}
async function futureEvent(page, title, minutes = 5) {
    const date = new Date(Date.now() + minutes * 60000);
    const parts = new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Argentina/Buenos_Aires', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(date);
    const part = type => parts.find(p => p.type === type).value;
    await page.goto('/calendario/nuevo');
    await page.getByLabel('Título', { exact: true }).fill(title);
    await page.getByLabel('Fecha de inicio', { exact: true }).fill(`${part('year')}-${part('month')}-${part('day')}`);
    await page.getByLabel('Hora de inicio', { exact: true }).fill(`${part('hour')}:${part('minute')}`);
}
async function inspect(page, name, path) {
    for (const width of [320, 390, 1440, 2560, 3840]) {
        await page.setViewportSize({ width, height: width >= 2560 ? 1440 : width >= 1440 ? 900 : 844 });
        await page.goto(path);
        await page.evaluate(() => window.scrollTo(0, 0));
        await assertNoHorizontalScroll(page);
        if (name === 'calendario') {
            await expect(page.getByRole('link', { name: width <= 800 ? 'Agenda' : 'Mes', exact: true })).toHaveAttribute('aria-current', 'true');
            if (width === 320) {
                const previous = await page.getByRole('link', { name: 'Mes anterior', exact: true }).boundingBox();
                const next = await page.getByRole('link', { name: 'Mes siguiente', exact: true }).boundingBox();
                expect(Math.abs(previous.y - next.y)).toBeLessThanOrEqual(1);
            }
        }
        if (name === 'inicio' && width === 390) {
            const title = await page.getByRole('heading', { name: 'Mis notas', exact: true }).boundingBox();
            const action = await page.getByRole('link', { name: 'Nueva nota', exact: true }).boundingBox();
            expect(action.y).toBeLessThan(title.y + title.height);
        }
        if (width >= 1440 && ['calendario', 'notificaciones'].includes(name)) {
            const action = page.locator('.page-heading > a');
            const heading = await page.locator('.page-heading').boundingBox();
            const rect = await action.boundingBox();
            expect(Math.abs(heading.x + heading.width - rect.x - rect.width)).toBeLessThanOrEqual(2);
        }
        await cleanScreenshot(page, `docs/evidence/dec11-fixes/${name}-${width}.png`, { fullPage: true });
    }
}

test('Correcciones visuales: acciones, selects, avatar y actividades con padding; avisos internos separados de email', async ({ page, request }) => {
    test.setTimeout(180000);
    const person = await ready(page, request, 'Persona Revisión Visual');
    await futureEvent(page, 'Actividad próxima de prueba');
    await expect(page.getByLabel('Al comenzar', { exact: true })).toBeChecked();
    await expect(page.getByLabel('También por email para este evento')).not.toBeChecked();
    await page.getByRole('button', { name: 'Guardar evento', exact: true }).click();
    const event = Number(new URL(page.url()).pathname.split('/').pop());
    expect(await control(person.email, 'inspect', event)).toMatchObject({ pending: 1, sent: 0 });
    await expect(page.locator('.reminder-summary').getByText('En EstuFlow:', { exact: true })).toBeVisible();
    await expect(page.locator('.reminder-summary').getByText('Por email:', { exact: true })).toBeVisible();
    await cleanScreenshot(page, 'docs/evidence/dec11-fixes/aviso-programado.png', { fullPage: true });
    await page.goto('/dashboard');
    const panel = await page.locator('.panel').filter({ has: page.locator('#actividades-titulo') }).boundingBox();
    const row = await page.locator('.dashboard-activities .activity-row').boundingBox();
    expect(row.x - panel.x).toBeGreaterThanOrEqual(20);
    expect(panel.x + panel.width - row.x - row.width).toBeGreaterThanOrEqual(20);
    const avatar = page.locator('.header-actions a[aria-label="Mi perfil"]');
    await expect(avatar.locator('.account-avatar')).toHaveText('P');
    const hitTarget = await avatar.boundingBox();
    expect(hitTarget.width).toBeGreaterThanOrEqual(48);
    expect(hitTarget.height).toBeGreaterThanOrEqual(48);
    await inspect(page, 'inicio', '/dashboard');
    await inspect(page, 'calendario', '/calendario');
    await inspect(page, 'notificaciones', '/notificaciones');
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/calendario?view=agenda');
    await expect(page.getByRole('link', { name: 'Agenda', exact: true })).toHaveAttribute('aria-current', 'true');
    await expect(page.getByRole('heading', { name: 'Agenda del mes', exact: true })).toBeVisible();
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/calendario?view=month');
    await expect(page.getByRole('link', { name: 'Mes', exact: true })).toHaveAttribute('aria-current', 'true');
    await expect(page.locator('.month-view')).toBeVisible();
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/mi-carrera');
    const styles = await page.getByLabel('Año', { exact: true }).evaluate(select => ({ padding: parseFloat(getComputedStyle(select).paddingInlineEnd), image: getComputedStyle(select).backgroundImage, appearance: getComputedStyle(select).appearance }));
    expect(styles.padding).toBeGreaterThanOrEqual(40);
    expect(styles.image).toContain('select-chevron.svg');
    expect(styles.appearance).toBe('none');
    await cleanScreenshot(page, 'docs/evidence/dec11-fixes/selects-1440.png', { fullPage: true });
    await page.emulateMedia({ forcedColors: 'active' });
    await expect.poll(() => page.getByLabel('Año', { exact: true }).evaluate(select => getComputedStyle(select).appearance)).toBe('auto');
    await page.emulateMedia({ forcedColors: 'none' });
    await page.locator('.header-actions a[aria-label="Mi perfil"]').focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { name: 'Mi perfil', exact: true })).toBeVisible();
    // CLI fixture advances only this testing reminder. It is not a production route or browser-push simulation.
    await control(person.email, 'deliver', event);
    await page.goto(`/calendario/${event}`);
    await expect(page.getByText('Disponible en Notificaciones.', { exact: false })).toBeVisible();
    await page.goto('/notificaciones?type=reminder');
    await expect(page.getByRole('link', { name: 'Actividad próxima de prueba', exact: true })).toBeVisible();
    expect(await control(person.email, 'inspect', event)).toMatchObject({ pending: 0, sent: 0 });
    await cleanScreenshot(page, 'docs/evidence/dec11-fixes/aviso-entregado.png', { fullPage: true });
});

test('Repaso visual al 200 % real: controles y cabeceras utilizables', async ({ request }) => {
    const directory = await mkdtemp(join(tmpdir(), 'estuflow-dec11-zoom-')); let context;
    try {
        await writeFile(join(directory, 'manifest.json'), JSON.stringify({ manifest_version: 3, name: 'EstuFlow zoom check', version: '1.0', permissions: ['tabs'], background: { service_worker: 'worker.js' } }));
        await writeFile(join(directory, 'worker.js'), 'chrome.runtime.onInstalled.addListener(() => {});');
        context = await chromium.launchPersistentContext('', { headless: true, executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH, args: [`--disable-extensions-except=${directory}`, `--load-extension=${directory}`, '--no-proxy-server'], baseURL: 'http://test-app:8000', viewport: { width: 1280, height: 720 } });
        const worker = context.serviceWorkers()[0] || await context.waitForEvent('serviceworker');
        const page = await context.newPage(); await ready(page, request, 'Persona Revisión Zoom');
        const zoom = await worker.evaluate(async () => { const tabs = await chrome.tabs.query({}); const tab = tabs.find(tab => tab.url.startsWith('http://test-app:8000/')); await chrome.tabs.setZoom(tab.id, 2); return chrome.tabs.getZoom(tab.id); });
        expect(zoom).toBe(2); await expect.poll(() => page.evaluate(() => innerWidth)).toBe(640);
        for (const [name, path] of Object.entries({ calendario: '/calendario', notificaciones: '/notificaciones', perfil: '/mi-perfil', formulario: '/calendario/nuevo' })) {
            await page.goto(path); await page.evaluate(() => window.scrollTo(0, 0)); await assertNoHorizontalScroll(page);
            const cdp = await context.newCDPSession(page);
            for (const position of ['superior', 'final']) {
                if (position === 'final') await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight));
                const shot = await cdp.send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
                await writeFile(`docs/evidence/dec11-fixes/${name}-zoom200-${position}.png`, Buffer.from(shot.data, 'base64'));
            }
            await cdp.detach();
        }
        await writeFile('docs/evidence/dec11-fixes/zoom.json', JSON.stringify({ zoom, viewport: { width: 1280, height: 720 }, cssViewport: { width: 640, height: 360 }, method: 'Chromium tabs.setZoom/getZoom y capturas de viewport CDP' }, null, 2) + '\n');
    } finally { await context?.close(); await rm(directory, { recursive: true, force: true }); }
});

import assert from 'node:assert/strict';
import { pathToFileURL } from 'node:url';

const playwrightModule = process.env.HR_PLAYWRIGHT_MODULE
    ? pathToFileURL(process.env.HR_PLAYWRIGHT_MODULE).href
    : 'playwright';
const { chromium } = await import(playwrightModule);
const baseUrl = new URL(process.env.HR_BROWSER_URL ?? 'http://127.0.0.1:8786');
assert.equal(baseUrl.hostname, '127.0.0.1', 'The smoke test requires a local isolated ERP.');
assert.ok(process.env.HR_BROWSER_PASSWORD, 'Set the password for the synthetic smoke-test user.');

const browser = await chromium.launch({
    headless: true,
    executablePath: process.env.HR_BROWSER_EXECUTABLE,
});
const page = await browser.newPage();
const appErrors = [];
page.on('response', (response) => {
    if (new URL(response.url()).origin === baseUrl.origin && response.status() >= 500) {
        appErrors.push(new URL(response.url()).pathname);
    }
});

async function signIn(tab, username) {
    const login = await tab.goto(new URL('/user/login', baseUrl).href);
    assert.equal(login.status(), 200);
    const loginForm = tab.locator('form[action="/user/signin_process"]');
    assert.ok(await loginForm.count(), 'The ERP login form is missing.');
    await loginForm.locator('input[name=username]').fill(username);
    await loginForm.locator('input[name=password]').fill(process.env.HR_BROWSER_PASSWORD);
    await Promise.all([
        tab.waitForURL((url) => url.pathname === '/'),
        loginForm.locator('button[type=submit]').click(),
    ]);
}

try {
    const anonymousReport = await page.request.get(new URL('/hr/reports', baseUrl).href, { maxRedirects: 0 });
    assert.equal(anonymousReport.status(), 302);
    assert.equal(new URL(anonymousReport.headers().location, baseUrl).pathname, '/user/login');

    await signIn(page, 'hr-browser-admin');

    await page.goto(new URL('/hr/devices', baseUrl).href);
    assert.ok(await page.locator('body.material-menu').count(), 'HR pages must use the ERP sidebar layout.');
    await page.getByRole('link', { name: 'Add attendance device' }).click();
    await page.locator('#device-name').fill('Browser lobby clock');
    await page.locator('#device-host').fill('192.0.2.42');
    await page.locator('#device-scheme').selectOption('http');
    await page.locator('#device-port').fill('80');
    await page.locator('#device-user').fill('demo-user');
    await page.locator('#device-password').fill('demo-terminal-password');
    const deviceForm = page.locator('form[action$="/hr/devices"]');
    const invalidFields = await deviceForm.locator(':invalid').evaluateAll((elements) =>
        elements.map((element) => element.name ?? element.tagName));
    assert.deepEqual(invalidFields, [], 'Device form fields failed native validation.');
    const saveButton = deviceForm.getByRole('button', { name: 'Save', exact: true });
    const buttonDetails = await saveButton.evaluate((button) => ({
        type: button.type, method: button.form?.method, action: new URL(button.form.action).pathname,
    }));
    assert.deepEqual(buttonDetails, { type: 'submit', method: 'post', action: '/hr/devices' });
    const [saveResponse] = await Promise.all([
        page.waitForResponse((response) => response.request().method() === 'POST' &&
            new URL(response.url()).pathname === '/hr/devices', { timeout: 12000 }),
        saveButton.click({ timeout: 5000 }),
    ]);
    assert.equal(saveResponse.status(), 302);
    await page.waitForURL(/\/hr\/devices\/\d+$/);
    await page.getByRole('heading', { name: 'Browser lobby clock' }).waitFor();
    assert.ok(!(await page.locator('body').innerText()).includes('demo-terminal-password'));

    await page.getByRole('link', { name: 'Attendance events', exact: true }).click();
    await page.getByRole('checkbox', { name: 'Unmapped employees only' }).check();
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    await page.waitForURL(/unknown=1/);

    await page.goto(new URL('/hr/devices', baseUrl).href);
    await page.getByRole('link', { name: 'Browser lobby clock' }).waitFor();

    await page.goto(new URL('/hr/attendance', baseUrl).href);
    await page.locator('#attendance-from').fill('2026-12-10');
    await page.getByRole('button', { name: 'Apply filters' }).click();
    await page.getByRole('cell', { name: 'Missing check-out', exact: true }).waitFor();
    await page.getByRole('button', { name: 'Correct attendance' }).click();
    await page.locator('#attendance-departure').fill('2026-12-10T17:00');
    await page.locator('#attendance-reason').fill('Verified paper checkout');
    await page.getByRole('button', { name: 'Save correction' }).click();
    await page.getByText('Attendance correction saved.').waitFor();
    await page.getByText('Verified paper checkout').waitFor();

    await page.goto(new URL('/hr/reports', baseUrl).href);
    await page.locator('#attendance-period').selectOption('monthly');
    await page.locator('#attendance-from').fill('2026-12-10');
    await page.getByRole('button', { name: 'Apply filters' }).click();
    await page.getByText('09:00:00', { exact: true }).waitFor();
    const [download] = await Promise.all([
        page.waitForEvent('download'),
        page.getByRole('link', { name: 'Export CSV' }).click(),
    ]);
    const csvChunks = [];
    for await (const chunk of await download.createReadStream()) csvChunks.push(chunk);
    const csv = Buffer.concat(csvChunks).toString('utf8');
    assert.ok(csv.startsWith('\uFEFF') && csv.includes('BROWSER-EMP-01') && csv.includes('Manual'));
    await page.getByRole('link', { name: 'Print report' }).click();
    await page.getByRole('heading', { name: 'Attendance reports' }).waitFor();
    await page.getByText('BROWSER-EMP-01', { exact: true }).waitFor();

    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(new URL('/hr/reports', baseUrl).href);
    await page.getByRole('button', { name: 'Apply filters' }).click({ trial: true });

    const viewer = await browser.newPage();
    await signIn(viewer, 'hr-browser-viewer');
    const reportQuery = '?period=daily&from=2026-12-10';
    assert.equal((await viewer.request.get(new URL('/hr/reports/export'+reportQuery, baseUrl).href)).status(), 403);
    assert.equal((await viewer.request.get(new URL('/hr/access', baseUrl).href)).status(), 403);
    const printable = await viewer.request.get(new URL('/hr/reports/print'+reportQuery, baseUrl).href);
    assert.equal(printable.status(), 200);
    assert.match(await printable.text(), /BROWSER-EMP-01/);

    await viewer.goto(new URL('/hr/attendance', baseUrl).href);
    await viewer.locator('#attendance-from').fill('2026-12-10');
    await viewer.getByRole('button', { name: 'Apply filters' }).click();
    const correctedDay = viewer.locator('tr[wire\\:key^="attendance-day-"]');
    await correctedDay.getByText('BROWSER-EMP-01', { exact: true }).waitFor();
    assert.equal(await viewer.getByRole('button', { name: 'Correct attendance' }).count(), 0);
    const dayId = Number((await correctedDay.getAttribute('wire:key')).replace('attendance-day-', ''));
    const wireId = await viewer.locator('main [wire\\:id]').first().getAttribute('wire:id');
    const [deniedCorrection] = await Promise.all([
        viewer.waitForResponse((response) => response.request().method() === 'POST' &&
            new URL(response.url()).pathname === '/livewire/update'),
        viewer.evaluate(({ wireId, dayId }) => { void window.Livewire.find(wireId).$call('edit', dayId); }, { wireId, dayId }),
    ]);
    assert.equal(deniedCorrection.status(), 403);

    assert.deepEqual(appErrors, []);
    console.log('Browser HR smoke passed: ERP sign-in, device setup, event filters, attendance correction, monthly report, CSV, print, mobile access and viewer authorization.');
} finally {
    await browser.close();
}

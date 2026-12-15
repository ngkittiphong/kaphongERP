import assert from 'node:assert/strict';
import { join } from 'node:path';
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
const browserErrors = [];
page.on('response', (response) => {
    if (new URL(response.url()).origin === baseUrl.origin && response.status() >= 500) {
        appErrors.push(new URL(response.url()).pathname);
    }
});
page.on('pageerror', (error) => {
    const path = new URL(page.url()).pathname;
    if (path.startsWith('/hr') || path.startsWith('/menu/')) {
        browserErrors.push({ kind: 'pageerror', path, message: error.message, stack: error.stack });
    }
});
page.on('console', (message) => {
    const path = new URL(page.url()).pathname;
    if (message.type() === 'error' && (path.startsWith('/hr') || path.startsWith('/menu/'))) {
        browserErrors.push({ kind: 'console', path, message: message.text(), location: message.location() });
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

const hrPages = [
    { menu: 'HR Dashboard', path: '/hr', title: 'HR dashboard', content: 'Active employees' },
    { menu: 'Organization', path: '/hr/organization', title: 'HR organization', content: 'Departments and positions' },
    { menu: 'Employees', path: '/hr/employees', title: 'Employees', content: 'BROWSER-EMP-01' },
    { menu: 'Attendance Devices', path: '/hr/devices', title: 'Attendance Devices', content: 'Attendance fixture clock' },
    { menu: 'Attendance', path: '/hr/attendance', title: 'Attendance', content: 'Apply filters' },
    { menu: 'Attendance Reports', path: '/hr/reports', title: 'Attendance reports', content: 'Print report' },
    { menu: 'HR Branch Access', path: '/hr/access', title: 'HR Branch Access', content: 'hr-browser-viewer' },
];

async function assertOnScreen(locator) {
    await locator.scrollIntoViewIfNeeded();
    await locator.waitFor({ state: 'visible', timeout: 3500 });
    const visibility = await locator.evaluate((element) => {
        const box = element.getBoundingClientRect();
        const hit = document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2);
        let transparent = false;
        for (let ancestor = element; ancestor; ancestor = ancestor.parentElement) {
            if (getComputedStyle(ancestor).opacity === '0') transparent = true;
        }
        return {
            box: box.toJSON(),
            hit: hit ? hit.tagName + '.' + hit.className : null,
            hitBelongsToTarget: hit && (element.contains(hit) || hit.contains(element) || element.parentElement?.contains(hit)),
            visible: box.top >= 0 && box.left >= 0 && box.bottom <= innerHeight &&
                box.right <= innerWidth && !transparent && Boolean(hit &&
                    (element.contains(hit) || hit.contains(element) || element.parentElement?.contains(hit))),
        };
    });
    assert.ok(visibility.visible, 'Content must be within the viewport and uncovered. ' + JSON.stringify(visibility));
}

async function assertPageTitle(tab, title) {
    await assertOnScreen(tab.getByRole('heading', { name: title, exact: true, level: 1 }));
}

async function fillLobbyDeviceForm(tab) {
    await tab.locator('#device-name').fill('Browser lobby clock');
    await tab.locator('#device-host').fill('192.0.2.42');
    await tab.locator('#device-scheme').selectOption('http');
    await tab.locator('#device-port').fill('80');
    await tab.locator('#device-user').fill('demo-user');
    await tab.locator('#device-password').fill('demo-terminal-password');
}

async function checkHrPages(tab, viewport, useSidebar) {
    await tab.setViewportSize(viewport);
    const failures = [];
    for (const { menu, path, title, content } of hrPages) {
        try {
            if (useSidebar) {
                await Promise.all([
                    tab.waitForURL((url) => url.pathname === path, { waitUntil: 'domcontentloaded', timeout: 8000 }),
                    tab.locator('aside.sidebar').getByRole('link', { name: menu, exact: true }).click({ timeout: 5000 }),
                ]);
            } else {
                const response = await tab.goto(new URL(path, baseUrl).href);
                assert.equal(response.status(), 200);
            }
            const main = tab.getByRole('main');
            await assertPageTitle(main, title);
            await assertOnScreen(main.getByText(content, { exact: true }).first());
            const overflow = await tab.evaluate(() => ({
                width: window.innerWidth,
                documentWidth: document.documentElement.scrollWidth,
                viewportOverflow: document.documentElement.scrollWidth > window.innerWidth,
            }));
            assert.equal(overflow.viewportOverflow, false, 'The page must not cause horizontal document scrolling. ' + JSON.stringify(overflow));
            console.log('Visible at %dx%d: %s', viewport.width, viewport.height, path);
            if (process.env.HR_BROWSER_ARTIFACTS) {
                const slug = path.slice(1).replaceAll('/', '-').replaceAll('.', '-');
                await tab.evaluate(() => window.scrollTo(0, 0));
                await tab.screenshot({ path: join(process.env.HR_BROWSER_ARTIFACTS, slug + '-' + viewport.width + '.png'), fullPage: true });
            }
        } catch (error) {
            failures.push(path + ': ' + error.message);
            if (process.env.HR_BROWSER_ARTIFACTS) {
                await tab.screenshot({ path: join(process.env.HR_BROWSER_ARTIFACTS, path.slice(1).replaceAll('/', '-') + '-' + viewport.width + '.png'), timeout: 5000 });
            }
        }
    }
    assert.deepEqual(failures, [], 'Every HR page must show a heading and its own content.');
}

async function checkDashboardLanguage(tab) {
    for (const [locale, title, label] of [['th', 'แดชบอร์ด', 'ยอดขาย'], ['en', 'Dashboard', 'Sales']]) {
        await tab.locator('#tab-settings a').click({ timeout: 10000 });
        const [response] = await Promise.all([
            tab.waitForResponse(r => r.url() === new URL('/language/switch', baseUrl).href && r.request().method() === 'POST', { timeout: 10000 }),
            tab.locator('#settings .language-option[data-locale="' + locale + '"]').click({ timeout: 10000 }),
        ]);
        assert.equal(response.status(), 200);
        await tab.locator('html[lang="' + locale + '"] .main-container .page-title')
            .filter({ hasText: title }).first().waitFor({ timeout: 15000 });
        await tab.locator('.list-feed').getByText(label, { exact: true }).first().waitFor({ timeout: 8000 });
        const reload = await tab.reload();
        assert.equal(reload.status(), 200);
        assert.equal(await tab.locator('html').getAttribute('lang'), locale);
        assert.equal((await tab.locator('.main-container .page-title').first().innerText()).trim(), title);
    }
    console.log('Verified English to Thai to English with dashboard reloads and database cache.');
}

async function checkErpComponents(tab) {
    async function openMenu(name) {
        const response = await tab.goto(new URL('/menu/menu_' + name, baseUrl).href);
        assert.equal(response.status(), 200, name);
    }
    async function openDetails(menu, text, pane) {
        await openMenu(menu);
        await tab.locator('.lease-order-row').filter({ hasText: text }).click({ timeout: 8000 });
        await tab.locator('a[href="#tab-' + pane + '"]').click({ timeout: 8000 });
        await tab.locator('#tab-' + pane + '.active').first().waitFor({ state: 'attached', timeout: 8000 });
        console.log('Verified ' + menu + ' detail tab.');
    }

    await openDetails('branch', 'TEST-BROWSER', 'warehouse');
    await tab.locator('#tab-warehouse').getByText('Browser Warehouse', { exact: true }).first().waitFor({ timeout: 8000 });
    await openDetails('product', 'Browser Product', 'stock-card');
    const filter = tab.locator('#tab-stock-card select').first();
    const branch = await filter.locator('option[value^="branch_"]').first().getAttribute('value', { timeout: 8000 });
    const endpoint = await tab.locator('script[data-update-uri]').first().getAttribute('data-update-uri');
    const [update] = await Promise.all([
        tab.waitForResponse(r => r.url() === new URL(endpoint, baseUrl).href && r.request().method() === 'POST', { timeout: 8000 }),
        filter.selectOption(branch, { timeout: 8000 }),
    ]);
    assert.equal(update.status(), 200);
    await openDetails('warehouse', 'Browser Warehouse', 'inventory');
    await openMenu('permissions');
    await tab.locator('#role-name').waitFor({ timeout: 8000 });
    await openMenu('warehouse_checkstock');
    await tab.getByText('New Check Stock', { exact: true }).first().click({ timeout: 8000 });
    await tab.locator('#warehouse_id').waitFor({ state: 'attached', timeout: 8000 });
    await tab.locator('#newProductId + .select2 .select2-selection').click({ timeout: 8000 });
    await tab.locator('.select2-results__option').filter({ hasText: 'TEST-PRODUCT - Browser Product' }).click({ timeout: 8000 });
    await tab.locator('#newProductQuantity').fill('3');
    await tab.locator('button[wire\\:click="addProduct"]').click({ timeout: 8000 });
    await tab.getByRole('row').filter({ hasText: 'Browser Product' }).waitFor({ timeout: 8000 });
    await openMenu('warehouse_transfer');
    await tab.getByText('New Transfer', { exact: true }).first().click({ timeout: 8000 });
    await tab.getByText('Add New Product Transfer', { exact: true }).waitFor({ timeout: 8000 });
    assert.deepEqual(browserErrors, []);
    console.log('Verified stock-card filtering, permissions page, stock check and transfer forms.');
}

try {
    const anonymousReport = await page.request.get(new URL('/hr/reports', baseUrl).href, { maxRedirects: 0 });
    assert.equal(anonymousReport.status(), 302);
    assert.equal(new URL(anonymousReport.headers().location, baseUrl).pathname, '/user/login');

    await signIn(page, 'hr-browser-admin');
    await page.setViewportSize({ width: 1440, height: 900 });
    await checkDashboardLanguage(page);
    await checkErpComponents(page);
    const userManagementResponse = await page.goto(new URL('/menu/menu_user', baseUrl).href);
    assert.equal(userManagementResponse.status(), 200);
    await page.locator('.page-people table').waitFor({ state: 'visible' });
    const referenceUser = page.getByRole('row').filter({ hasText: 'Browser Admin' });
    await referenceUser.click();
    await page.getByText('User details', { exact: true }).waitFor({ state: 'visible', timeout: 8000 });
    if (process.env.HR_BROWSER_ARTIFACTS) {
        await page.screenshot({ path: join(process.env.HR_BROWSER_ARTIFACTS, 'user-management-desktop.png'), fullPage: true });
    }

    for (const width of [1920, 1440, 1280, 768, 390]) {
        await checkHrPages(page, { width, height: width === 390 ? 844 : 900 }, width > 768);
    }

    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(new URL('/hr/organization', baseUrl).href);
    await page.getByRole('button', { name: 'Add department', exact: true }).click();
    await page.locator('#nameEn').fill('Browser Department');
    await page.locator('#nameTh').fill('แผนกทดสอบ');
    await page.locator('#code').fill('BROWSER-DEPT-01');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    const departmentRow = page.getByRole('row').filter({ hasText: 'BROWSER-DEPT-01' });
    await departmentRow.waitFor();
    await page.locator('#organizationSearch').fill('BROWSER-DEPT-01');
    await departmentRow.waitFor();
    await page.locator('#organizationSearch').fill('');
    await departmentRow.getByRole('button', { name: 'Edit', exact: true }).click();
    await page.getByLabel('Active', { exact: true }).uncheck();
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await page.locator('#organizationStatus').selectOption('inactive');
    await departmentRow.waitFor();
    await page.locator('#organizationStatus').selectOption('');
    console.log('Verified organization add, edit, active status filter and search.');

    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(new URL('/hr/employees', baseUrl).href);
    const employeeListRow = page.getByRole('row').filter({ hasText: 'BROWSER-EMP-01' });
    await assertOnScreen(employeeListRow);
    if (process.env.HR_BROWSER_ARTIFACTS) {
        await page.screenshot({ path: join(process.env.HR_BROWSER_ARTIFACTS, 'employees-desktop.png'), fullPage: true });
    }

    // Read the endpoint generated for this installation, including the Livewire 4 prefix.
    const updateUrl = new URL(await page.locator('script[data-update-uri]').getAttribute('data-update-uri'), baseUrl);
    assert.equal(updateUrl.origin, baseUrl.origin);
    const isLivewireUpdate = (response) => response.request().method() === 'POST' &&
        response.url() === updateUrl.href;
    let delayNextEmployeeUpdate = false;
    await page.route(updateUrl.href, async (route) => {
        if (delayNextEmployeeUpdate) {
            delayNextEmployeeUpdate = false;
            await new Promise((resolve) => setTimeout(resolve, 500));
        }
        await route.continue();
    });
    delayNextEmployeeUpdate = true;
    await employeeListRow.click();
    await page.locator('.employee-page-loading').waitFor({ state: 'visible' });
    await page.locator('.employee-page-loading').waitFor({ state: 'hidden' });
    assert.equal(await employeeListRow.getAttribute('aria-current'), 'true');
    console.log('Verified employee selection loading animation.');
    await page.getByRole('tab', { name: 'Biometric enrollment' }).click();
    await assertOnScreen(page.getByText('Biometric status is maintained by each attendance device', { exact: false }));
    assert.equal(await page.getByRole('link', { name: 'Open attendance devices', exact: true }).count(), 1);
    await page.getByRole('tab', { name: 'Device assignment' }).click();
    await page.getByRole('tab', { name: 'Attendance' }).click();
    await page.getByRole('tab', { name: 'Activity log' }).click();
    await page.getByRole('tab', { name: 'Profile' }).click();

    await page.getByRole('button', { name: 'Add employee', exact: true }).click();
    await page.locator('#employeeCode').fill('BROWSER-EMP-02');
    await page.locator('#firstNameEn').fill('New');
    await page.locator('#lastNameEn').fill('Employee');
    await page.locator('#branchId').selectOption({ label: 'Browser Branch' });
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await page.getByRole('row').filter({ hasText: 'BROWSER-EMP-02' }).waitFor();
    await page.getByRole('button', { name: 'Edit employee', exact: true }).click();
    await page.locator('#firstNameEn').fill('Updated');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await page.getByRole('row').filter({ hasText: 'Updated Employee' }).waitFor();
    const updatedEmployeeRow = page.getByRole('row').filter({ hasText: 'Updated Employee' });
    await updatedEmployeeRow.focus();
    assert.equal(await updatedEmployeeRow.evaluate((row) => getComputedStyle(row).outlineStyle), 'solid');
    await updatedEmployeeRow.press('Space');
    assert.equal(await updatedEmployeeRow.getAttribute('aria-current'), 'true');
    await page.locator('#employeeSearch').fill('BROWSER-EMP-02');
    await page.getByRole('row').filter({ hasText: 'BROWSER-EMP-02' }).waitFor();
    await page.locator('#employeeSearch').fill('');
    console.log('Verified employee selection, search, profile tabs, add/edit and list refresh.');

    const thaiLocale = await page.goto(new URL('/debug/set-locale/th', baseUrl).href);
    assert.equal((await thaiLocale.json()).current_locale, 'th');
    await page.goto(new URL('/hr/employees', baseUrl).href);
    await page.getByRole('tab', { name: 'ประวัติ', exact: true }).waitFor({ state: 'visible' });
    await page.getByRole('button', { name: 'เพิ่มพนักงาน', exact: true }).waitFor({ state: 'visible' });
    if (process.env.HR_BROWSER_ARTIFACTS) {
        await page.screenshot({ path: join(process.env.HR_BROWSER_ARTIFACTS, 'employees-thai-desktop.png'), fullPage: true });
    }
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(new URL('/hr/organization', baseUrl).href);
    await assertOnScreen(page.locator('#organizationSearch'));
    await page.locator('#organizationStatus').waitFor({ state: 'visible' });
    if (process.env.HR_BROWSER_ARTIFACTS) {
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.screenshot({ path: join(process.env.HR_BROWSER_ARTIFACTS, 'organization-thai-1440.png'), fullPage: true });
    }
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(new URL('/hr/devices', baseUrl).href);
    await page.getByRole('main').getByRole('heading', { level: 1 }).waitFor({ state: 'visible' });
    await page.getByRole('main').locator('.table-responsive').waitFor({ state: 'visible' });
    await page.goto(new URL('/hr/reports', baseUrl).href);
    await assertOnScreen(page.locator('#attendance-period'));
    const thaiReportOverflow = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth);
    assert.equal(thaiReportOverflow, false, 'Thai report controls must fit the mobile viewport.');
    if (process.env.HR_BROWSER_ARTIFACTS) {
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.screenshot({ path: join(process.env.HR_BROWSER_ARTIFACTS, 'reports-thai-390.png'), fullPage: true });
    }
    const englishLocale = await page.goto(new URL('/debug/set-locale/en', baseUrl).href);
    assert.equal((await englishLocale.json()).current_locale, 'en');
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(new URL('/hr/employees', baseUrl).href);

    const main = page.getByRole('main');
    await page.locator('aside.sidebar').getByRole('link', { name: 'Employees', exact: true }).click();
    await main.getByRole('link', { name: 'Browser Employee', exact: true }).click();
    await assertPageTitle(main, 'Employee details');
    await assertOnScreen(main.getByText('BROWSER-EMP-01', { exact: true }));
    console.log('Visible: employee details');

    await page.goto(new URL('/hr/devices', baseUrl).href);
    assert.ok(await page.locator('body.material-menu').count(), 'HR pages must use the ERP sidebar layout.');
    await main.getByRole('link', { name: 'Attendance fixture clock', exact: true }).click();
    await assertPageTitle(main, 'Attendance fixture clock');
    await main.getByRole('link', { name: 'Clock and attendance settings', exact: true }).click();
    await assertPageTitle(main, 'Clock and attendance settings · Attendance fixture clock');
    await assertOnScreen(main.getByText('Unavailable on this device', { exact: true }).first());

    await main.getByRole('link', { name: 'Device details', exact: true }).click();
    await main.getByRole('link', { name: 'Device employees and enrollment', exact: true }).click();
    await assertPageTitle(main, 'Device employees and enrollment · Attendance fixture clock');
    await main.getByRole('row').filter({ hasText: 'BROWSER-EMP-01' }).getByRole('link', { name: 'Enrollment', exact: true }).click();
    await assertPageTitle(main, 'Enrollment · Browser Employee');
    await assertOnScreen(main.getByRole('button', { name: 'Verify enrollment status', exact: true }));
    console.log('Visible: device details, clock settings, employee mappings and enrollment');

    await page.goto(new URL('/hr/devices', baseUrl).href);
    await page.getByRole('link', { name: 'Add attendance device' }).click();
    await assertPageTitle(main, 'Add attendance device');
    await assertOnScreen(main.locator('#device-name'));
    await fillLobbyDeviceForm(page);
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
    const lobbyDevicePath = new URL(page.url()).pathname;
    await assertPageTitle(main, 'Browser lobby clock');
    assert.ok(!(await page.locator('body').innerText()).includes('demo-terminal-password'));

    await main.getByRole('link', { name: 'Edit device', exact: true }).click();
    await assertPageTitle(main, 'Edit device');
    await assertOnScreen(main.locator('#device-name'));
    assert.equal(await main.locator('#device-name').inputValue(), 'Browser lobby clock');
    await main.getByLabel('Polling interval (minutes)', { exact: true }).fill('12');
    await main.getByLabel('Automatic attendance sync', { exact: true }).uncheck();
    await main.getByRole('button', { name: 'Save', exact: true }).click();
    await assertPageTitle(main, 'Browser lobby clock');
    await main.getByRole('heading', { name: 'Synchronization progress', exact: true }).waitFor();
    await main.getByRole('button', { name: 'Sync Now', exact: true }).click();
    await main.getByText('Attendance synchronization queued. Progress appears when the worker starts.', { exact: true }).waitFor();
    await main.locator('#hr-from-date').fill('2026-12-10');
    await main.locator('#hr-to-date').fill('2026-12-11');
    await main.getByRole('button', { name: 'Historical Sync', exact: true }).click();
    await main.getByText('Attendance synchronization queued. Progress appears when the worker starts.', { exact: true }).waitFor();
    await main.getByRole('link', { name: 'Edit device', exact: true }).click();
    assert.equal(await main.getByLabel('Polling interval (minutes)', { exact: true }).inputValue(), '12');
    assert.equal(await main.getByLabel('Automatic attendance sync', { exact: true }).isChecked(), false);
    console.log('Verified polling preferences and manual attendance queue controls.');
    await main.getByLabel('Door number', { exact: true }).fill('1');
    await main.getByLabel('Schedule template number', { exact: true }).fill('4');
    await main.getByRole('button', { name: 'Save default access', exact: true }).click();
    await main.getByText('Default access saved. Run employee sync to apply it.', { exact: true }).waitFor();
    assert.equal(await main.getByLabel('Schedule template number', { exact: true }).inputValue(), '4');
    await page.goto(new URL(lobbyDevicePath, baseUrl).href);
    await main.getByRole('link', { name: 'Device employees and enrollment', exact: true }).click();
    await assertOnScreen(main.getByText('Default on sync: door 1, schedule template 4.', { exact: true }));
    await main.getByRole('link', { name: 'Device details', exact: true }).click();

    await main.getByRole('button', { name: 'Generate HTTP push token', exact: true }).click();
    await assertPageTitle(main, 'HTTP push token');
    await assertOnScreen(main.locator('code').first());
    await main.getByRole('link', { name: 'Device details', exact: true }).click();

    await page.getByRole('link', { name: 'Attendance events', exact: true }).click();
    await assertPageTitle(main, 'Attendance events · Browser lobby clock');
    await assertOnScreen(main.getByRole('checkbox', { name: 'Unmapped employees only' }));
    await page.getByRole('checkbox', { name: 'Unmapped employees only' }).check();
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    await page.waitForURL(/unknown=1/);
    console.log('Visible: device create and edit forms, push token and attendance events');

    await page.goto(new URL('/hr/devices', baseUrl).href);
    await main.getByRole('link', { name: 'Browser lobby clock', exact: true }).click();
    page.once('dialog', (dialog) => dialog.accept());
    await main.getByRole('button', { name: 'Retire device', exact: true }).click();
    await assertPageTitle(main, 'Attendance Devices');
    assert.equal(await main.getByRole('link', { name: 'Browser lobby clock', exact: true }).count(), 0);

    await main.getByRole('link', { name: 'Add attendance device', exact: true }).click();
    await fillLobbyDeviceForm(page);
    await saveButton.click();
    const validation = main.getByRole('alert');
    await assertOnScreen(validation.getByText('A device already uses this address and port.', { exact: true }));
    await validation.getByRole('link', { name: 'Retired devices', exact: true }).click();
    await assertPageTitle(main, 'Retired devices');
    const retiredDevice = main.getByRole('row').filter({ hasText: 'Browser lobby clock' });
    await retiredDevice.getByRole('button', { name: 'Restore device', exact: true }).click();
    await page.waitForURL((url) => url.pathname === lobbyDevicePath + '/edit');
    await assertOnScreen(main.getByRole('status').getByText('Device restored with its attendance history. Enable it here when ready.'));
    assert.equal(await main.getByRole('checkbox', { name: 'Enabled', exact: true }).isChecked(), false);
    await main.getByRole('link', { name: 'Back to devices', exact: true }).click();
    const restoredDevice = main.getByRole('row').filter({ hasText: 'Browser lobby clock' });
    await assertOnScreen(restoredDevice.getByRole('cell', { name: 'Disabled', exact: true }));
    assert.equal(await restoredDevice.getByRole('link').getAttribute('href'), new URL(lobbyDevicePath, baseUrl).href);
    console.log('Verified retirement, duplicate address validation and restoration of the same device as disabled.');

    await page.goto(new URL('/hr/attendance', baseUrl).href);
    await page.locator('#attendance-from').fill('2026-12-10');
    await page.getByRole('button', { name: 'Apply filters' }).click();
    await page.getByRole('cell', { name: 'Missing check-out', exact: true }).waitFor();
    await page.getByRole('button', { name: 'Correct attendance' }).click();
    await page.locator('#attendance-departure').fill('2026-12-10T17:00');
    await page.locator('#attendance-reason').fill('Verified paper checkout');
    page.once('dialog', (dialog) => dialog.accept());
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
    await assertPageTitle(page, 'Attendance reports');
    await assertOnScreen(page.getByText('BROWSER-EMP-01', { exact: true }));

    if (process.env.HR_BROWSER_ARTIFACTS) {
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto(new URL('/menu/menu_user', baseUrl).href);
        await page.screenshot({ path: join(process.env.HR_BROWSER_ARTIFACTS, 'user-management-mobile.png'), fullPage: true });
        await page.goto(new URL('/hr/employees', baseUrl).href);
        await page.screenshot({ path: join(process.env.HR_BROWSER_ARTIFACTS, 'employees-mobile.png'), fullPage: true });
    }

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
    const wireId = await viewer.getByRole('main').locator('[wire\\:id]').first().getAttribute('wire:id');
    const [deniedCorrection] = await Promise.all([
        viewer.waitForResponse(isLivewireUpdate),
        viewer.evaluate(({ wireId, dayId }) => { void window.Livewire.find(wireId).$call('edit', dayId); }, { wireId, dayId }),
    ]);
    assert.equal(deniedCorrection.status(), 403);

    const employeeViewer = await browser.newPage();
    await signIn(employeeViewer, 'hr-browser-employee-viewer');
    await employeeViewer.goto(new URL('/hr/employees', baseUrl).href);
    await assertPageTitle(employeeViewer.getByRole('main'), 'Employees');
    assert.equal(await employeeViewer.getByRole('tab', { name: 'Attendance', exact: true }).count(), 0);
    assert.equal(await employeeViewer.getByRole('tab', { name: 'Device assignment', exact: true }).count(), 0);
    assert.equal(await employeeViewer.getByRole('button', { name: 'Add employee', exact: true }).count(), 0);
    assert.equal(await employeeViewer.getByRole('button', { name: 'Edit employee', exact: true }).count(), 0);
    await employeeViewer.getByRole('tab', { name: 'Biometric enrollment' }).click();
    await employeeViewer.getByText('Biometric status is maintained by each attendance device', { exact: false }).waitFor();
    assert.equal(await employeeViewer.getByRole('link', { name: 'Open attendance devices', exact: true }).count(), 0);
    const employeeWireId = await employeeViewer.locator('.employee-directory').getAttribute('wire:id');
    const [deniedEmployeeDevice] = await Promise.all([
        employeeViewer.waitForResponse(isLivewireUpdate),
        employeeViewer.evaluate((wireId) => { void window.Livewire.find(wireId).$call('selectTab', 'devices'); }, employeeWireId),
    ]);
    assert.equal(deniedEmployeeDevice.status(), 403);
    const [deniedEmployeeAttendance] = await Promise.all([
        employeeViewer.waitForResponse(isLivewireUpdate),
        employeeViewer.evaluate((wireId) => { void window.Livewire.find(wireId).$call('selectTab', 'attendance'); }, employeeWireId),
    ]);
    assert.equal(deniedEmployeeAttendance.status(), 403);

    assert.deepEqual(appErrors, []);
    assert.deepEqual(browserErrors, [], 'The HR pages must not log browser console or script errors.');
    console.log('Browser HR smoke passed: page visibility, employee details, device setup, settings, mappings and enrollment screens, event filters, attendance correction, monthly report, CSV, print and viewer authorization.');
} finally {
    await browser.close();
}

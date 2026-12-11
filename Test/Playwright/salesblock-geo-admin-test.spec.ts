import {Page} from '@playwright/test';
import {
    test,
    expect,
    configure,
    loginAsAdmin,
    adminPath,
    deleteTestRules,
    findRule,
    uniqueRuleLabel,
} from './lib/salesblock-geo';

test.use({trace: 'off', video: 'off', screenshot: 'off'});

async function openConfigSection(page: Page) {
    await loginAsAdmin(page);
    await page.goto('/' + adminPath() + '/admin/system_config/edit/section/salesblock/');

    const field = page.locator('#salesblock_settings_geoip_country_database');
    if (!await field.isVisible()) {
        await page.locator('#salesblock_settings-head').click();
    }
    await expect(field).toBeVisible();
}

async function saveConfigSection(page: Page) {
    await Promise.all([
        page.waitForResponse(response => response.request().isNavigationRequest()
            && response.request().method() === 'GET'
            && response.url().includes('/system_config/edit/section/salesblock'), {timeout: 30000}),
        page.locator('#save').click(),
    ]);
    await page.waitForLoadState('domcontentloaded');
}

test.describe('SalesBlock by geo location (Admin)', function () {
    test.beforeEach(async function ({page}) {
        await configure(page, null);
    });

    test.afterEach(async function ({page}) {
        await deleteTestRules(page);
    });

    test('shows the GeoIP settings and support check', async function ({page}) {
        await openConfigSection(page);

        await expect(page.locator('#salesblock_settings_trusted_proxies')).toBeVisible();
        const check = page.locator('#row_salesblock_settings_geoip');
        await expect(check).toContainText(/GeoIP v2 database:\s*No/);
        await expect(check.locator('code')).toHaveText(['geoip_country_code_by_name', 'geoip_continent_code_by_name']);
    });

    test('rejects a GeoIP database outside of the var folder', async function ({page}) {
        await openConfigSection(page);

        await page.locator('#salesblock_settings_geoip_country_database').fill('../app/etc/env.php.mmdb');
        await saveConfigSection(page);

        await expect(page.locator('.message-error').first()).toContainText('Invalid GeoIP database', {timeout: 30000});
        await openConfigSection(page);
        await expect(page.locator('#salesblock_settings_geoip_country_database')).toHaveValue('');
    });

    test('saves trusted proxies', async function ({page}) {
        await openConfigSection(page);

        await page.locator('#salesblock_settings_trusted_proxies').fill('10.0.0.1, 10.0.0.2');
        await saveConfigSection(page);

        await expect(page.locator('.message-error')).toHaveCount(0);
        await expect(page.locator('.message-success').first()).toBeVisible({timeout: 30000});
        await openConfigSection(page);
        await expect(page.locator('#salesblock_settings_trusted_proxies')).toHaveValue('10.0.0.1, 10.0.0.2');
        await configure(page, null);
    });

    test('creates a geo rule with the rule form', async function ({page}) {
        const label = uniqueRuleLabel('form');
        await loginAsAdmin(page);
        await page.goto('/' + adminPath() + '/salesblock/rule/form/');

        await page.locator('input[name="label"]').fill(label);
        await page.getByRole('button', {name: 'Add new condition'}).click();

        const matcher = page.locator('select.salesblock-rule-condition').first();
        await expect(matcher.locator('option[value="geo"]')).toHaveText('Match a geo location');
        await matcher.selectOption('geo');
        await page.locator('input.salesblock-rule-condition').first().fill('continent:EU, NLD');
        await page.getByRole('button', {name: 'Save', exact: true}).click();

        await expect(page.locator('.message-success').first()).toContainText('Rule has been saved');
        const rule = await findRule(page, label);
        expect(rule.conditions).toBe('Geo location = continent:EU, NLD<br/>');
    });
});

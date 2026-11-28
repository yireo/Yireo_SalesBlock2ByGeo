import {test, expect, Page} from '@playwright/test';
import {createConnection, isIP} from 'node:net';

export {test, expect};

export const HYVA_THEME = 'Hyva/default-csp';
export const LUMA_THEME = 'Magento/luma';

export const SKU = 'salesblock2bygeo-product';
export const BLOCK_MESSAGE = 'Sales are not available in your region';
export const RULE_LABEL_PREFIX = 'SalesBlock2ByGeo Playwright';

const DOCUMENTATION_IP = '192.0.2.1';

export const ADMIN_USER = {
    username: 'salesblock2bygeo_admin',
    password: process.env.SALESBLOCK2BYGEO_ADMIN_PASSWORD || 'P@ssw0rd1234x',
    email: 'salesblock2bygeo_admin@example.com',
    firstname: 'SalesBlock',
    lastname: 'ByGeo',
    resources: [
        'Magento_Backend::admin',
        'Magento_Sales::sales',
        'Yireo_SalesBlock2::rules',
        'Magento_Backend::stores',
        'Magento_Backend::stores_settings',
        'Magento_Config::config',
        'Yireo_SalesBlock2::config',
    ],
};

export const adminPath = (): string =>
    (process.env.ADMIN_PATH ?? process.env.MAGENTO_BACKEND_FRONTNAME ?? '').trim().replace(/^\/+|\/+$/g, '') || 'admin';

export const otherIp = (): string => DOCUMENTATION_IP;

/**
 * All addresses that Magento might see as REMOTE_ADDR for this Playwright client, as a geo pattern list
 */
export async function clientIpPattern(): Promise<string> {
    const configuredIp = process.env.SALESBLOCK2BYGEO_CLIENT_IP;
    if (configuredIp) {
        expect(isIP(configuredIp), 'SALESBLOCK2BYGEO_CLIENT_IP must be a single IP address').not.toBe(0);
        return configuredIp;
    }

    return [...new Set([await socketLocalIp(), '127.0.0.1', '::1'])].join(', ');
}

async function socketLocalIp(): Promise<string> {
    const url = new URL(process.env.TEST_URL!);
    return new Promise((resolve, reject) => {
        const socket = createConnection({
            host: url.hostname.replace(/^\[|\]$/g, ''),
            port: Number(url.port || (url.protocol === 'https:' ? 443 : 80)),
        });
        socket.once('error', reject);
        socket.setTimeout(5000, () => socket.destroy(new Error('Could not determine the Playwright client IP')));
        socket.once('connect', () => {
            const address = (socket.localAddress ?? '').replace(/^::ffff:/, '');
            socket.destroy();
            if (address) {
                resolve(address);
            } else {
                reject(new Error('The Magento connection has no local IP address'));
            }
        });
    });
}

export async function configure(page: Page, theme: string | null, config: Record<string, string | number> = {}) {
    const payload: Record<string, any> = {
        product: {sku: SKU, name: 'SalesBlock2ByGeo Product', price: 10, tax_class_id: 0},
        adminUser: ADMIN_USER,
        config: {
            'admin/security/use_form_key': 0,
            'salesblock/settings/enabled': 1,
            'salesblock/settings/use_custom_page': 0,
            'salesblock/settings/geoip_country_database': '',
            'salesblock/settings/trusted_proxies': '',
            ...config,
        },
    };
    if (theme) {
        payload.theme = theme;
    }

    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + process.env.TEST_TOKEN, {
        form: {config: JSON.stringify(payload)},
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    expect(data.error, 'Configure error').toBeFalsy();
    expect(data.result?.product?.errors ?? [], 'Product could not be created').toEqual([]);
    expect(data.result?.adminUser?.[0]?.errors ?? [], 'Admin user could not be created').toEqual([]);

    const themeErrors: string[] = data.result?.theme?.errors ?? [];
    test.skip(themeErrors.some(error => error.includes('not found')), `Theme "${theme}" is not installed`);
    expect(themeErrors, 'Configure theme errors').toEqual([]);
}

export async function loginAsAdmin(page: Page) {
    await page.goto('/' + adminPath() + '/');

    const usernameField = page.locator('#username');
    if (await usernameField.count() === 0) {
        return;
    }

    await usernameField.fill(ADMIN_USER.username);
    await page.locator('#login').fill(ADMIN_USER.password);
    await page.locator('.action-login').click();
    await expect(page.locator('#username'), 'Admin login failed').toHaveCount(0);
}

async function formKey(page: Page): Promise<string> {
    const key = await page.evaluate(() => (window as any).FORM_KEY as string | undefined);
    expect(key, 'Admin form key').toBeTruthy();

    return key!;
}

export type Rule = {
    rule_id: string;
    label: string;
    conditions: string;
    status: string;
};

/**
 * Fetch all SalesBlock rules from the admin grid data source
 */
export async function getRules(page: Page): Promise<Rule[]> {
    const response = await page.request.get('/' + adminPath() + '/mui/index/render/', {
        params: {
            namespace: 'salesblock_rule_grid',
            'paging[pageSize]': '500',
            'paging[current]': '1',
            isAjax: 'true',
        },
        headers: {'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json'},
    });
    const body = await response.text();
    expect(response.ok(), `Rule grid failed: ${body.slice(0, 500)}`).toBeTruthy();

    return JSON.parse(body).items ?? [];
}

export function uniqueRuleLabel(name: string): string {
    return `${RULE_LABEL_PREFIX} ${name} ${Date.now()}`;
}

/**
 * Create an enabled geo rule by posting the rule form, which requires a logged-in admin page
 */
export async function createGeoRule(page: Page, pattern: string, label: string = uniqueRuleLabel('rule')): Promise<Rule> {
    const response = await page.request.post('/' + adminPath() + '/salesblock/rule/save/', {
        form: {
            form_key: await formKey(page),
            label,
            status: '1',
            conditions: JSON.stringify([{name: 'geo', value: pattern}]),
            frontend_label: '',
            frontend_text: '',
        },
    });
    expect(response.ok(), 'Saving the rule').toBeTruthy();

    return await findRule(page, label);
}

export async function findRule(page: Page, label: string): Promise<Rule> {
    const rule = (await getRules(page)).find(item => item.label === label);
    expect(rule, `Rule "${label}" exists`).toBeTruthy();

    return rule!;
}

/**
 * Delete all rules created by these tests, including leftovers of earlier aborted runs
 */
export async function deleteTestRules(page: Page) {
    await loginAsAdmin(page);
    const key = await formKey(page);
    for (const rule of await getRules(page)) {
        if (!rule.label.startsWith(RULE_LABEL_PREFIX)) {
            continue;
        }

        const response = await page.request.post(`/${adminPath()}/salesblock/rule/delete/id/${rule.rule_id}/`, {
            form: {form_key: key},
        });
        expect(response.ok(), `Deleting rule ${rule.rule_id}`).toBeTruthy();
    }
}

export async function cartItemCount(page: Page): Promise<number> {
    const response = await page.request.get('/customer/section/load/', {
        params: {sections: 'cart', force_new_section_timestamp: 'true', _: String(Date.now())},
        headers: {'X-Requested-With': 'XMLHttpRequest'},
    });
    const body = await response.text();
    expect(response.ok(), `Cart section failed: ${body.slice(0, 500)}`).toBeTruthy();

    return Number(JSON.parse(body).cart?.summary_count ?? 0);
}

/**
 * Open the product page and click the regular add-to-cart button of Luma or Hyva
 */
export async function addProductToCart(page: Page) {
    await page.goto('/' + SKU + '.html?salesblock2bygeo=' + Date.now());
    const button = page.locator('#product-addtocart-button');
    await expect(button, 'Add to cart button').toBeVisible();
    await expect(button).toBeEnabled();

    await Promise.all([
        page.waitForResponse(response => response.url().includes('/checkout/cart/add'), {timeout: 30000}),
        button.click(),
    ]);
    await page.waitForLoadState('domcontentloaded');
}

export async function expectBlocked(page: Page) {
    await expect(page.getByText(BLOCK_MESSAGE).first(), 'SalesBlock message').toBeVisible({timeout: 15000});
    expect(await cartItemCount(page), 'Items in cart').toBe(0);
}

export async function expectAdded(page: Page) {
    await expect.poll(() => cartItemCount(page), {message: 'Items in cart', timeout: 15000}).toBeGreaterThan(0);
    await expect(page.getByText(BLOCK_MESSAGE)).toHaveCount(0);
}

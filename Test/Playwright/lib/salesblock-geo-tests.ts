import {
    test,
    expect,
    configure,
    loginAsAdmin,
    createGeoRule,
    deleteTestRules,
    clientIpPattern,
    otherIp,
    addProductToCart,
    expectBlocked,
    expectAdded,
} from './salesblock-geo';

/**
 * Shared test cases for Luma and Hyva, so both themes are covered with the very same assertions
 */
export function defineSalesBlockGeoTests(theme: string) {
    test.beforeEach(async function ({page}) {
        await configure(page, theme);
        await deleteTestRules(page);
    });

    test.afterEach(async function ({page}) {
        await deleteTestRules(page);
    });

    test('blocks adding a product to the cart for a visitor matching a geo rule', async function ({page}) {
        await createGeoRule(page, await clientIpPattern());

        await addProductToCart(page);
        await expectBlocked(page);
    });

    test('allows adding a product to the cart for a geo rule of another IP', async function ({page}) {
        await createGeoRule(page, otherIp());

        await addProductToCart(page);
        await expectAdded(page);
    });

    test('allows adding a product to the cart when the visitor location is unknown', async function ({page}) {
        await createGeoRule(page, 'US, NLD, continent:EU');

        await addProductToCart(page);
        await expectAdded(page);
    });

    test('allows adding a product to the cart when SalesBlock is disabled', async function ({page}) {
        await configure(page, theme, {'salesblock/settings/enabled': 0});
        await loginAsAdmin(page);
        await createGeoRule(page, await clientIpPattern());

        await addProductToCart(page);
        await expectAdded(page);
    });

    test('ignores a spoofed X-Forwarded-For header', async function ({page}) {
        await createGeoRule(page, otherIp());
        await page.setExtraHTTPHeaders({'X-Forwarded-For': otherIp(), 'Client-IP': otherIp()});

        await addProductToCart(page);
        await expectAdded(page);
    });

    test('renders the page in the configured theme', async function ({page}) {
        await page.goto('/');

        const usesHyva = await page.evaluate(() => typeof (window as any).hyva === 'object');
        expect(usesHyva, 'Hyva is loaded').toBe(theme.startsWith('Hyva/'));
    });
}

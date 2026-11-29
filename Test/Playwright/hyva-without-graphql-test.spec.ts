import {test, expect, configure, openProductPage, hasModuleEndpointInPage, LUMA_THEME} from './lib/hyva-without-graphql';
import {defineEndpointTests} from './lib/hyva-without-graphql-tests';

test.describe('Hyva Without GraphQL (Luma)', function () {
    defineEndpointTests(LUMA_THEME);

    test('leaves the Luma product page untouched', async function ({page}) {
        await configure(page, LUMA_THEME);
        await openProductPage(page);

        await expect(page.locator('#review-form')).toBeAttached();
        expect(await hasModuleEndpointInPage(page)).toBe(false);
    });

    test('leaves the Luma homepage untouched', async function ({page}) {
        await configure(page, LUMA_THEME);
        const response = await page.goto('/');
        expect(response!.status()).toBe(200);

        expect(await hasModuleEndpointInPage(page)).toBe(false);
    });
});

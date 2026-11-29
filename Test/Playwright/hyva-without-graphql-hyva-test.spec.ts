import {
    test,
    expect,
    configure,
    openProductPage,
    trackReplacedGraphQlRequests,
    HYVA_THEME,
    ENDPOINT_PREFIX,
} from './lib/hyva-without-graphql';
import {defineEndpointTests} from './lib/hyva-without-graphql-tests';

test.describe('Hyva Without GraphQL (Hyva)', function () {
    defineEndpointTests(HYVA_THEME);

    test('loads the product page without GraphQL', async function ({page}) {
        await configure(page, HYVA_THEME);
        const graphQlRequests = trackReplacedGraphQlRequests(page);

        await openProductPage(page);
        await page.waitForLoadState('networkidle');

        expect(graphQlRequests).toEqual([]);
    });

    /**
     * Hyva versions with a GraphQL review form get the proxy, which posts to the module controller. Newer
     * versions post the form natively, and then the proxy must not be added.
     */
    test('submits a product review without GraphQL', async function ({page}) {
        await configure(page, HYVA_THEME);
        const graphQlRequests = trackReplacedGraphQlRequests(page);
        await openProductPage(page);

        const form = page.locator('form#review_form');
        await expect(form).toBeAttached();

        for (const group of await form.locator('[name="rating-group"]').all()) {
            await group.locator('input[type="radio"]').last().check({force: true});
        }

        await form.locator('#nickname_field').fill('Playwright');
        await form.locator('#summary_field').fill('Reviewed without GraphQL');
        await form.locator('#review_field').fill('This review did not need the GraphQL endpoint.');

        const [response] = await Promise.all([
            page.waitForResponse(response => {
                const url = response.url();
                return url.includes(ENDPOINT_PREFIX + 'reviews/save') || url.includes('/review/product/post');
            }),
            form.locator('button[type="submit"]').click(),
        ]);

        if (response.url().includes(ENDPOINT_PREFIX + 'reviews/save')) {
            expect(response.status()).toBe(200);
            expect(await response.json()).toEqual({success: true, messages: []});
        } else {
            await expect(page.getByText('You submitted your review for moderation.')).toBeVisible();
        }

        expect(graphQlRequests).toEqual([]);
    });
});

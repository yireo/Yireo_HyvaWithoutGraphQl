import {
    test,
    expect,
    configure,
    getProductBySku,
    loginCustomer,
    trackReplacedGraphQlRequests,
    product,
    ENDPOINT_PREFIX,
} from './hyva-without-graphql';

/**
 * Shared test cases for Luma and Hyva: the controllers answer the same, regardless of the theme
 */
export function defineEndpointTests(theme: string) {
    test.beforeEach(async function ({page}) {
        await configure(page, theme);
    });

    test('returns a product by SKU in the GraphQL response shape', async function ({page}) {
        const item = await getProductBySku(page, product.sku);

        expect(item.sku).toBe(product.sku);
        expect(item.name).toBe(product.name);
        expect(item.url_key).toBe(product.url_key);
        expect(typeof item.url_suffix).toBe('string');
        expect(item.small_image.url).toMatch(/^https?:\/\//);
        expect(item.price_range.minimum_price.final_price.value).toBe(product.price);
        expect(item.price_range.minimum_price.final_price.currency).not.toBe('');
    });

    test('sends product data that may never be cached', async function ({page}) {
        const response = await page.request.get(ENDPOINT_PREFIX + 'products/skus', {params: {skus: product.sku}});

        expect(response.headers()['cache-control']).toContain('no-store');
    });

    test('returns no products for an unknown SKU', async function ({page}) {
        const response = await page.request.get(ENDPOINT_PREFIX + 'products/skus', {params: {skus: 'hwg-does-not-exist'}});

        expect(response.status()).toBe(200);
        expect(await response.json()).toEqual({items: []});
    });

    test('rejects an unsigned slider request', async function ({page}) {
        const response = await page.request.get(ENDPOINT_PREFIX + 'products/slider', {
            params: {skus: product.sku, page_size: '100'},
        });

        expect(response.status()).toBe(403);
        expect(await response.json()).toEqual({success: false, messages: ['Invalid request signature.']});
    });

    test('rejects a guest asking for customer reviews', async function ({page}) {
        const response = await page.request.get(ENDPOINT_PREFIX + 'reviews/customer');

        expect(response.status()).toBe(401);
        expect((await response.json()).success).toBe(false);
    });

    test('rejects a review without form key', async function ({page}) {
        const response = await page.request.post(ENDPOINT_PREFIX + 'reviews/save', {
            form: {sku: product.sku, nickname: 'Tester', summary: 'Summary', text: 'Text'},
            headers: {'X-Requested-With': 'XMLHttpRequest'},
            maxRedirects: 0,
        });

        expect(response.status()).toBe(403);
        expect(await response.json()).toEqual({
            success: false,
            messages: ['Invalid Form Key. Please refresh the page.'],
        });
    });

    test('returns the reviews of the signed-in customer', async function ({page}) {
        await loginCustomer(page, theme);

        const response = await page.request.get(ENDPOINT_PREFIX + 'reviews/customer', {params: {page_size: '9999'}});
        expect(response.status()).toBe(200);

        const data = await response.json();
        expect(Array.isArray(data.items)).toBe(true);
        expect(data.page_info.page_size).toBe(50);
        expect(data.page_info.current_page).toBe(1);
    });

    test('shows the customer review list without GraphQL', async function ({page}) {
        await loginCustomer(page, theme);
        const graphQlRequests = trackReplacedGraphQlRequests(page);

        await page.goto('/review/customer/');

        await expect(page.getByText('My Product Reviews').first()).toBeVisible();
        await expect(page.getByText('You have submitted no reviews.')).toBeVisible();
        expect(graphQlRequests).toEqual([]);
    });
}

import {test, expect, Page, Request} from '@playwright/test';

export const HYVA_THEME = 'Hyva/default-csp';
export const LUMA_THEME = 'Magento/luma';

export const ENDPOINT_PREFIX = '/hyva-without-graphql/';

export const product = {
    sku: 'hwg-test-product',
    name: 'Hyva Without GraphQL Test Product',
    url_key: 'hwg-test-product',
    price: 12.5,
};

export const customer = {
    email: 'hyva-without-graphql@example.com',
    password: 'Password123!',
};

const REPLACED_GRAPHQL_OPERATIONS = ['createProductReview', 'reviews', 'products'];

const token = () => process.env.TEST_TOKEN;

export type ProductItem = {
    id: number;
    sku: string;
    name: string;
    url_key: string;
    url_suffix: string;
    small_image: {url: string; label: string};
    price_range: {minimum_price: {regular_price: {value: number; currency: string}; final_price: {value: number; currency: string}}};
};

/**
 * The Loki_FunctionalTests configure endpoint resets the theme to Magento/luma when `theme` is missing,
 * so the theme is passed with every call.
 */
export async function configure(page: Page, theme: string, data: Record<string, unknown> = {}) {
    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + token(), {
        form: {
            config: JSON.stringify({
                theme,
                config: {
                    'yireo_hyva_without_graph_ql/settings/enabled': '1',
                    'catalog/review/active': '1',
                    'catalog/review/allow_guest': '1',
                },
                product,
                ...data,
            }),
        },
    });

    const body = await response.text();
    let result: any;
    try {
        result = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    if (result.error) {
        throw new Error('Configure error: ' + result.error);
    }

    const themeErrors: string[] = result.result?.theme?.errors ?? [];
    test.skip(themeErrors.some(error => error.includes('not found')), `Theme "${theme}" is not installed`);
    expect(themeErrors, 'Configure theme errors').toEqual([]);
    expect(result.result?.product?.errors ?? [], 'Configure product errors').toEqual([]);

    return result.result;
}

export async function getProductBySku(page: Page, sku: string): Promise<ProductItem> {
    const response = await page.request.get(ENDPOINT_PREFIX + 'products/skus', {params: {skus: sku}});
    expect(response.status()).toBe(200);

    const data = await response.json();
    expect(data.items, `Product "${sku}" returned by the SKUs endpoint`).toHaveLength(1);

    return data.items[0];
}

export async function openProductPage(page: Page): Promise<ProductItem> {
    const item = await getProductBySku(page, product.sku);
    const response = await page.goto('/' + item.url_key + item.url_suffix, {waitUntil: 'load'});
    expect(response, 'Product page response').not.toBeNull();
    expect(response!.status()).toBe(200);
    await expect(page.locator('h1')).toContainText(product.name);

    return item;
}

export async function loginCustomer(page: Page, theme: string) {
    await configure(page, theme, {customer: {email: customer.email, password: customer.password}});

    await page.goto('/customer/account/login/');
    const form = page.locator('form#login-form, form#customer-login-form').first();
    await form.locator('[name="login[username]"]').fill(customer.email);
    await form.locator('[name="login[password]"]').fill(customer.password);
    await Promise.all([
        page.waitForURL(/\/customer\/account\/?(index\/?)?$/),
        form.locator('button[type="submit"]').first().click(),
    ]);
}

/**
 * Collect the GraphQL requests of the operations that this module replaces with regular controllers
 */
export function trackReplacedGraphQlRequests(page: Page): string[] {
    const requests: string[] = [];
    page.on('request', (request: Request) => {
        if (!new URL(request.url()).pathname.endsWith('/graphql')) {
            return;
        }

        const query = request.method() === 'GET'
            ? (new URL(request.url()).searchParams.get('query') ?? '')
            : (request.postData() ?? '');

        if (REPLACED_GRAPHQL_OPERATIONS.some(operation => new RegExp('\\b' + operation + '\\b').test(query))) {
            requests.push(query);
        }
    });

    return requests;
}

/**
 * Endpoints are printed with `escapeJs()` in inline scripts, so `-` and `/` may be hex-encoded
 */
export async function hasModuleEndpointInPage(page: Page): Promise<boolean> {
    return /hyva(-|\\x2D)without(-|\\x2D)graphql(\/|\\x2F|\\\/)/i.test(await page.content());
}

export {test, expect};

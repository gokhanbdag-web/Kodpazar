const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('playwright');
const base = 'http://127.0.0.1:8090/index.php';
const mode = process.argv[2];
const url = (route, extra = '') => base + '?r=' + encodeURIComponent(route) + extra;
(async () => {
  const browser = await chromium.launch({ headless: true });
  try {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const page = await ctx.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    async function open(route, expected = 200, extra = '') {
      const response = await page.goto(url(route, extra));
      assert.equal(response.status(), expected, route + ' HTTP status');
      return response;
    }
    async function login(email, password) {
      await open('login');
      await page.locator('[name=email]').fill(email);
      await page.locator('[name=password]').fill(password);
      await Promise.all([page.waitForURL(value => ['dashboard','profile'].includes(value.searchParams.get('r'))), page.getByRole('button', { name: 'Giriş yap' }).click()]);
    }
    async function logout() {
      await Promise.all([page.waitForURL('**/index.php?r=login'), page.getByRole('button', { name: 'Çıkış' }).click()]);
    }
    await open('login');
    if (mode === 'personal') { await open('register', 404); await open('plans-public', 404); }
    else { await open('register'); await open('plans-public'); }
    await open('login');
    const denied = await ctx.request.post(url('login'), { form: { email: 'owner@example.invalid', password: 'ChangedPassword123!' } });
    assert.equal(denied.status(), 403, 'CSRF required');
    await login('owner@example.invalid', 'ChangedPassword123!');
    if (mode === 'saas') {
      await open('firms');
      await open('plans');
      await open('registrations');
      await open('billing');
      await open('support');
      await open('products', 404);
      await open('platform');
      assert.equal(await page.locator('[data-saas-collections] tbody tr').count(), 12);
      assert.ok(await page.locator('[data-saas-usage] tbody tr').count() > 0);
      await logout();
      await login('tenant@example.invalid', 'BrowserPassword123!');
      await open('billing');
      await open('support');
      await open('subscription');
      assert.ok(await page.locator('[data-subscription-usage]').isVisible());
      assert.equal(await page.locator('[data-saas-usage]').count(), 0);
      await open('platform', 404);
      await open('registrations', 404);
      await open('firms', 404);
    } else {
      await open('billing', 404);
      assert.equal((await ctx.request.post(url('billing-webhook'), {data: {}})).status(), 404);
      await open('support', 404);
      await open('subscription', 404);
      await open('firms', 404);
    }
    await open('dashboard');
    assert.equal(await page.locator('nav a[href*="integration"]').count(), 0, 'uninstalled module absent');
    if (mode === 'personal') assert.equal(await page.locator('nav a[href*="billing"], nav a[href*="subscription"], nav a[href*="support"]').count(), 0);
    await open('products');
    assert.ok(await page.getByText('Fixture item', { exact: true }).count(), 'tenant product visible');
    await open('orders');
    await open('attributes');
    await open('returns');
    await open('notifications');
    await open('finance');
    await open('profile');
    assert.ok(await page.getByText('Mevcut oturum', {exact:true}).isVisible(), 'current session shown');
    await open('staff');
    await open('reports', 200, '&from=2000-01-01&to=2000-01-02');
    await open('system-health');
    await open('audit', 200, '&action_filter=change.staff_role');
    assert.ok(await page.locator('[data-audit-changes]').count() > 0, 'staff role audit visible');
    await page.locator('[data-audit-changes] summary').first().click();
    assert.ok(await page.getByText('Rol ID (0: varsayılan rol)', {exact:true}).first().isVisible());
    await open('audit', 200, '&action_filter=change.category');
    const change = page.locator('[data-audit-changes]').first();
    await change.locator('summary').click();
    assert.ok(await change.getByText('Önceki: Audit old category', {exact:true}).isVisible());
    assert.ok(await change.getByText('Yeni: Audit new category', {exact:true}).isVisible());
    await page.setViewportSize({ width: 390, height: 844 });
    await open('dashboard');
    await page.locator('[data-menu]').click();
    assert.ok(await page.locator('.sidebar').evaluate(el => el.classList.contains('open')), 'mobile menu opens');
    await page.locator('[data-menu-close]').click();
    assert.ok(!await page.locator('.sidebar').evaluate(el => el.classList.contains('open')), 'mobile menu closes');
    assert.equal(await page.locator('[data-menu]').getAttribute('aria-expanded'), 'false');
    await logout();
    await login('staff@example.invalid', 'ExamplePassword123!');
    await open('orders');
    await open('products', 403);
    await open('api-keys', 403);
    assert.equal(await page.locator('[data-error-status]').innerText(), '403');
    assert.ok(await page.getByRole('link', {name: 'Ana sayfaya dön'}).isVisible());
    await open('system-health', 403);
    const token = fs.readFileSync(process.env.KODPAZAR_STORAGE + '/browser-token', 'utf8').trim();
    const headers = { Authorization: 'Bearer ' + token };
    const noAuth = await ctx.request.get(url('api/v1/products'));
    assert.equal(noAuth.status(), 401, 'API token mandatory');
    const products = await ctx.request.get(url('api/v1/products'), { headers });
    assert.equal(products.status(), 200);
    const data = await products.json();
    assert.ok(data.data.some(product => product.sku === 'X1'));
    const write = await ctx.request.post(url('api/v1/products'), { headers, data: { sku: 'forbidden' } });
    assert.equal(write.status(), 403, 'read-only token cannot create products');
    const full = fs.readFileSync(process.env.KODPAZAR_STORAGE + '/browser-full-token', 'utf8').trim();
    const fullHeaders = { Authorization: 'Bearer ' + full };
    for (const resource of ['products','orders','stock','categories','brands','attributes','variants','warehouses','returns','documents','shipments']) {
      const response = await ctx.request.get(url('api/v1/' + resource), { headers: fullHeaders });
      assert.equal(response.status(), 200, resource + ' read endpoint');
      assert.ok(Array.isArray((await response.json()).data), resource + ' list response');
    }
    const category = await ctx.request.post(url('api/v1/categories'), { headers: fullHeaders, data: { name: 'API fixture category' } });
    assert.equal(category.status(), 201, 'API category creation');
    const categoryId = (await category.json()).id;
    const renamed = await ctx.request.patch(url('api/v1/categories'), { headers: fullHeaders, data: { id: categoryId, name: 'API fixture renamed' } });
    assert.equal(renamed.status(), 200, 'API category patch');
    const removed = await ctx.request.delete(url('api/v1/categories'), { headers: fullHeaders, data: { id: categoryId } });
    assert.equal(removed.status(), 200, 'API category deletion');
    const attribute = await ctx.request.post(url('api/v1/attributes'), {headers: fullHeaders, data: {name: 'HTTP fixture attribute', is_variant: true}});
    assert.equal(attribute.status(), 201);
    const attributeId = (await attribute.json()).id;
    const value = await ctx.request.post(url('api/v1/attributes'), {headers: fullHeaders, data: {attribute_id: attributeId, name: 'HTTP fixture value'}});
    assert.equal(value.status(), 201);
    const valueId = (await value.json()).id;
    assert.equal((await ctx.request.delete(url('api/v1/attributes'), {headers: fullHeaders, data: {id: attributeId}})).status(), 409, 'attribute with values cannot be removed');
    assert.equal((await ctx.request.patch(url('api/v1/attributes'), {headers: fullHeaders, data: {id: valueId, kind: 'attribute_value', name: 'HTTP fixture renamed value'}})).status(), 200);
    assert.equal((await ctx.request.patch(url('api/v1/attributes'), {headers: fullHeaders, data: {id: attributeId, name: 'HTTP fixture renamed attribute'}})).status(), 200);
    const attributes = await (await ctx.request.get(url('api/v1/attributes'), {headers: fullHeaders})).json();
    const changedAttribute = attributes.data.find(row => Number(row.id) === Number(attributeId));
    assert.equal(changedAttribute.name, 'HTTP fixture renamed attribute');
    assert.equal(changedAttribute.values.find(row => Number(row.id) === Number(valueId)).name, 'HTTP fixture renamed value');
    assert.equal((await ctx.request.delete(url('api/v1/attributes'), {headers: fullHeaders, data: {id: valueId, kind: 'attribute_value'}})).status(), 200);
    assert.equal((await ctx.request.delete(url('api/v1/attributes'), {headers: fullHeaders, data: {id: attributeId}})).status(), 200);
    assert.equal((await ctx.request.patch(url('api/v1/attributes'), {headers: fullHeaders, data: {id: attributeId, name: 'Not found'}})).status(), 404);
    assert.equal((await ctx.request.post(url('api/v1/attributes'), {headers: fullHeaders, data: {attribute_id: attributeId, name: 'Missing parent'}})).status(), 404);
    assert.equal((await ctx.request.post(url('api/v1/attributes'), {headers: fullHeaders, data: {name: ['invalid']}})).status(), 422);
    assert.equal((await ctx.request.post(url('api/v1/attributes'), {headers, data: {name: 'denied'}})).status(), 403);
    const brand = await ctx.request.post(url('api/v1/brands'), {headers: fullHeaders, data: {name: 'HTTP fixture brand'}});
    assert.equal(brand.status(), 201);
    const brandId = (await brand.json()).id;
    assert.equal((await ctx.request.patch(url('api/v1/brands'), {headers: fullHeaders, data: {id: brandId, name: 'HTTP fixture renamed brand'}})).status(), 200);
    assert.equal((await ctx.request.delete(url('api/v1/brands'), {headers: fullHeaders, data: {id: brandId}})).status(), 200);
    const jsonHeaders = {...fullHeaders, 'Content-Type': 'application/json'};
    assert.equal((await ctx.request.post(url('api/v1/brands'), {headers: jsonHeaders, data: '[]'})).status(), 422, 'non-object JSON rejected');
    const warehouse = await ctx.request.post(url('api/v1/warehouses'), {headers: fullHeaders, data: {name: 'HTTP stock warehouse', priority: 25}});
    assert.equal(warehouse.status(), 201);
    const warehouseId = (await warehouse.json()).id;
    assert.equal((await ctx.request.patch(url('api/v1/warehouses'), {headers: fullHeaders, data: {id: warehouseId, city: 'Izmir'}})).status(), 200);
    const warehouses = (await (await ctx.request.get(url('api/v1/warehouses'), {headers: fullHeaders})).json()).data;
    const changedWarehouse = warehouses.find(row => Number(row.id) === Number(warehouseId));
    assert.equal(changedWarehouse.name, 'HTTP stock warehouse');
    assert.equal(changedWarehouse.city, 'Izmir');
    assert.equal(Number(changedWarehouse.priority), 25);
    const variants = (await (await ctx.request.get(url('api/v1/variants'), {headers: fullHeaders})).json()).data;
    const variantId = Number(variants.find(row => row.sku === 'X1').id);
    const stock = async () => Number((await (await ctx.request.get(url('api/v1/stock'), {headers: fullHeaders})).json()).data.find(row => Number(row.id) === variantId).available);
    const beforeStock = await stock();
    assert.equal((await ctx.request.post(url('api/v1/stock'), {headers: fullHeaders, data: {variant_id: true, warehouse_id: warehouseId, quantity: 1}})).status(), 422);
    assert.equal((await ctx.request.post(url('api/v1/stock'), {headers: fullHeaders, data: {variant_id: variantId, warehouse_id: warehouseId, quantity: 1.5}})).status(), 422);
    assert.equal((await ctx.request.post(url('api/v1/stock'), {headers: fullHeaders, data: {variant_id: variantId, warehouse_id: 99999999, quantity: 1}})).status(), 404);
    assert.equal((await ctx.request.post(url('api/v1/stock'), {headers: fullHeaders, data: {variant_id: variantId, warehouse_id: warehouseId, quantity: 3}})).status(), 201);
    assert.equal(await stock(), beforeStock + 3, 'physical count reflected in central stock');
    const orderInput = {external_id: 'HTTP-order-fixture', status: 'paid', lines: [{variant_id: variantId, warehouse_id: warehouseId, quantity: 1, price: '25.00'}]};
    assert.equal((await ctx.request.post(url('api/v1/orders'), {headers: fullHeaders, data: {...orderInput, lines: [{...orderInput.lines[0], quantity: 1.5}]}})).status(), 422);
    const order = await ctx.request.post(url('api/v1/orders'), {headers: fullHeaders, data: orderInput});
    assert.equal(order.status(), 201);
    const orderId = (await order.json()).id;
    const repeat = await ctx.request.post(url('api/v1/orders'), {headers: fullHeaders, data: orderInput});
    assert.equal(repeat.status(), 201);
    assert.equal((await repeat.json()).id, orderId, 'repeat order uses original ID');
    assert.equal(await stock(), beforeStock + 2, 'duplicate order does not deduct twice');
    assert.equal((await ctx.request.delete(url('api/v1/warehouses'), {headers: fullHeaders, data: {id: warehouseId}})).status(), 409, 'warehouse with stock/order history cannot be deleted');
    assert.equal((await ctx.request.post(url('api/v1/returns'), {headers: fullHeaders, data: {order_item_id: 99999999, quantity: 1, reason: 'withdrawal'}})).status(), 404);
    for (const resource of ['documents','shipments']) {
      assert.equal((await ctx.request.post(url('api/v1/' + resource), {headers: fullHeaders, data: {connection_id: 99999999, order_id: orderId, kind: 'invoice'}})).status(), 404);
    }
    const deniedResource = await ctx.request.get(url('api/v1/categories'), { headers });
    assert.equal(deniedResource.status(), 403, 'API unrelated scope denied');
    assert.deepEqual(errors, [], 'browser JavaScript errors');
    console.log('PASS browser/HTTP acceptance: ' + mode);
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });

const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const zlib = require('node:zlib');
const {chromium} = require('playwright');
const {auditScreens} = require('./screen-audit.cjs');

const mode = process.argv[2];
assert.ok(['personal', 'saas', 'saas-free'].includes(mode));
const origin = process.env.KP_CMS_ORIGIN || 'http://127.0.0.1:8091';
const manage = origin + '/panel/?r=site-manage';
const phase = name => JSON.parse(execFileSync('php', ['tests/session14-cms.php', mode, name], {encoding: 'utf8'}));
const fixture = phase('browser-setup');
const pageUrl = slug => origin + '/page?slug=' + encodeURIComponent(slug);
const mediaUrl = id => origin + '/index.php?r=site-media&kind=content&id=' + id;
const previewUrl = (id, size = 'desktop', frame = false) => manage + '&preview_id=' + id + '&size=' + size + (frame ? '&frame=1' : '');
const captureDir = process.env.KP_SCREEN_CAPTURE === '1' ? '/tmp/kp-screen-audit' : process.env.KP_CMS_SCREEN_DIR;

// A real decoded raster fixture, independent of uploaded filenames or MIME claims.
function imageFixture() {
  const crc = data => {
    let value = 0xffffffff;
    for (const byte of data) {
      value ^= byte;
      for (let bit = 0; bit < 8; bit++) value = (value >>> 1) ^ (0xedb88320 & -(value & 1));
    }
    return (value ^ 0xffffffff) >>> 0;
  };
  const chunk = (type, data) => {
    const name = Buffer.from(type), length = Buffer.alloc(4), checksum = Buffer.alloc(4);
    length.writeUInt32BE(data.length); checksum.writeUInt32BE(crc(Buffer.concat([name, data])));
    return Buffer.concat([length, name, data, checksum]);
  };
  const width = 320, height = 180, header = Buffer.alloc(13), pixels = Buffer.alloc((width * 3 + 1) * height);
  header.writeUInt32BE(width, 0); header.writeUInt32BE(height, 4); header[8] = 8; header[9] = 2;
  for (let y = 0; y < height; y++) for (let x = 0; x < width; x++) {
    const offset = y * (width * 3 + 1) + 1 + x * 3;
    const inside = x > 30 && x < 290 && y > 28 && y < 152;
    pixels[offset] = inside ? 233 : 25; pixels[offset + 1] = inside ? 243 : 91; pixels[offset + 2] = inside ? 239 : 76;
  }
  return Buffer.concat([Buffer.from('89504e470d0a1a0a', 'hex'), chunk('IHDR', header), chunk('IDAT', zlib.deflateSync(pixels)), chunk('IEND', Buffer.alloc(0))]);
}

(async () => {
  const browser = await chromium.launch({headless: true});
  const contexts = [], errors = [];
  const context = async options => {
    const ctx = await browser.newContext({viewport: {width: 1440, height: 900}, ...options});
    ctx.on('weberror', event => errors.push(event.error().message)); contexts.push(ctx); return ctx;
  };
  const login = async (ctx, role, code) => {
    const p = await ctx.newPage();
    const route = role === 'admin' ? fixture.adminPath : role === 'staff' ? '/personnel/login' : '/login';
    assert.equal((await p.goto(origin + route)).status(), 200);
    await p.locator('input[name=email]').fill(fixture[role + 'Email']);
    await p.locator('input[name=password]').fill(fixture.password);
    if (role === 'admin') await p.locator('input[name=mfa_code]').fill(code);
    await Promise.all([p.waitForURL('**/panel/?r=dashboard'), p.getByRole('button', {name: 'Giriş yap', exact: true}).click()]);
    return p;
  };
  const noOverflow = async p => {
    const bounds = await p.evaluate(() => ({viewport: document.documentElement.clientWidth, page: document.documentElement.scrollWidth}));
    assert.ok(bounds.page <= bounds.viewport + 1, 'CMS document overflow: ' + JSON.stringify(bounds));
  };
  // Read actual scrolling through locator evaluation; page.waitForFunction uses
  // eval in this Playwright version and is rejected by the application's CSP.
  const waitForPreviewScroll = async (region, predicate, message) => {
    const deadline = Date.now() + 4000;
    let position, previous, stable = 0;
    do {
      position = await region.evaluate(el => el.scrollLeft);
      stable = position === previous ? stable + 1 : 0;
      if (predicate(position) && stable >= 2) return;
      previous = position;
      await new Promise(resolve => setTimeout(resolve, 50));
    } while (Date.now() < deadline);
    assert.fail(message + ' (scrollLeft=' + position + ')');
  };
  const screenshot = async (p, name, options = {}) => {
    if (!captureDir) return;
    fs.mkdirSync(captureDir, {recursive: true});
    await p.screenshot({path: path.join(captureDir, name), animations: 'disabled', ...options});
  };
  try {
    const guest = await context(), gp = await guest.newPage();
    for (const suffix of ['', '&preview_id=1', '&preview_id=1&frame=1', '&media=1']) {
      const response = await guest.request.get(manage + suffix, {maxRedirects: 0});
      assert.equal(response.status(), 404, 'Anonymous CMS/preview/media remains hidden');
      assert.doesNotMatch(await response.text(), /CMS_DRAFT_SECRET|CMS_FOREIGN_BODY/);
    }
    if (mode === 'personal') {
      for (const route of ['site-home', 'site-page', 'site-manage', 'site-media']) {
        assert.equal((await guest.request.get(origin + '/index.php?r=' + route + '&slug=home&kind=content&id=1')).status(), 404);
      }
      const owner = await context(), op = await login(owner, 'owner');
      assert.equal((await op.goto(manage)).status(), 404);
      assert.equal(await op.locator('a[href*="site-manage"]').count(), 0, 'Personal navigation has no CMS');
      assert.deepEqual(errors, []);
      console.log('PASS CMS personal HTTP schema, route and navigation isolation');
      return;
    }

    for (const role of ['owner', 'staff']) {
      const ctx = await context(), rp = await login(ctx, role);
      const token = await rp.locator('input[name=_csrf]').first().getAttribute('value');
      for (const suffix of ['', '&preview_id=' + fixture.draftId, '&preview_id=' + fixture.draftId + '&frame=1', '&media=' + fixture.foreignMedia]) {
        assert.equal((await ctx.request.get(manage + suffix, {maxRedirects: 0})).status(), 404, role + ' cannot see CMS');
      }
      assert.equal((await ctx.request.post(manage, {form: {_csrf: token, action: 'page-delete', audience: fixture.audience, id: fixture.liveId, revision: 1}, maxRedirects: 0})).status(), 404, role + ' cannot mutate CMS');
      await ctx.close();
    }

    const admin = await context(), ap = await login(admin, 'admin', fixture.code);
    assert.equal((await ap.goto(manage)).status(), 200);
    let csrf = await ap.locator('input[name=_csrf]').first().getAttribute('value');
    const post = async (fields, expected = 303, multipart) => {
      const response = await admin.request.post(manage, {
        ...(multipart ? {multipart: {_csrf: csrf, audience: fixture.audience, ...fields, ...multipart}} : {form: {_csrf: csrf, audience: fixture.audience, ...fields}}),
        maxRedirects: 0
      });
      assert.equal(response.status(), expected, fields.action + ': ' + (await response.text()).slice(0, 220));
      return response;
    };
    const reload = async () => {
      assert.equal((await ap.goto(manage)).status(), 200);
      csrf = await ap.locator('input[name=_csrf]').first().getAttribute('value');
    };
    const inspect = () => phase('browser-inspect');
    const record = id => inspect().pages.find(p => Number(p.id) === Number(id));
    const fields = (id, changes = {}) => {
      const p = record(id); assert.ok(p, 'Fixture page exists');
      return {id: p.id, revision: p.revision, slug: p.slug, title: p.title, summary: p.summary, body: p.body, seo_title: p.seo_title, seo_description: p.seo_description, published: String(p.published), layout: JSON.stringify(p.layout), redirect_old: '1', ...changes};
    };
    const formData = locator => locator.evaluate(form => Object.fromEntries(new FormData(form)));
    const showPage = async slug => {
      const details = ap.locator('[data-site-editor="' + slug + '"]');
      if (await details.getAttribute('open') === null) await details.locator(':scope > summary').click();
      return details.locator('[data-site-page-form]');
    };
    const submit = async (button, expected = 200) => {
      const [response] = await Promise.all([ap.waitForNavigation(), button.click()]);
      assert.equal(response.status(), expected);
      if (expected === 200) assert.match(await ap.locator('body').innerText(), /Site değişikliği kaydedildi/);
    };
    const initial = inspect();
    assert.match(await ap.locator('[data-site-editor="' + fixture.tag + '-draft"] > summary').innerText(), /Taslak/,
      'Unpublished page with a published-target draft keeps the actual Draft badge');
    assert.equal((await admin.request.post(manage, {form: {action: 'page-delete', audience: fixture.audience, id: fixture.liveId, revision: 1}, maxRedirects: 0})).status(), 403, 'CSRF is mandatory');
    assert.equal((await admin.request.post(manage, {form: {_csrf: 'invalid', action: 'page-delete', audience: fixture.audience, id: fixture.liveId, revision: 1}, maxRedirects: 0})).status(), 403, 'Wrong CSRF is rejected');
    assert.deepEqual(inspect(), initial, 'CSRF denials leave all CMS records unchanged');
    await post({action: 'page-save', ...fields(fixture.liveId), audience: fixture.other}, 409);
    for (const suffix of ['&preview_id=' + fixture.foreignId, '&media=' + fixture.foreignMedia]) assert.equal((await admin.request.get(manage + suffix)).status(), 404, 'Other audience is inaccessible to administrator');
    assert.equal((await guest.request.get(pageUrl(fixture.tag + '-draft'))).status(), 404);
    assert.equal((await guest.request.get(pageUrl(fixture.tag + '-foreign'))).status(), 404);

    // Multipart uploads are validated from actual bytes. SVG/HTML and large files
    // never become public, even when the caller supplies an innocent MIME label.
    const beforeMedia = inspect().media.length;
    const attacks = [
      {name: 'payload.svg', mimeType: 'image/svg+xml', buffer: Buffer.from('<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>')},
      {name: 'pretend.png', mimeType: 'image/png', buffer: Buffer.from('<html><script>alert(1)</script></html>')},
      {name: 'huge.png', mimeType: 'image/png', buffer: Buffer.alloc(1048577, 65)}
    ];
    for (const attack of attacks) await post({action: 'media-upload', name: 'Rejected image'}, 422, {site_image: attack});
    assert.equal(inspect().media.length, beforeMedia, 'Rejected uploads create no media record');
    const raster = imageFixture(), mediaName = fixture.tag + ' image';
    const upload = ap.locator('[data-site-media-upload]');
    await upload.locator('[name=name]').fill(mediaName);
    await upload.locator('[name=site_image]').setInputFiles({name: 'cms-fixture.png', mimeType: 'image/png', buffer: raster});
    await submit(upload.getByRole('button', {name: 'Görsel yükle', exact: true}));
    const media = inspect().media.find(m => m.name === mediaName); assert.ok(media);
    assert.equal((await guest.request.get(mediaUrl(media.id))).status(), 404, 'Unused media stays private');
    const protectedImage = await admin.request.get(manage + '&media=' + media.id);
    assert.equal(protectedImage.status(), 200); assert.match(protectedImage.headers()['content-type'], /^image\/png/);
    assert.equal(protectedImage.headers()['x-content-type-options'], 'nosniff');
    assert.deepEqual(await protectedImage.body(), raster, 'Protected media preserves validated raster bytes');

    // Build real form state with pointer/keyboard inputs instead of injecting the
    // hidden layout JSON. Every supported component is subsequently rendered.
    const liveSlug = fixture.tag + '-live';
    let form = await showPage(liveSlug), stale = await formData(form);
    await form.locator('[name=title]').fill('CMS browser published composition');
    await form.locator('[data-site-add-row]').click();
    let row = form.locator('[data-site-rows] > div').first();
    await row.locator(':scope > div').first().locator('select').selectOption('2');
    let columns = row.locator('[data-site-columns] > div');
    const addBlock = async (column, data) => {
      await column.getByRole('button', {name: 'Bileşen ekle', exact: true}).click();
      const block = column.locator('[data-site-blocks] > details').last();
      await block.locator('[data-block-field=type]').selectOption(data.type);
      for (const [key, value] of Object.entries(data)) {
        if (key === 'type') continue;
        const field = block.locator('[data-block-field="' + key + '"]');
        if (await field.evaluate(el => el.tagName === 'SELECT')) await field.selectOption(String(value));
        else await field.fill(String(value));
      }
      return block;
    };
    await addBlock(columns.nth(0), {type: 'hero', title: 'CMS hero', body: '<p>CMS hero copy</p>', label: 'CMS hero action', url: '/login'});
    await addBlock(columns.nth(1), {type: 'text', title: 'CMS text', body: '<p>CMS safe body</p><script>window.CMS_XSS=1</script><img src=x onerror="window.CMS_XSS=1">'});
    await row.locator(':scope > div').first().locator('select').selectOption('1');
    assert.equal(await row.locator('[data-site-blocks] > details').count(), 2, 'Reducing columns preserves every existing component');
    await row.locator(':scope > div').first().locator('select').selectOption('2');
    columns = row.locator('[data-site-columns] > div');
    const firstBlock = columns.nth(0).locator('[data-site-blocks] > details').first();
    await firstBlock.locator('[data-block-down]').focus(); await firstBlock.locator('[data-block-down]').press('Enter');
    const secondBlock = columns.nth(0).locator('[data-site-blocks] > details').nth(1);
    await secondBlock.locator('[data-block-up]').click();
    assert.equal(JSON.parse(await form.locator('[name=layout]').inputValue())[0].columns[0].blocks[0].type, 'hero', 'Keyboard and pointer reorder preserve component data');
    await addBlock(columns.nth(0), {type: 'image', title: 'CMS image', image_id: media.id, alt: 'CMS raster illustration'});
    await addBlock(columns.nth(0), {type: 'card', title: 'CMS card', body: '<p>CMS card body</p>', label: 'CMS card action', url: 'https://example.invalid/help', new_tab: '1'});
    await addBlock(columns.nth(1), {type: 'button', label: 'CMS external action', url: 'https://example.invalid/docs', new_tab: '1'});
    await addBlock(columns.nth(1), {type: 'faq', title: 'CMS question', body: '<p>CMS answer</p>'});
    await addBlock(columns.nth(1), {type: 'integrations', title: 'CMS integrations', category: 'marketplace'});
    if (fixture.audience === 'paid') await addBlock(columns.nth(1), {type: 'plans', title: 'CMS current plans'});
    else assert.equal(await columns.nth(1).locator('[data-block-field=type]').first().locator('option[value=plans]').count(), 0, 'Free builder offers no paid plans component');
    assert.equal(await row.locator('[data-site-blocks] > details').count(), fixture.audience === 'paid' ? 8 : 7, 'All model-supported component types are present');
    await form.locator('[data-site-add-row]').click();
    const secondRow = form.locator('[data-site-rows] > div').nth(1);
    await addBlock(secondRow.locator('[data-site-columns] > div').first(), {type: 'text', title: 'CMS second row', body: '<p>CMS second row body</p>'});
    await secondRow.getByRole('button', {name: 'Satırı yukarı taşı', exact: true}).click();
    await form.locator('[data-site-rows] > div').first().getByRole('button', {name: 'Satırı aşağı taşı', exact: true}).click();
    await form.locator('[name=published]').selectOption('0');
    await submit(form.getByRole('button', {name: 'Taslak olarak sakla', exact: true}));
    assert.equal(record(fixture.liveId).has_draft, true);
    assert.match(await ap.locator('[data-site-editor="' + liveSlug + '"] > summary').innerText(), /Yayında/,
      'Published page with an unpublished-target draft keeps the actual Published badge');
    const publicBefore = await guest.request.get(pageUrl(liveSlug));
    assert.match(await publicBefore.text(), /CMS_PUBLIC_BODY/); assert.doesNotMatch(await publicBefore.text(), /CMS safe body|CMS second row body/);
    assert.equal((await guest.request.get(mediaUrl(media.id))).status(), 404, 'Draft-only image is not public');
    const draftPreviewImage = await admin.request.get(mediaUrl(media.id));
    assert.equal(draftPreviewImage.status(), 200, 'Authenticated platform administrator can load draft media for protected preview');
    assert.deepEqual(await draftPreviewImage.body(), raster, 'Protected preview media returns the validated original raster');
    await post({...stale, action: 'page-save', title: 'STALE_BROWSER_WRITE'}, 409);

    for (const [size, width] of [['desktop', 1440], ['tablet', 768], ['mobile', 360]]) {
      assert.equal((await ap.goto(previewUrl(fixture.liveId, size))).status(), 200);
      const frameElement = ap.locator('iframe.site-preview-device');
      await frameElement.waitFor();
      assert.equal(Math.round((await frameElement.boundingBox()).width), width, 'Preview iframe uses requested device width');
      const frame = ap.frameLocator('iframe.site-preview-device');
      await frame.locator('[data-site-components]').waitFor();
      assert.match(await frame.locator('body').innerText(), /CMS safe body|CMS second row body/);
      assert.equal(await frame.locator('[data-site-component=hero]').count(), 1);
      assert.equal(await frame.locator('[data-site-component=image] img').evaluate(img => img.complete && img.naturalWidth === 320), true, 'Protected preview decodes draft image');
      assert.equal(await frame.locator('script:not([src])').count(), 0, 'Builder has no executable inline script');
      assert.equal(await frame.locator('[onerror],[onclick]').count(), 0, 'Builder strips executable event attributes');
      const frameResponse = await admin.request.get(previewUrl(fixture.liveId, size, true));
      assert.equal(frameResponse.headers()['x-frame-options'], 'SAMEORIGIN');
      assert.match(frameResponse.headers()['content-security-policy'], /frame-ancestors 'self'/);
      await noOverflow(ap);
      // A narrow management viewport keeps the selected device's real width.
      // Verify that the intentionally scrollable region is discoverable and keyboard operable.
      await ap.setViewportSize({width: 360, height: 900});
      const previewRegion = ap.getByRole('region', {name: 'Sayfa önizlemesi'});
      await previewRegion.scrollIntoViewIfNeeded();
      assert.equal(await ap.locator('#site-preview-help').isVisible(), true, 'Visible horizontal preview guidance');
      assert.equal(await previewRegion.getAttribute('aria-describedby'), 'site-preview-help');
      assert.ok(await previewRegion.evaluate(el => el.scrollWidth > el.clientWidth), 'Narrow viewport can pan the fixed-width preview');
      await previewRegion.focus();
      assert.ok(await previewRegion.evaluate(el => document.activeElement === el), 'Preview region receives keyboard focus');
      await previewRegion.evaluate(el => { el.scrollLeft = 0; });
      await previewRegion.press('ArrowRight');
      await waitForPreviewScroll(previewRegion, value => value > 0, 'Keyboard scroll right in ' + size + ' preview');
      await noOverflow(ap);
      await screenshot(ap, 'cms-' + mode + '-preview-' + size + '-keyboard-360.png');
      await previewRegion.press('ArrowLeft');
      await waitForPreviewScroll(previewRegion, value => value <= 1, 'Keyboard scroll left in ' + size + ' preview');
      await noOverflow(ap);
      await ap.setViewportSize({width: 1440, height: 900});
    }
    await post({action: 'media-delete', id: media.id, revision: media.revision}, 409);
    await reload(); form = await showPage(liveSlug);
    await form.locator('[name=published]').selectOption('1');
    await submit(form.getByRole('button', {name: 'Sayfayı kaydet', exact: true}));
    assert.equal(record(fixture.liveId).has_draft, false);
    assert.equal((await guest.request.get(mediaUrl(media.id))).status(), 200);
    assert.match(await (await guest.request.get(pageUrl(liveSlug))).text(), /CMS safe body/);
    const marketSection = ap.locator('[data-marketing-section-form="marketplace"]');
    const marketOriginal = await formData(marketSection);
    try {
      await post({...marketOriginal, visible: '1'}); await reload();
      await gp.goto(pageUrl(liveSlug));
      assert.ok(await gp.locator('[data-component-integrations] .site-brand-card').count() > 0, 'Visible integration category renders its provider cards');
      await post({...await formData(ap.locator('[data-marketing-section-form="marketplace"]')), visible: '0'});
      await gp.goto(pageUrl(liveSlug));
      assert.equal(await gp.locator('[data-component-integrations] .site-brand-card').count(), 0, 'Hidden integration category also disappears from dynamic component');
    } finally {
      await reload();
      await post({...await formData(ap.locator('[data-marketing-section-form="marketplace"]')), visible: marketOriginal.visible});
      await reload();
    }

    // Actual named-menu CRUD, hierarchical drag/drop, keyboard order and public
    // disclosure share the same strict server operation and stable page IDs.
    let menuDetails = ap.locator('[data-site-named-menu="0"]'); await menuDetails.locator('summary').click();
    await menuDetails.locator('[name=name]').fill(fixture.tag + ' navigation');
    await submit(menuDetails.getByRole('button', {name: 'Menüyü kaydet', exact: true}));
    const menu = inspect().menus.find(m => m.name === fixture.tag + ' navigation'); assert.ok(menu);
    const createLink = async (label, target, custom = '') => {
      const details = ap.locator('[data-site-menu-editor="0"]'); await details.locator('summary').click();
      const f = details.locator('[data-site-link-form]');
      await f.locator('[name=label]').fill(label); await f.locator('[name=menu_id]').selectOption(String(menu.id));
      await f.locator('[name=target]').selectOption(target); await f.locator('[name=custom_url]').fill(custom);
      if (custom) await f.locator('[name=new_tab]').selectOption('1');
      await submit(f.getByRole('button', {name: 'Bağlantıyı kaydet', exact: true}));
      return inspect().links.find(link => Number(link.menu_id) === Number(menu.id) && link.label === label);
    };
    const parent = await createLink('CMS parent', 'page-id:' + fixture.liveId);
    const child = await createLink('CMS child', 'custom', '/login');
    menuDetails = ap.locator('[data-site-named-menu="' + menu.id + '"]'); await menuDetails.locator(':scope > summary').click();
    let order = menuDetails.locator('[data-site-menu-order]');
    let parentItem = order.locator('[data-site-order-item="' + parent.id + '"]'), childItem = order.locator('[data-site-order-item="' + child.id + '"]');
    await childItem.locator('[data-site-order-up]').focus(); await childItem.locator('[data-site-order-up]').press('Enter');
    assert.equal(JSON.parse(await order.locator('[name=order]').inputValue())[0].id, Number(child.id), 'Keyboard menu move changes real serialized order');
    await order.scrollIntoViewIfNeeded();
    await childItem.locator(':scope > strong').dragTo(parentItem.locator('[data-site-order-child]'));
    assert.equal(await childItem.locator('select').inputValue(), String(parent.id), 'Drag onto child target creates hierarchy');
    await submit(order.locator('button[type=submit],button:not([type])').last());
    assert.equal(Number(inspect().links.find(link => Number(link.id) === Number(child.id)).parent_id), Number(parent.id));
    let navForm = ap.locator('[data-site-navigation-form]');
    await navForm.locator('[name=header_menu_id]').selectOption(String(menu.id));
    await navForm.locator('[name=homepage_id]').selectOption(String(fixture.liveId));
    await navForm.locator('[name=logo_media_id]').selectOption(String(media.id));
    await submit(navForm.getByRole('button', {name: 'Yerleşimi kaydet', exact: true}));
    assert.match(await (await guest.request.get(origin + '/')).text(), /CMS safe body/);

    for (const width of [360, 768, 1440]) {
      const mc = await context({viewport: {width, height: 900}, hasTouch: width === 360});
      const mp = await mc.newPage(); assert.equal((await mp.goto(origin + '/')).status(), 200);
      const toggle = mp.locator('.site-menu-toggle');
      if (await toggle.isVisible()) {
        if (width === 360) await toggle.tap(); else {await toggle.focus(); await toggle.press('Enter');}
        await mp.locator('#site-nav.show').waitFor();
      }
      const disclosure = mp.locator('.site-nav-branch > summary').filter({hasText: '⌄'}).first();
      if (width === 360) await disclosure.tap(); else {await disclosure.focus(); await disclosure.press('Enter');}
      const childLink = mp.locator('.site-submenu a').filter({hasText: 'CMS child'}).first();
      assert.equal(await childLink.isVisible(), true, 'Nested menu opens with touch/keyboard at ' + width);
      assert.equal(await childLink.getAttribute('target'), '_blank'); assert.match(await childLink.getAttribute('rel'), /noopener/);
      await noOverflow(mp); await screenshot(mp, 'cms-' + mode + '-menu-open-' + width + '.png');
      await mc.close();
    }
    await reload(); menuDetails = ap.locator('[data-site-named-menu="' + menu.id + '"]'); await menuDetails.locator(':scope > summary').click();
    await menuDetails.locator('[data-site-menu-form] [name=name]').fill(fixture.tag + ' copy');
    await submit(menuDetails.getByRole('button', {name: 'Yazılan adla menüyü çoğalt', exact: true}));
    const copy = inspect().menus.find(m => m.name === fixture.tag + ' copy'); assert.ok(copy); assert.equal(Number(copy.enabled), 0);
    const copiedLinks = inspect().links.filter(link => Number(link.menu_id) === Number(copy.id));
    assert.equal(copiedLinks.length, 2); assert.ok(copiedLinks.some(link => Number(link.parent_id) === Number(copiedLinks.find(item => item.label === 'CMS parent').id)));
    await post({action: 'menu-delete', id: copy.id, revision: copy.revision});
    await post({action: 'menu-delete', id: menu.id, revision: inspect().menus.find(m => Number(m.id) === Number(menu.id)).revision}, 409);

    // Homepage changes and address history are independent of menu page IDs.
    const renamed = fixture.tag + '-renamed';
    await post({action: 'page-save', ...fields(fixture.liveId, {slug: renamed})});
    let redirect = await guest.request.get(pageUrl(liveSlug), {maxRedirects: 0});
    assert.equal(redirect.status(), 301); assert.equal(redirect.headers().location, '/', 'Old homepage path redirects to canonical root');
    const nav = inspect().navigation;
    await post({action: 'navigation', revision: nav.revision, homepage_id: fixture.navigation.homepage_id, header_menu_id: menu.id, footer_menu_id: fixture.navigation.footer_menu_id || 0, logo_media_id: 0});
    redirect = await guest.request.get(pageUrl(liveSlug), {maxRedirects: 0});
    assert.equal(redirect.status(), 301); assert.match(redirect.headers().location, new RegExp('slug=' + renamed + '$'));
    const published = await guest.request.get(pageUrl(renamed)); assert.equal(published.status(), 200); assert.match(await published.text(), /CMS safe body/);
    await post({action: 'page-save', ...fields(fixture.liveId, {slug: liveSlug})});
    const restore = inspect().history.filter(h => Number(h.page_id) === Number(fixture.liveId)).sort((a, b) => Number(a.revision) - Number(b.revision))[0];
    await post({action: 'page-restore', id: fixture.liveId, revision: record(fixture.liveId).revision, history_id: restore.id});
    assert.match(await (await guest.request.get(pageUrl(liveSlug))).text(), /CMS safe body/, 'Restoring old version does not change live page');
    const restored = await admin.request.get(previewUrl(fixture.liveId, 'mobile', true)); assert.match(await restored.text(), /CMS_PUBLIC_BODY/);
    assert.equal(record(fixture.liveId).has_draft, true);
    // Read the published components independently from the protected draft, then
    // restore the complete composition into the preview fixture as well.
    await gp.goto(pageUrl(liveSlug));
    const publicTypes = await gp.locator('[data-site-component]').evaluateAll(nodes => nodes.map(node => node.dataset.siteComponent));
    for (const type of ['hero', 'text', 'image', 'card', 'button', 'faq', 'integrations', ...(fixture.audience === 'paid' ? ['plans'] : [])]) assert.ok(publicTypes.includes(type), 'Published component: ' + type);
    assert.equal(await gp.locator('[data-site-components] script,[data-site-components] [onerror],[data-site-components] [onclick]').count(), 0);
    assert.equal(await gp.evaluate(() => window.CMS_XSS), undefined);
    await gp.locator('[data-site-component=image] img').scrollIntoViewIfNeeded();
    await gp.locator('[data-site-component=image] img').evaluate(img => img.decode());
    assert.equal(await gp.locator('[data-site-component=image] img').evaluate(img => img.complete && img.naturalWidth === 320), true);
    const external = gp.getByRole('link', {name: 'CMS external action (yeni sekmede)', exact: true});
    assert.equal(await external.getAttribute('target'), '_blank'); assert.match(await external.getAttribute('rel'), /noopener noreferrer/);
    const historyComposition = inspect().history.filter(h => Number(h.page_id) === Number(fixture.liveId) && h.kind === 'save').sort((a,b) => Number(b.revision)-Number(a.revision))[0];
    await post({action: 'page-restore', id: fixture.liveId, revision: record(fixture.liveId).revision, history_id: historyComposition.id});

    for (const width of [360, 768, 1440]) {
      await gp.setViewportSize({width, height: 900}); await gp.goto(pageUrl(liveSlug));
      await gp.locator('[data-site-component=image] img').scrollIntoViewIfNeeded();
      await gp.locator('[data-site-component=image] img').evaluate(img => img.decode());
      await gp.locator('[data-site-component=faq] summary').click();
      assert.match(await gp.locator('[data-site-component=faq]').innerText(), /CMS answer/);
      await noOverflow(gp);
      const positions = await gp.locator('[data-site-component-row]').first().locator(':scope > [data-site-component-column]').evaluateAll(nodes => nodes.map(node => ({x: node.getBoundingClientRect().x, y: node.getBoundingClientRect().y})));
      if (width === 360) assert.ok(positions[1].y > positions[0].y, 'Mobile builder columns stack');
      else assert.ok(Math.abs(positions[0].y - positions[1].y) < 2, 'Tablet/desktop builder columns align');
      await screenshot(gp, 'cms-' + mode + '-page-full-' + width + '.png', {fullPage: true});
    }

    // Stable eight-record inventory: base management/publication/previews plus
    // the real open builder, hierarchy editor and media library states.
    const openOnly = selector => async p => {
      const detail = p.locator(selector); assert.equal(await detail.count(), 1);
      await detail.locator(':scope > summary').click();
    };
    await auditScreens(ap, 'cms-' + mode, [
      {url: manage},
      {url: pageUrl(liveSlug)},
      {url: previewUrl(fixture.liveId, 'desktop')},
      {url: previewUrl(fixture.liveId, 'tablet')},
      {url: previewUrl(fixture.liveId, 'mobile')},
      {url: manage, prepare: openOnly('[data-site-editor="' + liveSlug + '"]'), focus: '[data-site-editor][open] [data-site-builder]'},
      {url: manage, prepare: openOnly('[data-site-named-menu="' + menu.id + '"]'), focus: '[data-site-named-menu][open] [data-site-menu-order]'},
      {url: manage, prepare: openOnly('[data-site-media-editor="' + media.id + '"]'), focus: '[data-site-media-editor][open]'}
    ]);
    const lastNavigation = inspect().navigation;
    await post({action: 'navigation', revision: lastNavigation.revision, homepage_id: fixture.navigation.homepage_id, header_menu_id: fixture.navigation.header_menu_id || 0, footer_menu_id: fixture.navigation.footer_menu_id || 0, logo_media_id: fixture.navigation.logo_media_id || 0});
    assert.deepEqual(errors, []);
    console.log('PASS CMS ' + mode + ' HTTP authorization/CSRF, multipart media, real builder, draft/publication/restore, stable page links, named menus, drag/keyboard/touch, device previews and eight-record visual inventory');
  } finally {
    for (const ctx of contexts) await ctx.close().catch(() => {});
    await browser.close();
  }
})().catch(error => {console.error(error); process.exitCode = 1;});

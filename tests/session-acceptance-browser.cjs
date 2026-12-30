const assert = require('node:assert/strict');
const {createHmac}=require('node:crypto');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const {auditMenu,auditScreens}=require('./screen-audit.cjs');
const mode=process.argv[2];
const base='http://127.0.0.1:8090/index.php';
const url=(route,extra='')=>base+'?r='+encodeURIComponent(route)+extra;
const phase=(name)=>JSON.parse(execFileSync('php',['tests/session-acceptance.php',name,mode],{encoding:'utf8'}));
const setup=phase('setup');
const market='integration:accept-market',invoice='integration:accept-invoice',carrier='integration:accept-carrier',exchange='&document_exchange=1';
const m=setup.modules;
(async()=>{
    const browser=await chromium.launch({headless:true});
    try{
        const errors=[];
        const ctx=await browser.newContext({viewport:{width:1440,height:900}});
        ctx.on('weberror',event=>errors.push(event.error().message));
        const page=await ctx.newPage();
        const open=async(route,extra='',expected=200)=>{
            const response=await page.goto(url(route,extra));
            assert.equal(response.status(),expected,route+extra);
        };
        const post=async(route,form,extra='',expected=303)=>{
            const csrf=await page.locator('input[name=_csrf]').first().getAttribute('value');
            const response=await ctx.request.post(url(route,extra),{form:{_csrf:csrf,...form},maxRedirects:0});
            assert.equal(response.status(),expected,route+' '+JSON.stringify(form)+' '+(await response.text()).slice(0,250));
            return response;
        };
        const drain=()=>{phase('drain');return phase('snapshot');};
        await open('login');
        await page.locator('[name=email]').fill(setup.email);
        await page.locator('[name=password]').fill({personal:'ChangedPassword123!',saas:'BrowserPassword123!','saas-free':'FreePassword123!'}[mode]);
        await Promise.all([page.waitForURL(u=>['dashboard','profile'].includes(u.searchParams.get('r'))),page.getByRole('button',{name:'Giriş yap'}).click()]);
        await open('dashboard');
        if(mode==='personal'){
            await open('global-catalog-requests','',404);
        }else{
            await open('global-catalog-requests');
            assert.ok(await page.locator('[data-catalog-request-create]').isVisible());
            await post('global-catalog-requests',{action:'submit',kind:'attribute_value',label:'Browser catalog request',context:'General fixture attribute'});
            await open('global-catalog-requests');
            assert.ok(await page.locator('[data-catalog-request-row]').filter({hasText:'Browser catalog request'}).isVisible());
            await post('global-catalog-requests',{action:'review',id:'1',status:'reviewed',note:'Unauthorized'},'',405);
            await post('global-catalog',{action:'category-create',name:'Forbidden category',parent_id:'0'},'',403);
            await post('global-catalog',{action:'attribute-create',name:'Forbidden attribute',data_type:'enum'},'',403);
            await post('global-catalog',{action:'value-create',attribute_id:'1',name:'Forbidden value'},'',403);
            await post('global-catalog',{action:'attribute-attach',category_id:'1',attribute_id:'1'},'',403);
            await open('global-catalog','',403);
        }
        const api=phase('api-setup');
        const lockedFixture=phase('catalog-lock-fixture-on');
        try{
            const headers={Authorization:'Bearer '+api.full};
            for (const resource of ['categories','brands','attributes']){
                const endpoint=url('api/v1/'+resource);
                const before=await ctx.request.get(endpoint,{headers});
                assert.equal(before.status(),200);
                const denied=await ctx.request.post(endpoint,{headers,data:{name:'Blocked legacy write'}});
                assert.equal(denied.status(),403,'Locked catalog denies legacy API write: '+resource);
                assert.deepEqual(await (await ctx.request.get(endpoint,{headers})).json(),await before.json());
            }
            console.log('PASS locked catalog REST reads and denied legacy writes: '+mode);
            if(mode==='personal'){
                await open('global-catalog');
                assert.ok(await page.locator('[data-central-category-create]').isVisible());
                const result=await post('global-catalog',{action:'category-create',name:'Local browser category',parent_id:'0'});
                const category=new URL(result.headers().location,base).searchParams.get('category_id');
                assert.ok(category);
                await open('global-catalog','&category_id='+category);
                assert.ok(await page.locator('[data-central-attribute-attach]').isVisible());
                await post('global-catalog',{action:'category-create',name:'Local browser category',parent_id:'0'},'',409);
                assert.ok(await page.locator('[data-central-attribute-create]').isVisible());
                assert.ok(await page.locator('[data-central-value-create]').isVisible());
                await post('global-catalog',{action:'attribute-create',name:'Local browser attribute',data_type:'enum'});
                await open('global-catalog','&q='+encodeURIComponent('Local browser attribute'));
                const definition=await page.locator('.badge').filter({hasText:'Local browser attribute #'}).innerText();
                const attribute=definition.match(/#([0-9]+)/)?.[1];
                assert.ok(attribute,'Created local attribute ID');
                await post('global-catalog',{action:'attribute-create',name:'Local browser attribute',data_type:'enum'},'',409);
                await post('global-catalog',{action:'value-create',attribute_id:attribute,name:'Local browser value'});
                await post('global-catalog',{action:'value-create',attribute_id:attribute,name:'Local browser value'},'',409);
                await open('global-catalog','&category_id='+category);
                await post('global-catalog',{action:'attribute-attach',category_id:category,attribute_id:attribute});
                await post('global-catalog',{action:'attribute-attach',category_id:category,attribute_id:attribute});
                await open('global-catalog','&category_id='+category);
                const attached=page.locator('tr').filter({hasText:'Local browser attribute'});
                assert.equal(await attached.count(),1,'Idempotent attachment');
                assert.equal(await attached.locator('td').nth(2).innerText(),'1','Local value visible in category rule');
                await post('global-catalog',{action:'rule-save',category_id:category,attribute_id:attribute,required:'1',variation:'1'});
                await open('global-catalog','&category_id='+category);
                assert.ok(await attached.locator('[data-central-rule-save] [name=required]').isChecked(),'Active rule required flag saved');
                assert.ok(await attached.locator('[data-central-rule-save] [name=variation]').isChecked(),'Active rule variation flag saved');
                for(const bad of [{required:'invalid',variation:'1'},{'variation[]':'1',required:'1'},{'required[]':'1',variation:'1'}]){
                    await post('global-catalog',{action:'rule-save',category_id:category,attribute_id:attribute,...bad},'',422);
                    await open('global-catalog','&category_id='+category);
                    assert.ok(await attached.locator('[name=required]').isChecked(),'Malformed rule preserves required');
                    assert.ok(await attached.locator('[name=variation]').isChecked(),'Malformed rule preserves variation');
                }
                await post('global-catalog',{action:'rule-save',category_id:category,attribute_id:attribute,required:'0'});
                await open('global-catalog','&category_id='+category);
                assert.equal(await attached.locator('[name=required]').isChecked(),false,'Explicit zero allowed');
                assert.equal(await attached.locator('[name=variation]').isChecked(),false,'Absent checkbox allowed');
                await post('global-catalog',{action:'rule-save',category_id:category,attribute_id:attribute,required:'1',variation:'1'});
                await open('global-catalog','&q='+encodeURIComponent('#'+category));
                assert.equal(await page.locator('a').filter({hasText:'Local browser category #'+category}).count(),1,'Exact central category ID search');
                await open('global-catalog','&q='+encodeURIComponent('#0'),422);
                await open('global-catalog','&category_id='+category);
                assert.ok(await attached.locator('[name=required]').isChecked());
                assert.ok(await attached.locator('[name=variation]').isChecked());
                console.log('PASS central personal strict rule flags and category ID lookup');
                await auditScreens(page,'central-admin-'+mode,[{url:url('global-catalog','&category_id='+category),focus:'[data-central-rule-save]'}]);
                phase('catalog-rule-fixture-inactive');
                await open('global-catalog','&category_id='+category);
                assert.equal(await attached.locator('[data-central-rule-save]').count(),0,'Inactive rule has no edit controls');
                assert.ok(await attached.locator('[data-central-rule-inactive]').isVisible(),'Inactive rule status remains visible');
                assert.match(await attached.innerText(),/Zorunlu \/ Varyasyon/,'Inactive rule retains historical flags');
                await post('global-catalog',{action:'rule-save',category_id:category,attribute_id:attribute},'',404);
                await open('global-catalog','&category_id='+category);
                assert.match(await attached.innerText(),/Zorunlu \/ Varyasyon/,'Rejected write preserves historical flags');
                await auditScreens(page,'central-admin-inactive-'+mode,[{url:url('global-catalog','&category_id='+category),focus:'[data-central-rule-inactive]'}]);
            }
            for(const route of ['categories','brands','attributes']){
                await open(route);
                assert.ok(await page.locator('[data-central-catalog-browse]').isVisible(),'Locked shared catalog browse '+route);
                assert.equal(await page.locator('.content form[method=post]').count(),0,'Locked definitions read only '+route);
                await post(route,{action:'rename',id:'1',name:'Forbidden locked mutation'},'',403);
            }
            const filters='&global_category_filter='+encodeURIComponent('#'+lockedFixture.category)+'&global_brand_filter='+encodeURIComponent('#'+lockedFixture.brand);
            await open('products',filters);
            assert.ok(await page.locator('[data-central-product-filters]').isVisible());
            assert.equal(await page.locator('.catalog-data-table tbody tr').count(),1);
            assert.ok((await page.locator('.catalog-data-table tbody').innerText()).includes(lockedFixture.sku));
            await open('products','&global_brand_filter=ImpossibleFixtureBrand');
            assert.equal(await page.locator('.catalog-data-table tbody tr').count(),0);
            await open('products','&category_id=1',422);
            const centralCsv=await ctx.request.get(url('products','&export=csv'));
            assert.equal(centralCsv.status(),200);
            assert.match((await centralCsv.text()).split('\n')[0],/global_category_id;global_brand_id/);
            await auditScreens(page,'central-locked-'+mode,[...['categories','brands','attributes'].map(route=>({url:url(route)})),{url:url('products',filters)}]);
        }finally{phase('catalog-lock-fixture-off');}
        await open('dashboard');
        const navGroups=page.locator('#main-sidebar nav details.nav-group');
        assert.ok(await navGroups.count()>0,'Premium menu groups');
        const firstGroup=navGroups.first();
        await firstGroup.locator('summary').click();
        assert.equal(await firstGroup.getAttribute('open'),null,'Accordion closes');
        await firstGroup.locator('summary').click();
        assert.notEqual(await firstGroup.getAttribute('open'),null,'Accordion opens');
        assert.ok(await page.locator('#main-sidebar nav a .kp-icon svg').count()>0,'Local menu icons');
        assert.ok(await page.locator('[data-workspace-intro]').isVisible(),'Company workspace introduction');
        await open('products');
        assert.ok(await page.locator('[data-workspace-list]').isVisible(),'Catalog-first workspace');
        assert.ok(await page.locator('[data-workspace-list]').evaluate(el=>!!(el.compareDocumentPosition(document.querySelector('[data-workspace-create]'))&Node.DOCUMENT_POSITION_FOLLOWING)),'Create form follows catalog');
        assert.ok(await page.locator('[data-workspace-list]').evaluate(el=>!!(el.compareDocumentPosition(document.querySelector('[data-catalog-transfer]'))&Node.DOCUMENT_POSITION_FOLLOWING)),'Catalog precedes transfer');
        for(const route of ['categories','brands','customers']){
            await open(route);
            assert.ok(await page.locator('[data-workspace-intro]').isVisible(),route+' workspace introduction');
            assert.ok(await page.locator('[data-workspace-list]').evaluate(el=>!!(el.compareDocumentPosition(document.querySelector('[data-workspace-create]'))&Node.DOCUMENT_POSITION_FOLLOWING)),route+' list precedes creation');
        }
        await open('orders');
        assert.ok(await page.locator('[data-workspace-list]').isVisible(),'Order workspace');
        assert.ok(await page.locator('[data-workspace-status]').count()>0,'Order status presentation');
        for(const route of ['brands','categories']){
            await open(route);
            assert.ok(await page.locator('[data-record-actions] .btn').count()>0,'Writable catalog action coverage '+route);
        }
        await open('dashboard');
        await auditMenu(page,'owner-'+mode,[{url:url('product','&id='+setup.product)},{url:url('order-detail','&id='+setup.order)},{url:url('session15-not-found'),status:404}]);
        await open('dashboard');
        assert.equal(Number(await page.locator('[data-chart-total=total]').innerText()),phase('dashboard').gross,'actual sales chart matches DB');
        for(const id of Object.keys(m))assert.equal(await page.locator('[data-dashboard-component="'+id+'"]').count(),1,'new active module card: '+id);
        const orderItem=page.locator('[data-layout-item]').filter({has:page.locator('input[name="order[]"][value="core:orders"]')});
        await orderItem.locator('button[data-layout-up]').click();
        const orderBefore=await page.locator('[data-layout-list] input[name="order[]"]').evaluateAll(els=>els.map(el=>el.value));
        await orderItem.locator('select').selectOption('12');
        await page.locator('input[name="hidden[]"][value="core:refund"]').check();
        await Promise.all([page.waitForURL(u=>u.searchParams.get('r')==='dashboard'),page.locator('[data-dashboard-layout] button[type=submit], [data-dashboard-layout] button.btn-primary').last().click()]);
        await open('dashboard');
        assert.equal(await page.locator('[data-dashboard-component="core:refund"]').count(),0);
        assert.ok((await page.locator('[data-dashboard-component="core:orders"]').getAttribute('class')).includes('col-xl-12'));
        assert.deepEqual(await page.locator('[data-layout-list] input[name="order[]"]').evaluateAll(els=>els.map(el=>el.value)),orderBefore,'saved layout order');
        await post('dashboard',{action:'dashboard-reset'});
        await open('dashboard');
        assert.equal(await page.locator('[data-dashboard-component="core:refund"]').count(),1);
        assert.equal((await ctx.request.post(url('dashboard'),{form:{action:'dashboard-layout'},maxRedirects:0})).status(),403,'CSRF blocks layout mutation');
        await open('notifications');
        // Earlier free-SaaS tests deliberately enable only health notices. Explicitly opt in to order/stock panel events for this scenario.
        const preferenceForm=page.locator('form').filter({has:page.locator('input[name=action][value=preferences]')});
        for(const checkbox of await preferenceForm.locator('input[name="panel[]"]').all())await checkbox.check();
        await preferenceForm.locator('button[type=submit],button.btn-primary').last().click();
        await open('notifications');
        assert.equal(Number(await page.locator('[data-unread-total]').innerText()),phase('dashboard').unread);
        await post('notifications',{action:'read-all'});
        await open('notifications','&state=unread');
        assert.equal(Number(await page.locator('[data-unread-total]').innerText()),0);
        assert.equal(await page.locator('[data-notification-id]').count(),0);
        await open('order-detail','&id='+setup.order);
        assert.equal(await page.locator('[data-shipment-coverage]').count(),1,'Order coverage shown');
        await open(invoice);
        for(const [route,type] of [[market,'marketplace'],[invoice,'invoice'],[carrier,'shipping']]){
            await open(route);
            assert.ok(await page.locator('[data-integration-overview][data-integration-type="'+type+'"]').isVisible(),'Typed integration workspace: '+type);
            for(const anchor of ['integration-connections','integration-operations','integration-create'])assert.equal(await page.locator('#'+anchor).count(),1,'Unique integration anchor: '+anchor);
        }
        await post(invoice,{action:'fulfill',connection_id:String(m['accept-invoice']),order_id:String(setup.order),kind:'e_invoice'});
        let s=drain();assert.equal(s.invoice.status,'completed');assert.equal(s.stock,6);
        await open(invoice,exchange);
        const docPost=(op,other={},expected=303)=>post(invoice,{connection_id:String(m['accept-invoice']),operation:op,confirmed:'1',...other},exchange,expected);
        await docPost('import_documents');
        s=drain();assert.equal(s.incoming.length,2,'Incoming archive paged automatically');
        await open(invoice,exchange);
        assert.ok(await page.locator('td').filter({hasText:/^ACCEPT-INVOICE-1$/}).isVisible());
        const download=await ctx.request.get(url(invoice,exchange+'&type=incoming&download='+s.incoming[0].id+'&kind=ubl'));
        assert.equal(download.status(),200);assert.match(download.headers()['content-type'],/application\/xml/);
        assert.match(await download.text(),/<Invoice/);
        await docPost('dispute_document',{target_id:String(s.incoming[0].id),reason:'Acceptance dispute'});
        s=drain();const dispute=s.exchanges.find(x=>x.operation==='dispute_document');assert.equal(dispute.state,'pending');
        await open(invoice,exchange);
        await docPost('document_exchange_status',{target_id:String(dispute.id)});
        s=drain();assert.equal(s.exchanges.find(x=>x.operation==='dispute_document').state,'completed');
        await open(market,exchange);
        await post(market,{connection_id:String(m['accept-market']),operation:'deliver_invoice',target_id:String(s.invoice.id),confirmed:'1'},exchange);
        s=drain();assert.equal(s.exchanges.find(x=>x.operation==='deliver_invoice').state,'completed');

        await open(market);
        for(const operation of ['discover_categories','discover_brands','import_questions','import_campaigns']){
            await post(market,{action:'channel-pull',connection_id:String(m['accept-market']),operation,cursor:''});
        }
        s=drain();assert.equal(s.channels.filter(x=>x.kind==='category').length,2);
        const cat=s.channels.find(x=>x.external_id==='ACCEPT-CAT-1'),brand=s.channels.find(x=>x.kind==='brand'),question=s.channels.find(x=>x.kind==='question');
        await open(market);
        await post(market,{action:'channel-apply',record_id:String(cat.id),local_id:String(setup.category)});
        await post(market,{action:'channel-apply',record_id:String(brand.id),local_id:String(setup.brand)});
        await post(market,{action:'channel-answer',record_id:String(question.id),answer:'Acceptance reply'});
        s=drain();
        assert.equal(Number(s.channels.find(x=>x.id===cat.id).local_id),setup.category);
        assert.equal(Number(s.channels.find(x=>x.id===brand.id).local_id),setup.brand);
        assert.equal(JSON.parse(s.channels.find(x=>x.id===question.id).payload).answer,'Acceptance reply');
        await open(market);assert.ok(await page.getByText('Acceptance reply',{exact:false}).count()>0);
        assert.ok(await page.getByText('Acceptance campaign',{exact:false}).count()>0);

        await open(carrier,'&partial_order_id='+setup.order);
        const part={action:'partial-shipment',operation:'create_partial_shipment',connection_id:String(m['accept-carrier']),order_id:String(setup.order),['quantities['+setup.item+']']:'1',desi:'1',weight:'0'};
        await post(carrier,{...part,['quantities['+setup.item+']']:'4'},'',409);
        await post(carrier,part);
        s=drain();assert.equal(s.partial.status,'completed');
        await open(carrier);
        await post(carrier,{action:'partial-shipment',operation:'partial_shipment_status',record_id:String(s.partial.id)});
        s=drain();assert.equal(s.partial.status,'delivered');
        await open(carrier);
        await post(carrier,{action:'partial-shipment',operation:'cancel_partial_shipment',record_id:String(s.partial.id)},'',409);
        assert.equal(await page.locator('form:has(input[name=record_id][value="'+s.partial.id+'"]) button[value=cancel_partial_shipment]').count(),0);
        const zip=await post(carrier,{action:'label-archive','file_ids[]':String(s.labels[0].id)},'',200);
        assert.equal((await zip.body()).subarray(0,2).toString(),'PK');
        await post(carrier,{action:'fulfill',connection_id:String(m['accept-carrier']),order_id:String(setup.fullOrder),kind:'shipment'});
        s=drain();assert.equal(s.full.status,'completed');
        await open(carrier);
        await post(carrier,{action:'fulfillment-lifecycle',operation:'shipment_status',record_id:String(s.full.id)});
        s=drain();assert.equal(s.full.status,'delivered');

        await open('returns');
        await post('returns',{action:'create',item_id:String(setup.item),quantity:'1',reason:'withdrawal',description:'Acceptance return'});
        s=phase('snapshot');assert.equal(s.request.status,'requested');
        await open('returns');await post('returns',{action:'approve',id:String(s.request.id)});
        await open(carrier);await post(carrier,{action:'return-shipment',operation:'create_return_shipment',connection_id:String(m['accept-carrier']),return_request_id:String(s.request.id),warehouse_id:String(setup.warehouse)});
        s=drain();assert.equal(s.returnShipment.status,'completed');
        await open(carrier);await post(carrier,{action:'return-shipment',operation:'return_shipment_status',record_id:String(s.returnShipment.id)});
        s=drain();assert.equal(s.returnShipment.status,'delivered');assert.equal(s.request.status,'approved');assert.equal(s.refund,null);assert.equal(s.stock,6);
        await open('returns');await post('returns',{action:'receive',id:String(s.request.id),restock:'1'});
        await open('returns');await post('returns',{action:'complete',id:String(s.request.id),reference:'ACCEPT-REFUND',refund_amount:'20.00'});
        s=phase('snapshot');assert.equal(s.request.status,'completed');assert.equal(s.refund.refund_amount,'20.00');assert.equal(s.stock,7);
        await open(invoice,exchange);await docPost('create_return_document',{target_id:String(s.refund.id)});
        s=drain();assert.equal(s.refund.invoice_number,'ACCEPT-RETURN-INVOICE');assert.equal(s.stock,7);
        await open(invoice,exchange);
        const returnExchange=s.exchanges.find(x=>x.operation==='create_return_document');
        assert.equal(returnExchange.state,'completed');
        assert.equal((await ctx.request.get(url(invoice,exchange+'&type=exchange&download='+returnExchange.id+'&kind=ubl'))).status(),200);
        await docPost('create_return_document',{target_id:String(s.refund.id)},409);

        await open(carrier);
        const quote={action:'shipping-quote',connection_id:String(m['accept-carrier']),origin_city:'Izmir',origin_district:'Konak',destination_city:'Istanbul',destination_district:'Kadikoy',desi:'2',weight:'1'};
        await post(carrier,quote);s=drain();assert.equal(s.billed.length,3);
        await open(carrier);assert.ok(await page.getByText('ACCEPT-QUOTE',{exact:false}).count()>0);
        for(const o of s.billed)await post(carrier,{action:'shipping-observation-accept',observation_id:String(o.id),confirmed:'1'});
        // Session 7: review-by-default, explicit auto import, exact paid/cancelled replay and remote reconciliation.
        await open(market);
        const marketId=String(m['accept-market']);
        const pull=(kind,cursor='')=>post(market,{action:'inbound-pull',connection_id:marketId,kind,cursor});
        await pull('products');
        s=drain();
        const inboundProduct=s.inbound.find(x=>x.kind==='product');
        assert.equal(inboundProduct.status,'pending','Default import requires review');
        await open(market);
        await post(market,{action:'inbound-apply',record_id:String(inboundProduct.id),product_id:String(setup.product)});
        s=phase('snapshot');
        assert.equal(Number(s.inbound.find(x=>x.kind==='product').local_id),setup.product);
        await post(market,{action:'inbound-policy',connection_id:marketId,kind:'product',policy:'match',warehouse_id:'0'});
        await pull('products');s=drain();assert.equal(s.stock,7);
        await post(market,{action:'inbound-policy',connection_id:marketId,kind:'order',policy:'auto',warehouse_id:String(setup.warehouse)});
        await pull('orders');s=drain();assert.equal(s.importOrder.status,'pending');assert.equal(s.reserved,1);assert.equal(s.stock,7);
        await pull('orders','paid');s=drain();assert.equal(s.importOrder.status,'paid');assert.equal(s.stock,6);assert.equal(s.reserved,0);
        await pull('orders','paid');s=drain();assert.equal(s.stock,6,'Paid replay cannot double deduct');
        await pull('orders','cancel-pending');s=drain();assert.equal(s.cancelOrder.status,'pending');assert.equal(s.reserved,1);
        await pull('orders','cancelled');s=drain();assert.equal(s.cancelOrder.status,'cancelled');assert.equal(s.reserved,0);
        await pull('orders','cancelled');s=drain();assert.equal(s.cancelOrder.status,'cancelled');assert.equal(s.stock,6);
        for(const operation of ['import_returns','import_settlements'])await post(market,{action:'channel-pull',connection_id:marketId,operation,cursor:''});
        s=drain();
        const remoteReturn=s.channels.find(x=>x.kind==='return'),remoteSettlement=s.channels.find(x=>x.kind==='settlement');
        await post(market,{action:'channel-apply',record_id:String(remoteReturn.id)});
        await open(market);
        const settlementForm=page.locator('form:has(input[name=record_id][value="'+remoteSettlement.id+'"]):has(input[name=snapshot_hash])');
        const snapshotHash=await settlementForm.locator('input[name=snapshot_hash]').getAttribute('value');
        const settlementPost={action:'channel-apply',record_id:String(remoteSettlement.id),snapshot_hash:snapshotHash,evidence:'FIXTURE-BANK-RECEIPT'};
        await post(market,{...settlementPost,evidence:''},'',409);
        await post(market,{...settlementPost,snapshot_hash:'stale'},'',409);
        await post(market,settlementPost);
        await post(market,settlementPost);
        s=phase('snapshot');assert.equal(s.importReturn.status,'requested','Remote refund must not imply physical receipt');
        assert.equal(s.settlement.expected_amount,'18.00');assert.equal(s.settlementReceipts.length,1,'Repeated settlement cannot duplicate receipt');
        assert.equal(s.stock,6);
        await open(market);
        const uploadCsrf=await page.locator('input[name=_csrf]').first().getAttribute('value');
        const png=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aF3sAAAAASUVORK5CYII=','base64');
        const upload=(buffer)=>ctx.request.post(url(market),{multipart:{_csrf:uploadCsrf,action:'module-action',operation:'accept_file_echo',connection_id:marketId,'action_files[proof]':{name:'proof.png',mimeType:'image/png',buffer}},maxRedirects:0});
        assert.equal((await upload(Buffer.from('not an image'))).status(),422,'Invalid upload denied');
        await post(market,{action:'module-action',operation:'accept_file_echo',connection_id:marketId,'values[proof]':'/etc/passwd'},'',422);
        assert.equal((await upload(png)).status(),303,'Authorized upload accepted');
        phase('drain');
        const artifact=phase('extended-contract');
        const label=await ctx.request.get(url(market,'&action_file_job='+artifact.job+'&artifact='+artifact.artifact));
        assert.equal(label.status(),200);assert.equal(await label.text(),'^XA^FDTEST^FS^XZ');
        assert.equal(label.headers()['cache-control'],'no-store');
        assert.equal((await ctx.request.get(url(market,'&action_file_job='+artifact.job+'&artifact=missing'))).status(),404);
        await open('reports');
        assert.equal(await page.locator('[data-carrier-transit-timing]').count(),2,'Normal and return transit report visible');
        assert.equal(await page.locator('[data-shipping-charge-report]').count(),1,'Billed charges report visible');
        const csv=await ctx.request.get(url('reports','&export=csv&detail=1'));
        assert.equal(csv.status(),200);assert.ok((await csv.text()).includes('Normal gönderilerde doğrulanmış taşıma süresi'));
        const pdf=await ctx.request.get(url('reports','&export=pdf'));
        assert.equal(pdf.status(),200);assert.match(pdf.headers()['content-type'],/application\/pdf/);
        const pdfBody=await pdf.body();assert.equal(pdfBody.subarray(0,5).toString(),'%PDF-');
        const pdfText=execFileSync('pdftotext',['-','-'],{input:pdfBody,encoding:'utf8'});
        assert.ok(pdfText.includes('Günlük satış ve iade')&&pdfText.includes('Normal gönderilerde doğrulanmış taşıma süresi'),'PDF real report text');
        const xlsx=await ctx.request.get(url('reports','&export=xlsx&detail=1'));
        assert.equal(xlsx.status(),200);assert.equal((await xlsx.body()).subarray(0,2).toString(),'PK');
        assert.equal(phase('verify').passed,true);
        await open('dashboard');
        const sumChart=page.locator('[data-module-chart=accept_billed]');await sumChart.locator('summary').click();
        assert.equal(Number(await sumChart.locator('[data-module-value]').first().innerText()),10);
        const latestChart=page.locator('[data-module-chart=accept_balance]');await latestChart.locator('summary').click();
        assert.equal(Number(await latestChart.locator('[data-module-value]').first().innerText()),-5);
        assert.ok(await latestChart.locator('svg rect').isVisible());
        await open('notifications');assert.ok(Number(await page.locator('[data-unread-total]').innerText())>0);
        // Verify the core screens in each installation at desktop and narrow mobile widths.
        await page.setViewportSize({width:390,height:844});
        for(const [route,extra] of [[market,''],[invoice,exchange],[carrier,''],['returns',''],['order-detail','&id='+setup.order],['reports','']]){
            await open(route,extra);
            assert.ok(await page.locator('.panel').count()>0,route+' mobile panels rendered');
            assert.ok(await page.locator('body').isVisible());
            await page.screenshot({path:process.env.KODPAZAR_STORAGE+'/accept-'+route.replace(/[^a-z0-9-]/gi,'-')+'.png',fullPage:false});
        }
        assert.deepEqual(errors,[],'session acceptance browser errors');
        // Session 11: exercise real HTTP mutations, bearer scope, replay and disabled integrations in every mode.
        const partialFixture=phase('partial-fixture');
        await open('product','&id='+partialFixture.product);
        const providerForm=page.locator('form:has(input[name=action][value=provider-fields])').first();
        const categoryHash=await providerForm.locator('input[name=schema_hash]').getAttribute('value');
        const categoryPost={action:'provider-fields',id:String(partialFixture.product),connection_id:marketId,variant_id:'0',schema_hash:categoryHash,'provider_values[origin]':'tr'};
        await post('product',{...categoryPost,'provider_values[origin]':'forged'},'&id='+partialFixture.product,422);
        await post('product',{...categoryPost,schema_hash:'stale'},'&id='+partialFixture.product,409);
        await post('product',categoryPost,'&id='+partialFixture.product);
        await open(market);
        await post(market,{action:'channel-pull',connection_id:marketId,operation:'discover_categories',cursor:'category-revision'});
        phase('drain');
        await open('product','&id='+partialFixture.product);
        await post('product',categoryPost,'&id='+partialFixture.product,409);
        const refreshedHash=await providerForm.locator('input[name=schema_hash]').getAttribute('value');
        assert.notEqual(refreshedHash,categoryHash);
        await post('product',{...categoryPost,schema_hash:refreshedHash,'provider_values[origin]':'de'},'&id='+partialFixture.product);
        assert.equal(phase('category-payload').ok,true);
        await open(market);
        await pull('orders','partial-initial');phase('drain');
        let partialState=phase('partial-check');assert.equal(partialState.stock,2);assert.equal(partialState.returns,0);
        await pull('orders','partial-cancel');phase('drain');
        partialState=phase('partial-check');assert.equal(partialState.state,'review');assert.equal(partialState.stock,2);
        await open(market);
        const cancellation={action:'provider-cancellation-confirm',record_id:String(partialState.record),snapshot_job:String(partialState.job),claim_id:'claim-fixture',reference:'ACCEPT-PARTIAL-REFUND',confirmed:'1'};
        await post(market,{...cancellation,confirmed:'0'},'',422);
        await post(market,{...cancellation,reference:'wrong'},'',422);
        await post(market,{...cancellation,snapshot_job:String(partialState.job+1)},'',409);
        await post(market,cancellation);
        await post(market,cancellation);
        partialState=phase('partial-check');assert.equal(partialState.stock,3);assert.equal(partialState.returns,1);
        await pull('orders','partial-cancel');phase('drain');
        partialState=phase('partial-check');assert.equal(partialState.stock,3);
        await open(market);
        await post(market,{...cancellation,snapshot_job:String(partialState.job)});
        partialState=phase('partial-check');assert.equal(partialState.returns,1);assert.equal(partialState.stock,3);
        console.log('PASS dynamic category, partial cancellation and financial evidence HTTP acceptance: '+mode);
        for(const prefix of ['pending','expiry']){
            const checkPhase=prefix+'-check';
            await pull('orders',prefix+'-initial');phase('drain');
            const initial=phase(checkPhase);assert.equal(initial.status,'pending');assert.equal(initial.units,2);assert.equal(initial.reserved,2);
            await pull('orders',prefix+'-revision');phase('drain');
            const before=phase(checkPhase);assert.equal(before.state,'review');assert.equal(before.reserved,2);
            await open(market);
            const revision={action:'provider-pending-revision-confirm',record_id:String(before.record),snapshot_job:String(before.job),reference:prefix.toUpperCase()+'-REVISION',confirmed:'1'};
            await post(market,{...revision,confirmed:'0'},'',422);
            await post(market,{...revision,reference:'wrong'},'',422);
            await post(market,{...revision,snapshot_job:String(before.job+1)},'',409);
            await post(market,revision);await post(market,revision);
            const after=phase(checkPhase);assert.equal(after.stock,initial.stock);assert.equal(after.reserved,1);assert.equal(after.units,1);assert.equal(after.total,'19.00');assert.equal(after.revisions,1);assert.equal(after.observations,2);
            if(prefix==='pending'){
                await pull('orders','pending-paid');phase('drain');
                const pendingPaid=phase(checkPhase);assert.equal(pendingPaid.state,'review');assert.equal(pendingPaid.status,'pending');
                await open(market);
                await post(market,{action:'provider-package-review',record_id:String(pendingPaid.record),snapshot_job:String(pendingPaid.job),reference:'PAYMENT-CONFIRMED',confirmed:'1'});
                const paid=phase(checkPhase);assert.equal(paid.status,'paid');assert.equal(paid.stock,initial.stock-1);assert.equal(paid.reserved,0);assert.equal(paid.observations,3);
            }else{
                assert.equal(phase('expire-revised').ok,true);
                const expired=phase(checkPhase);assert.equal(expired.status,'cancelled');assert.equal(expired.stock,initial.stock);assert.equal(expired.reserved,0);
            }
        }
        console.log('PASS unpaid revision, payment, expiry and immutable observation HTTP acceptance: '+mode);
        await open(market);
        await pull('orders','multi-initial');phase('drain');
        const multiBefore=phase('multi-check');assert.equal(multiBefore.items.length,3);assert.equal(multiBefore.observations,1);
        await pull('orders','multi-revision');phase('drain');
        const multiReview=phase('multi-check');assert.equal(multiReview.state,'review');assert.deepEqual(multiReview.stock,multiBefore.stock);
        await open(market);
        const multiAction={action:'provider-pending-revision-confirm',record_id:String(multiReview.record),snapshot_job:String(multiReview.job),reference:'MULTI-REVISION',confirmed:'1'};
        await post(market,multiAction);await post(market,multiAction);
        const multiAfter=phase('multi-check');
        assert.equal(multiAfter.items.length,1);assert.equal(multiAfter.items[0].sku,'ACCEPT-PARTIAL-SKU');assert.equal(Number(multiAfter.items[0].quantity),1);assert.equal(multiAfter.total,'20.00');assert.equal(multiAfter.items[0].unit_price,'21.00');assert.equal(multiAfter.items[0].vat_rate,'10.00');assert.equal(multiAfter.observations,2);
        assert.equal(multiAfter.stock.length,2);
        for(const before of multiBefore.stock){
            const after=multiAfter.stock.find(s=>s.sku===before.sku);
            assert.equal(Number(after.quantity),Number(before.quantity));assert.equal(Number(after.reserved),Number(before.reserved)-1);
        }
        console.log('PASS multi-line and full SKU revision with direct SQL immutability checks: '+mode);


        const auth={Authorization:'Bearer '+api.full},readAuth={Authorization:'Bearer '+api.read};
        const request=(resource,method='GET',data=undefined,headers=auth)=>ctx.request.fetch(url('api/v1/'+resource),{method,headers,...(data===undefined?{}:{data})});
        assert.equal((await request('products','GET',undefined,{})).status(),401);
        const readResponse=await request('products','GET',undefined,readAuth);
        assert.equal(readResponse.status(),200);assert.equal(readResponse.headers()['cache-control'],'no-store');
        assert.equal((await request('orders','GET',undefined,readAuth)).status(),403);
        assert.equal((await request('products','POST',{name:'Denied'},readAuth)).status(),403);
        // A valid but scope-denied token consumes the same quota. Seed the current
        // minute in CI to exercise HTTP 429 without depending on request speed.
        let limited;
        for(let attempt=0;attempt<2;attempt++){
            assert.equal(phase('api-quota').seeded,true);
            limited=await request('products','GET',undefined,readAuth);
            if(limited.status()===429)break;
        }
        assert.equal(limited.status(),429);assert.equal(limited.headers()['retry-after'],'60');
        assert.equal((await request('products')).status(),200,'Quota is isolated per token');
        const categoryList=await request('categories');assert.equal(categoryList.status(),200);
        assert.ok(!(await categoryList.json()).data.some(row=>Number(row.id)===api.foreignCategory));
        assert.equal((await request('categories','PATCH',{id:api.foreignCategory,name:'Must not change'})).status(),404);
        assert.equal((await request('categories','DELETE',{id:api.foreignCategory})).status(),404);
        const newId=async(resource,data)=>{const r=await request(resource,'POST',data);assert.equal(r.status(),201,await r.text());return (await r.json()).id;};
        const category=await newId('categories',{name:'Session 11 category'});
        assert.equal((await request('categories','PATCH',{id:category,name:'Session 11 category updated'})).status(),200);
        const apiBrand=await newId('brands',{name:'Session 11 brand'});
        assert.equal((await request('brands','PATCH',{id:apiBrand,name:'Session 11 brand updated'})).status(),200);
        const attribute=await newId('attributes',{name:'Session 11 attribute',is_variant:true});
        const value=await newId('attributes',{attribute_id:attribute,name:'Value'});
        assert.equal((await request('attributes','PATCH',{id:value,kind:'attribute_value',name:'Value updated'})).status(),200);
        const product=await newId('products',{sku:'SESSION11-API-PRODUCT',name:'API product',cost:'1.00',price:'2.00',category_id:category,brand_id:apiBrand});
        assert.equal((await request('products','PATCH',{id:product,name:'Updated API product'})).status(),200);
        const variant=await newId('variants',{product_id:product,sku:'SESSION11-API-VARIANT',price:'3.00'});
        assert.equal((await request('variants','PATCH',{id:variant,price:'4.00'})).status(),200);
        assert.equal((await request('variants','DELETE',{id:variant})).status(),200);
        assert.equal((await request('products','DELETE',{id:product})).status(),200);
        assert.equal((await request('attributes','DELETE',{id:value,kind:'attribute_value'})).status(),200);
        assert.equal((await request('attributes','DELETE',{id:attribute})).status(),200);
        const warehouse=await newId('warehouses',{name:'Session 11 warehouse',city:'Izmir'});
        assert.equal((await request('warehouses','PATCH',{id:warehouse,priority:20})).status(),200);
        assert.equal((await request('warehouses','DELETE',{id:warehouse})).status(),200);
        for(const resource of ['products','orders','stock','categories','brands','attributes','variants','warehouses','returns','documents','shipments']){
            const r=await request(resource);assert.equal(r.status(),200,resource);assert.ok(Array.isArray((await r.json()).data));
        }
        const disposableCategory=await newId('categories',{name:'Session 11 disposable category'});
        const disposableBrand=await newId('brands',{name:'Session 11 disposable brand'});
        assert.equal((await request('categories','DELETE',{id:disposableCategory})).status(),200);
        assert.equal((await request('brands','DELETE',{id:disposableBrand})).status(),200);
        assert.equal((await request('attributes','PATCH',{id:attribute,name:'Session 11 attribute updated'})).status(),404,'Deleted attribute no longer writable');
        const stockResponse=await request('stock','POST',{variant_id:setup.variant,warehouse_id:setup.warehouse,quantity:8});
        assert.equal(stockResponse.status(),201,await stockResponse.text());
        const create=await request('orders','POST',{external_id:'SESSION11-API-ORDER',status:'paid',lines:[{variant_id:setup.variant,warehouse_id:setup.warehouse,quantity:1,price:'20.00'}],customer_name:'Test API',customer_phone:'123456',tax_number:'1234567890',billing_address:'Test address',shipping_address:'Test address',shipping_city:'Izmir',shipping_district:'Konak',shipping_desi:'2'});
        assert.equal(create.status(),201,await create.text());const orderId=(await create.json()).id;
        for(const [resource,connection,kind] of [['documents',m['accept-invoice'],'e_invoice'],['shipments',m['accept-carrier'],undefined]]){
            const body={connection_id:connection,order_id:orderId,...(kind?{kind}:{})};
            const response=await request(resource,'POST',body);assert.equal(response.status(),201,await response.text());
            const id=(await response.json()).id;const listing=await request(resource);
            assert.equal(listing.status(),200);assert.ok((await listing.json()).data.some(row=>Number(row.id)===id));
            assert.equal((await request(resource,'POST',body)).status(),409);
        }
        const ret=await request('returns','POST',{order_item_id:api.fullItem,quantity:1,reason:'withdrawal',note:'Session 11'});
        assert.equal(ret.status(),201,await ret.text());
        const returnId=(await ret.json()).id;
        assert.ok((await (await request('returns')).json()).data.some(row=>Number(row.id)===returnId&&row.status==='requested'));
        assert.equal((await request('returns','POST',{order_item_id:api.fullItem,quantity:1,reason:'withdrawal'})).status(),409);
        assert.equal(phase('api-revoke').revoked,true);
        assert.equal((await request('products','GET',undefined,readAuth)).status(),401);
        const hookBody=JSON.stringify({event_id:'SESSION11-EVENT',payload:{number:1}});
        const hook=(body=hookBody,stamp=String(Math.floor(Date.now()/1000)),signature=null,connection=String(m['accept-market']))=>ctx.request.post(url('webhook','&connection_id='+encodeURIComponent(connection)),{headers:{'Content-Type':'application/json','X-Test-Timestamp':stamp,'X-Test-Signature':signature??createHmac('sha256','ci-only-session11-key').update(stamp+'.'+body).digest('hex')},data:body});
        assert.equal((await hook(hookBody,undefined,'invalid')).status(),401);
        assert.equal((await hook(hookBody,String(Math.floor(Date.now()/1000)-600))).status(),401);
        assert.equal((await hook(hookBody,undefined,null,String(m['accept-market'])+'junk')).status(),422);
        const received=await hook();assert.equal(received.status(),202,await received.text());
        const job=(await received.json()).job_id;const duplicate=await hook();assert.equal(duplicate.status(),202);assert.equal((await duplicate.json()).job_id,job);
        assert.equal((await hook(JSON.stringify({event_id:'SESSION11-EVENT',payload:{number:2}}))).status(),409);
        phase('drain');
        assert.equal(phase('webhook-refresh-check').ok,true);
        assert.equal(phase('worker-race').ok,true);
        console.log('PASS session 13 multi-process signed fixture worker race: '+mode);
        phase('remove');
        assert.equal((await hook()).status(),404);
        assert.equal((await request('documents','POST',{connection_id:m['accept-invoice'],order_id:orderId,kind:'e_invoice'})).status(),404);
        assert.deepEqual((await (await request('documents')).json()).data,[]);
        console.log('PASS session 11 REST API and signed fixture webhook HTTP acceptance: '+mode);
        await open('dashboard');
        for(const id of Object.keys(m)){
            assert.equal(await page.locator('[data-dashboard-component="'+id+'"]').count(),0);
            assert.equal(await page.locator('input[name="order[]"][value="'+id+'"]').count(),0);
        }
        for(const route of [market,invoice,carrier])await open(route,'',404);
        console.log('PASS session 10 dashboard, module charts, notification center and PDF HTTP acceptance: '+mode);
        console.log('PASS sessions 4–7 cross-module HTTP/browser acceptance: '+mode);
        const privacy=phase('privacy-setup');
        const password={personal:'ChangedPassword123!',saas:'BrowserPassword123!','saas-free':'FreePassword123!'}[mode];
        await open('privacy');
        const exportPrivacy=async(kind,id,expected=200)=>{
            const res=await ctx.request.get(url('privacy','&export=1&kind='+kind+'&id='+id),{maxRedirects:0});
            assert.equal(res.status(),expected);
            if(expected===200){assert.equal(res.headers()['cache-control'],'no-store');return await res.json();}
        };
        const erase=async(kind,id,expected=303,extra={})=>post('privacy',{kind,id:String(id),confirm:'ERASE',current_password:password,...extra},'',expected);
        assert.equal((await exportPrivacy('customer',privacy.customer)).customer.customer_email,'privacy-fixture@example.invalid');
        await exportPrivacy('customer',privacy.foreign,404);
        await erase('customer',privacy.customer,403,{current_password:'incorrect'});
        await erase('customer',privacy.customer,409);
        assert.equal(phase('privacy-cancel').ok,true);
        await erase('customer',privacy.customer);
        await open('privacy');
        assert.ok((await exportPrivacy('customer',privacy.customer)).erased_at);
        assert.equal((await exportPrivacy('order',privacy.unlinked)).order.customer_email,'privacy-fixture@example.invalid');
        await erase('order',privacy.unlinked);
        await open('privacy');
        await erase('order',privacy.paid,409);
        const staffExport=await exportPrivacy('staff',privacy.staff);
        assert.equal(staffExport.account.email,'session12-staff@example.invalid');
        assert.ok(!JSON.stringify(staffExport).includes('token_hash'));
        await erase('staff',privacy.staff);
        await open('privacy');
        assert.ok((await exportPrivacy('staff',privacy.staff)).erased_at);
        await open('staff');
        await post('staff',{action:'toggle',id:String(privacy.staff)},'',409);
        const accountResponse=await ctx.request.get(url('profile','&privacy_export=1'));
        assert.equal(accountResponse.status(),200);
        assert.equal((await accountResponse.json()).account.email,setup.email);
        assert.equal(phase('privacy-verify').ok,true);
        const staffContext=await browser.newContext();
        staffContext.on('weberror',event=>errors.push(event.error().message));
        try{
            const staffPage=await staffContext.newPage();
            await staffPage.goto(url('personnel-login'));
            await staffPage.locator('[name=email]').fill('session12-viewer@example.invalid');
            await staffPage.locator('[name=password]').fill('FixturePassword123!');
            await Promise.all([staffPage.waitForURL(u=>['dashboard','profile'].includes(u.searchParams.get('r'))),staffPage.getByRole('button',{name:'Giriş yap'}).click()]);
            assert.equal((await staffContext.request.get(url('privacy','&export=1&kind=customer&id='+privacy.customer),{maxRedirects:0})).status(),403);
            const productUrl=url('product','&id='+setup.product);
            assert.equal((await staffPage.goto(productUrl)).status(),200);
            assert.equal(await staffPage.locator('[data-readonly-product]').count(),1);
            assert.equal(await staffPage.locator('.content form[method=post]').count(),0,'Read-only catalog must not render mutation forms');
            assert.match(await staffPage.locator('[data-readonly-product]').innerText(),/Alış fiyatı/);
            const readCsrf=await staffPage.locator('input[name=_csrf]').first().getAttribute('value');
            assert.equal((await staffContext.request.post(productUrl,{form:{_csrf:readCsrf,action:'update',id:String(setup.product),name:'Denied change'},maxRedirects:0})).status(),403);
            for(const route of ['brands','categories']){
                assert.equal((await staffPage.goto(url(route))).status(),200);
                assert.ok(await staffPage.locator('[data-readonly-catalog]').count()>0,'Read-only records '+route);
                assert.equal(await staffPage.locator('.content form[method=post],.content [data-workspace-create],.content [data-record-actions]').count(),0,'Read-only catalog must not expose mutation controls '+route);
                assert.equal((await staffContext.request.post(url(route),{form:{_csrf:readCsrf,action:'rename',id:'1',name:'Denied change'},maxRedirects:0})).status(),403,'Server-side catalog denial '+route);
            }
            assert.equal((await staffPage.goto(url('global-catalog-requests'))).status(),403,'Staff catalog request route denied');
            await auditMenu(staffPage,'staff-'+mode,[{url:productUrl},{url:url('staff'),status:403}]);
        }finally{await staffContext.close();}
        phase('maintenance-on');
        try{
            const maintenance=await ctx.request.get(url('dashboard'),{maxRedirects:0});
            assert.equal(maintenance.status(),503);
            assert.equal(maintenance.headers()['retry-after'],'60');
            await auditScreens(page,'maintenance-'+mode,[{url:url('dashboard'),status:503}]);
            assert.equal((await request('products')).status(),503);
            assert.equal((await hook()).status(),503);
        }finally{phase('maintenance-off');}
        await open('dashboard');
        assert.deepEqual(errors,[],'session acceptance browser errors at completion');
        console.log('PASS session 12 privacy export, guarded erasure and maintenance HTTP acceptance: '+mode);

    }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});

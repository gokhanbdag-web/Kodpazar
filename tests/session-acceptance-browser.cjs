const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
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
        const ctx=await browser.newContext({viewport:{width:1440,height:900}});
        const page=await ctx.newPage(),errors=[];
        page.on('pageerror',e=>errors.push(e.message));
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
        await open('order-detail','&id='+setup.order);
        assert.equal(await page.locator('[data-shipment-coverage]').count(),1,'Order coverage shown');
        await open(invoice);
        await post(invoice,{action:'fulfill',connection_id:String(m['accept-invoice']),order_id:String(setup.order),kind:'e_invoice'});
        let s=drain();assert.equal(s.invoice.status,'completed');assert.equal(s.stock,6);
        await open(invoice,exchange);
        const docPost=(op,other={},expected=303)=>post(invoice,{connection_id:String(m['accept-invoice']),operation:op,confirmed:'1',...other},exchange,expected);
        await docPost('import_documents');
        s=drain();assert.equal(s.incoming.length,2,'Incoming archive paged automatically');
        await open(invoice,exchange);
        assert.ok(await page.getByText('ACCEPT-INVOICE-1',{exact:true}).isVisible());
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
        await open('reports');
        assert.equal(await page.locator('[data-carrier-transit-timing]').count(),2,'Normal and return transit report visible');
        assert.equal(await page.locator('[data-shipping-charge-report]').count(),1,'Billed charges report visible');
        const csv=await ctx.request.get(url('reports','&export=csv&detail=1'));
        assert.equal(csv.status(),200);assert.ok((await csv.text()).includes('Normal gönderilerde doğrulanmış taşıma süresi'));
        const xlsx=await ctx.request.get(url('reports','&export=xlsx&detail=1'));
        assert.equal(xlsx.status(),200);assert.equal((await xlsx.body()).subarray(0,2).toString(),'PK');
        assert.equal(phase('verify').passed,true);
        // Verify the core screens in each installation at desktop and narrow mobile widths.
        await page.setViewportSize({width:390,height:844});
        for(const [route,extra] of [[market,''],[invoice,exchange],[carrier,''],['returns',''],['order-detail','&id='+setup.order],['reports','']]){
            await open(route,extra);
            assert.ok(await page.locator('.panel').count()>0,route+' mobile panels rendered');
            assert.ok(await page.locator('body').isVisible());
            await page.screenshot({path:process.env.KODPAZAR_STORAGE+'/accept-'+route.replace(/[^a-z0-9-]/gi,'-')+'.png',fullPage:false});
        }
        assert.deepEqual(errors,[],'session acceptance browser errors');
        phase('remove');
        await open('dashboard');
        for(const route of [market,invoice,carrier])await open(route,'',404);
        console.log('PASS sessions 4–7 cross-module HTTP/browser acceptance: '+mode);
    }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});

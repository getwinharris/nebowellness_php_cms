/* From the repository root:
 * node tests/browser/cashfree-settings.cjs
 * node tests/browser/cashfree-settings.cjs reports  (owner-only aggregate reports)
 * node tests/browser/cashfree-settings.cjs cash  (credential editing only)
 * node tests/browser/cashfree-settings.cjs campaign  (programme settings only)
 * node tests/browser/cashfree-settings.cjs owner-routes  (read-only administrator route tour)
 * node tests/browser/cashfree-settings.cjs navigation  (isolated menu tests only)
 * node tests/browser/cashfree-settings.cjs handoff  (Support contact settings only)
 * node tests/browser/cashfree-settings.cjs customer  (read-only account and auth UI)
 * node tests/browser/cashfree-settings.cjs programme-auth  (synthetic sign-in, registration and welcome queue)
 * node tests/browser/cashfree-settings.cjs booking  (five-step visits with and without payment)
 * node tests/browser/cashfree-settings.cjs checkout  (simulated payment and receipt lifecycle)
 * All data, sessions and the private Cashfree key are disposable. No user environment
 * secrets are forwarded. PHP's HTTP transport is locked to the loopback DB fixture.
 */
'use strict';
const assert=require('node:assert/strict');
const {chromium}=require('playwright');
const {spawn,execFileSync}=require('node:child_process');
const fs=require('node:fs'),http=require('node:http');
const {randomBytes}=require('node:crypto'),path=require('node:path');
const {once}=require('node:events');
const repo=process.cwd(),random=()=>randomBytes(16).toString('hex');
const schema=new Set(JSON.parse(execFileSync('php',['-r',"echo json_encode(array_keys((require 'storage/schema/collections.php')['collections']));"],{encoding:'utf8',env:{PATH:process.env.PATH}})));
const phpRevision=row=>execFileSync('php',['-r',"require 'app/Services/ResourceService.php';echo App\\Services\\ResourceService::revision(json_decode(stream_get_contents(STDIN),true,flags:JSON_THROW_ON_ERROR));"],{input:JSON.stringify(row),encoding:'utf8',env:{PATH:process.env.PATH}});
const fixtureAuth=random(), customer=random(), mode=process.argv[2]||'all';
assert.ok(['all','reports','owner-routes','cash','campaign','checkout','navigation','customer','programme-auth','handoff','booking'].includes(mode),'Unknown browser mode');
const ownerRoutes=mode==='owner-routes' ? require('../../docs/project-index.json').routes
 .filter(r=>r.method==='GET' && /^\/admin(?:\/[a-z-]+)?$/.test(r.path)).map(r=>r.path).sort() : [];
const tmp=fs.mkdtempSync(path.join(require('node:os').tmpdir(),'payment-editor-')),web=path.join(tmp,'web'),owner=random(),key=random();
const material={test:['sandbox_'+random(),'pair_test_'+random()],live:['example_'+random(),'pair_prod_'+random()]};
const samples=Object.values(material).flat();
const safe=value=>{for(const literal of samples)assert.ok(!String(value).includes(literal),'write-only credential was exposed')};
const script=String.raw`<?php
if (PHP_SAPI !== 'cli-server' || $_SERVER['REMOTE_ADDR']!=='127.0.0.1') exit;
session_save_path(dirname(__DIR__).'/sessions');
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(preg_match('~^/assets/[a-zA-Z0-9_./-]+[.](css|js|woff2|svg|png|webp|jpg)$~D',$path) && !str_contains($path,'..')) {
    if (!is_file(__DIR__.$path)) { http_response_code(404);exit; }
    return false;
}
$ownerRoutes=json_decode(getenv('QA_OWNER_ROUTES'),true,flags:JSON_THROW_ON_ERROR);
if ($ownerRoutes && $_SERVER['REQUEST_METHOD']!=='GET') {http_response_code(405);exit;}
$menuRead = ($ownerRoutes && $path==='/blog') || in_array($path,$ownerRoutes,true) || $_SERVER['REQUEST_METHOD']==='GET' && (
    (getenv('QA_NAVIGATION')==='1' && in_array($path,['/','/admin','/blog','/blog/category/fixture'],true))
    || $path==='/campaigns'
    || ($path==='/logout' && (getenv('QA_NAVIGATION')==='1' || getenv('QA_CUSTOMER_TOKEN')))
);
if (!$menuRead && !preg_match('~^/(book(?:/calendar|/pay)?|account/intake|admin/appointments|admin/agent(?:/ask)?|admin/therapy|payment/therapy/cashfree/webhook/test|admin/settings(?:/save)?|admin/appearance(?:/save)?|admin/site-profile(?:/save)?|contact|support/ask|admin/campaigns|admin/campaign_pages/save|admin/integrations(?:/save)?|campaigns/(?:demo|details)-[0-9]+|campaigns/demo-[0-9]+/enquire|login|register|auth/google(?:/callback)?|forgot-password|reset-password|account/(?:therapy(?:/[a-z]+/(?:receipt|cashfree-return|pay|verify))?|dashboard(?:/orders|/install)?|orders/(?:fixture|private)(?:/invoice)?))$~D',$path)) {http_response_code(404);exit;}
if (getenv('BAPX_DB_MODE')!=='remote'||!preg_match('~^http://localhost:[0-9]+/remotedb$~D',getenv('BAPX_REMOTE_DB_URL'))) exit;
function curl_exec($handle) {
    $url=curl_getinfo($handle,CURLINFO_EFFECTIVE_URL);
    if ($url!==getenv('BAPX_REMOTE_DB_URL')) {
        file_put_contents(dirname(__DIR__).'/blocked',preg_match('~^https://sandbox[.]cashfree[.]com/pg/orders/probe_[0-9a-f]{32}/payments/12345678$~D',$url)?"probe\n":"outside\n",FILE_APPEND);
        throw new RuntimeException('Remote calls are disabled in this test.');
    }
    $multi=curl_multi_init();
    curl_multi_add_handle($multi,$handle);
    do {
        $status=curl_multi_exec($multi,$running);
        if ($running) curl_multi_select($multi,1);
    } while($running && $status===CURLM_OK);
    $result=curl_multi_getcontent($handle);
    curl_multi_remove_handle($multi,$handle);
    return $result;
}
if (getenv('QA_CHECKOUT')==='1') require __DIR__.'/fake.php';
require __DIR__.'/app/bootstrap.php';
if (realpath(app_path())!==__DIR__) exit;
if (hash_equals(getenv('QA_OWNER_TOKEN'),$_COOKIE['owner_fixture']??'')) {
    if (getenv('QA_CHECKOUT')==='1' && $path==='/admin/integrations' && $_SERVER['REQUEST_METHOD']==='POST') {
        (new App\Services\SecretService())->saveCashfree(['cashfree_revision'=>'new','cashfree_mode'=>'test','cashfree_test_app_id'=>'synthetic_app','cashfree_test_secret_key'=>'synthetic_test_key012345678']);
        echo 'ready'; exit;
    }
    $_SESSION['user']=['role'=>'admin','sub'=>'fixture-owner','name'=>'Fixture owner','email'=>'owner@example.test'];
}
if (getenv('QA_CUSTOMER_TOKEN') && hash_equals(getenv('QA_CUSTOMER_TOKEN'),$_COOKIE['client_fixture']??'')) {
    $_SESSION['user']=['role'=>'customer','sub'=>'sample','name'=>'Example customer','email'=>'sample@example.test'];
}
(new App\Router(require app_path('app/routes.php')))->dispatch($_SERVER['REQUEST_METHOD'],$_SERVER['REQUEST_URI']);
`;
let writes=0,db={},php,browser,dbServer,base,logs='',stage='boot',revisionWrites=0,unexpected=0;
const respond=(res,code,body)=>{res.writeHead(code,{'Content-Type':'application/json'});res.end(JSON.stringify(body))};
function reset(){db={settings:{app_settings:{id:'app_settings',module_campaigns:'1',module_blog:'1'}}};}
function store(req,res) {
 let str='';req.on('data',buf=>str+=buf);req.on('end',()=>{
 const reject=()=>{unexpected++;respond(res,422,{error:'unsupported fixture operation'})};
 if(req.url!=='/remotedb'||req.method!=='POST')return reject();
 const body=JSON.parse(str);
 if(body.password!==fixtureAuth)return reject();
 const ok=extra=>respond(res,200,{success:true,...extra});
 if(!body.action){
  let sql=body.query;
  if(sql==='SELECT id, _data FROM page_metrics WHERE id >= ? AND id < ?'){
   const [from,to]=body.params;
   if(!schema.has('page_metrics')||!/^\d{8}$/.test(from)||!/^\d{8}$/.test(to)||from>=to)return reject();
   const rows=Object.values(db.page_metrics||{}).filter(row=>row.id>=from&&row.id<to);
   return ok({data:rows.map(row=>({id:row.id,_data:JSON.stringify(row)}))});
  }
  if(sql.startsWith("SELECT JSON_UNQUOTE(JSON_EXTRACT(_data,'$.meta.result')) AS result,") && sql.includes("= 'integrations.test'") && sql.includes("= 'cashfree'")){
   const [revision,environment]=body.params;
   const event=Object.values(db.audit_events||{}).reverse().find(r=>r.event==='integrations.test' && r.resource_id==='cashfree' && r.meta.revision===revision && r.meta.mode===environment);
   return ok({data:event?[{result:event.meta.result,checked_at:event.meta.checked_at}]:[]});
  }
  if(mode==='owner-routes'){
   if(/^SELECT id,_data FROM (users|therapy_sessions|contact_submissions|support_tickets) ORDER BY _updated_at DESC LIMIT 300$/.test(sql))return ok({data:[]});
   if(sql.replace(/\s+/g,' ')==="SELECT id, _updated_at AS updated_at, JSON_UNQUOTE(JSON_EXTRACT(_data,'$.surface')) AS surface, JSON_LENGTH(JSON_EXTRACT(_data,'$.events')) AS turns, JSON_UNQUOTE(JSON_EXTRACT(_data,'$.actor_type')) AS actor_type FROM agent_sessions WHERE _updated_at >= ? ORDER BY _updated_at DESC LIMIT 100")return ok({data:[]});
  }
  if(mode==='reports'||mode==='navigation'||mode==='owner-routes'){
   if(sql.replace(/\s+/g,' ')==="SELECT COUNT(*) AS total FROM audit_events WHERE _created_at BETWEEN ? AND ? AND JSON_UNQUOTE(JSON_EXTRACT(_data,'$.event')) = 'agent.run' AND JSON_UNQUOTE(JSON_EXTRACT(_data,'$.meta.surface')) = 'admin' AND JSON_UNQUOTE(JSON_EXTRACT(_data,'$.meta.outcome')) = 'draft' AND JSON_UNQUOTE(JSON_EXTRACT(_data,'$.meta.draft_kind')) = 'blog'")return ok({data:[{total:0}]});
   const audit="SELECT _data FROM audit_events WHERE JSON_UNQUOTE(JSON_EXTRACT(_data, '$.event')) = 'agent.run' ";
   if([audit+'AND _created_at BETWEEN ? AND ?',audit+"AND _created_at <= ? AND JSON_TYPE(JSON_EXTRACT(_data, '$.meta.trace_id')) = 'STRING' ORDER BY _created_at DESC, id DESC LIMIT 12"].includes(sql.replace(/\s+/g,' ')))return ok({data:[]});
  }
  if(mode==='checkout' && sql.startsWith("SELECT id FROM therapy_sessions WHERE JSON_UNQUOTE")) {
    return ok({data:Object.values(db.therapy_sessions).filter(d=>d.order_id===body.params[0]&&d.payment_mode===body.params[1]&&d.payment_provider==='cashfree').map(d=>({id:d.id}))});
  }

  if(['customer','checkout','programme-auth'].includes(mode) && body.params?.[0]==='sample'){
   if(sql==="SELECT _data FROM contact_submissions WHERE JSON_UNQUOTE(JSON_EXTRACT(_data,'$.customer_id')) = ?")return ok({data:[]});
   if(sql==='SELECT _data FROM therapy_sessions WHERE _owner = ?')return ok({data:Object.values(db.therapy_sessions).filter(r=>r.user_id==='sample').map(r=>({_data:JSON.stringify(r)}))});
  }
  if(sql==='SELECT id, _data FROM campaign_pages ORDER BY _created_at DESC, id ASC')sql='SELECT * FROM campaign_pages';
  const match=/^SELECT \* FROM ([a-z_]+)( WHERE id = \?)?$/.exec(sql);
  if(!match||!schema.has(match[1]))return reject();
  const rows=Object.values(db[match[1]]||{}).filter(r=>!match[2]||r.id===body.params[0]);
  return ok({data:rows.map(r=>({id:r.id,_data:JSON.stringify(r)}))});
 }
 if(body.action==='collection_status'&&body.collection==='cms_pages')return ok({present:true});
 if(mode==='booking' && body.action==='booking_change' && body.collection==='appointments'){
  const result=JSON.parse(execFileSync('php',['-r',String.raw`
    require 'app/bootstrap.php';
    $in=json_decode(stream_get_contents(STDIN),true);
    try {
      $row=App\Services\AppointmentService::transition($in['settings'],$in['rows'],$in['action'],$in['data'],time());
      echo json_encode(['record'=>$row]);
    } catch (DomainException | InvalidArgumentException $error) {echo json_encode(['error'=>$error->getMessage()]);}
  `],{input:JSON.stringify({settings:db.settings.app_settings,rows:Object.values(db.appointments||{}),action:body.operation,data:body.payload}),
    env:{PATH:process.env.PATH,BAPX_TEST_MODE:'1'}}));
  if(result.error)return respond(res,409,result);
  const r=result.record;
  db.appointments??={};
  const first=db.appointments[r.id]?.status!=='confirmed'&&r.status==='confirmed';
  db.appointments[r.id]=r;
  return ok({record:r,new_confirmation:first});
 }
 if(mode==='booking' && body.action==='upsert' && ['mail_outbox','mail_queue','audit_events'].includes(body.collection)){
  const rows=db[body.collection]??={};
  return ok({record:rows[body.record.id]={...rows[body.record.id],...body.record}});
 }
 if(mode==='programme-auth'){
  if(!schema.has(body.collection))return reject();
  return require('./programme-auth.cjs').mutation({body,db,ok,reject});
 }
 if(mode==='customer'||mode==='reports'||mode==='owner-routes')return reject();
 if(mode==='checkout'&&body.action==='therapy_update'&&body.collection==='therapy_sessions'&&body.id==='example'&&['start_order','attach_order','capture'].includes(body.actionName)){
   const row=db.therapy_sessions[body.id];
   let out;
   try {
    out=JSON.parse(execFileSync('php',['-r',String.raw`require 'app/Services/TherapySessionService.php'; require 'integrations/cashfree/CashfreeClient.php'; $in=json_decode(stream_get_contents(STDIN),true);try{$result=App\Services\TherapySessionService::update($in['row'],$in['action'],$in['values'],static fn()=>true,time(),123405);echo json_encode($result);}catch(DomainException $e){echo json_encode(['error'=>$e->getMessage()]);}`],{input:JSON.stringify({row,action:body.actionName,values:body.values}),env:{PATH:process.env.PATH}}));
   } catch(e){return reject()}
   if(out.error)return respond(res,409,{error:out.error});
   db.therapy_sessions[body.id]=out;
   return ok({record:out});
 }
 writes++;
 const c=body.collection,r=body.record;
 if(!schema.has(c)||!(['navigation','handoff'].includes(mode)?['settings','audit_events']:['secrets','audit_events','campaign_pages']).includes(c)||body.action!=='upsert'||typeof r?.id!=='string')return reject();
 const old=db[c]?.[r.id];
 if(c==='settings'&&(r.id!=='app_settings'||(mode==='handoff'?!['support_whatsapp','consultation_inclusions','foundation_customers_min','booking_schedule','consultation_fees','interaction'].some(key=>Object.hasOwn(r,key)):!r.site_navigation)))return reject();
 if(['settings','secrets'].includes(c)&&body.expected_revision===undefined)return reject();
 if(body.expected_revision!==undefined) {
  const firstCreate=c==='secrets'&&r.id==='app_secrets'&&body.expected_revision==='absent'&&!old;
  if(!firstCreate&&(!old||body.expected_revision!==phpRevision(old)))return respond(res,409,{error:'stale'});
  if(c==='secrets')revisionWrites++;
 }
 db[c]??={};db[c][r.id]={...old,...r};ok({record:db[c][r.id]});
 });
}
async function start() {
 for(const dir of ['web/app','web/storage','sessions'])fs.mkdirSync(path.join(tmp,dir),{recursive:true,mode:0o700});
 if(mode==='navigation'||mode==='owner-routes'){
  const blog=path.join(web,'content/site/blog');
  fs.mkdirSync(path.join(blog,'posts'),{recursive:true,mode:0o700});
  fs.writeFileSync(path.join(blog,'categories.yaml'),'categories:\n  - slug: fixture\n    name: Sample articles\n',{mode:0o600});
 }
 fs.copyFileSync('app/bootstrap.php',path.join(web,'app/bootstrap.php'));
 for(const f of ['app/Services','app/Controllers','app/Router.php','app/routes.php','assets','views','integrations','storage/schema','config'])fs.symlinkSync(path.join(repo,f),path.join(web,f));
 if(['checkout','booking'].includes(mode)) fs.writeFileSync(path.join(web,'fake.php'),String.raw`<?php namespace App\Integrations\Cashfree;
function curl_getinfo($ch,$code) {
    if ($code !== CURLINFO_HTTP_CODE) throw new \RuntimeException('Unexpected HTTP metadata');
    return 200;
}
function curl_exec($ch) {
    $visit=dirname(__DIR__).'/fake-visit';
    $ref=is_file($visit)?trim(file_get_contents($visit)):'';
    $id='cf_'.substr(hash('sha256',$ref?$ref.':'.$ref:'example:sample'),0,32);
    $amount=$ref?250:1234.05;
    $url=\curl_getinfo($ch,CURLINFO_EFFECTIVE_URL);
    $match='https://sandbox.cashfree.com/pg/orders';
    if (!in_array($url,[$match,$match.'/'.$id,$match.'/'.$id.'/payments'],true)) {
        file_put_contents(dirname(__DIR__).'/blocked','unexpected provider URL');
        throw new \RuntimeException('Provider traffic disabled');
    }
    $state=trim(file_get_contents(dirname(__DIR__).'/fake-state'));
    file_put_contents(dirname(__DIR__).'/fake-calls',$url===$match?'C':(str_ends_with($url,'/payments')?'P':'O'),FILE_APPEND);
    if(str_ends_with($url,'/payments')) {
       return json_encode([['order_id'=>$id,'cf_payment_id'=>'987654321','payment_amount'=>$state==='wrong'?1234.04:$amount,'payment_status'=>'SUCCESS','payment_currency'=>'INR','is_captured'=>true]]);
    }
    return json_encode(['order_id'=>$id,'order_currency'=>'INR','order_amount'=>$amount,'customer_details'=>['customer_id'=>'customer_'.substr(hash('sha256',$ref?:'sample'),0,32)],'order_status'=>$state==='active'?'ACTIVE':'PAID','payment_session_id'=>'test_only_session']);
}
`);
 fs.writeFileSync(path.join(web,'fixture.php'),script,{mode:0o600});
 dbServer=http.createServer(store);dbServer.listen(0,'127.0.0.1');await once(dbServer,'listening');
 php=spawn('php',['-d','disable_functions=sodium_crypto_secretbox,sodium_crypto_secretbox_open,curl_exec,mail,fsockopen,pfsockopen,stream_socket_client','-d','allow_url_fopen=0','-d','display_errors=0','-S','127.0.0.1:0','fixture.php'],{cwd:web,env:{PATH:process.env.PATH,QA_OWNER_TOKEN:owner,QA_OWNER_ROUTES:JSON.stringify(ownerRoutes),QA_NAVIGATION:mode==='navigation'?'1':'0',QA_CHECKOUT:['checkout','booking'].includes(mode)?'1':'0',QA_CUSTOMER_TOKEN:['customer','checkout','reports','booking'].includes(mode)?customer:'',APP_URL:'https://test-site.example.test',BAPX_DB_MODE:'remote',BAPX_REMOTE_DB_URL:'http://localhost:'+dbServer.address().port+'/remotedb',BAPX_MYSQL_PASS:fixtureAuth,SECRET_STORAGE_KEY:key,ALL_PROXY:'http://127.0.0.1:1',NO_PROXY:'localhost,127.0.0.1'}});
 php.stderr.on('data',v=>logs+=v);php.stdout.on('data',v=>logs+=v);
 // PHP binds its own ephemeral port. Wait for its actual listening address before opening Chrome.
 await new Promise((resolve,reject)=>{
  const timer=setTimeout(()=>fail(),10000);
  const finish=()=>{clearTimeout(timer);php.stderr.off('data',ready);php.off('exit',fail);php.off('error',fail);};
  const fail=()=>{finish();reject(new Error('PHP fixture failed to start'));};
  function ready() {
   const address=logs.match(/http:\/\/127\.0\.0\.1:\d+/)?.[0];
   if(address){base=address;finish();resolve();}
  }
  php.stderr.on('data',ready);php.once('exit',fail);php.once('error',fail);
 });
 browser=await chromium.launch({channel:'chrome',headless:true});
}
async function viewport(width){
 reset();
 // Each viewport starts with a fresh synthetic clinic. Keep the real per-IP limit
 // active within each journey, including the competing browser.
 if(mode==='booking')fs.rmSync(path.join(web,'storage/logs/rate_limit.php'),{force:true});
 const ctx=await browser.newContext({viewport:{width,height:844},hasTouch:width<744,serviceWorkers:'block',reducedMotion:'reduce'});
 const errors=[];ctx.on('page',page=>page.on('pageerror',err=>errors.push(err.message)));
 ctx.setDefaultTimeout(18000);
 await ctx.route('**/*',r=>r.request().url().startsWith(base+'/')?r.continue():r.abort());
 const p=await ctx.newPage(),other=await ctx.newPage();
 const go=async(page,uri)=>{const r=await page.goto(base+uri,{waitUntil:'domcontentloaded'});assert.equal(r.status(),200,'page load');await page.waitForLoadState('load')};
 const cashForm='#cashfree form:has([name=cashfree_revision])',ints='/admin/integrations',campaigns='/admin/campaigns';
 const dim=async page=>{
  const dims=await page.evaluate(()=>({page:document.documentElement.scrollWidth-innerWidth,cash:document.querySelector('#cashfree')?.scrollWidth-document.querySelector('#cashfree')?.clientWidth}));
  assert.ok(dims.page<=1&&(!dims.cash||dims.cash<=1),'unexpected horizontal overflow '+JSON.stringify(dims));
 };
 const cashInputs=async page=>{
  const flags=await page.locator('#cashfree input[type=password]').evaluateAll(els=>els.map(el=>el.value===''&&!el.getAttribute('value')&&el.autocomplete==='new-password'));
  assert.equal(flags.length,4,'both credential pairs present');assert.ok(flags.every(Boolean),'credential input not write-only');safe(await page.content());safe(JSON.stringify(db));safe(logs);
 };
 const toast=async page=>page.locator('#toast-container').innerText();
 const cashSave=async page=>{
  const [res]=await Promise.all([page.waitForResponse(r=>r.url().endsWith('/admin/integrations/save')&&r.request().method()==='POST'),page.waitForEvent('load'),page.locator(cashForm+' button[type=submit]').click()]);
  assert.equal(res.status(),302);await cashInputs(page);await dim(page);return toast(page);
 };
 const pair=async (env,page=p)=>{for(const [i,key] of ['app_id','secret_key'].entries())await page.fill('[name=cashfree_'+env+'_'+key+']',material[env][i]);};
 const revision=page=>page.inputValue('[name=cashfree_revision]');
 const modeSelect=p.locator('[name=cashfree_mode]');
 if(mode==='booking'){
  await require('./consultation-booking.cjs')({tmp,browser,p,base,width,customer,owner,go,dim,db,stage:label=>{stage=width+' '+label;}});
  assert.deepEqual(errors,[]);await ctx.close();return;
 }
 if(mode==='programme-auth'){
  await require('./programme-auth.cjs').check({browser,base,width,go,dim,db,errors,stage:label=>{stage=width+' '+label;}});
  assert.equal(errors.length,0,'browser script errors');await ctx.close();return;
 }
 if(mode==='customer'){
  await require('./customer-pages.cjs')({browser,base,width,customer,go,dim,db,errors,stage:label=>{stage=width+' '+label;}});
  assert.equal(errors.length,0,'browser script errors');await ctx.close();return;
 }
 stage=width+' anonymous gate';await go(p,mode==='handoff'?'/admin/settings':ints);assert.equal(new URL(p.url()).pathname,'/login');
 await ctx.addCookies([{name:'owner_fixture',value:owner,url:base}]);
 if(mode==='handoff'){
  await require('./support-contacts.cjs')({browser,p,base,owner,width,go,dim,db,errors,writes:()=>writes,stage:label=>{stage=width+' '+label;}});
 }else if(mode==='owner-routes'){
  await require('./owner-routes.cjs')({p,base,width,go,dim,db,ownerRoutes,stage:label=>{stage=width+' '+label;}});
  assert.equal(writes,0,'owner GETs must never write');
 }else if(mode==='navigation'){
  await require('./site-navigation.cjs')({browser,ctx,p,base,width,go,dim,db,errors,writes:()=>writes,stage:label=>{stage=width+' '+label;}});
 }else if(mode!=='campaign'){
 const savedStatus=async(live,sandbox,real)=>{
  const box=p.locator('#cashfree .cashfree-status');
  assert.deepEqual(await box.locator('strong').allTextContents().then(xs=>xs.map(x=>x.trim())),[
   real?'Live checkout selected':'Sandbox selected',
   'Live credentials '+(live?'saved':'not configured'),
   'Sandbox credentials '+(sandbox?'saved':'not configured')
  ]);
  assert.equal(await box.getByText('Live Cashfree payments are off.').count(),real?0:1);
  assert.equal(await box.locator('form').count(),Number(live)+Number(sandbox));
  assert.equal(await p.locator('#cashfree input[placeholder="••••••••"]').count(),2*(Number(live)+Number(sandbox)));
  assert.equal(await p.locator('#cashfree input[placeholder="Not configured"]').count(),4-2*(Number(live)+Number(sandbox)));
  for(const input of await p.locator('.owner-focus input[type=password]').all()){
   assert.equal(await input.inputValue(),'');
   assert.ok(['Not configured','••••••••'].includes(await input.getAttribute('placeholder')));
   assert.equal(await input.getAttribute('value'),null);
  }
  await dim(p);
 };
 stage=width+' return to the active connection on server validation';
 await go(p,ints+'#google-reporting');
 const reporting=p.locator('[name=google_reporting_property]');
 await reporting.fill('0'); // Numeric input is valid HTML, but zero is not a GA4 property.
 const beforeRejectedSave=writes;
 await Promise.all([p.waitForEvent('load'),p.locator('[data-owner-shared] button.btn-primary').click()]);
 assert.equal(new URL(p.url()).hash,'#google-reporting');
 assert.ok(await reporting.isVisible());
 assert.match(await toast(p),/GA4 reporting property/);
 assert.equal(writes,beforeRejectedSave);
 assert.ok(!db.secrets);
 stage=width+' Cashfree default';await go(p,ints);await cashInputs(p);await dim(p);assert.equal(await revision(p),'new');assert.equal(await modeSelect.inputValue(),'test');
 assert.equal(await p.locator('#cashfree .cashfree-check button').count(),0);
 await savedStatus(false,false,false);
 const bookingSettings=p.locator('#cashfree a[href="/admin/settings#consultation-catalogue"]');
 assert.equal(await bookingSettings.innerText(),'Consultation fees');
 assert.equal(await p.locator('#cashfree a[href="/admin/campaigns"]').count(),1);
 db.settings.app_settings.module_campaigns='0';
 await p.reload();
 assert.equal(await p.locator('#cashfree a[href="/admin/campaigns"]').count(),0);
 assert.ok(await bookingSettings.isVisible());
 assert.equal(await p.locator('#cashfree a[href="/admin/settings#site-modules"]').count(),1);
 db.settings.app_settings.module_campaigns='1';
 await p.reload();
 stage=width+' native payment feedback';
 const native=await browser.newContext({viewport:{width,height:844},javaScriptEnabled:false,serviceWorkers:'block',reducedMotion:'reduce'});
 await native.route('**/*',r=>r.request().url().startsWith(base+'/')?r.continue():r.abort());
 await native.addCookies([{name:'owner_fixture',value:owner,url:base}]);
 const plain=await native.newPage();
 await go(plain,ints);
 await plain.fill('[name=cashfree_live_app_id]',material.live[0]);
 await Promise.all([plain.waitForEvent('load'),plain.locator(cashForm+' button[type=submit]').click()]);
 assert.equal(plain.url(),base+ints+'#cashfree');
 const failure=plain.locator('#cashfree [role=alert].flash');
 assert.match(await failure.innerText(),/both|pair/i);
 await plain.waitForFunction(()=>{const r=document.querySelector('#cashfree .flash').getBoundingClientRect();return r.top>=0&&r.bottom<=innerHeight});
 await cashInputs(plain);
 await Promise.all([plain.waitForEvent('load'),plain.getByRole('button',{name:'Check private storage'}).click()]);
 assert.match(await plain.locator('#cashfree [role=status].flash').innerText(),/passed the encryption/i);
 assert.ok(!db.secrets);await native.close();
 stage=width+' private storage preflight';
 await Promise.all([p.waitForEvent('load'),p.getByRole('button',{name:'Check private storage'}).click()]);
 assert.match(await toast(p),/passed the encryption and read-back check/);
 assert.equal(await revision(p),'new');assert.ok(!db.secrets);
 stage=width+' partial pair rejected';await p.fill('[name=cashfree_test_app_id]',material.test[0]);assert.match(await cashSave(p),/both|pair/i);assert.ok(!db.secrets);
 stage=width+' invalid sandbox origin';await pair('test');await p.fill('[name=cashfree_test_origin]','https://example.test/settings');assert.match(await cashSave(p),/origin/i);assert.ok(!db.secrets);
 stage=width+' first write';await go(other,ints);await pair('test');await p.fill('[name=cashfree_test_origin]','https://staging.example.test');assert.match(await cashSave(p),/settings saved/i);await p.reload();await cashInputs(p);
 await savedStatus(false,true,false);
 assert.match(await p.locator('#cashfree legend').first().innerText(),/saved/i);assert.equal(await p.inputValue('[name=cashfree_test_origin]'),'https://staging.example.test');
 const first=await revision(p);assert.match(first,/^[a-f0-9]{64}$/);assert.ok(db.secrets.app_secrets.ciphertext);
 stage=width+' stale first write';await other.fill('[name=cashfree_test_origin]','https://stale.example.test');assert.match(await cashSave(other),/changed|reload/i);assert.equal(await revision(other),first);
 stage=width+' live requires saved pair';await modeSelect.selectOption('live');assert.match(await cashSave(p),/live credentials/i);assert.equal(await modeSelect.inputValue(),'test');
 stage=width+' live requires opt-in';await pair('live');await modeSelect.selectOption('live');assert.match(await cashSave(p),/confirm/i);assert.equal(await revision(p),first);
 stage=width+' simulate explicit toggle with synthetic pairs';await pair('live');await modeSelect.selectOption('live');await p.check('[name=confirm_live]');assert.match(await cashSave(p),/settings saved/i);assert.equal(await modeSelect.inputValue(),'live');assert.equal(await p.locator('#cashfree .cashfree-check button').count(),2);
 await savedStatus(true,true,true);
 stage=width+' switch back to sandbox and retain both';await modeSelect.selectOption('test');assert.match(await cashSave(p),/settings saved/i);assert.equal(await modeSelect.inputValue(),'test');const latest=await revision(p);
 await p.reload();await cashInputs(p);assert.equal(await p.locator('#cashfree .cashfree-check button').count(),2);assert.equal(await p.locator('[name=confirm_live]').isChecked(),false);
 await savedStatus(true,true,false);
 stage=width+' stale existing update';await pair('test',other);assert.match(await cashSave(other),/changed|reload/i);assert.equal(await revision(other),latest);
 stage=width+' verify no gateway traffic and safe failure';await Promise.all([p.waitForEvent('load'),p.getByRole('button',{name:'Check saved sandbox connection'}).click()]);assert.match(await toast(p),/could not confirm|unavailable/i);assert.equal(await revision(p),latest);await cashInputs(p);
 await p.reload();
 assert.match(await p.locator('#cashfree .connection-result').innerText(), /Connection not confirmed/);
 assert.match(await p.locator('#cashfree .cashfree-state').first().innerText(), /Not checked/);
 assert.equal(await p.locator('#cashfree time').count(),1);
 assert.match(await cashSave(p),/settings saved/i);
 assert.equal(await p.locator('#cashfree .connection-result').count(),0);
 const refreshed=await revision(p);
 assert.notEqual(refreshed,latest);
 const privateDir=fs.readdirSync(tmp).find(name=>name.startsWith('.bapxcms-payments-'));assert.ok(privateDir);const keyfile=path.join(tmp,privateDir,'settings.key');
 assert.equal(fs.statSync(keyfile).mode&0o077,0);
 stage=width+' missing key fails closed';fs.renameSync(keyfile,keyfile+'.hold');try{await p.reload();assert.equal(await p.locator('#cashfree form, #cashfree .cashfree-status').count(),0);assert.match(await p.locator('#cashfree [role=alert]').innerText(),/unavailable/i);safe(await p.content());}finally{fs.renameSync(keyfile+'.hold',keyfile);}
 await p.reload();assert.equal(await revision(p),refreshed);
 await require('./owner-integration-setup.cjs')({p,other,go,dim,width,base,db,token:material.test[1],safe,stage:label=>{stage=width+' '+label;},browser});
 console.log(width,'PASS write-only credentials, invalid pair/origin, explicit activation, sandbox restore, stale saves, blocked probe, missing key');
 }
 if(!['cash','navigation','owner-routes','handoff'].includes(mode)){
 stage=width+' consultation currencies';
 const fees = [
  {id:'initial',title:'Initial visit',amount_minor:50000,currency:'INR',status:'published'},
  {id:'follow',title:'Follow-up',amount_minor:123405,currency:'EUR',status:'published'},
  {id:'draft',title:'Private draft',amount_minor:350,currency:'GBP',status:'draft'}
 ].map((row,i)=>({...row,display_order:i,min_minutes:30,max_minutes:30,description:'',inclusions:[]}));
 db.settings.app_settings.consultation_fees=fees;
 const beforeFees=writes;
 await go(p,'/admin/settings#consultation-catalogue');await dim(p);
 assert.deepEqual((await p.locator('.fee-editor summary').allTextContents()).slice(0,3),[
  'Initial visit · INR 500 · Published','Follow-up · EUR 1,234.05 · Published','Private draft · GBP 3.50 · Draft'
 ]);
 assert.equal(await p.inputValue('#fee-amount-follow'),'1234.05');
 const visitor=await browser.newPage({viewport:{width,height:844},serviceWorkers:'block',reducedMotion:'reduce',javaScriptEnabled:false});
 await visitor.route('**/*',r=>r.request().url().startsWith(base+'/')?r.continue():r.abort());
 await go(visitor,'/contact#consultation-fees');await dim(visitor);
 const cards=visitor.locator('.consultation-fee');
 assert.deepEqual(await cards.locator('.consultation-fee__price').allInnerTexts(),['INR 500','EUR 1,234.05']);
 assert.ok(await cards.locator('.consultation-fee__price').evaluateAll(prices=>prices.every(el=>{
  const rect=el.getBoundingClientRect();
  return rect.width>0 && rect.left>=0 && rect.right<=innerWidth+1 && el.scrollWidth<=el.clientWidth+1;
 })));
 for(const [index,price] of ['INR 500','EUR 1,234.05'].entries()){
  const expected=base+'/contact?fee='+fees[index].id+'#contact-form';
  await Promise.all([visitor.waitForURL(expected),cards.nth(index).locator('a').press('Enter')]);
  assert.equal(await visitor.locator('.consultation-selection p').innerText(),fees[index].title+' · 30 minutes · '+price);
  assert.ok(await visitor.locator('.consultation-selection__price').evaluate(el=>el.getClientRects().length===1));
  await dim(visitor);
 }
 await visitor.close();assert.equal(writes,beforeFees);
 delete db.settings.app_settings.consultation_fees;
 console.log(width,'PASS owner and public currency codes, decimal price, draft isolation and native fee selection');
 stage=width+' campaign default';await go(p,campaigns);await dim(p);
 let slug='demo-'+width;
 const edit=page=>page.locator('tr').filter({hasText:slug}).locator('.edit-item').click();
 const toggle=p.locator('#campaign-payment-enabled'),fee=p.locator('#campaign-payment-fee'),saveButton=p.locator('#save-btn');
 const submit=async(page=p,expected=200)=>{
   const [response]=await Promise.all([page.waitForResponse(r=>r.url().endsWith('/admin/campaign_pages/save')),page.locator('#save-btn').click()]);
   assert.equal(response.status(),expected);
   if(expected===200)await page.waitForFunction(()=>document.querySelector('#resource-id')?.value===''&&document.querySelector('#field-title')?.value==='');
   else await page.locator('#campaign-save-error').waitFor({state:'visible'});
 };
 const record=()=>Object.values(db.campaign_pages||{}).find(r=>r.slug===slug);
 assert.equal(await toggle.isChecked(),false);assert.equal(await fee.isVisible(),false);assert.equal(await fee.isDisabled(),true);
 await p.fill('#field-title','Trial programme '+width);await p.fill('#field-slug',slug);await p.selectOption('#field-status','published');
 await toggle.focus();await p.keyboard.press('Space');assert.ok(await fee.isVisible());await saveButton.click();
 assert.ok(await fee.evaluate(el=>el===document.activeElement));
 stage=width+' price invalid';for(const bad of ['0','0.99','-1','1e2','1.023','1000000','1,234']){await fee.fill(bad);assert.ok(await fee.evaluate(el=>!el.checkValidity()));}
 assert.match(await p.locator('#campaign-payment-range').innerText(),/INR 1 to INR 999999\.99/);
 for (const bad of ['1,234','0.99']) {
  await fee.fill(bad);
  const [status,error]=await p.evaluate(async()=>{
   const form=document.getElementById('resource-form');
   const res=await fetch(form.action,{method:'POST',headers:{Accept:'application/json'},body:new FormData(form)});
   return [res.status,(await res.json()).error];
  });
  assert.equal(status,422);assert.equal(record(),undefined);
  if(bad==='0.99')assert.match(error,/INR 1 and INR 999,999\.99/);
 }
 stage=width+' price save';await fee.fill('1234.05');await p.locator('#campaign-form-preview summary').click();assert.match(await p.locator('#campaign-payment-preview').innerText(),/Programme fee INR 1234\.05/);await submit();await p.reload();
 assert.equal(await p.locator('#record-list').getByText('INR 1,234.05',{exact:true}).count(),1);await edit(p);assert.equal(record().payment_fee_paise,123405);assert.ok(await toggle.isChecked());assert.equal(await fee.inputValue(),'1234.05');
 await p.getByRole('button',{name:'Clear',exact:true}).click();await fee.waitFor({state:'hidden'});assert.equal(await toggle.isChecked(),false);await edit(p);
 await go(other,campaigns);await edit(other);
 stage=width+' public price';const guest=await browser.newPage({viewport:{width,height:844},serviceWorkers:'block',reducedMotion:'reduce'});
 await guest.route('**/*',r=>r.request().url().startsWith(base+'/')?r.continue():r.abort());
 guest.on('pageerror',err=>errors.push(err.message));await go(guest,'/campaigns/'+slug);await dim(guest);assert.match(await guest.locator('.campaign-hero').innerText(),/INR 1,234\.05/);assert.match(await guest.locator('.campaign-enquiry__card').innerText(),/after approval/i);
 stage=width+' disable and reload';await toggle.uncheck();await submit();await p.reload();await edit(p);assert.ok(await p.locator('#record-list').getByText('Off',{exact:true}).count());assert.equal(record().payment_enabled,false);assert.equal(record().payment_fee_paise,0);assert.equal(await fee.isVisible(),false);assert.equal(await toggle.isChecked(),false);
 await guest.reload();assert.doesNotMatch(await guest.locator('.campaign-page').innerText(),/pay online|INR 1,234\.05|after approval/i);
 await guest.close();
 stage=width+' campaign conflict';await other.fill('#campaign-payment-fee','999.01');await submit(other,409);assert.equal(record().payment_enabled,false);assert.equal(record().payment_fee_paise,0);assert.match(await other.locator('#campaign-save-error').innerText(),/changed|reload/i);
 console.log(width,'PASS programme off/on, keyboard and decimal validation, save/reload, preview, public price, disable, stale conflict');
 {
 slug='details-'+width;
 await go(p,campaigns);
 const rows=p.locator('#campaign-detail-list > li');
 const details=()=>p.locator('#resource-form').evaluate(f=>new FormData(f).get('detail_sections'));
 const saveUrl='/admin/campaign_pages/save';
 const preview=async(page=p,expected=200)=>{
   const before=JSON.stringify(db),beforeWrites=writes;
   const [response]=await Promise.all([page.waitForResponse(r=>r.url().endsWith(saveUrl)),page.locator('#campaign-preview-details').click()]);
   const result=await response.json();
   assert.equal(response.status(),expected);
   assert.equal(writes,beforeWrites,'preview attempted to write');
   assert.ok(JSON.stringify(db)===before,'preview changed a collection');
   if(expected!==200) {await page.locator('#campaign-details-error').waitFor({state:'visible'}); assert.ok(typeof result.error==='string');return result.error}
   await page.locator('#campaign-details-preview').waitFor({state:'visible'});
   assert.ok(typeof result.html==='string');assert.doesNotMatch(result.html,/<(?:script|iframe|form)\b|onerror=/i);
   await dim(page);return result.html;
 };
 const add=type=>p.locator('[data-detail-add='+type+']').click();
 await p.fill('#field-title','Trial programme '+width);await p.fill('#field-slug',slug);
 await p.fill('#field-body','Original **body**');
 stage=width+' new record preview with no write';assert.match(await preview(),/<strong>body<\/strong>/);assert.equal(record(),undefined);
 await add('faq');
 await p.locator('#campaign-payment-enabled').check();
 await p.fill('#campaign-payment-fee','234.05');
 await p.locator('#campaign-field-add').click();
 await p.locator('#campaign-field-rows [data-label]').fill('What is your goal?');
 stage=width+' incomplete draft';await submit();await edit(p);
 assert.equal(record().status,'draft');assert.equal(record().detail_sections.length,1);assert.match(record().detail_sections[0].id,/^[a-f0-9]{16}$/);
 assert.equal(await details(),null);
 const stable=record().detail_sections[0].id;
 await p.selectOption('#field-status','published');
 stage=width+' reject empty FAQ';assert.match(await preview(p,422),/required|question|text|section|body/i);
 await rows.first().locator('[data-detail-heading]').fill('How can I prepare?');
 await rows.first().locator('[data-detail-body]').fill('Bring **a notebook**');
 await add('rich_text');await rows.last().locator('[data-detail-heading]').fill('Before you arrive');
 await rows.last().locator('[data-detail-body]').fill('Use the **main entrance**.');
 await rows.last().locator('[data-detail-move="-1"]').press('Enter');
 await add('rich_text');await rows.last().locator('[data-detail-body]').fill('Hidden fixture note');await rows.last().locator('[data-detail-visible]').uncheck();
 stage=width+' existing preview cap';await p.fill('#field-body','x'.repeat(12000));assert.match(await preview(p,422),/12000/);
 await p.fill('#field-body','Original **body**');
 stage=width+' publish preview';const html=await preview();assert.match(html,/main entrance/);assert.match(html,/notebook/);assert.doesNotMatch(html,/Hidden fixture note/);assert.ok(html.indexOf('main entrance')<html.indexOf('notebook'));assert.equal(record().status,'draft');
 await p.locator('#campaign-details-preview summary').press('Enter');assert.match(await p.locator('#campaign-details-preview').innerText(),/a notebook/);
 await go(other,campaigns);await edit(other);
 stage=width+' publish';await submit();await edit(p);assert.equal(record().status,'published');assert.equal(record().detail_sections.length,3);
 assert.equal(record().detail_sections[1].id,stable);assert.equal(record().detail_sections[2].visible,false);assert.equal(record().payment_fee_paise,23405);assert.equal(record().form_fields[0].label,'What is your goal?');
 stage=width+' stale preview';assert.match(await preview(other,409),/changed|reload/i);
 stage=width+' omitted sections preserve';const before=JSON.stringify(record().detail_sections);await p.fill('#field-title','Updated title '+width);assert.equal(await details(),null);await submit();await edit(p);assert.equal(JSON.stringify(record().detail_sections),before);
 stage=width+' public view';const guest=await browser.newPage({viewport:{width,height:844},serviceWorkers:'block',reducedMotion:'reduce'});
 await guest.route('**/*',r=>r.request().url().startsWith(base+'/')?r.continue():r.abort());
 guest.on('pageerror',err=>errors.push(err.message));await go(guest,'/campaigns/'+slug);await dim(guest);
 const content=guest.locator('.campaign-page__body');await content.locator('summary').press('Enter');assert.match(await content.innerText(),/notebook/);assert.doesNotMatch(await guest.content(),/Hidden fixture note/);assert.match(await guest.locator('.campaign-hero').innerText(),/234.05/);
 assert.match(await guest.locator('.campaign-enquiry__card').innerText(),/What is your goal/);
 stage=width+' explicit clear';for(let i=0;i<3;i++)await rows.first().locator('[data-detail-remove]').click();assert.equal(await details(),'[]');await submit();assert.deepEqual(record().detail_sections,[]);await guest.reload();assert.equal(await content.locator('.cms-section').count(),0);assert.match(await content.innerText(),/Original body/);await guest.close();
 console.log(width,'PASS isolated real preview + save + publish + stale + omission + clear, 0 writes for 5 previews');
 }
 }
 assert.equal(errors.length,0,'browser script errors');safe(JSON.stringify(db));await ctx.close();
}
(async()=>{
 try{
  await start();
  if(mode==='reports'){
   reset();
   await require('./owner-report-routes.cjs')({base,browser,db,owner,customer});
  }else for(const width of (mode==='owner-routes' ? [1440,375,390] : [375,390,1440])){
   if(mode==='checkout'){
    reset();
    await require('./cashfree-lifecycle.cjs')({width,tmp,base,owner,customer,browser,db,setStage:label=>{stage=label}});
   } else await viewport(width);
  }
  assert.equal(unexpected,0,'unhandled remoteDB calls');
  if(['reports','navigation','owner-routes','handoff','customer','checkout','programme-auth','booking'].includes(mode))assert.ok(!fs.existsSync(path.join(tmp,'blocked')),'unexpected external operation requested');
  else if(mode!=='campaign'){assert.ok(revisionWrites>=6);assert.equal(fs.readFileSync(path.join(tmp,'blocked'),'utf8'),'probe\n'.repeat(3),'unexpected external operation requested');}
  safe(logs);assert.ok(!/PHP (Warning|Fatal|Parse error)|\[unhandled\]/.test(logs),'PHP warning or error');
  console.log('PASS isolated real Router, no PHP/JS errors, no external provider request completed');
 }catch(err){let report=String(err.stack).slice(0,650);for(const v of samples)report=report.replaceAll(v,'[redacted]');console.error('FAIL',stage,report);if(/PHP (Warning|Fatal|Parse error)|\[unhandled\]/.test(logs))console.error(logs.split('\n').filter(x=>/PHP (Warning|Fatal|Parse error)|\[unhandled\]/.test(x)).slice(-2).map(x=>x.replace(/:.+?in /,' in ')));process.exitCode=1}
 finally{if(browser)await browser.close();if(php){php.kill();if(php.exitCode===null)await once(php,'exit')}if(dbServer)dbServer.close();fs.rmSync(tmp,{force:true,recursive:true});}
})();

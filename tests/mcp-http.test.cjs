// A real non-browser client and PHP router, with one disposable read-only remoteDB endpoint.
const {test} = require('node:test');
const assert = require('node:assert/strict');
const {once} = require('node:events');
const {randomBytes,createHash} = require('node:crypto');
const {spawn} = require('node:child_process');
const {createServer} = require('node:http');
const fs = require('node:fs/promises');
const path = require('node:path');
const {tmpdir} = require('node:os');

test('MCP clients negotiate both read protocols and recheck each grant against the configured store', async t => {
    const root = path.resolve(__dirname,'..');
    const dir = await fs.mkdtemp(path.join(tmpdir(),'bapx-mcp-'));
    t.after(() => fs.rm(dir,{recursive:true,force:true}));
    const random = n => randomBytes(n).toString('hex');
    const password = random(32), id = random(16), token = 'nebo_mcp_' + id + '.' + random(32);
    const grant = {id, scope:'published-clinic:read', status:'active',
        token_digest:createHash('sha256').update(token).digest('hex'), expires_at:new Date(Date.now()+600000).toISOString().replace(/\.\d+Z$/,'Z')};
    const fee = {id:'intro', title:'Introduction', status:'published', currency:'INR', amount_minor:12345, min_minutes:30, max_minutes:45, inclusions:[]};
    const programme = {id:'coaching',slug:'coaching',title:'Team coaching',status:'published',payment_enabled:true,payment_fee_paise:2150};
    const settings = {id:'app_settings', module_campaigns:'1', module_blog:'0',
        consultation_fees:[fee,{...fee,id:'draft',status:'draft',title:'Private fee'}]};
    let unavailable = false, unexpected = 0;
    const db = createServer(async (req,res) => {
        let raw = '';
        for await (const chunk of req) raw += chunk;
        const body = JSON.parse(raw);
        const send = row => res.end(JSON.stringify({success:true,data:[{id:row.id,_data:JSON.stringify(row)}]}));
        if (req.method==='POST' && req.url==='/remotedb' && !body.action && body.password===password) {
            if (body.query==='SELECT * FROM mcp_grants WHERE id = ?' && body.params?.[0]===id) {
                if (unavailable) return res.writeHead(503).end();
                return send(grant);
            }
            if (body.query==='SELECT * FROM campaign_pages') return send(programme);
            if (body.query==='SELECT * FROM settings' || (body.query==='SELECT * FROM settings WHERE id = ?' && body.params?.[0]===settings.id)) return send(settings);
        }
        unexpected++;
        res.writeHead(422).end();
    });
    db.listen(0,'127.0.0.1');
    await once(db,'listening');
    t.after(() => db.close());
    // The temporary root excludes the installation .env, private keys and rate-limit files.
    await fs.mkdir(path.join(dir,'app'));
    await fs.copyFile(path.join(root,'app/bootstrap.php'),path.join(dir,'app/bootstrap.php'));
    for (const file of ['app/Router.php','app/routes.php','app/Services','app/Controllers','storage/schema','config','views','content/ai-assistants.md']) {
        await fs.mkdir(path.dirname(path.join(dir,file)),{recursive:true});
        await fs.symlink(path.join(root,file),path.join(dir,file));
    }
    await fs.writeFile(path.join(dir,'router.php'),String.raw`<?php
if (PHP_SAPI!=='cli-server'||$_SERVER['REMOTE_ADDR']!=='127.0.0.1'||
    !in_array($_SERVER['REQUEST_URI'],['/mcp','/ai-assistants.txt','/api/v1/public/consultation-fees'],true)) exit;
require __DIR__.'/app/bootstrap.php';
(new App\Router(require app_path('app/routes.php')))->dispatch($_SERVER['REQUEST_METHOD'],$_SERVER['REQUEST_URI']);
`);
    const site = 'https://practice.example.test';
    // Detect readiness via the actual route. PHP releases and startup warnings
    // differ in how they report a port and split stderr into chunks.
    const listener = createServer();
    listener.listen(0,'127.0.0.1');
    await once(listener,'listening');
    const address = '127.0.0.1:'+listener.address().port;
    const base = 'http://'+address;
    await new Promise(resolve=>listener.close(resolve));
    // PHP 8.2 on hosted runners loads a tracing extension incompatible with JIT.
    // Disable JIT for this server only, keeping all warning assertions active.
    const php = spawn('php',['-d','opcache.jit=off','-d','opcache.jit_buffer_size=0','-d','display_errors=0','-d','session.save_path='+dir,'-S',address,'router.php'],{
        cwd:dir, env:{PATH:process.env.PATH, APP_URL:site, BAPX_DB_MODE:'remote', BAPX_MYSQL_PASS:password,
            BAPX_REMOTE_DB_URL:'http://localhost:'+db.address().port+'/remotedb', BAPX_MYSQL_HOST:'127.0.0.1', BAPX_MYSQL_PORT:'1',
            ALL_PROXY:'http://127.0.0.1:1', NO_PROXY:'localhost,127.0.0.1'}
    });
    t.after(async () => {
        if (php.exitCode===null && php.signalCode===null) {
            const exit = once(php,'exit');
            php.kill();
            await exit;
        }
    });
    let log = '';
    php.stderr.on('data',buf=>{log+=buf;});
    const legacy = '2025-11-25', current = '2026-07-28';
    const clientInfo = {name:'Isolated HTTP client',version:'1.0'};
    const headers = {Authorization:'Bearer '+token, 'Content-Type':'application/json', Accept:'application/json, text/event-stream'};
    const request = async (msg,extra={},status=200) => {
        const response = await fetch(base+'/mcp',{method:'POST',headers:{...headers,...extra},redirect:'error',body:JSON.stringify(msg)});
        const text = await response.text();
        assert.equal(response.status,status,msg.method);
        assert.match(response.headers.get('cache-control'),/no-store/);
        assert.equal(response.headers.get('set-cookie'),null);
        assert.equal(response.headers.get('mcp-session-id'),null);
        assert.ok(!text.includes(token) && !text.includes(grant.token_digest) && !text.includes('Private fee'));
        if (status===202) return assert.equal(text,'');
        const body = JSON.parse(text);
        assert.equal(body.jsonrpc,'2.0');
        if (status!==200) return body.error;
        assert.equal(body.id,msg.id);
        return body.result;
    };
    const init = {jsonrpc:'2.0',id:0,method:'initialize',params:{protocolVersion:legacy,clientInfo,capabilities:{}}};
    const version = {'MCP-Protocol-Version':legacy};
    const list = {jsonrpc:'2.0',id:'list',method:'tools/list'};
    const call = {jsonrpc:'2.0',id:2,method:'tools/call',params:{name:'published_consultation_fees',arguments:{}}};
    const modern = (msg,extra={},status=200) => request({...msg,params:{...msg.params,_meta:{
        'io.modelcontextprotocol/protocolVersion':current,'io.modelcontextprotocol/clientInfo':clientInfo,
        'io.modelcontextprotocol/clientCapabilities':{}}}}, {'MCP-Protocol-Version':current,'Mcp-Method':msg.method,
        ...(msg.params?.name?{'Mcp-Name':msg.params.name}:{}),...extra},status);
    let get;
    for (let attempt=0; attempt<80; attempt++) {
        assert.equal(php.exitCode,null,'PHP loopback fixture exited before serving MCP');
        try {
            get=await fetch(base+'/mcp',{redirect:'error',signal:AbortSignal.timeout(3000)});
            break;
        } catch (error) {
            if (error.cause?.code!=='ECONNREFUSED') throw error;
            await new Promise(resolve=>setTimeout(resolve,50));
        }
    }
    assert.ok(get,'PHP loopback fixture did not serve the MCP route');
    assert.equal(get.status,405);
    assert.equal(get.headers.get('allow'),'POST');
    await request(init,{Authorization:'',Cookie:'PHPSESSID=pretend-owner'},401);
    await request(init,{Authorization:'Bearer nebo_mcp_'+id+'.'+random(32)},401);
    await request(init,{Origin:'https://other.example.test'},403);
    const hello = await request(init);
    assert.equal(hello.protocolVersion,legacy);
    assert.deepEqual(hello.capabilities,{tools:{}});
    assert.equal(hello.serverInfo.name,'bapXcms');
    await request({jsonrpc:'2.0',method:'notifications/initialized'},version,202);
    assert.deepEqual(await request({...list,method:'ping'},version),{});
    const legacyList = await request(list,version);
    const discovery = await modern({...list,method:'server/discover'});
    assert.deepEqual(discovery.supportedVersions,[current,legacy]);
    assert.equal(discovery.resultType,'complete');
    const currentList = await modern(list);
    assert.deepEqual(legacyList,{tools:currentList.tools});
    assert.ok(legacyList.tools.every(tool=>tool.annotations.readOnlyHint && !tool.annotations.destructiveHint));
    assert.ok(legacyList.tools.some(tool=>tool.name==='published_programmes'));
    const formCall = {...call,params:{name:'published_programme_form',arguments:{slug:'coaching'}}};
    const handoff = await request(formCall,version);
    assert.equal(handoff.structuredContent.url,'/campaigns/coaching#campaign-enquiry');
    assert.equal(handoff.structuredContent.programme_fee_paise,2150);
    assert.deepEqual(handoff.structuredContent,(await modern(formCall)).structuredContent);
    const result = await request(call,version);
    assert.equal(result.isError,false);
    assert.deepEqual(result.structuredContent,(await modern(call)).structuredContent);
    assert.deepEqual(result.structuredContent.fees.map(row=>row.amount_minor),[12345]);
    const publicRead = await fetch(base+'/api/v1/public/consultation-fees');
    assert.equal(publicRead.status,200);
    assert.deepEqual(result.structuredContent,await publicRead.json());
    const guide = await (await fetch(base+'/ai-assistants.txt')).text();
    for (const text of [legacy,current,site+'/mcp','notifications/initialized','server/discover']) assert.ok(guide.includes(text),text);
    await request({...init,params:{...init.params,capabilities:[]}}, {},400);
    await request({...init,params:{...init.params,protocolVersion:current}},version,400);
    await request({jsonrpc:'2.0',method:'notifications/initialized',id:null},version,400);
    await request({...list,method:'notifications/initialized'},version,400);
    await request({...list,params:null},version,400);
    await request(list,{},400);
    await request(list,{'MCP-Protocol-Version':current},400);
    await modern(call,version,400);
    await modern(call,{'Mcp-Name':'wrong'},400);
    await request(call,{...version,'Mcp-Method':'tools/list'},400);
    await request(call,{...version,'Mcp-Name':'other'},400);
    for (const name of ['owner_dashboard_summary','clinic_context','submit_booking']) {
        await request({...call,params:{name}},version,400);
    }
    settings.module_campaigns='0';
    assert.ok(!(await request(list,version)).tools.some(tool=>tool.name==='published_programmes'));
    await request({...call,params:{name:'published_programmes'}},version,400);
    grant.scope='owner';
    await request(call,version,401);
    grant.scope='published-clinic:read';
    grant.status='revoked';
    await request(call,version,401);
    await modern(call,{},401);
    unavailable=true;
    await request(init,{},503);
    assert.equal(unexpected,0,'No writes or unreviewed reads');
    assert.doesNotMatch(log,/PHP (Warning|Fatal|Parse error)|\[unhandled\]/);
});

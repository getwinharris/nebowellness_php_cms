/**
 * A deliberately small remoteDB protocol fixture, not a SQL emulator or
 * production database. It runs only on loopback and a disposable JSON file.
 * Unsupported operations fail, rather than silently returning empty success.
 */
const {test}=require('node:test');
const assert=require('node:assert/strict');
const {spawn}=require('node:child_process');
const {mkdir,copyFile,symlink,mkdtemp,rm,readFile,writeFile,rename}=require('node:fs/promises');
const http=require('node:http'),path=require('node:path'),os=require('node:os');
const root=path.resolve(__dirname,'..');
const token='remote-contract-fixture-only';
const schemaNames=new Set(['page_metrics','ai_model_state','secrets','settings','users','cms_pages','agent_sessions','campaign_pages','consultants','media_files']);
const wireRow=row=>({id:row.id,_data:JSON.stringify(row)});
function php(code,args=[],env={},cwd=root){
    return new Promise((resolve,reject)=>{
        const proc=spawn('php',['-r','require "app/bootstrap.php"; '+code,...args],{
            cwd,env:{...process.env,BAPX_TEST_MODE:'0',BAPX_DB_MODE:'remote',APP_URL:'http://fixture-client.test',
                BAPX_MYSQL_HOST:'127.0.0.1',BAPX_MYSQL_PORT:'1',BAPX_MYSQL_DB:'unused_fixture',
                BAPX_MYSQL_USER:'unused_fixture',BAPX_MYSQL_PASS:token,...env},stdio:['ignore','pipe','pipe']});
        let out='',err='';proc.stdout.on('data',v=>out+=v);proc.stderr.on('data',v=>err+=v);
        proc.once('error',reject);proc.once('close',status=>{
            if(status!==0)return reject(Error('PHP contract fixture failed: '+err.slice(0,700)));
            try{resolve(JSON.parse(out));}catch(error){reject(error);}
        });
    });
}
test('existing remoteDB client reads and patches canonical collections without a database server',async()=>{
    const dir=await mkdtemp(path.join(os.tmpdir(),'bapxcms-remote-contract-'));
    const file=path.join(dir,'collections.json');
    let server,mode='normal',pending=Promise.resolve();
    const requests=[];
    // Keep the fixture implementation in one serialized JSON transaction. The
    // application domain transition and revision algorithm remain PHP source.
    try{
        const legacyId='a'.repeat(32),freshId='b'.repeat(32),now=new Date().toISOString().replace(/\.\d+Z$/,'Z');
        const legacy={id:legacyId,schema_version:1,surface:'support',actor_type:'signed_in',customer_email:'legacy@example.test',events:[],created_at:now,updated_at:now};
        await writeFile(file,JSON.stringify({page_metrics:{},ai_model_state:{},secrets:{},settings:{app_settings:{id:'app_settings',fixture_keep:'preserved',module_blog:'1'}},users:{fixture:{id:'fixture',role:'customer'}},agent_sessions:{[legacyId]:legacy}}),{mode:0o600});
        server=http.createServer(async(req,res)=>{
            let raw='';
            for await(const chunk of req){raw+=chunk;if(raw.length>262144){res.writeHead(413);res.end();return;}}
            const respond=(code,value)=>{
                res.writeHead(code,{'Content-Type':'application/json','Cache-Control':'no-store'});
                res.end(JSON.stringify(value));
            };
            let body;
            try{body=JSON.parse(raw);}catch{respond(400,{error:'invalid JSON'});return;}
            if(req.method!=='POST'||req.url!=='/remotedb'||body.password!==token){respond(401,{error:'fixture authorization'});return;}
            requests.push({action:body.action??'query',query:body.query??null,collection:body.collection??null});
            if(mode==='unavailable'){respond(503,{error:'fixture unavailable'});return;}
            if(mode==='malformed'){respond(200,{success:true,data:'invalid'});return;}
            if(mode==='bad-row'){respond(200,{success:true,data:[{id:'fixture',_data:'not JSON'}]});return;}
            if(mode==='bad-object'){respond(200,{success:true,data:[{id:'fixture',_data:'[]'}]});return;}
            if(mode==='wrong-record'){respond(200,{success:true,data:[{id:'other',_data:'{}'}]});return;}
            if(body.action==='cashfree_check'){
                if(body.collection!=='secrets'||Object.keys(body).sort().join(',')!=='action,collection,password')return respond(422,{error:'invalid diagnostic'});
                return respond(200,{success:true,check:{mode:'live',result:'reachable',checked_at:'2026-12-24T12:00:00+00:00',extra:'never forward'}});
            }
            const operation=async()=>{
                const state=JSON.parse(await readFile(file,'utf8'));
                const save=async()=>{const temp=file+'.tmp';await writeFile(temp,JSON.stringify(state),{mode:0o600});await rename(temp,file);};
                if(!body.action||body.action==='query'){
                    if(body.query==='SELECT id, _data FROM page_metrics WHERE id >= ? AND id < ?'){
                        const [start,end]=body.params;
                        return respond(200,{success:true,data:Object.values(state.page_metrics).filter(row=>row.id>=start&&row.id<end).map(wireRow)});
                    }
                    if(body.query?.includes('FROM agent_sessions WHERE _updated_at >= ? ORDER BY _updated_at DESC LIMIT 100')){
                        return respond(200,{success:true,data:Object.values(state.agent_sessions).map(row=>({id:row.id,updated_at:row.updated_at,surface:row.surface,actor_type:row.actor_type,turns:row.events.length}))});
                    }
                    const match=/^SELECT \* FROM ([a-z_]+)( WHERE id = \?)?$/.exec(body.query??'');
                    if(!match||!schemaNames.has(match[1])||!state[match[1]])return respond(422,{error:'unsupported fixture query'});
                    const rows=Object.values(state[match[1]]);
                    return respond(200,{success:true,data:(match[2]?rows.filter(row=>row.id===body.params?.[0]):rows).map(wireRow)});
                }
                const col=body.collection;
                if(!schemaNames.has(col))return respond(422,{error:'unknown fixture collection'});
                if(body.action==='collection_status')return respond(200,{success:true,present:Object.hasOwn(state,col)});
                if(body.action==='init_schema_collections'&&col==='cms_pages'&&JSON.stringify(body.collections)==='["cms_pages"]'){
                    state[col]??={};await save();return respond(200,{success:true,collections:[col]});
                }
                if(!state[col])return respond(422,{error:'fixture collection missing'});
                // Execute the actual native page domain code for the fixture;
                // do not duplicate CMS validation rules in JavaScript.
                if(body.action==='cms_page_create'&&col==='cms_pages'){
                    if(state[col][body.slug])return respond(409,{error:'exists'});
                    const row=await php('echo json_encode(App\\Services\\CmsPageService::newRecord($argv[1],$argv[2]),JSON_THROW_ON_ERROR);',[body.slug,body.title]);
                    state[col][row.id]=row;await save();return respond(200,{success:true,record:row});
                }
                if(body.action==='cms_page_save'&&col==='cms_pages'){
                    const current=state[col][body.slug];
                    if(!current)return respond(409,{error:'not found'});
                    const result=await php('try{$row=json_decode($argv[1],true,flags:JSON_THROW_ON_ERROR);if(!hash_equals(App\\Services\\ResourceService::revision($row),$argv[2]))throw new DomainException("stale");echo json_encode(["record"=>App\\Services\\CmsPageService::transition($row,$argv[3],json_decode($argv[4],true,flags:JSON_THROW_ON_ERROR))],JSON_THROW_ON_ERROR);}catch(DomainException|InvalidArgumentException){echo json_encode(["conflict"=>true]);}',[JSON.stringify(current),body.revision,body.page_action,JSON.stringify(body.document??null)]);
                    if(result.conflict)return respond(409,{error:'fixture conflict'});
                    state[col][body.slug]=result.record;await save();return respond(200,{success:true});
                }
                if(body.action==='upsert'){
                    const patch=body.record,old=state[col][patch?.id];
                    if(!patch||typeof patch.id!=='string')return respond(422,{error:'invalid record'});
                    if(mode==='competing-pause' && old && col==='ai_model_state'){
                        mode='normal';
                        old.fallback_cooldown_until=Math.floor(Date.now()/1000)+200;
                        await save();
                        return respond(409,{error:'competing update'});
                    }
                    if(body.expected_revision!==undefined){
                        const revision=old?await php('echo json_encode(App\\Services\\ResourceService::revision(json_decode($argv[1],true,flags:JSON_THROW_ON_ERROR)));',[JSON.stringify(old)]):((col==='secrets'&&patch.id==='app_secrets')||col==='ai_model_state'||col==='page_metrics'?'absent':null);
                        if(revision!==body.expected_revision)return respond(409,{error:'stale'});
                    }
                    state[col][patch.id]={...old,...patch};await save();return respond(200,{success:true,record:state[col][patch.id]});
                }
                return respond(422,{error:'unsupported fixture action'});
            };
            const task=pending.then(operation);pending=task.catch(()=>{});
            try{await task;}catch{if(!res.headersSent)respond(500,{error:'fixture failed'});}
        });
        await new Promise(r=>server.listen(0,'127.0.0.1',r));
        const env={BAPX_REMOTE_DB_URL:'http://127.0.0.1:'+server.address().port+'/remotedb'};
        const run=(code,args=[])=>php(code,args,env);
        const increment=String.raw`
            $db=new App\Services\DatabaseService();
            App\Services\PageMetricsService::increment($db, '20261224-'.str_repeat('a',24),$argv[1]);
            echo 'true';`;
        await Promise.all(['views','views','clicks'].map(event=>run(increment,[event])));
        const metrics=await run(String.raw`
            $db=new App\Services\DatabaseService();
            $date=strtotime('2026-12-24 UTC');
            echo json_encode(App\Services\PageMetricsService::read($db,$date,$date));`);
        assert.deepEqual(metrics,[{id:'20261224-'+'a'.repeat(24),views:2,clicks:1}]);
        mode='competing-pause';
        const paused=await run(String.raw`
            $admin=new App\Services\AiModelRouter();
            $support=new App\Services\AiModelRouter(scope:'support');
            $config=['provider'=>'google','model'=>App\Services\AiModelRouter::PRIMARY,'rotation'=>'extended','openRouterReady'=>true];
            $admin->prepare($config,'test');
            $support->prepare($config,'test');
            $admin->record(App\Services\AiModelRouter::PRIMARY,false,time()+120);
            $admin->record(App\Services\AiModelRouter::PRIMARY,false,time()+20);
            $status=App\Services\AiModelRouter::overview($config);
            echo json_encode([$admin->available(),$support->available(),$status['agents']['Support']['next'],
                $status['pauses'][App\Services\AiModelRouter::PRIMARY]>time()+90]);
        `);
        assert.deepEqual(paused,[['openrouter/free'],['openrouter/free'],'openrouter/free',true]);
        const checkCashfree=()=>run(String.raw`
            try {
                $status=(new App\Services\DatabaseService())->checkHostedCashfree();
                echo json_encode([$status['mode'],$status['result'],array_keys($status)]);
            } catch (RuntimeException) { echo 'false'; }
        `);
        assert.deepEqual(await checkCashfree(),['live','reachable',['mode','result','checked_at']]);
        for(mode of ['malformed','unavailable']) assert.equal(await checkCashfree(),false);
        mode='normal';
        // Exercise the owner view before any record exists. Reading the page must never provision it.
        const profileSetup=()=>run(String.raw`
            $_SERVER['REQUEST_METHOD']='GET';$_SERVER['REQUEST_URI']='/admin/site-profile';
            $_SESSION['user']=['role'=>'admin','sub'=>'fixture-owner'];
            ob_start();(new App\Controllers\AdminController())->siteProfile();$page=ob_get_clean();
            echo json_encode(['setup'=>str_contains($page,'href="/admin/settings#site-modules"'),
                'editor'=>str_contains($page,'name="profile_action"')],JSON_THROW_ON_ERROR);
        `);
        const original=JSON.parse(await readFile(file,'utf8'));
        const writeSettings=settings=>writeFile(file,JSON.stringify({...original,settings}),{mode:0o600});
        await writeSettings({});
        assert.deepEqual(await profileSetup(),{setup:true,editor:false});
        for(const failure of ['unavailable','malformed','bad-row']){
            mode=failure;
            assert.deepEqual(await profileSetup(),{setup:false,editor:false},failure);
        }
        mode='normal';
        assert.deepEqual(JSON.parse(await readFile(file,'utf8')).settings,{});
        await writeSettings({legacy:{id:'legacy',module_blog:'0'}});
        assert.deepEqual(await profileSetup(),{setup:false,editor:false});
        assert.equal(await run(String.raw`
            try {(new App\Services\SettingsService())->savePublic(['module_blog'=>'1']);echo 'false';}
            catch (DomainException) {echo 'true';}
        `),true);
        assert.deepEqual(JSON.parse(await readFile(file,'utf8')).settings,{legacy:{id:'legacy',module_blog:'0'}});
        await writeSettings({});
        await run(String.raw`(new App\Services\SettingsService())->savePublic(['module_blog'=>'0','module_campaigns'=>'1']);echo 'true';`);
        assert.deepEqual(JSON.parse(await readFile(file,'utf8')).settings,
            {app_settings:{id:'app_settings',module_blog:'0',module_campaigns:'1'}});
        assert.deepEqual(await profileSetup(),{setup:false,editor:true});
        await writeSettings(original.settings);
        const result=await run([
            '$db=new App\\Services\\DatabaseService();',
            '$before=$db->find("settings","app_settings");$rev=App\\Services\\ResourceService::revision($before);',
            '$db->upsertIfRevision("settings",["id"=>"app_settings","module_blog"=>"0"],$rev);',
            '$after=$db->find("settings","app_settings");',
            '$conflict=false;try{$db->upsertIfRevision("settings",["id"=>"app_settings","module_blog"=>"1"],$rev);}catch(DomainException){$conflict=true;}',
            '$users=$db->read("users");',
            'echo json_encode(compact("after","conflict","users"),JSON_THROW_ON_ERROR);'
        ].join(' '));
        assert.equal(result.after.fixture_keep,'preserved');assert.equal(result.after.module_blog,'0');assert.equal(result.conflict,true);assert.equal(result.users[0].id,'fixture');
        const credentials=await php([
            '$db=new App\\Services\\DatabaseService();$service=new App\\Services\\SecretService($db);',
            '$pair=["cashfree_mode"=>"test","cashfree_revision"=>"new","cashfree_live_app_id"=>"sample_live_id","cashfree_live_secret_key"=>"synthetic_prod_secret"];',
            '$service->saveCashfree($pair);$first=$service->all();',
            '$stale=false;try{$service->saveCashfree($pair);}catch(InvalidArgumentException){$stale=true;}',
            '$duplicate=false;try{$db->upsertIfRevision("secrets",["id"=>"app_secrets"],"absent");}catch(DomainException){$duplicate=true;}',
            '$service->save(["smtp_password"=>"fixture-mail","cashfree_mode"=>"live","cashfree_protected_v1"=>"invalid"]);',
            '$service->saveCashfree(["cashfree_mode"=>"test","cashfree_revision"=>$first["cashfree_revision"]]);',
            '$secrets=$service->all();$csrf="fixture";ob_start();require "views/admin/_cashfree.php";$html=ob_get_clean();',
            '$retained=$secrets["cashfree_live_secret_key"]==="synthetic_prod_secret"&&$secrets["cashfree_mode"]==="test"&&$secrets["smtp_password"]==="fixture-mail";',
            '$masked=!str_contains($html,"synthetic_prod_secret")&&!str_contains($html,"sample_live_id")&&str_contains($html,"Check saved live connection");',
            'echo json_encode(compact("stale","duplicate","retained","masked"));'
        ].join(' '),[],{...env,BAPX_CASHFREE_FIXTURE_DIR:dir});
        assert.deepEqual(credentials,{stale:true,duplicate:true,retained:true,masked:true});
        assert.doesNotMatch(await readFile(file,'utf8'),/synthetic_prod_secret|sample_live_id/);
        const page=await run([
            '$s=new App\\Services\\CmsPageService();$before=$s->ready();$s->initialize();$after=$s->ready();',
            '$s->create("fixture-page","Fixture page");$duplicate=false;try{$s->create("fixture-page","Duplicate");}catch(DomainException){$duplicate=true;}',
            '$r=$s->editor("fixture-page");$initial=$r["revision"];$s->save("fixture-page",$initial,"add:hero",$r["state"]["draft"]);',
            '$r=$s->editor("fixture-page");$d=$r["state"]["draft"];$d["sections"][0]["content"]=["heading"=>"Public heading","body"=>"Private draft until publish"];',
            '$s->save("fixture-page",$r["revision"],"save",$d);$draft=$s->published("fixture-page");',
            '$stale=false;try{$s->save("fixture-page",$initial,"publish",null);}catch(DomainException){$stale=true;}',
            '$r=$s->editor("fixture-page");$s->save("fixture-page",$r["revision"],"publish",null);$published=$s->published("fixture-page");',
            '$r=$s->editor("fixture-page");$s->save("fixture-page",$r["revision"],"unpublish",null);$hidden=$s->published("fixture-page");',
            '$r=$s->editor("fixture-page");$s->save("fixture-page",$r["revision"],"restore",null);$restored=$s->published("fixture-page");',
            'echo json_encode(compact("before","after","duplicate","draft","stale","published","hidden","restored"),JSON_THROW_ON_ERROR);'
        ].join(' '));
        assert.equal(page.before,false);assert.equal(page.after,true);assert.equal(page.duplicate,true);assert.equal(page.draft,null);assert.equal(page.stale,true);assert.equal(page.hidden,null);assert.deepEqual(page.restored,page.published);
        // Run the serving operation on a disposable app tree. No dependency on reference artwork.
        const tree=path.join(dir,'site'),art=path.join(tree,'assets/images');
        for(const folder of ['app','config','storage/media','assets/images/editorial','assets/images/media/2026/06',
            'assets/images/pwa','assets/images/media/uploads','assets/images/brand','assets/images/.private']) {
            await mkdir(path.join(tree,folder),{recursive:true});
        }
        await copyFile(path.join(root,'app/bootstrap.php'),path.join(tree,'app/bootstrap.php'));
        await copyFile(path.join(root,'config/database.php'),path.join(tree,'config/database.php'));
        await symlink(path.join(root,'app/Services'),path.join(tree,'app/Services'),'dir');
        for(const name of ['hero.webp','editorial/team.webp','pwa/icon.png','media/2026/06/old.webp','media/2026/06/old.png',
            'nebo-official-logo.jpg','editorial/nebo-arrival.webp','media/uploads/orphan.webp','brand/orphan.png','.private/picture.jpg','file.php']) await writeFile(path.join(art,name),'fixture');
        await symlink(path.join(art,'hero.webp'),path.join(art,'linked.webp'));
        await writeFile(path.join(tree,'storage/media/products.yaml'),'media:\n  - id: old\n    url: /assets/images/media/2026/06/old.png\n    original_name: Old photo.png\n    context: products\n');
        const mediaState=JSON.parse(await readFile(file,'utf8'));
        mediaState.media_files={};await writeFile(file,JSON.stringify(mediaState));
        const mediaRun=(script,args=[])=>php('$lib=new App\\Services\\MediaService();'+script,args,env,tree);
        const listMedia=()=>mediaRun('echo json_encode([$lib->library(false),$lib->library(true),array_keys($lib->pageImages())]);');
        const [active,empty,choices]=await listMedia();
        assert.equal(active.length,5);assert.equal(empty.length,0);assert.equal(choices.length,5);
        assert.ok(active.every(row=>row.selectable&&row.bundled&&!row.managed));
        const ids=active.filter(row=>row.url.includes('/media/')).map(row=>row.id);
        assert.equal(ids.length,2);assert.equal(new Set(ids).size,2);
        const change=(values,archive)=>mediaRun('echo json_encode($lib->archiveWhileLocked(json_decode($argv[1],true),$argv[2]==="1"));',[JSON.stringify(values),archive?'1':'0']);
        assert.deepEqual(await change(ids,true),{changed:ids,blocked:0,failed:0});
        const [remaining,hidden,pickers]=await listMedia();
        assert.equal(remaining.length,3);assert.equal(hidden.length,2);assert.equal(pickers.length,3);
        assert.ok(!pickers.some(url=>url.includes('/media/')));
        assert.equal(await readFile(path.join(art,'media/2026/06/old.png'),'utf8'),'fixture');
        assert.equal((await change([...ids,'lib-'+'0'.repeat(32)],true)).blocked,3);
        assert.deepEqual(await change(ids,false),{changed:ids,blocked:0,failed:0});
        assert.deepEqual((await listMedia())[2],choices);
        // Public indexes must agree across publication changes without loading any private bodies.
        const snapshot=JSON.parse(await readFile(file,'utf8'));
        const archivedUrl='/assets/images/media/uploads/2026/12/example-1234abcd.webp';
        snapshot.media_files={archived:{id:'archived',url:archivedUrl,source:'upload',archived_at:'2026-12-22T00:00:00Z'}};
        snapshot.campaign_pages={
            live:{id:'live',status:'published',slug:'coaching',title:'Team coaching',body:'Private field sentinel'},
            draft:{id:'draft',status:'draft',slug:'unreleased',title:'Do not index'},
        };
        snapshot.cms_pages.hidden={id:'hidden',version:1,draft:{title:'Draft page'},published:null};
        snapshot.cms_pages['fixture-page'].draft={title:'Unpublished revision'};
        await writeFile(file,JSON.stringify(snapshot),{mode:0o600});
        const campaignAction=(post,role='admin')=>run(String.raw`
            $_SERVER['REQUEST_METHOD']='POST';$_SERVER['REQUEST_URI']='/admin/campaign_pages/save';
            $_SERVER['HTTP_ACCEPT']='application/json';
            $_SESSION['csrf_token']='fixture-only';$_SESSION['user']=['role'=>$argv[2],'email'=>'fixture@example.test'];
            $_POST=json_decode($argv[1],true,flags:JSON_THROW_ON_ERROR);
            http_response_code(200);
            ob_start(static fn($body)=>json_encode(['status'=>http_response_code(),'response'=>json_decode($body,true)],JSON_THROW_ON_ERROR));
            (new App\Router(require app_path('app/routes.php')))->dispatch('POST',$_SERVER['REQUEST_URI']);
        `,[JSON.stringify(post),role]);
        const preview={_csrf:'fixture-only',_preview_details:'1',id:'live',revision:await run(
            'echo json_encode(App\\Services\\ResourceService::revision(json_decode($argv[1],true,flags:JSON_THROW_ON_ERROR)));',
            [JSON.stringify(snapshot.campaign_pages.live)]),body:'## Unsaved overview',status:'published',
            detail_sections:JSON.stringify([
                {id:'',type:'faq',visible:true,content:{heading:'Can I join?',body:'Check **dates** first.'}},
                {id:'',type:'rich_text',visible:false,content:{heading:'Hidden text',body:'Do not share'}},
            ])};
        const beforePreview=await readFile(file,'utf8'),firstPreview=requests.length;
        const rendered=await campaignAction(preview);
        assert.equal(rendered.status,200);
        assert.match(rendered.response.html,/Unsaved overview/);
        assert.match(rendered.response.html,/<summary>Can I join\?<\/summary>/);
        assert.match(rendered.response.html,/<strong>dates<\/strong>/);
        assert.doesNotMatch(rendered.response.html,/Hidden text|Do not share|<form|payment_session|<script/);
        assert.equal((await campaignAction({...preview,_csrf:''})).status,419);
        assert.equal((await campaignAction({...preview,revision:'old'})).status,409);
        assert.equal((await campaignAction({...preview,id:'deleted'})).status,409);
        assert.equal((await campaignAction({...preview,detail_sections:'[{}]'})).status,422);
        assert.equal((await campaignAction({...preview,_preview_details:'invalid'})).status,422);
        const mediaSections = JSON.parse(preview.detail_sections);
        mediaSections[0].content.body='![Example]('+archivedUrl+')';
        const archived = await campaignAction({...preview,detail_sections:JSON.stringify(mediaSections)});
        assert.equal(archived.status,422);
        assert.match(archived.response.error,/archived or missing/);
        assert.notEqual((await campaignAction(preview,'customer')).status,200);
        assert.ok(requests.slice(firstPreview).every(req=>req.action==='query'));
        assert.equal(await readFile(file,'utf8'),beforePreview);
        const discover=path=>run(String.raw`
            $_SERVER['REQUEST_URI']=$argv[1];http_response_code(200);ob_start();
            (new App\Router(require app_path('app/routes.php')))->dispatch('GET',$argv[1]);
            echo json_encode(['status'=>http_response_code(),'body'=>ob_get_clean()],JSON_THROW_ON_ERROR);
        `,[path]);
        for(const endpoint of ['/llms.txt','/sitemap.xml']){
            const response=await discover(endpoint);
            assert.equal(response.status,200);
            assert.ok(response.body.includes('http://fixture-client.test/campaigns/coaching'));
            assert.ok(response.body.includes('http://fixture-client.test/pages/fixture-page'));
            assert.doesNotMatch(response.body,/unreleased|Do not index|Private field sentinel|Draft page|Unpublished revision|pages\/hidden|\/blog|\/account|\/admin|\.agents|customer_email|legacy@example/);
        }
        snapshot.campaign_pages.live.title='Revised coaching';
        await writeFile(file,JSON.stringify(snapshot));
        assert.match((await discover('/llms.txt')).body,/Revised coaching/);
        // Reuse the real registry and route handlers with isolated rate-limit storage.
        Object.assign(snapshot.campaign_pages.live,{
            body:'<p>Published coaching detail</p>',homepage_program:true,program_area:'teams',program_area_label:'Teams',
            payment_enabled:true,payment_fee_paise:2150,
            form_phone:'hidden',form_message:'required',form_require_otp:true,form_success:'private success copy',
            form_fields:[
                {key:'format',type:'select',label:'Format',required:true,options:['Remote','In person'],private:'owner-only'},
                {key:'callback',type:'checkbox',label:'Call me',required:false,options:[]},
                {key:'name',type:'text',label:'Project name',required:false,options:['obsolete internal option']},
            ],
        });
        snapshot.consultants={
            visible:{id:'visible',name:'Alex Example',status:'visible',email:'private@example.test',private_schedule:['12:13']},
            hidden:{id:'hidden',name:'Hidden Example',status:'hidden'},
        };
        const fee={id:'intro',title:'Introduction',status:'published',amount_minor:50000,currency:'INR',
            min_minutes:30,max_minutes:45,inclusions:['Overview']};
        snapshot.settings.app_settings.site_profile={version:1,published:await run(String.raw`echo json_encode(array_replace(array_fill_keys(array_keys(\App\Services\SiteProfileService::FIELDS),''),['name'=>'Practice','short_name'=>'Site','admin_name'=>'Private brand','organization_type'=>'Organization']));`)};
        snapshot.settings.app_settings.consultation_fees=[fee,{...fee,id:'draft',status:'draft',title:'Hidden fee'}];
        await writeFile(file,JSON.stringify(snapshot));
        const limitFile=path.join(dir,'public-rate.php');
        const read=(uri,query='')=>run(String.raw`
            $_SERVER['REQUEST_URI']=$argv[1];$_SERVER['QUERY_STRING']=$argv[3];$_SERVER['REMOTE_ADDR']='192.0.2.1';
            $_SESSION['user']=['role'=>'admin','email'=>'secret-owner@example.test'];
            http_response_code(200);ob_start();
            register_shutdown_function(static function(){
                $body=ob_get_clean();
                echo json_encode(['status'=>http_response_code(),'data'=>json_decode($body,true,flags:JSON_THROW_ON_ERROR)],JSON_THROW_ON_ERROR);
            });
            $limiter=new App\Services\RateLimiter($argv[2]);
            (new App\Router(require app_path('app/routes.php'),static fn()=>new App\Controllers\ApiController($limiter)))->dispatch('GET',$argv[1]);
        `,[uri,limitFile,query]);
        const api='/api/v1/public/',programmes=api+'programmes',detail=programmes+'/coaching',formPath=detail+'/form';
        const definition=await discover('/openapi.json');
        assert.equal(definition.status,200);
        const paths=JSON.parse(definition.body).paths;
        const contracts={
            [programmes]:'published_programmes',[programmes+'/{slug}']:'published_programme_detail',
            [programmes+'/{slug}/form']:'published_programme_form',[api+'practitioners']:'published_practitioners',
            [api+'consultation-fees']:'published_consultation_fees',
            [api+'site']:'published_site_identity',[api+'search']:'search_clinic_knowledge',
        };
        assert.deepEqual(Object.keys(paths).filter(key=>key.startsWith(api)).sort(),Object.keys(contracts).sort());
        const names=await run(String.raw`
            $registry=App\Services\PublicDiscoveryService::readRegistry();
            $db=new App\Services\DatabaseService();
            foreach (['support','admin'] as $scope) {
                $other=new App\Services\NativeAbilityRegistry($db,$scope,['campaigns'=>true]);
                $form=$other->inspect('published_programme_form');
                if (!$form || $form['output_schema']!=$registry->inspect('published_programme_form')['output_schema'])
                    throw new RuntimeException('Chat form schema differs from the public projection.');
            }
            foreach (App\Services\PublicDiscoveryService::readOperations() as $path) {
                $media=$path['get']['responses'][200]['content']['application/json'];
                if (!App\Services\AbilitySchema::valid($media['example'],$media['schema'])) throw new RuntimeException('Invalid response example.');
            }
            echo json_encode(array_column($registry->discover(),'name'));
        `);
        assert.deepEqual(names.sort(),Object.values(contracts).sort());
        const publicResults={};
        const firstRead=requests.length;
        for(const [template,name] of Object.entries(contracts)){
            assert.deepEqual(Object.keys(paths[template]),['get']);
            const operation=paths[template].get,tool=operation['x-webmcp'];
            assert.equal(operation.operationId,name);assert.equal(tool.name,name);
            assert.deepEqual(operation.security,[]);
            assert.deepEqual(tool.outputSchema,operation.responses['200'].content['application/json'].schema);
            assert.deepEqual(tool.inputSchema.required,template.includes('{slug}')?['slug']:name.startsWith('search_')?['query']:[]);
            const response=await read(template.replace('{slug}','coaching'),name.startsWith('search_')?'query=coaching':'');
            assert.equal(response.status,200,template+' '+JSON.stringify(response.data));
            assert.doesNotMatch(JSON.stringify(response.data),/private|Hidden|secret-owner|12:13|unreleased|owner-only|obsolete|agent_session|submission_token|_csrf|email_otp/i);
            publicResults[name]=response.data;
        }
        assert.ok(requests.slice(firstRead).every(request=>request.action==='query'&&/^SELECT \* FROM (settings|campaign_pages|consultants)( WHERE id = \?)?$/.test(request.query)));
        assert.ok(publicResults.search_clinic_knowledge.matches.some(row=>row.url==='/campaigns/coaching'));
        for(const q of ['query=x&role=admin','query=a&query=b','query=','query=%20','query[]=x','query=%GG']) {
            assert.equal((await read(api+'search',q)).status,400,q);
        }
        assert.equal((await read(api+'articles/search','query=coaching')).status,404);
        assert.deepEqual(publicResults.published_programmes.programmes.map(row=>row.url),['/campaigns/coaching']);
        assert.equal(publicResults.published_programme_detail.body,'Published coaching detail');
        assert.deepEqual(publicResults.published_practitioners.practitioners.map(row=>row.name),['Alex Example']);
        assert.deepEqual(publicResults.published_consultation_fees.fees.map(row=>row.amount_minor),[50000]);
        assert.equal(publicResults.published_consultation_fees.fees[0].currency,'INR');
        assert.equal(publicResults.published_consultation_fees.fees[0].display_price,'₹500');
        const form=publicResults.published_programme_form;
        assert.equal(form.email_verification_required,true);
        assert.equal(form.programme_fee_paise,2150);
        assert.equal(form.url,'/campaigns/coaching#campaign-enquiry');
        assert.deepEqual(form.fields.map(row=>[row.group,row.key,row.required]),[
            ['standard','name',true],['standard','email',true],['standard','message',true],
            ['custom','format',true],['custom','callback',false],['custom','name',false],
        ]);
        assert.deepEqual(form.fields[3].options,['Remote','In person']);
        assert.deepEqual(form.fields[4].options,['Yes']);
        assert.deepEqual(form.fields[5].options,[]);
        // Use the real revision-checked collection patch. An older editor subsequently
        // changes the title without knowing about the visible and hidden sections.
        const sections=[
            {id:'',type:'rich_text',visible:true,content:{heading:'Orientation',body:'Published itinerary'}},
            {id:'',type:'faq',visible:false,content:{heading:'Privatesentinel',body:'Never publish this'}},
            {id:'',type:'faq',visible:true,content:{heading:'What should I bring?',body:'Bring a sketchbook.'}},
        ];
        const projected=await run(String.raw`
            $db=new App\Services\DatabaseService();
            $resource=new App\Services\ResourceService('campaign_pages',$db);
            $record=$db->find('campaign_pages','live');
            foreach ([['detail_sections'=>$argv[1]],['title'=>'New coaching title']] as $post) {
                $patch=App\Services\CampaignPageService::detailFields($post,$record);
                $record=$resource->save(['id'=>'live','slug'=>'coaching','title'=>$post['title']??$record['title']]+$patch,
                    App\Services\ResourceService::revision($record));
            }
            $knowledge=new App\Services\ClinicKnowledgeService($db);
            echo json_encode(['saved'=>array_column($record['detail_sections'],'visible'),
                'public'=>$knowledge->search('sketchbook')['matches'],'hidden'=>$knowledge->search('Privatesentinel')['matches']],JSON_THROW_ON_ERROR);
        `,[JSON.stringify(sections)]);
        assert.deepEqual(projected.saved,[true,false,true]);
        assert.deepEqual(projected.hidden,[]);
        assert.equal(projected.public[0].url,'/campaigns/coaching');
        assert.match(projected.public[0].excerpt,/What should I bring\?\nBring a sketchbook/);
        const updated=await read(detail);
        assert.equal(updated.status,200);
        assert.equal(updated.data.body,'Published coaching detail\n\nOrientation\nPublished itinerary\n\nWhat should I bring?\nBring a sketchbook.');
        const corrupt=JSON.parse(await readFile(file,'utf8'));
        corrupt.campaign_pages.live.summary='s'.repeat(6000);
        corrupt.campaign_pages.live.body='a'.repeat(11000);
        await writeFile(file,JSON.stringify(corrupt));
        const tail=await run(String.raw`
            echo json_encode((new App\Services\ClinicKnowledgeService())->search('sketchbook')['matches'],JSON_THROW_ON_ERROR);
        `);
        assert.match(tail[0].excerpt,/Bring a sketchbook/,'A long summary cannot displace the last visible FAQ');
        corrupt.campaign_pages.live.detail_sections[1].visible='false';
        await writeFile(file,JSON.stringify(corrupt));
        assert.equal((await read(detail)).status,503,'Corrupt visibility never publishes a hidden answer');
        await writeFile(file,JSON.stringify(snapshot));
        assert.equal((await read(programmes+'/unreleased/form')).status,404);
        assert.equal((await read(programmes+'/bad_slug/form')).status,400);
        assert.equal((await read(programmes,'role=admin')).status,400);
        snapshot.campaign_pages.duplicate={...snapshot.campaign_pages.live,id:'duplicate'};
        await writeFile(file,JSON.stringify(snapshot));
        assert.equal((await read(formPath)).status,404);
        delete snapshot.campaign_pages.duplicate;
        snapshot.campaign_pages.live.form_fields[0].key='';
        await writeFile(file,JSON.stringify(snapshot));
        assert.equal((await read(formPath)).status,503,'A read must never invent a missing saved key');
        snapshot.campaign_pages.live.form_fields[0].key='revised';
        snapshot.campaign_pages.live.payment_enabled=false;
        await writeFile(file,JSON.stringify(snapshot));
        const revised=(await read(formPath)).data;
        assert.equal(revised.fields[3].key,'revised');assert.equal(revised.programme_fee_paise,null);
        snapshot.settings.app_settings.module_campaigns='0';
        await writeFile(file,JSON.stringify(snapshot));
        assert.doesNotMatch((await discover('/llms.txt')).body,/\/campaigns/);
        const offPaths=JSON.parse((await discover('/openapi.json')).body).paths;
        assert.deepEqual(Object.keys(offPaths).filter(key=>key.startsWith(api)).sort(),[api+'consultation-fees',api+'practitioners',api+'search',api+'site']);
        for(const path of [programmes,detail,formPath]) assert.equal((await read(path)).status,404);
        mode='unavailable';
        assert.deepEqual(await read(api+'practitioners'),{status:503,data:{error:'Published information temporarily unavailable'}});
        assert.equal((await discover('/openapi.json')).status,503);
        await run(String.raw`
            $limiter=new App\Services\RateLimiter($argv[1]);$key='public-read:'.hash('sha256','192.0.2.1');
            for($i=0;$i<60;$i++) $limiter->consume($key,60,60);
            echo 'true';
        `,[limitFile]);
        assert.equal((await read(api+'practitioners')).status,429);
        for(const endpoint of ['/llms.txt','/sitemap.xml']){
            const response=await discover(endpoint);
            assert.equal(response.status,503);
            assert.doesNotMatch(response.body,/fixture-client|coaching|legacy@example|remoteDB/);
        }
        mode='normal';
        const archive=path.join(dir,'private-agent-journal');
        const fresh={...legacy,id:freshId,schema_version:2,customer_email:'new@example.test',omitted_turns:0,prior_history_unavailable:false};
        const beforeArchive=requests.length;
        const local=await run('$s=new App\\Services\\AgentSessionService(privateStore:new App\\Services\\PrivateAgentJournalStore($argv[1]));$s->persist(json_decode($argv[2],true,flags:JSON_THROW_ON_ERROR));echo json_encode($s->get($argv[3]),JSON_THROW_ON_ERROR);',[archive,JSON.stringify(fresh),freshId]);
        assert.equal(local.schema_version,2);assert.equal(requests.length,beforeArchive,'New private persistence and lookup make no remoteDB calls');
        const combined=await run('$s=new App\\Services\\AgentSessionService(privateStore:new App\\Services\\PrivateAgentJournalStore($argv[1]));echo json_encode(["legacy"=>$s->get($argv[2]),"report"=>$s->recentReport()],JSON_THROW_ON_ERROR);',[archive,legacyId]);
        assert.deepEqual(combined.legacy,legacy);assert.equal(combined.report.unavailable.length,0);
        assert.deepEqual(combined.report.items.map(r=>r.id).sort(),[legacyId,freshId].sort());
        mode='unavailable';
        const partial=await run('$s=new App\\Services\\AgentSessionService(privateStore:new App\\Services\\PrivateAgentJournalStore($argv[1]));echo json_encode(["local"=>$s->get($argv[2]),"report"=>$s->recentReport()],JSON_THROW_ON_ERROR);',[archive,freshId]);
        assert.equal(partial.local.id,freshId);assert.deepEqual(partial.report.unavailable,['legacy_remote']);assert.deepEqual(partial.report.items.map(r=>r.id),[freshId]);
        mode='normal';
        const privateDown=await run('$s=new App\\Services\\AgentSessionService(privateStore:new App\\Services\\PrivateAgentJournalStore($argv[1]));echo json_encode(["legacy"=>$s->get($argv[2]),"report"=>$s->recentReport()],JSON_THROW_ON_ERROR);',[path.join(dir,'collections.json'),legacyId]);
        assert.equal(privateDown.legacy.id,legacyId);
        assert.deepEqual(privateDown.report.unavailable,['private_files']);
        assert.deepEqual(privateDown.report.items.map(r=>r.id),[legacyId]);
        assert.deepEqual(JSON.parse(await readFile(file,'utf8')).agent_sessions,{[legacyId]:legacy});
        for(const failure of ['unavailable','malformed','bad-row','bad-object']){
            mode=failure;
            const denied=await run('$db=new App\\Services\\DatabaseService();try{$db->read("users");echo "false";}catch(Throwable){echo "true";}');
            assert.equal(denied,true);
        }
        mode='wrong-record';
        assert.equal(await run('$db=new App\\Services\\DatabaseService();try{$db->find("users","fixture");echo "false";}catch(Throwable){echo "true";}'),true);
        mode='normal';
        const self=await php('$_SERVER["HTTP_HOST"]="127.0.0.1";try{(new App\\Services\\DatabaseService())->read("users");echo "false";}catch(RuntimeException){echo "true";}',[],env);
        assert.equal(self,true);
        assert.ok(requests.some(r=>r.action==='cms_page_save'));
        assert.ok(requests.some(r=>r.action==='collection_status'));
        assert.ok(requests.some(r=>r.action==='upsert'));
        console.log('PASS remoteDB wire contract, JSON collections, stale writes, native page lifecycle and transport failures; no SQL engine exercised');
    }finally{
        if(server)await new Promise(r=>server.close(r));
        await rm(dir,{recursive:true,force:true});
    }
});

const assert=require('node:assert/strict');
const {test}=require('node:test');
const {spawn,execFileSync}=require('node:child_process');
const {mkdtemp,rm,readFile,writeFile,stat,chmod,symlink,utimes,mkdir,readdir}=require('node:fs/promises');
const os=require('node:os'),path=require('node:path');
const root=path.resolve(__dirname,'..');
const env={...process.env,BAPX_TEST_MODE:'1',APP_URL:'https://journal-fixture.test'};
function php(code,args=[]){
    return JSON.parse(execFileSync('php',['-r','require "app/bootstrap.php"; '+code,...args],{cwd:root,env,encoding:'utf8'}));
}
function asyncPhp(code,args=[]){
    return new Promise((resolve,reject)=>{
        const proc=spawn('php',['-r','require "app/bootstrap.php"; '+code,...args],{cwd:root,env});
        let out='',err='';proc.stdout.on('data',c=>out+=c);proc.stderr.on('data',c=>err+=c);
        proc.once('error',reject);proc.once('close',code=>{if(code!==0)return reject(Error(err));try{resolve(JSON.parse(out));}catch(e){reject(e);}});
    });
}
const id='a'.repeat(32),turn='b'.repeat(32);
const record=(overrides={})=>({id,schema_version:2,surface:'support',actor_type:'signed_in',customer_email:'fixture@example.test',
    created_at:new Date().toISOString().replace(/\.\d+Z$/,'Z'),events:[],omitted_turns:0,prior_history_unavailable:false,...overrides});
const event=(turnId=turn,trace='c'.repeat(16),overrides={})=>({turn_id:turnId,at:new Date().toISOString().replace(/\.\d+Z$/,'Z'),
    question:'api_key=synthetic-secret',reply:'Visible answer',http_status:200,outcome:'model',response_mode:'model_with_retrieval',ticket_id:null,
    trace:{trace_id:trace,steps:[{kind:'tool',name:'published_site_identity',outcome:'ok',duration_ms:3,origin:'model',private_payload:'not retained'}],omitted_steps:0,sources:['/contact'],raw:'not retained'},...overrides});
const persist='$s=new App\\Services\\PrivateAgentJournalStore($argv[1]);$s->persist(json_decode($argv[2],true,flags:JSON_THROW_ON_ERROR));echo json_encode($s->readRecord($argv[3]),JSON_THROW_ON_ERROR);';
test('private JSON journals are atomic, bounded, identity-bound, idempotent and outside the web root',async()=>{
 const parent=await mkdtemp(path.join(os.tmpdir(),'bapxcms-journal-'));const dir=path.join(parent,'archive');
 try{
  const base=record({events:[event()],arbitrary_secret:'not retained'});
  const write=value=>php(persist,[dir,JSON.stringify(value),id]);
  const first=write(base);
  assert.equal(first.events.length,1);assert.equal(first.events[0].question,'api_key: [redacted]');
  assert.doesNotMatch(JSON.stringify(first),/synthetic-secret|not retained|arbitrary_secret|private_payload/);
  assert.equal((await stat(dir)).mode&0o777,0o700);
  const file=path.join(dir,id+'.json');
  assert.equal((await stat(file)).mode&0o777,0o600);
  assert.deepEqual(write(base),first);
  const extra=event('d'.repeat(32),'e'.repeat(16));
  const next=write({...base,events:[extra]});assert.equal(next.events.length,2,'An incomplete snapshot cannot truncate the archive');
  const attempt='$s=new App\\Services\\PrivateAgentJournalStore($argv[1]);try{$s->persist(json_decode($argv[2],true,flags:JSON_THROW_ON_ERROR));echo "false";}catch(Throwable){echo "true";}';
  for(const bad of [{...base,customer_email:'other@example.test'},{...base,events:[{...base.events[0],reply:'Modified recorded answer'}]},{...base,events:Array(101).fill(event())}]){
      assert.equal(php(attempt,[dir,JSON.stringify(bad)]),true);
      assert.deepEqual(JSON.parse(await readFile(file,'utf8')),next);
  }
  // Two independent processes can extend the same prefix without replacing each other's event.
  await Promise.all([asyncPhp(persist,[dir,JSON.stringify({...base,events:[event('1'.repeat(32),'2'.repeat(16))]}),id]),
                     asyncPhp(persist,[dir,JSON.stringify({...base,events:[event('3'.repeat(32),'4'.repeat(16))]}),id])]);
  const merged=JSON.parse(await readFile(file,'utf8'));assert.equal(merged.events.length,4);
  assert.equal(php('$s=new App\\Services\\AgentSessionService(privateStore:new App\\Services\\PrivateAgentJournalStore($argv[1]));echo json_encode($s->get($argv[2]),JSON_THROW_ON_ERROR);',[dir,id]).events.length,4);
  const listing=php('$s=new App\\Services\\PrivateAgentJournalStore($argv[1]);echo json_encode($s->recent());',[dir]);
  assert.equal(listing[0].turns,4);assert.doesNotMatch(JSON.stringify(listing),/fixture@example|Visible answer/);
  // Interrupted staging never replaces the committed JSON.
  await writeFile(path.join(dir,'.journal-interrupted'),'{"unfinished":',{mode:0o600});
  assert.equal(php('$s=new App\\Services\\PrivateAgentJournalStore($argv[1]);echo json_encode($s->readRecord($argv[2])["events"]);',[dir,id]).length,4);
  assert.equal(php('$s=new App\\Services\\PrivateAgentJournalStore($argv[1]);echo json_encode($s->readRecord("../private"));',[dir]),null);
  assert.equal(php('try{new App\\Services\\PrivateAgentJournalStore(app_path("storage/private"));echo "false";}catch(Throwable){echo "true";}'),true);
  await chmod(file,0o644);
  assert.equal(php('$s=new App\\Services\\PrivateAgentJournalStore($argv[1]);try{$s->readRecord($argv[2]);echo "false";}catch(Throwable){echo "true";}',[dir,id]),true);
  await chmod(file,0o600);
  const other='f'.repeat(32);
  await symlink(file,path.join(dir,other+'.json'));
  assert.equal(php('$s=new App\\Services\\PrivateAgentJournalStore($argv[1]);try{$s->readRecord($argv[2]);echo "false";}catch(Throwable){echo "true";}',[dir,other]),true);
  await rm(path.join(dir,other+'.json'));
  const route=role=>execFileSync('php',['tests/fixtures/private-journal-route.php',parent,'/admin/agent-sessions/'+id+'/json',role],{cwd:root,env:{...env,BAPX_AGENT_JOURNAL_TEST_DIR:dir},encoding:'utf8'});
  for(const role of ['guest','customer']){
      const denied=route(role);assert.match(denied,/STATUS:302$/);assert.doesNotMatch(denied,/Visible answer|fixture@example.test/);
  }
  const exported=route('admin');assert.match(exported,/STATUS:200$/);
  assert.deepEqual(JSON.parse(exported.replace(/\nSTATUS:200$/,'')),merged);
  assert.ok((await readdir(dir)).includes(id+'.json'));
 }finally{await rm(parent,{recursive:true,force:true});}
});
test('expiry is explicit, does not revive a stale archive, and cleanup deletes only expired private files',async()=>{
 const parent=await mkdtemp(path.join(os.tmpdir(),'bapxcms-journal-expiry-'));const dir=path.join(parent,'archive');
 try{
  const time=Math.floor(Date.now()/1000)-31*86400;
  const old=record({created_at:new Date(time*1000).toISOString().replace(/\.\d+Z$/,'Z'),events:[event(turn,'c'.repeat(16),{at:new Date(time*1000).toISOString().replace(/\.\d+Z$/,'Z')})]});
  php('$s=new App\\Services\\PrivateAgentJournalStore($argv[1],static fn()=>(int)$argv[3]);$s->persist(json_decode($argv[2],true,flags:JSON_THROW_ON_ERROR));echo "true";',[dir,JSON.stringify(old),String(time)]);
  // Simulate backup restoration changing an expired record's filesystem timestamp.
  await utimes(path.join(dir,id+'.json'),new Date(),new Date());
  const current='9'.repeat(32);
  php('$s=new App\\Services\\PrivateAgentJournalStore($argv[1]);$s->persist(json_decode($argv[2],true,flags:JSON_THROW_ON_ERROR));echo "true";',[dir,JSON.stringify(record({id:current,events:[] }))]);
  // A current record copied with an old mtime must remain visible and retained.
  await utimes(path.join(dir,current+'.json'),time,time);
  const before=php('$s=new App\\Services\\AgentSessionService(privateStore:new App\\Services\\PrivateAgentJournalStore($argv[1]));echo json_encode(["expired"=>$s->get($argv[2]),"report"=>$s->recentReport()]);',[dir,id]);
  assert.equal(before.expired,null);assert.deepEqual(before.report.items.map(r=>r.id),[current]);
  assert.equal(php('$s=new App\\Services\\PrivateAgentJournalStore($argv[1]);try{$s->persist(json_decode($argv[2],true,flags:JSON_THROW_ON_ERROR));echo "false";}catch(DomainException){echo "true";}',[dir,JSON.stringify(old)]),true);
  assert.deepEqual(php('$s=new App\\Services\\AgentSessionService(privateStore:new App\\Services\\PrivateAgentJournalStore($argv[1]));echo json_encode($s->purgeExpired());',[dir]),{count:1,complete:true});
  assert.ok((await readdir(dir)).includes(current+'.json'));assert.ok(!(await readdir(dir)).includes(id+'.json'));
  assert.equal(php('$s=new App\\Services\\PrivateAgentJournalStore($argv[1]);try{$s->persist(json_decode($argv[2],true,flags:JSON_THROW_ON_ERROR));echo "false";}catch(DomainException){echo "true";}',[dir,JSON.stringify(old)]),true);
 }finally{await rm(parent,{recursive:true,force:true});}
});

test('owner confirmation and CSRF guard cleanup, including partial failure and safe retry',async()=>{
 const parent=await mkdtemp(path.join(os.tmpdir(),'bapxcms-journal-purge-'));
 const dir=path.join(parent,'archive');
 try{
  const time=Math.floor(Date.now()/1000)-31*86400;
  for(const char of ['a','b']){
   const old=record({id:char.repeat(32),created_at:new Date(time*1000).toISOString().replace(/\.\d+Z$/,'Z')});
   php('$s=new App\\Services\\PrivateAgentJournalStore($argv[1],static fn()=>(int)$argv[3]);$s->persist(json_decode($argv[2],true,flags:JSON_THROW_ON_ERROR));echo "true";',[dir,JSON.stringify(old),String(time)]);
  }
  const count=async()=> (await readdir(dir)).filter(name=>name.endsWith('.json')).length;
  const purge=(role='admin',csrf='fixture-token',confirm='1')=>JSON.parse(execFileSync('php',
    ['tests/fixtures/private-journal-purge.php',parent,role,csrf,confirm],
    {cwd:root,env:{...env,BAPX_AGENT_JOURNAL_TEST_DIR:dir},encoding:'utf8'}));
  for(const result of [purge('guest'),purge('customer'),purge('admin','invalid'),purge('admin','fixture-token','0')]){
   assert.equal(result.status,302);
   assert.deepEqual(result.audit,[]);
  }
  assert.equal(await count(),2);
  const partial=purge();
  assert.equal(await count(),1);
  assert.equal(partial.flash.type,'error');
  assert.match(partial.flash.message,/^1 expired .*Cleanup stopped/);
  assert.deepEqual(partial.audit,[{event:'private_agent_journals.purge',meta:{count:1,complete:false}}]);
  const retry=purge();
  assert.equal(await count(),0);
  assert.equal(retry.flash.type,'success');
  assert.deepEqual(retry.audit,[{event:'private_agent_journals.purge',meta:{count:1,complete:true}}]);
 }finally{await rm(parent,{recursive:true,force:true});}
});

test('new sessions cannot be resumed by a v1-only rollback and existing remote sessions keep their identity',()=>{
 const result=php(String.raw`
   $fresh=new App\Services\AgentConversation('support');
   $state=json_decode($_SESSION['agent_conversations']['support'],true,flags:JSON_THROW_ON_ERROR);
   $resumed=new App\Services\AgentConversation('support');
   $legacy=$state;
   $legacy['version']=2;
   unset($legacy['archive_version']);
   $_SESSION['agent_conversations']['support']=json_encode($legacy,JSON_THROW_ON_ERROR);
   $old=new App\Services\AgentConversation('support');
   $before=$old->journal();
   $old->clear();
   echo json_encode([
     'rollbackAccepts'=>$state['version']===2,
     'resumed'=>$resumed->id()===$fresh->id(),
     'legacyRetained'=>$before['id']===$fresh->id()&&$before['schema_version']===1,
     'reset'=>$old->id()!==$fresh->id()&&$old->journal()['schema_version']===2
   ],JSON_THROW_ON_ERROR);
 `);
 assert.deepEqual(result,{rollbackAccepts:false,resumed:true,legacyRetained:true,reset:true});
});

test('owner JSON projects bounded v1 metadata without migrating historical transcripts',async()=>{
 const parent=await mkdtemp(path.join(os.tmpdir(),'bapxcms-legacy-export-'));
 const dir=path.join(parent,'archive');
 try{
  const route=(row,role='admin')=>{
    const response=execFileSync('php',['tests/fixtures/legacy-journal-route.php',parent,'/admin/agent-sessions/'+id+'/json',role],
       {cwd:root,env:{...env,BAPX_AGENT_JOURNAL_TEST_DIR:dir},input:JSON.stringify(row),encoding:'utf8',maxBuffer:2*1024*1024});
    const [,status]=response.match(/\nSTATUS:(\d+)$/);
    const json=response.replace(/\nSTATUS:\d+$/,'');
    return {status:Number(status),json};
  };
  const original=event();
  delete original.turn_id; // AgentSessionService::event pre-dates mandatory v2 turn IDs.
  original.trace.steps.push({kind:'provider',name:'openai',outcome:'unusable_response',reason:'fact_mismatch',status:200,output_tokens:14,reasoning:'not retained'});
  const row=record({schema_version:1,updated_at:original.at,omitted_turns:2,scope:'not retained',unknown:'not retained',
    events:[original,...Array.from({length:100},(_,i)=>event(i.toString(16).padStart(32,'0')))]});
  for(const role of ['guest','customer','consultant','staff']){
   const denied=route(row,role);assert.equal(denied.status,302);assert.doesNotMatch(denied.json,/Visible answer|fixture@example|not retained/);
  }
  row.events[1].question = 'Copied cfsk_fixture_sample_value here.';
  const response=route(row);assert.equal(response.status,200);
  assert.doesNotMatch(response.json,/synthetic-secret|not retained|"unknown"|"private_payload"|"reasoning"/);
  const result=JSON.parse(response.json);
  assert.equal(result.events[1].question,'Copied [redacted credential] here.');
  assert.equal(result.schema_version,1);assert.equal(result.events.length,100);assert.equal(result.omitted_turns,3);
  assert.equal(result.events[0].reply,'Visible answer');assert.equal(result.events[0].question,'api_key: [redacted]');
  assert.ok(!('turn_id' in result.events[0]));assert.equal(result.events[1].turn_id,'0'.repeat(32));
  assert.equal(result.events[0].trace.steps[1].reason,'fact_mismatch');assert.equal(result.events[0].trace.steps[1].output_tokens,14);
  assert.equal(route({...row,id:'b'.repeat(32)}).status,503);
  assert.equal(route({...row,updated_at:'2000-01-01T00:00:00Z'}).status,404);
  const malformed=JSON.parse(route({...row,events:[null,{...original,http_status:900},original]}).json);
  assert.equal(malformed.omitted_turns,4);assert.equal(malformed.events.length,1);
  const large=route({...row,events:row.events.map(e=>({...e,question:'🍂'.repeat(8000),reply:'x'.repeat(8000)}))});
  assert.equal(large.status,200);assert.ok(Buffer.byteLength(large.json)<=1048576);
  const bounded=JSON.parse(large.json);assert.ok(bounded.events.length>0&&bounded.events.length<100);
  assert.equal(bounded.events.length+bounded.omitted_turns,103);
  assert.ok(!(await readdir(parent)).includes("archive"));
 }finally{await rm(parent,{recursive:true,force:true});}
});

test('only fixed provider rejection codes survive archival, including retries across the projection upgrade',async()=>{
 const parent=await mkdtemp(path.join(os.tmpdir(),'bapxcms-reason-'));const dir=path.join(parent,'archive');
 try{
  const provider={kind:'provider',name:'openai',outcome:'unusable_response',status:200};
  const first=event();first.trace.steps=[provider];first.reply='cfsk_fixture_sample_value';
  const write=events=>php(persist,[dir,JSON.stringify(record({created_at:first.at,events})),id]);
  const prior=write([first]);assert.equal(prior.events[0].reply,'[redacted credential]');
  first.trace.steps=[{...provider,reason:'evidence_rejected'}];
  assert.deepEqual(write([first]),prior,'An active session retry must preserve a pre-upgrade file');
  const next=event('e'.repeat(32));next.trace.steps=[{...provider,reason:'evidence_rejected'},
    {...provider,reason:'free_text'},{...provider,reason:['bad']},{...provider,outcome:'http_ok',reason:'fact_mismatch'},
    {kind:'tool',name:'lookup',outcome:'ok',reason:'fact_mismatch'}];
  const saved=write([first,next]);assert.deepEqual(saved.events[0],prior.events[0]);
  const steps=saved.events[1].trace.steps;
  assert.equal(steps[0].reason,'evidence_rejected');assert.ok(steps.slice(1).every(step=>!('reason' in step)));
  assert.deepEqual(write([first,next]),saved);
 }finally{await rm(parent,{recursive:true,force:true});}
});

const assert=require('node:assert/strict');
const {test}=require('node:test');
const {execFileSync}=require('node:child_process');
const path=require('node:path');
const {root,env,alpha,beta,state,render}=require('./fixtures/site-profile-data.cjs');
const fs=require('node:fs');
const independent=fs.existsSync(path.join(root,'config/independent-site'));
function evaluate(code,input={}){
    return JSON.parse(execFileSync('php',['-r','require "app/bootstrap.php"; $in=json_decode(stream_get_contents(STDIN),true,flags:JSON_THROW_ON_ERROR); '+code],{cwd:root,env,input:JSON.stringify(input),encoding:'utf8'}));
}

test('profile lifecycle keeps draft private and restores prior publication',()=>{
    const result=evaluate(String.raw`
    $c=App\Services\SiteProfileService::class;
    $r=['id'=>'app_settings','fixture_keep'=>'unchanged'];
    $draft=$c::transition($r,'save_draft',$in['alpha']);
    $draftView=$c::resolve($r+['site_profile'=>$draft]);
    $first=$c::transition($r+['site_profile'=>$draft],'publish');
    $next=$c::transition($r+['site_profile'=>$first],'save_draft',$in['beta']);
    $nextView=$c::resolve($r+['site_profile'=>$next]);
    $second=$c::transition($r+['site_profile'=>$next],'publish');
    $restored=$c::transition($r+['site_profile'=>$second],'restore');
    $initial=$c::transition($r+['site_profile'=>$first],'restore');
    echo json_encode(['before'=>$draftView,'next'=>$nextView,'second'=>$c::resolve($r+['site_profile'=>$second]),'restored'=>$c::resolve($r+['site_profile'=>$restored]),'initial'=>$c::resolve($r+['site_profile'=>$initial])]);
    `,{alpha,beta});
    assert.equal(result.before.mode,'unconfigured');
    assert.equal(result.next.name,alpha.name);
    assert.ok(!JSON.stringify(result.next).includes(beta.name));
    assert.equal(result.second.name,beta.name);
    assert.equal(result.second.address,'');
    assert.equal(result.restored.name,alpha.name);
    assert.equal(result.initial.mode,'unconfigured');
    assert.equal(result.second.logo_url,'');
    assert.equal(result.second.favicon_url,'');
});
test('strict fields and allowlisted URLs reject malformed or executable input',()=>{
    const output=evaluate(String.raw`
    $c=App\Services\SiteProfileService::class;
    $bad=[];
    foreach ([
      array_replace($in,['name'=>'<script>']),
      array_replace($in,['public_email'=>'bad']),
      array_replace($in,['instagram_url'=>'https://instagram.com@bad.example.test/profile']),
      array_replace($in,['organization_type'=>'Script']),
      array_replace($in,['unknown'=>'extra']),
      array_replace($in,['short_name'=>str_repeat('x',25)]),
      array_replace($in,['country'=>'IND']),
    ] as $candidate) {
      try{$c::validate($candidate);$bad[]=false;}catch(InvalidArgumentException){$bad[]=true;}
    }
    try{$c::transition([],'publish');$bad[]=false;}catch(DomainException){$bad[]=true;}
    $unavailable=$c::resolve(['id'=>'app_settings','site_profile'=>['version'=>900,'published'=>$in]]);
    $legacy=$c::resolve(['id'=>'old_settings','site_profile'=>['version'=>1,'published'=>$in]]);
    echo json_encode(['bad'=>$bad,'unavailable'=>$unavailable,'legacy'=>$legacy]);
    `,alpha);
    assert.ok(output.bad.every(Boolean));
    assert.equal(output.unavailable.mode,'unavailable');
    assert.equal(output.legacy.mode,'unavailable');
    assert.ok(!JSON.stringify(output.legacy).includes(alpha.name));
    assert.ok(!JSON.stringify(output.unavailable).includes(alpha.name));
});
test('two independent synthetic identities render actual templates and public projections',()=>{
    for(const [p,other] of [[alpha,beta],[beta,alpha]]){
        const settings={id:'app_settings',site_profile:state(p,other),palette_primary:'#123456'};
        const contact=render('/contact',settings);
        const admin=render('/admin/agent',settings);
        const md=render('/',settings);
        const manifest=JSON.parse(render('/manifest.json',settings));
        const adminManifest=JSON.parse(render('/admin/manifest.json',settings));
        const api=JSON.parse(render('/openapi.json',settings));
        assert.equal(api.info.title,p.name+' public discovery');
        assert.ok(contact.includes('aria-label="'+p.name+' home"'));
        assert.ok(contact.includes('mailto:'+p.public_email));
        assert.ok(contact.includes('content="'+p.name+'"'));
        assert.ok(admin.includes(p.admin_name));
        assert.ok(md.startsWith('# '+p.name));
        assert.equal(manifest.name,p.name);
        assert.equal(manifest.theme_color,'#123456');
        assert.deepEqual(manifest.icons,[]);
        assert.equal(adminManifest.name,p.short_name+' Admin');
        for(const value of [contact,admin,md,JSON.stringify(manifest),JSON.stringify(adminManifest),JSON.stringify(api)]){
            assert.ok(!value.includes(other.public_email),'Draft email leaked');
            assert.ok(!value.includes(other.name),'Draft identity leaked');
        }
        assert.ok(!contact.includes('mailto:nebolifestyleclinic@gmail.com'));
        assert.ok(!contact.includes('src="/assets/images/nebo-official-logo.jpg"'));
        assert.ok(!contact.includes('href="/assets/images/nebo-symbol.png"'));
        if(!p.address)assert.ok(!contact.includes('Find us on Google Maps'));
    }
    const failed=render('/contact',{id:'app_settings',site_profile:state(alpha)},true);
    assert.ok(failed.includes('Service website'));
    assert.ok(!failed.includes(alpha.public_email));
    assert.ok(!failed.includes('mailto:nebolifestyleclinic@gmail.com'));
    const noProfile=JSON.parse(render('/manifest.json',{id:'app_settings'}));
    assert.equal(noProfile.name,'Service website');
    assert.deepEqual(noProfile.icons,[]);
});

test('mail subjects use the published identity and article prompts never inherit the reference practice',()=>{
    for (const profile of [alpha,beta,null]) {
        const result=evaluate(String.raw`
            $cache=new ReflectionProperty(App\Services\SettingsService::class,'cache');
            $cache->setValue(null,$in);
            $site=new App\Services\SiteProfileService();
            $draft=(new ReflectionClass(App\Services\AgentDraftService::class))->newInstanceWithoutConstructor();
            $prompt=(new ReflectionMethod($draft,'prompt'))->invoke($draft,[['name'=>'content']],'first visit','');
            echo json_encode([$site->mailSubject('Test email'),$site->mailSubject('Appointment'),$prompt]);
        `,{id:'app_settings',site_profile:state(profile,{...beta,name:'Private draft'})});
        const suffix=profile?' - '+profile.name:'';
        assert.deepEqual(result.slice(0,2),['Test email'+suffix,'Appointment'+suffix]);
        assert.match(result[2],/first visit/);
        assert.doesNotMatch(result.join(' '),/Nebo|Private draft|product listing/i);
    }
});

test('transactional mail uses only published identity and an installation contact fallback',()=>{
    for (const profile of [alpha,{...beta,public_email:''}]) {
        const result=evaluate(String.raw`
            $cache=new ReflectionProperty(App\Services\SettingsService::class,'cache');
            $cache->setValue(null,$in);
            $mail=new App\Services\MailQueueService();
            $wrap=new ReflectionMethod($mail,'wrapHtml');
            echo json_encode([$wrap->invoke($mail,'<p>Message</p>'),$wrap->invoke($mail,'<p>Owner</p>','admin')]);
        `,{id:'app_settings',site_profile:state(profile,{...beta,name:'Private draft'})});
        for (const html of result) {
            assert.ok(html.includes(profile.name));
            assert.doesNotMatch(html,/nebo|Private draft|<img\b/i);
        }
        assert.ok(result[0].includes(profile.public_email?'mailto:'+profile.public_email:'http://profile-fixture.test/contact'));
        assert.match(result[1],/http:\/\/profile-fixture\.test\/admin/);
    }
});

test('only the configured reference host can select the bundled articles and legal documents',()=>{
    const result=evaluate(String.raw`
        $out=[];
        $_SERVER['HTTP_HOST']='www.nebowellness.com';
        foreach (['https://studio.example.test','https://www.nebowellness.com','https://nebowellness.com.example.test'] as $url) {
            $_SERVER['APP_URL']=$url;
            $blog=new App\Services\BlogService();
            $posts=(new ReflectionProperty($blog,'postsDir'))->getValue($blog);
            $history=new App\Services\BlogRevisionStore($posts);
            $out[]=[str_replace(app_path(),'', $posts),
                str_replace(app_path(),'', App\Services\SiteProfileService::contentPath('legal/terms.md')),
                (new ReflectionProperty($history,'root'))->getValue($history)];
        }
        echo json_encode($out);
    `);
    assert.deepEqual(result[0].slice(0,2),['/content/site/blog/posts','/content/site/legal/terms.md']);
    if (independent) assert.deepEqual(result[0],result[1], 'A copied host cannot activate bundled content');
    else {
        assert.deepEqual(result[1].slice(0,2),['/content/blog/posts','/content/legal/terms.md']);
        assert.notEqual(result[0][2],result[1][2]);
    }
    assert.deepEqual(result[0],result[2]);
    assert.equal(path.dirname(result[0][2]),path.dirname(root));
});

test('SMTP From follows only published identity unless the owner supplied a sender name',()=>{
    const from=(published,overrides={},options={})=>evaluate(String.raw`
        $cache=new ReflectionProperty(App\Services\SettingsService::class,'cache');
        $cache->setValue(null,$in['settings']);
        if ($in['failed']) (new ReflectionProperty(App\Services\SettingsService::class,'cacheFailed'))->setValue(null,true);
        if ($in['reference']) $_SERVER['APP_URL']='https://nebowellness.com';
        $mailer=new App\Services\SmtpMailer($in['overrides']+['mail_from_email'=>'sender@example.test']);
        $message=$mailer->buildMessage('customer@example.test','Example','<p>Message</p>');
        $headers=explode("\r\n\r\n",$message,2)[0];
        preg_match('/^From: (.+)$/m',str_replace("\r\n "," ",$headers),$match);
        echo json_encode(trim($match[1]));
    `,{settings:{id:'app_settings',site_profile:state(published,{...beta,name:'Private draft'})},
        overrides,failed:!!options.failed,reference:!!options.reference});
    const address='sender@example.test';
    assert.equal(from(alpha),alpha.name+' <'+address+'>');
    assert.equal(from(beta,{mail_from_name:'  '}),beta.name+' <'+address+'>');
    assert.equal(from(alpha,{smtp_from_name:'Legacy Team'}),'Legacy Team <'+address+'>');
    assert.equal(from(alpha,{mail_from_name:'Owner Team',smtp_from_name:'Legacy Team'}),'Owner Team <'+address+'>');
    assert.equal(from(alpha,{mail_from_name:'',smtp_from_name:'Legacy Team'}),alpha.name+' <'+address+'>');
    assert.equal(from(alpha,{mail_from_name:'Invalid\r\nBcc: hidden@example.test'}),alpha.name+' <'+address+'>');
    assert.equal(from(null),address);
    assert.equal(from(alpha,{},{failed:true}),address);
    assert.equal(from(null,{},{reference:true}),independent ? address : 'Nebo Lifestyle Clinic <'+address+'>');
    const name='Orchid, "Café" '+ '日本語'.repeat(16);
    const header=from({...alpha,name});
    const words=header.slice(0,-(' <'+address+'>').length).split(' ');
    assert.ok(words.length>1);
    const decoded=words.map(word=>{
        assert.match(word,/^=\?UTF-8\?B\?[a-zA-Z0-9+/=]+\?=$/);
        assert.ok(word.length<=75);
        return Buffer.from(word.slice(10,-2),'base64').toString('utf8');
    }).join('');
    assert.equal(decoded,name);
    assert.ok(header.endsWith(' <'+address+'>'));
});

test('Integrations leaves the sender override empty until an owner sets it',()=>{
    const field=overrides=>evaluate(String.raw`
        $secrets=$in;
        $csrf='fixture';
        $googleCallbackUri='https://profile-fixture.test/auth/google/callback';
        $probeTargets=[];
        ob_start();
        require app_path('views/admin/integrations.php');
        $html=ob_get_clean();
        preg_match('/<input name="mail_from_name"[^>]*>/',$html,$match);
        if (!str_contains($html,'id="mail-sender-help"') || str_contains($html,'placeholder="support@nebowellness.com"')) {
            throw new RuntimeException('Installation-specific mail guidance.');
        }
        echo json_encode($match[0]);
    `,overrides);
    assert.match(field({}),/value="" placeholder="Published site name"/);
    assert.match(field({smtp_from_name:'Earlier Team'}),/value="Earlier Team"/);
    assert.match(field({mail_from_name:'',smtp_from_name:'Earlier Team'}),/value=""/);
    assert.match(field({mail_from_name:'Orchid & Team'}),/value="Orchid &amp; Team"/);
});

function isolatedSite(t){
    const site=fs.mkdtempSync(path.join(require('node:os').tmpdir(),'profile-site-'));
    t.after(()=>fs.rmSync(site,{recursive:true,force:true}));
    fs.mkdirSync(path.join(site,'app'));
    fs.mkdirSync(path.join(site,'content/site'),{recursive:true});
    fs.copyFileSync(path.join(root,'app/bootstrap.php'),path.join(site,'app/bootstrap.php'));
    for (const name of ['app/Controllers','app/Services','app/Router.php','app/routes.php','config','integrations','views','storage/schema']) {
        fs.mkdirSync(path.dirname(path.join(site,name)),{recursive:true});
        fs.symlinkSync(path.join(root,name),path.join(site,name));
    }
    return site;
}

test('Support isolates installation topics, published contact details and customer links',t=>{
    const site=isolatedSite(t);
    fs.symlinkSync(path.join(root,'assets'),path.join(site,'assets'));
    if (independent) fs.writeFileSync(path.join(site,'content/support-navigation.yaml'),'  - section: Reference fixture\n      - /contact: Current Campaigns\n');
    else fs.copyFileSync(path.join(root,'content/support-navigation.yaml'),path.join(site,'content/support-navigation.yaml'));
    const base={id:'app_settings'},published={...base,site_profile:state(alpha,beta),clinic_phones:['+12025550123']};
    function page(settings,role='',reference=false) {
        const html=execFileSync('php',['-r',String.raw`
            session_save_path(getcwd());
            $_SERVER['REQUEST_URI']='/support';
            $_SERVER['REQUEST_METHOD']='GET';
            require 'app/bootstrap.php';
            $input=json_decode(stream_get_contents(STDIN),true,flags:JSON_THROW_ON_ERROR);
            (new ReflectionProperty(App\Services\SettingsService::class,'cache'))->setValue(null,$input['settings']);
            if ($input['role']!=='') $_SESSION['user']=['role'=>$input['role'],'email'=>'user@example.test'];
            (new App\Router(require app_path('app/routes.php')))->dispatch('GET','/support');
        `],{cwd:site,env:{...env,APP_URL:reference?'https://nebowellness.com':env.APP_URL},input:JSON.stringify({settings,role}),encoding:'utf8'});
        const grid=html.match(/<nav class="support-grid"[^>]*>([\s\S]*?)<\/nav>/)[1];
        return {html,grid};
    }
    for(const settings of [base,{...base,site_profile:state(null,beta)}]){
        const {html,grid}=page(settings);
        assert.match(html,/<title>Support – Service website<\/title>/);
        assert.match(html,/name="robots" content="noindex, nofollow"/);
        assert.doesNotMatch(grid,/mailto:|tel:|Current Campaigns|\/account\//);
        assert.match(grid,/href="\/contact#contact-form"/);
        assert.match(grid,/href="\/login"/);
    }
    const {html,grid}=page(published);
    assert.match(html,/<title>Support – Orchid Studio<\/title>/);
    assert.match(html,/property="og:title" content="Support – Orchid Studio"/);
    assert.match(html,/name="twitter:title" content="Support – Orchid Studio"/);
    assert.doesNotMatch(html,/Cedar Services|cedar@example.test|Nebo Lifestyle Clinic/);
    assert.match(grid,/href="mailto:orchid@example.test"/);assert.match(grid,/href="tel:\+12025550123"/);
    assert.match(grid,/href="\/campaigns"/);assert.match(grid,/href="\/blog"/);
    const off={...published,module_campaigns:'0',module_blog:'0'};
    assert.doesNotMatch(page(off).grid,/Programs|Campaigns|\/campaigns|\/blog/);
    const customer=page(published,'customer').grid;
    for(const link of ['/account/therapy','/account/dashboard/install','/account/dashboard/orders'])assert.ok(customer.includes('href="'+link+'"'));
    assert.doesNotMatch(page(published,'admin').grid,/\/account\/|\/login|\/register/);
    if (independent) assert.doesNotMatch(page(base,'',true).grid,/Current Campaigns/);
    else assert.match(page(base,'',true).grid,/Current Campaigns/);
    fs.writeFileSync(path.join(site,'content/site/support-navigation.yaml'),[
        '  - section: Studio help','      - /contact#contact-form: Ask the studio',
        '      - /blog?tag=updates: News','      - /campaigns#list: Offerings',
        '      - /account/therapy#requests: Requests','      - //outside.example.test: External',
    ].join('\n'));
    const custom=page(off).grid;
    assert.match(custom,/Studio help/);assert.match(custom,/Ask the studio/);
    assert.doesNotMatch(custom,/Current Campaigns|External|Requests|News|Offerings/);
    assert.match(page(published,'customer').grid,/Requests/);
});

test('independent published brands discard bundled artwork without removing their own uploads',()=>{
    const settings={id:'app_settings',site_profile:state(alpha,beta),
        logo_url:'/assets/images/nebo-official-logo.jpg',favicon_url:'/assets/images/nebo-symbol.png'};
    for(const route of ['/contact','/admin/agent','/manifest.json','/admin/manifest.json']){
        assert.doesNotMatch(render(route,settings),/nebo-official-logo|nebo-symbol/);
    }
    const reference=evaluate(String.raw`
        $_SERVER['APP_URL']='https://nebowellness.com';
        $p=App\Services\SiteProfileService::resolve($in);
        echo json_encode([$p['logo_url'],$p['favicon_url']]);
    `,settings);
    assert.deepEqual(reference,independent ? ['', ''] : [settings.logo_url,settings.favicon_url]);
});

test('only available installation artwork reaches the public site, SEO and Appearance preview',t=>{
    const site=isolatedSite(t);
    fs.mkdirSync(path.join(site,'assets/images/brand'),{recursive:true});
    for(const file of fs.readdirSync(path.join(root,'assets')).filter(name=>name.endsWith('.js'))) {
        fs.symlinkSync(path.join(root,'assets',file),path.join(site,'assets',file));
    }
    const png=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=','base64');
    const logo='/assets/images/brand/logo-'+'a'.repeat(32)+'.png';
    const favicon='/assets/images/brand/favicon-'+'b'.repeat(32)+'.png';
    const settings={id:'app_settings',site_profile:state(alpha,beta),logo_url:logo,favicon_url:favicon};
    const inspect=(row=settings)=>JSON.parse(execFileSync('php',['-r',String.raw`
        session_save_path(getcwd());
        $_SERVER['REQUEST_URI']='/contact';
        $_SERVER['REQUEST_METHOD']='GET';
        require 'app/bootstrap.php';
        $row=json_decode(stream_get_contents(STDIN),true,flags:JSON_THROW_ON_ERROR);
        (new ReflectionProperty(App\Services\SettingsService::class,'cache'))->setValue(null,$row);
        $preview=array_map([App\Services\SiteProfileService::class,'imagePath'],[$row['logo_url'],$row['favicon_url']]);
        ob_start();
        (new App\Router(require app_path('app/routes.php')))->dispatch('GET','/contact');
        echo json_encode(['html'=>ob_get_clean(),'preview'=>$preview]);
    `],{cwd:site,env,input:JSON.stringify(row),encoding:'utf8'}));
    const fallback=()=>{
        const {html,preview}=inspect();
        assert.deepEqual(preview,['','']);
        assert.equal((html.match(/class="brand__text">Orchid Studio</g)||[]).length,2);
        assert.doesNotMatch(html,/images\/brand\/|property="og:image"|name="twitter:image"|rel="(?:icon|apple-touch-icon)"|nebo-official-logo|nebo-symbol/);
    };
    const available=row=>{
        const {html,preview}=inspect(row);
        assert.deepEqual(preview,[row.logo_url,row.favicon_url]);
        assert.ok(html.includes('src="'+row.logo_url+'"'));
        assert.ok(html.includes('rel="icon" type="image/png" href="'+row.favicon_url+'"'));
        assert.ok(html.includes('property="og:image" content="http://profile-fixture.test'+row.logo_url+'"'));
    };
    fallback();
    const files=[logo,favicon].map(url=>path.join(site,url));
    for(const file of files)fs.writeFileSync(file,png);
    available(settings);
    assert.deepEqual(inspect({...settings,site_profile:state(null,beta)}).preview,[logo,favicon]);
    for(const file of files)fs.chmodSync(file,0);
    fallback();
    for(const file of files)fs.chmodSync(file,0o600);
    available(settings);
    fs.unlinkSync(files[0]);
    assert.deepEqual(inspect().preview,['',favicon]);
    fs.symlinkSync(files[1],files[0]);
    assert.deepEqual(inspect().preview,['',favicon]);
    fs.unlinkSync(files[0]);fs.writeFileSync(files[0],'invalid');fs.writeFileSync(files[1],'');
    fallback();
    const legacy={...settings,logo_url:'/assets/images/brand/local-logo.png',favicon_url:'/assets/images/brand/local-icon.png'};
    for(const url of [legacy.logo_url,legacy.favicon_url])fs.writeFileSync(path.join(site,url),png);
    available(legacy);
    for(const bad of ['https://other.test/logo.png','/assets/images/../other.png',[],null]){
        assert.deepEqual(inspect({...legacy,logo_url:bad}).preview,['',legacy.favicon_url]);
    }
});

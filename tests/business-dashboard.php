<?php
use App\Services\BusinessDashboardService;

$tests['Owner dashboard separates confirmed bookings, enquiries, ticket sources and all-date queues'] = function (): void {
    $now = strtotime('2026-11-12 12:00 UTC');
    $start = strtotime('2026-11-06 00:00 UTC');
    $scheduled = ['booking_owner'=>'private-owner','status'=>'confirmed','created_at'=>$start-1,'confirmed_at'=>gmdate('c',$start),'start'=>$now+3600];
    $bookings = [$scheduled, ['status'=>'confirmed','confirmed_at'=>$now]];
    foreach (['held','cancelled','payment_pending','payment_review','requested'] as $status) {
        $bookings[] = ['status'=>$status] + $scheduled;
    }
    $enquiries = [
        ['status'=>'read','created_at'=>(string)$start,'message'=>'private-message'],
        ['status'=>'new','created_at'=>$start - 1], ['status'=>'closed','created_at'=>$now],
        ['status'=>'new','created_at'=>$start - 15 * 86400], ['status'=>'closed','created_at'=>$now + 1],
    ];
    $tickets = [
        ['status'=>'open','created_at'=>gmdate('c',$now),'context'=>'support chat'],
        ['status'=>'answered','created_at'=>$start,'message'=>'private-message'],
        ['status'=>'closed','created_at'=>$now,'context'=>'manual'],
        ['status'=>'open','created_at'=>$start - 1],
    ];
    $summary = BusinessDashboardService::summarise($bookings, $enquiries, $tickets, $start, $now, 7);
    assertSame(['current'=>1,'previous'=>0],$summary['metrics']['bookings'],'Use confirmation date and exclude holds, reviews and historical requests');
    assertSame(['current'=>2,'previous'=>1],$summary['metrics']['enquiries'],'Unix dates and exact period boundaries');
    assertSame(['current'=>3,'previous'=>1],$summary['metrics']['tickets'],'Ticket volume includes resolved work');
    assertSame(['reviews'=>1,'new'=>2,'open'=>2],$summary['queue'],'All-date actionable counts exclude closed and answered tickets');
    assertSame(1,$summary['chat'],'Only explicit chat attribution');
    assertSame([['confirmed'=>$start,'start'=>$now+3600]],$summary['recent'],'Only scheduled times leave the service');
    assertTrue(!str_contains(json_encode($summary),'private-'),'Summary omits record content');
    $long = BusinessDashboardService::summarise([], $enquiries, [], $start - 23*86400, $now, 30);
    assertSame(4,$long['metrics']['enquiries']['current'],'Thirty-day selection includes earlier submissions');
};

$tests['Owner dashboard preserves no-script access, module gates and per-source failure states'] = function (): void {
    $now = strtotime('2026-11-12 12:00 UTC');
    $start = strtotime('2026-11-06 00:00 UTC');
    $business = BusinessDashboardService::summarise(null, [], null, $start, $now, 7)
        + ['blog'=>false,'drafts'=>null,'days'=>7,'start'=>$start,'now'=>$now];
    $views = ['state'=>'deferred','note'=>'Load GA4 views','value'=>'—'];
    ob_start();
    require app_path('views/admin/dashboard.php');
    $html = ob_get_clean();
    assertSame(['reviews'=>null,'new'=>0,'open'=>null],$business['queue'],'Unavailable and empty are distinct');
    foreach (['Sessions are temporarily unavailable', 'href="/admin?days=7&amp;views=1"', 'href="/admin?days=30"', '/admin/support-tickets?status=open', 'Load GA4 views'] as $needle) {
        assertTrue(str_contains($html,$needle),'Expected dashboard output '.$needle);
    }
    foreach (['/admin/blog','Agent health','provider-performance','/admin/products','/admin/orders'] as $needle) {
        assertTrue(!str_contains($html,$needle),'Disabled or unrelated dashboard content '.$needle);
    }
};

$tests['Dashboard and deferred view totals require an owner session'] = function (): void {
    $request = static function (string $role, string $format): string {
        $code = <<<'CODE'
            putenv('BAPX_TEST_MODE=1');
            putenv('BAPX_MYSQL_HOST=127.0.0.1');
            putenv('BAPX_MYSQL_PORT=1');
            putenv('BAPX_REMOTE_DB_URL=http://127.0.0.1:1/remotedb');
            $_SERVER['REQUEST_METHOD']='GET';
            $_SERVER['REQUEST_URI']='/admin?days=30&views=1';
            $_SERVER['HTTP_ACCEPT']=$argv[2];
            $_GET=['days'=>'30','views'=>'1'];
            require 'app/bootstrap.php';
            $_SESSION=[];
            if ($argv[1] !== 'guest') $_SESSION['user']=['role'=>$argv[1]];
            (new App\Controllers\AdminController())->dashboard();
        CODE;
        $process = proc_open([PHP_BINARY,'-d','disable_functions=curl_exec,mail','-r',$code,$role,$format],
            [1=>['pipe','w'],2=>['pipe','w']],$pipes,app_path());
        if (!$process) throw new RuntimeException('Unable to run owner route fixture');
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        assertSame(0,proc_close($process),'Owner fixture exited successfully');
        assertSame('',$err,'No owner fixture warnings');
        return $out;
    };
    foreach (['guest','customer'] as $role) {
        foreach (['text/html','application/json'] as $format) {
            assertSame('', $request($role,$format),'No dashboard information for '.$role);
        }
    }
    $page = $request('admin','text/html');
    assertTrue(str_contains($page,'Business overview') && str_contains($page,'selected 30 days'),'Owner can review the full month without scripts');
    $result = json_decode($request('admin','application/json'),true,flags:JSON_THROW_ON_ERROR);
    assertSame(['value'=>'—','note'=>'Set up GA4 reporting','state'=>'setup'],$result,'Only display fields are returned');
};

$tests['Opt-in counters require rendered guest pages and separate daily totals from enquiries'] = function (): void {
    $metrics=\App\Services\PageMetricsService::class;
    $session=[];
    $now=strtotime('2026-11-12 12:00 UTC');
    $start=strtotime('2026-11-06 00:00 UTC');
    $campaign=['id'=>'public-id','slug'=>'coaching','title'=>'Coaching','status'=>'published'];
    foreach (['public/book','public/contact','admin/dashboard','public/login','public/privacy'] as $view) {
        assertSame('',$metrics::issue($session,$view,null,$now),'No measurement for private or form pages');
    }
    $ticket=$metrics::issue($session,'public/campaign',$campaign,$now);
    $input=['ticket'=>$ticket,'event'=>'views'];
    assertSame(null,$metrics::consume($session,$input,$now),'Requires consent');
    $input['consent']='1';
    assertSame(null,$metrics::consume($session,$input,$now+1800),'Expired ticket');
    [$key,$event]=$metrics::consume($session,$input,$now);
    assertSame(null,$metrics::consume($session,$input,$now),'Block duplicate');
    assertSame('clicks',$metrics::consume($session,['event'=>'clicks']+$input,$now)[1],'Separate click');
    assertTrue(!str_contains($key,'coaching') && !str_contains($key,'public-id'),'Opaque daily key');
    $session['user']=['role'=>'admin'];
    assertSame('',$metrics::issue($session,'public/home',null,$now),'Signed in');
    $counts=[['id'=>$key,'views'=>10,'clicks'=>3], ['id'=>str_replace('20261112','20261106',$key),'views'=>5,'clicks'=>1],
        ['id'=>str_replace('20261112','20261105',$key),'views'=>50,'clicks'=>5]];
    $leads=[['campaign_slug'=>'coaching','created_at'=>$start],['campaign_id'=>'public-id','created_at'=>$now],
        ['campaign_id'=>'different','campaign_slug'=>'coaching','created_at'=>$now],['campaign_slug'=>'coaching','created_at'=>$start-1]];
    $traffic=BusinessDashboardService::traffic([$campaign,['status'=>'draft']],$counts,$leads,$start,$now);
    assertSame(7,count($traffic['daily']),'Seven dates');
    assertSame(15,array_sum($traffic['daily']),'Only selected range');
    assertSame([['title'=>'Coaching','slug'=>'coaching','views'=>15,'clicks'=>4,'enquiries'=>2]],$traffic['campaigns'],'Published totals');
    assertSame(null,BusinessDashboardService::traffic([$campaign],null,[],$start,$now)['campaigns'][0]['views'],'Outage is not zero');
};

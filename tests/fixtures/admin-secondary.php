<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || getenv('BAPX_TEST_MODE') !== '1') exit(2);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = $argv[1] ?? '';
$_SERVER['HTTP_HOST'] = 'fixture.test';
require __DIR__ . '/../../app/bootstrap.php';
$_SESSION['csrf_token'] = 'fixture-csrf';
$_SESSION['user'] = ['role'=>'admin', 'email'=>'owner@example.test'];
(new ReflectionProperty(App\Services\SettingsService::class, 'cache'))->setValue(null, ['id'=>'app_settings']);
parse_str((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY), $query);

$people = $tickets = [];
for ($i = 0; $i < 12; $i++) {
    $address = "fixture$i@example.test";
    $people[] = ['email'=>$address, 'account'=>true, 'name'=>"Fixture $i", 'counts'=>['sessions'=>1]];
    $tickets[] = ['id'=>sprintf('%032d', $i), 'customer_email'=>$address, 'message'=>'A question about this programme.', 'status'=>'open'];
}
$requestId = str_repeat('a', 32);
$timeline = [
    ['source'=>'therapy_sessions', 'id'=>$requestId, 'label'=>'Therapy request', 'date'=>'2026-01-21', 'status'=>'requested'],
    ['source'=>'support_tickets', 'id'=>$tickets[3]['id'], 'label'=>'Ticket', 'date'=>'2026-01-20', 'status'=>'open'],
];
$search = $query['q'] ?? '';
switch (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)) {
    case '/admin/customers':
        $view = 'customers';
        $pageTitle = 'Customers';
        $email = $query['email'] ?? '';
        $unavailable = isset($query['outage']);
        $items = $people;
        if ($unavailable || isset($query['empty'])) $items = $timeline = [];
        break;
    case '/admin/support-tickets':
        $view = 'support-inbox';
        $pageTitle = 'Support tickets';
        $counts = ['all'=>12, 'open'=>12, 'answered'=>0, 'closed'=>0];
        $filter = $query['status'] ?? 'all';
        $selected = $tickets[(int)($query['ticket'] ?? 0)];
        break;
    case '/admin/therapy':
        $view = 'therapy';
        $pageTitle = 'Therapy requests';
        $team = [];
        $timezone = 'UTC';
        $requests = [['id'=>$requestId, 'revision'=>1, 'campaign_title'=>'Test programme', 'status'=>'requested', 'payment_status'=>'none']];
        break;
    case '/admin/appointments':
        $view = 'list';
        $pageTitle = $title = 'Sessions';
        $collection = 'appointments';
        $items = [];
        for ($i = 1; $i <= 23; $i++) {
            $items[] = ['id'=>"session$i", 'customer_email'=>"guest$i@example.test", 'mode'=>'online'];
        }
        break;
    case '/admin/email-inbox':
    case '/admin/email-outbox':
        $view = 'mailbox';
        $box = str_ends_with($_SERVER['REQUEST_URI'], 'inbox') ? 'inbox' : 'outbox';
        $pageTitle = $title = 'Email ' . $box;
        $items = [];
        foreach ([str_repeat('A', 176) . '₹₹₹₹', str_repeat('A', 175) . '🌿🌿', str_repeat('B', 181), '<b>Short ₹</b>'] as $body) {
            $items[] = ['subject'=>'Fixture', 'body'=>$body, 'from_email'=>'guest@example.test', 'to_email'=>'owner@example.test'];
        }
        break;
    default:
        exit(2);
}
$viewFile = app_path('views/admin/' . $view . '.php');
require app_path('views/layouts/admin.php');

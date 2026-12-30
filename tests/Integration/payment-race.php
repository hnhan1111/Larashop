<?php

use App\Models\Order;
use App\Models\Sku;
use App\Models\User;
use App\Services\BankWebhook;
use App\Services\Checkout;
use App\Services\Vnpay;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

set_exception_handler(function (Throwable $error): void {
    fwrite(STDERR, get_class($error).' at '.basename($error->getFile()).':'.$error->getLine().PHP_EOL);
    exit(1);
});

if (! $app->environment('testing') || $app->configurationIsCached()) {
    throw new RuntimeException('Run with APP_ENV=testing and no config cache.');
}

$worker = ($argv[1] ?? '') === 'worker';
$method = ($argv[$worker ? 4 : 1] ?? '') === 'vnpay' ? 'vnpay' : 'bank';
$maria = getenv('LARASHOP_RACE_MARIADB') === '1';
if ($maria && (config('database.default') !== 'mysql'
    || config('database.connections.mysql.host') !== '127.0.0.1'
    || filled(config('database.connections.mysql.url'))
    || filled(config('database.connections.mysql.unix_socket'))
    || ! preg_match('/^larashop_race_[a-f0-9]+$/D', config('database.connections.mysql.database')))) {
    throw new RuntimeException('Use a new local larashop_race_<hex> test schema.');
}
$nonce = $worker ? $argv[2] : bin2hex(random_bytes(12));
if (! preg_match('/^[a-f0-9]{24}$/D', $nonce)) {
    throw new RuntimeException('Invalid test run.');
}
$dir = sys_get_temp_dir().'/larashop-payment-'.$nonce;
$db = $dir.'/race.sqlite';
if (! $worker && (! mkdir($dir, 0700) || ! touch($db))) {
    throw new RuntimeException('Cannot create temporary database.');
}
config([
    'database.default' => 'race',
    'database.connections.race' => $maria ? config('database.connections.mysql') : [
        'driver' => 'sqlite', 'database' => $db, 'foreign_key_constraints' => true,
        'busy_timeout' => 10000, 'transaction_mode' => 'DEFERRED',
    ],
    'cache.default' => 'array',
    'app.key' => hash('sha256', $nonce),
    'shop.vnpay' => ['terminal' => 'DEMO', 'secret' => hash('sha256', 'test-vnp'.$nonce)],
    'shop.bank_transfer' => ['bank' => 'DemoBank', 'account' => '000123', 'holder' => 'SIMULATION'],
    'shop.sepay' => ['mode' => 'simulation', 'secret' => hash('sha256', 'test'.$nonce), 'gateway' => 'DemoBank'],
]);
DB::setDefaultConnection('race');

function awaitBarrier(string $path): void
{
    $deadline = microtime(true) + 15;
    while (! is_file($path)) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Barrier timeout.');
        }
        usleep(10000);
    }
}

if ($worker) {
    $order = Order::whereIntent('race')->sole();
    $body = json_encode([
        'id' => 100, 'gateway' => 'DemoBank', 'accountNumber' => '000123', 'transferType' => 'in',
        'transferAmount' => $order->total, 'content' => $order->code,
    ]);
    $ts = time();
    $request = Request::create('/payments/sepay/webhook', 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_X_SEPAY_TIMESTAMP' => (string) $ts,
        'HTTP_X_SEPAY_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$body, config('shop.sepay.secret')),
    ], $body);
    touch($dir.'/ready-'.(int) $argv[3]);
    awaitBarrier($dir.'/go');
    if ($method === 'vnpay') {
        $gateway = app(Vnpay::class);
        $fields = [
            'vnp_TmnCode' => 'DEMO', 'vnp_TxnRef' => $order->code, 'vnp_Amount' => (string) ($order->total * 100),
            'vnp_ResponseCode' => '00', 'vnp_TransactionStatus' => '00', 'vnp_TransactionNo' => '123456',
        ];
        $result = $gateway->ipn($fields + ['vnp_SecureHash' => $gateway->sign($fields)], app(Checkout::class));
        echo $result['RspCode'];
    } else {
        app(BankWebhook::class)->handle($request);
    }
    exit(0);
}

$workers = [];
try {
    if ($maria && (! str_contains(DB::selectOne('select version() as version')->version, 'MariaDB')
        || DB::select('show tables'))) {
        throw new RuntimeException('MariaDB race schema must be empty.');
    }
    if (Artisan::call('migrate', ['--database' => 'race', '--seed' => true, '--force' => true]) !== 0) {
        throw new RuntimeException('Isolated migration failed.');
    }
    $sku = Sku::whereSku('OX-1')->sole();
    $buyer = User::factory()->create(['cart' => ['items' => [$sku->id => 1]]]);
    $order = app(Checkout::class)->place($buyer, [
        'name' => 'Demo', 'phone' => '0900000000', 'address' => 'Test only',
        'checkout_token' => 'race', 'method' => $method,
    ]);
    foreach ([1, 2] as $id) {
        $process = new Process([PHP_BINARY, __FILE__, 'worker', $nonce, $id, $method]);
        $process->start();
        $workers[] = $process;
    }
    awaitBarrier($dir.'/ready-1');
    awaitBarrier($dir.'/ready-2');
    touch($dir.'/go');
    foreach ($workers as $process) {
        if ($process->wait() !== 0) {
            throw new RuntimeException('Worker failed: '.$process->getErrorOutput());
        }
    }
    if ($method === 'vnpay') {
        $codes = array_map(fn ($p) => trim($p->getOutput()), $workers);
        sort($codes);
        if ($codes !== ['00', '02']) {
            throw new RuntimeException('Expected one success and one duplicate.');
        }
    }
    if ($order->refresh()->payment_status !== 'paid' || $order->paid_amount != $order->total
        || $order->payments()->count() !== 1 || DB::table('bank_events')->count() !== (int) ($method === 'bank')
        || $sku->fresh()->stock != $sku->stock - 1) {
        throw new RuntimeException('Unexpected balance, event count or stock.');
    }
    $engine = $maria ? 'MariaDB' : 'SQLite';
    echo "PASS $engine SIMULATION ($method): 2 workers, 1 payment, stock -1\n";
} finally {
    foreach ($workers as $process) {
        $process->stop();
    }
    DB::purge('race');
    foreach (['ready-1', 'ready-2', 'go', 'race.sqlite', 'race.sqlite-journal'] as $name) {
        if (is_file($dir.'/'.$name)) {
            unlink($dir.'/'.$name);
        }
    }
    rmdir($dir);
}

<?php

use App\Models\Order;
use App\Models\Sku;
use App\Models\User;
use App\Services\BankWebhook;
use App\Services\Checkout;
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
$method = $argv[$worker ? 4 : 1] ?? 'bank';
if (! in_array($method, ['bank', 'split', 'expire', 'manual'], true)) {
    throw new RuntimeException('Unknown race');
}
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
    'app.key' => 'base64:'.base64_encode(hash('sha256', $nonce, true)),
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
        'transactionDate' => $order->created_at->format('Y-m-d H:i:s'), 'referenceCode' => 'R'.($method === 'split' ? $argv[3] : 'A'),
        'id' => $method === 'split' ? 100 + (int) $argv[3] : 100, 'gateway' => 'DemoBank', 'accountNumber' => '000123', 'transferType' => 'in',
        'transferAmount' => $method === 'split' ? ($argv[3] == 1 ? 100000 : $order->total - 100000) : $order->total, 'content' => $order->code,
    ]);
    $ts = time();
    $request = Request::create('/payments/sepay/webhook', 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_X_SEPAY_TIMESTAMP' => (string) $ts,
        'HTTP_X_SEPAY_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$body, config('shop.sepay.secret')),
    ], $body);
    touch($dir.'/ready-'.(int) $argv[3]);
    awaitBarrier($dir.'/go');
    if ($argv[3] == 2 && $method === 'expire') {
        Artisan::call('shop:expire-orders');
    } elseif ($argv[3] == 2 && $method === 'manual') {
        DB::transaction(fn () => app(BankWebhook::class)->link(DB::table('bank_events')->where('external_id', 'sepay:simulation:98')->first()->id, $order->code, User::whereRole('owner')->firstOrFail(), 'Kiểm tra thủ công'), 5);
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
        'checkout_token' => 'race', 'method' => 'bank',
    ]);
    if ($method === 'expire') {
        $order->update(['expires_at' => now()->subMinute()]);
    }
    if ($method === 'manual') {
        User::factory()->create(['role' => 'owner']);
        DB::table('bank_events')->insert(['external_id' => 'sepay:simulation:98', 'digest' => hash('sha256', 'test'), 'destination' => hash_hmac('sha256', 'demobank:000123', config('app.key')), 'reference' => 'REF-M', 'amount' => 10000, 'state' => 'invalid_memo']);
    }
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
            fwrite(STDERR, $process->getErrorOutput());
            throw new RuntimeException('Worker failed');
        }
    }
    $n = in_array($method, ['split', 'manual']) ? 2 : 1;
    $expected = match ($method) {
        'expire' => 'review','manual' => 'overpaid',default => 'paid'
    };
    if ($order->refresh()->payment_status !== $expected || $order->paid_amount != $order->total + ($method === 'manual' ? 10000 : 0)
       || $order->payments()->count() !== $n || DB::table('bank_events')->count() !== $n
       || $sku->fresh()->stock != $sku->stock - ($method === 'expire' ? 0 : 1)
       || ($method === 'expire' && (! $order->released_at || $order->status !== 'cancelled'))) {
        throw new RuntimeException('Unexpected ledger or stock');
    }
    $engine = $maria ? 'MariaDB' : 'SQLite';
    echo "PASS $engine SIMULATION ($method): 2 workers, $n payment(s), $expected, stock verified\n";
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

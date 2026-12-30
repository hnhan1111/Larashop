<?php

use App\Models\Order;
use App\Models\Sku;
use App\Models\User;
use App\Services\Checkout;
use App\Services\Vnpay;
use Illuminate\Contracts\Console\Kernel;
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
if (! $worker && ($argv[1] ?? 'vnpay') !== 'vnpay') {
    throw new InvalidArgumentException('Usage: php tests/Integration/payment-race.php vnpay');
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
    'database.connections.race' => [
        'driver' => 'sqlite', 'database' => $db, 'foreign_key_constraints' => true,
        'busy_timeout' => 10000, 'transaction_mode' => 'DEFERRED',
    ],
    'cache.default' => 'array',
    'app.key' => hash('sha256', $nonce),
    'shop.vnpay' => ['terminal' => 'DEMO', 'secret' => hash('sha256', 'test-vnp'.$nonce)],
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
    touch($dir.'/ready-'.(int) $argv[3]);
    awaitBarrier($dir.'/go');
    $gateway = app(Vnpay::class);
    $fields = [
        'vnp_TmnCode' => 'DEMO', 'vnp_TxnRef' => $order->code, 'vnp_Amount' => (string) ($order->total * 100),
        'vnp_ResponseCode' => '00', 'vnp_TransactionStatus' => '00', 'vnp_TransactionNo' => '123456',
    ];
    $result = $gateway->ipn($fields + ['vnp_SecureHash' => $gateway->sign($fields)], app(Checkout::class));
    echo $result['RspCode'];
    exit(0);
}

$workers = [];
try {
    if (Artisan::call('migrate', ['--database' => 'race', '--seed' => true, '--force' => true]) !== 0) {
        throw new RuntimeException('Isolated migration failed.');
    }
    $sku = Sku::whereSku('OX-1')->sole();
    $buyer = User::factory()->create(['cart' => ['items' => [$sku->id => 1]]]);
    $order = app(Checkout::class)->place($buyer, [
        'name' => 'Demo', 'phone' => '0900000000', 'address' => 'Test only',
        'checkout_token' => 'race', 'method' => 'vnpay',
    ]);
    foreach ([1, 2] as $id) {
        $process = new Process([PHP_BINARY, __FILE__, 'worker', $nonce, $id]);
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
    $codes = array_map(fn ($p) => trim($p->getOutput()), $workers);
    sort($codes);
    if ($codes !== ['00', '02']) {
        throw new RuntimeException('Expected one success and one duplicate.');
    }
    if ($order->refresh()->payment_status !== 'paid' || $order->paid_amount != $order->total
        || $order->payments()->count() !== 1
        || $sku->fresh()->stock != $sku->stock - 1) {
        throw new RuntimeException('Unexpected balance, payment count or stock.');
    }
    echo "PASS SQLite SIMULATION (vnpay): 2 workers, 1 payment, stock -1\n";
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

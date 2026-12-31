<?php

use App\Models\Order;
use App\Models\Sku;
use App\Models\User;
use App\Services\Checkout;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || config('database.default') !== 'mysql'
    || config('database.connections.mysql.host') !== '127.0.0.1' || filled(config('database.connections.mysql.url'))
    || ! preg_match('/^larashop_race_[a-f0-9]+$/D', config('database.connections.mysql.database'))) {
    fwrite(STDERR, "This test requires a dedicated, local MariaDB schema named larashop_race_<hex>.\n");
    exit(2);
}

if (($argv[1] ?? null) === 'worker') {
    [, , $barrier, $userId, $intent] = $argv;
    touch($barrier.'/ready-'.$intent);
    $deadline = microtime(true) + 15;
    while (! is_file($barrier.'/go')) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Checkout start barrier timed out.');
        }
        usleep(10000);
    }

    try {
        app(Checkout::class)->place(User::findOrFail($userId), [
            'name' => 'Test customer', 'phone' => '0900000000', 'address' => 'Test only',
            'checkout_token' => $intent, 'method' => 'cod',
        ]);
        echo "accepted\n";
    } catch (ValidationException $exception) {
        if (! isset($exception->errors()['checkout'])) {
            throw $exception;
        }
        echo "rejected\n";
    }
    exit(0);
}

if (DB::select('show tables') || ! str_contains(DB::selectOne('select version() as v')->v, 'MariaDB')) {
    throw new RuntimeException('Need empty MariaDB');
}
if (Artisan::call('migrate', ['--seed' => true, '--force' => true]) !== 0) {
    throw new RuntimeException('Failed to prepare the isolated schema.');
}
$sku = Sku::where('sku', 'OX-1')->sole();
$sku->update(['stock' => 1]);
$barrier = sys_get_temp_dir().'/larashop-race-'.bin2hex(random_bytes(8));
if (! mkdir($barrier, 0700)) {
    throw new RuntimeException('Failed to create the checkout start barrier.');
}

$workers = [];
$intents = ['race-a', 'race-b'];
try {
    foreach ($intents as $intent) {
        $user = User::factory()->create(['cart' => ['items' => [$sku->id => 1]]]);
        $worker = new Process([PHP_BINARY, __FILE__, 'worker', $barrier, (string) $user->id, $intent]);
        $worker->setTimeout(30);
        $worker->start();
        $workers[] = $worker;
    }

    $deadline = microtime(true) + 15;
    while (! is_file($barrier.'/ready-race-a') || ! is_file($barrier.'/ready-race-b')) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('The two checkout workers did not reach the barrier.');
        }
        usleep(10000);
    }
    touch($barrier.'/go');

    $results = [];
    foreach ($workers as $worker) {
        if ($worker->wait() !== 0) {
            throw new RuntimeException('A checkout worker failed: '.$worker->getErrorOutput());
        }
        $results[] = trim($worker->getOutput());
    }
    sort($results);
    $orders = Order::whereIn('intent', $intents)->count();
    $stock = $sku->fresh()->stock;
    printf("SIMULATION MariaDB %s\nBuyers: %s\nOrders created: %d\nFinal stock: %d\n", DB::selectOne('select version() as version')->version, implode(', ', $results), $orders, $stock);
    if ($results !== ['accepted', 'rejected'] || $orders !== 1 || $stock !== 0) {
        throw new RuntimeException('Concurrent checkouts did not preserve stock and order consistency.');
    }
} finally {
    foreach ($workers as $worker) {
        if ($worker->isRunning()) {
            $worker->stop(1);
        }
    }
    foreach (['ready-race-a', 'ready-race-b', 'go'] as $file) {
        if (is_file($barrier.'/'.$file)) {
            unlink($barrier.'/'.$file);
        }
    }
    rmdir($barrier);
}

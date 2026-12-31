<?php

use App\Models\Order;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || $app->configurationIsCached() || config('database.default') !== 'mysql' || config('database.connections.mysql.host') !== '127.0.0.1' || filled(config('database.connections.mysql.url')) || filled(config('database.connections.mysql.unix_socket')) || ! preg_match('/^larashop_race_[a-f0-9]+$/D', config('database.connections.mysql.database')) || DB::select('show tables')) {
    throw new RuntimeException('Need fresh local test schema');
}
$files = array_filter(glob('database/migrations/*.php'), fn ($p) => basename($p) < '2027');
if (Artisan::call('migrate', ['--path' => array_values($files), '--seed' => true]) !== 0 || Schema::hasTable('refund_requests')) {
    throw new RuntimeException('Baseline failed');
}
$o = Order::firstOrFail();
$o->update(['method' => 'vnpay']);
$o->payments()->create(['event_key' => hash('sha256', 'demo'), 'amount' => 500000, 'result' => 'paid', 'transaction_no' => 'LEGACY', 'payload' => []]);
$snapshot = fn () => array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->toJson(), ['orders', 'payments', 'skus', 'users']);
$before = $snapshot();
if (Artisan::call('migrate') !== 0 || ! Schema::hasTable('refund_requests') || ! Schema::hasColumn('bank_events', 'memo') || $snapshot() !== $before) {
    throw new RuntimeException('Upgrade mismatch');
}
echo "PASS MariaDB upgrade: orders, legacy payment, SKUs and users unchanged\n";

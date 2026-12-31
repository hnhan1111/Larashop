<?php

use App\Models\Order;
use App\Models\User;
use App\Services\BankWebhook;
use App\Services\Checkout;
use Database\Seeders\MenswearCatalogSeeder;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('shop:expire-orders', function () {
    Order::whereIn('payment_status', ['pending', 'partial'])->whereNull('released_at')
        ->where('expires_at', '<=', now())->chunkById(100, function ($orders) {
            foreach ($orders as $order) {
                app(Checkout::class)->expire($order);
            }
        });
})->purpose('Giải phóng tồn kho và voucher của đơn chờ thanh toán đã hết hạn');

Schedule::command('shop:expire-orders')->everyMinute()->withoutOverlapping();

Artisan::command('shop:create-admin {email}', function (string $email) {
    $email = Str::lower(trim($email));
    $name = $this->ask('Tên quản trị viên');
    $password = $this->secret('Mật khẩu (từ 12 ký tự)');
    $confirmation = $this->secret('Xác nhận mật khẩu');
    $validator = Validator::make([
        'name' => $name, 'email' => $email, 'password' => $password, 'password_confirmation' => $confirmation,
    ], ['name' => 'required|string|max:100', 'email' => 'required|email|max:255|unique:users', 'password' => 'required|string|min:12|max:72|confirmed']);
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $message) {
            $this->error($message);
        }

        return 1;
    }
    $user = new User;
    $user->forceFill(['name' => $name, 'email' => $email, 'password' => $password, 'role' => 'admin', 'active' => true])->save();
    $this->info('Đã tạo tài khoản quản trị.');

    return 0;
})->purpose('Tạo tài khoản quản trị trên máy chủ');

Artisan::command('shop:create-owner {email}', function (string $email) {
    $email = Str::lower(trim($email));
    $name = $this->ask('Tên chủ cửa hàng');
    $password = $this->secret('Mật khẩu (từ 12 ký tự)');
    $confirmation = $this->secret('Xác nhận mật khẩu');
    $validator = Validator::make([
        'name' => $name, 'email' => $email, 'password' => $password, 'password_confirmation' => $confirmation,
    ], ['name' => 'required|string|max:100', 'email' => 'required|email|max:255|unique:users', 'password' => 'required|string|min:12|max:72|confirmed']);
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $message) {
            $this->error($message);
        }

        return 1;
    }
    $user = new User;
    $user->forceFill(['name' => $name, 'email' => $email, 'password' => $password, 'role' => 'owner', 'active' => true])->save();
    $this->info('Đã tạo tài khoản chủ cửa hàng.');

    return 0;
})->purpose('Tạo tài khoản chủ cửa hàng, không có quyền quản trị kỹ thuật');

Artisan::command('shop:install-menswear-catalog {--confirm : Explicitly add the illustrative catalog}', function () {
    if (! $this->option('confirm')) {
        $this->error('Backup database first; then repeat with --confirm.');

        return 1;
    }
    app(MenswearCatalogSeeder::class)->run(true);
    $this->info('Menswear catalog imported; existing product stock, accounts, payments and orders retained.');

    return 0;
})->purpose('Import illustrative catalog without creating users or resetting existing stock');

Artisan::command('shop:simulate {id} {amount} {memo}', function () {
    if (! app()->environment('local') || config('shop.sepay.mode') !== 'simulation' ||
    config('database.default') !== 'sqlite' || ! app(Checkout::class)->bankAccount()) {
        $this->error('Chỉ dùng với SQLite mô phỏng tại máy cá nhân.');

        return 1;
    }
    $id = filter_var($this->argument('id'), FILTER_VALIDATE_INT);
    $amount = filter_var($this->argument('amount'), FILTER_VALIDATE_INT);
    if ($id < 1 || $amount < 1 || $amount > 999999999999) {
        return 1;
    }
    $raw = json_encode(['id' => $id, 'gateway' => 'DemoBank', 'accountNumber' => '000123', 'transactionDate' => now()->format('Y-m-d H:i:s'),
        'transferType' => 'in', 'transferAmount' => $amount, 'content' => $this->argument('memo'), 'referenceCode' => 'SIM'.$id,
        'subAccount' => null, 'code' => null, 'accumulated' => 0, 'description' => 'LOCAL SIMULATION'], JSON_THROW_ON_ERROR);
    $ts = (string) time();
    $request = Request::create('/payments/sepay/webhook', 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_X_SEPAY_TIMESTAMP' => $ts,
        'HTTP_X_SEPAY_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$raw, config('shop.sepay.secret'))], $raw);
    app(BankWebhook::class)->handle($request);
    $this->info('SIMULATION • '.DB::table('bank_events')->where('external_id', 'sepay:simulation:'.$id)->value('state'));

    return 0;
})->purpose('Gửi một sự kiện mô phỏng nội bộ có ký HMAC, chỉ cho SQLite local');

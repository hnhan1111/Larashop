<?php

use App\Models\Order;
use App\Models\User;
use App\Services\Checkout;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('shop:expire-orders', function () {
    Order::whereIn('payment_status', ['pending','partial'])->whereNull('released_at')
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
        'name'=>$name,'email'=>$email,'password'=>$password,'password_confirmation'=>$confirmation,
    ], ['name'=>'required|string|max:100','email'=>'required|email|max:255|unique:users','password'=>'required|string|min:12|max:72|confirmed']);
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $message) { $this->error($message); }
        return 1;
    }
    $user = new User;
    $user->forceFill(['name'=>$name,'email'=>$email,'password'=>$password,'role'=>'owner','active'=>true])->save();
    $this->info('Đã tạo tài khoản chủ cửa hàng.');
    return 0;
})->purpose('Tạo tài khoản chủ cửa hàng, không có quyền quản trị kỹ thuật');

Artisan::command('shop:install-menswear-catalog {--confirm : Explicitly add the illustrative catalog}', function () {
    if (!$this->option('confirm')) {
        $this->error('Backup database first; then repeat with --confirm.');
        return 1;
    }
    app(\Database\Seeders\MenswearCatalogSeeder::class)->run(true);
    $this->info('Menswear catalog imported; existing product stock, accounts, payments and orders retained.');
    return 0;
})->purpose('Import illustrative catalog without creating users or resetting existing stock');

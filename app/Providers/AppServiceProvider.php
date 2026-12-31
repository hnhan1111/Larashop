<?php

namespace App\Providers;

use App\Models\Setting;
use App\Policies\AdministrationPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Paginator::useBootstrapFive();
        Gate::define('administer', [AdministrationPolicy::class, 'manage']);
        Gate::define('operate-store', [AdministrationPolicy::class, 'operate']);
        Gate::define('manage-section', [AdministrationPolicy::class, 'section']);
        Gate::define('finance', fn (\App\Models\User $user) => $user->active && $user->role === 'owner');
        Gate::define('purchase', fn (\App\Models\User $user) => $user->active && $user->role === 'customer');
        foreach (['login' => 8, 'register' => 6, 'password' => 5, 'chat' => 6] as $action => $attempts) {
            RateLimiter::for('shop-'.$action, fn (Request $request) => Limit::perMinute($attempts)->by($request->user()?->id ? 'user:'.$request->user()->id : 'ip:'.$request->ip()));
        }
        ResetPassword::toMailUsing(fn ($user, $token) => (new MailMessage)
            ->subject('Đặt lại mật khẩu LARASHOP')->greeting('Xin chào '.$user->name.'!')
            ->line('Bạn nhận được email này vì có yêu cầu đặt lại mật khẩu cho tài khoản của bạn.')
            ->action('Đặt lại mật khẩu', route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()]))
            ->line('Liên kết có hiệu lực trong '.config('auth.passwords.users.expire').' phút.')
            ->line('Nếu bạn không yêu cầu đặt lại mật khẩu, bạn có thể bỏ qua email này.'));
        View::composer('layout', function ($view) {
            $view->with('siteName', Setting::getValue('site_name', 'LARASHOP'));
        });
    }
}

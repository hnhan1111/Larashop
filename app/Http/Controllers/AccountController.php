<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Cart;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class AccountController extends Controller
{
    public function login(Request $request, Cart $cart)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string|max:255']);
        $data['email'] = Str::lower($data['email']);
        if (! Auth::attempt($data + ['active' => true], $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'Email hoặc mật khẩu không hợp lệ.'])->onlyInput('email');
        }
        $request->session()->regenerate();
        if ($request->user()->can('purchase')) { $cart->merge(); }

        return redirect()->intended(route(match ($request->user()->role) { 'admin' => 'admin.system', 'owner' => 'admin.home', default => 'home' }));
    }

    public function register(Request $request, Cart $cart)
    {
        $this->normalizeEmail($request);
        $user = User::create($request->validate([
            'name' => 'required|string|max:100', 'email' => 'required|email|max:255|unique:users',
            'password' => 'required|string|min:8|max:72|confirmed', 'phone' => 'nullable|string|max:20', 'address' => 'nullable|string|max:255',
        ]));
        Auth::login($user);
        $request->session()->regenerate();
        if ($request->user()->can('purchase')) { $cart->merge(); }

        return redirect()->intended(route(match ($request->user()->role) { 'admin' => 'admin.system', 'owner' => 'admin.home', default => 'home' }));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('home');
    }

    public function forgot(Request $request)
    {
        $credentials = $request->validate(['email' => 'required|email|max:255']);
        $credentials['email'] = Str::lower($credentials['email']);
        try {
            Password::sendResetLink($credentials + ['active' => true]);
        } catch (TransportExceptionInterface $exception) {
            logger()->error('Password reset SMTP delivery failed', ['exception_type' => $exception::class]);
        }

        return back()->with('notice', 'Nếu email thuộc tài khoản đang hoạt động, bạn sẽ nhận được liên kết đặt lại mật khẩu.');
    }

    public function reset(Request $request)
    {
        $this->normalizeEmail($request);
        $data = $request->validate(['token' => 'required', 'email' => 'required|email', 'password' => 'required|string|min:8|max:72|confirmed']);
        $status = Password::reset($data + ['active' => true], function (User $user, $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
        });

        return $status === Password::PASSWORD_RESET ? to_route('login')->with('notice', 'Đã cập nhật mật khẩu.') : back()->withErrors(['email' => 'Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn.']);
    }

    public function profile(Request $request)
    {
        $this->normalizeEmail($request);
        $request->user()->update($request->validate([
            'name' => 'required|string|max:100', 'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($request->user()->id)],
            'phone' => 'nullable|string|max:20', 'address' => 'nullable|string|max:255',
        ]));

        return back()->with('notice', 'Đã cập nhật tài khoản.');
    }

    private function normalizeEmail(Request $request): void
    {
        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => Str::lower($email)]);
        }
    }
}

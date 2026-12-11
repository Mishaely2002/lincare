<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CartService;
use App\Support\Access;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

/** Customer sign-in, registration and password reset. Staff use /admin/login. */
class AuthController extends Controller
{
    public function showLogin()
    {
        return response()->view('auth.login')->header('Cache-Control', 'private, no-store');
    }

    public function login(Request $request, CartService $cart)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $guestCart = $request->session()->get(CartService::SESSION_KEY);

        if (! Auth::attempt($credentials + ['is_active' => true], $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => 'These details do not match an active account.']);
        }

        $request->session()->regenerate();
        $user = $request->user();
        $user->forceFill(['last_login_at' => now()])->save();
        $cart->mergeGuestCartInto($user, $guestCart);
        $request->session()->forget(CartService::SESSION_KEY);

        return redirect()->intended($user->homeUrl());
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request, CartService $cart)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ]{9,15}$/', \App\Support\Phone::rule()],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ], ['phone.regex' => 'Enter a valid phone number, e.g. 0712 345 678.']);

        $guestCart = $request->session()->get(CartService::SESSION_KEY);

        // Account + role together: a failure never leaves a half-created account behind
        // (which would block signing up again with the same email). The customer role is
        // created if a fresh server has not been seeded yet.
        $user = \Illuminate\Support\Facades\DB::transaction(function () use ($data) {
            $user = User::create($data + ['is_active' => true]);
            $user->assignRole(\Spatie\Permission\Models\Role::findOrCreate(Access::CUSTOMER, 'web'));

            return $user;
        });

        // Thank-you email (queued; a mail outage never blocks registration).
        try {
            \Illuminate\Support\Facades\Mail::to($user)->queue(new \App\Mail\WelcomeMail($user));
        } catch (\Throwable $e) {
            report($e);
        }

        // Customer Care: new customer (email + dashboard), once per account. Never blocks sign-up.
        try {
            app(\App\Services\Notifications\NotificationCenter::class)->record('customer.registered', 'user:'.$user->id, subject: $user);
        } catch (\Throwable $e) {
            report($e);
        }

        Auth::login($user);
        $request->session()->regenerate();
        $cart->mergeGuestCartInto($user, $guestCart);
        $request->session()->forget(CartService::SESSION_KEY);

        // Back to where they were going (e.g. checkout) with their cart intact.
        return redirect()->intended(route('shop.home'))->with('status', 'Welcome to LinCare Supermarket, '.Str::before($user->name, ' ').'!');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('shop.home');
    }

    public function showForgot()
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request)
    {
        $request->validate(['email' => ['required', 'email']]);

        Password::sendResetLink($request->only('email'));

        // Same response whether or not the account exists (no account enumeration).
        return back()->with('status', 'If an account exists for that email, we have sent a password reset link.');
    }

    public function showReset(Request $request, string $token)
    {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::reset($request->only('email', 'password', 'password_confirmation', 'token'), function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
        });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', 'Your password has been reset. Please sign in.')
            : back()->withErrors(['email' => __($status)]);
    }
}

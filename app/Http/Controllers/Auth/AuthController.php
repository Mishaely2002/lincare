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

        if (! Auth::validate($credentials + ['is_active' => true])) {
            throw ValidationException::withMessages(['email' => 'These details do not match an active account.']);
        }

        $pending = User::where('email', $credentials['email'])->first();
        if ($pending && ! $pending->hasVerifiedEmail()) {
            return back()->withInput($request->only('email'))
                ->with('activation_email', $pending->email)
                ->withErrors(['email' => 'Please activate your account first. We sent an activation link to '.$pending->email.' — check your inbox (and Spam folder).']);
        }

        Auth::attempt($credentials + ['is_active' => true], $request->boolean('remember'));
        $request->session()->regenerate();
        $user = $request->user();
        $user->forceFill(['last_login_at' => now()])->save();
        $cart->mergeGuestCartInto($user, $guestCart);
        $request->session()->forget(CartService::SESSION_KEY);

        if ($user->isStaff()) {
            $intended = (string) $request->session()->pull('url.intended', '');
            $admin = url('/admin');

            return redirect()->to(str_starts_with($intended, $admin) ? $intended : $admin);
        }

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

        $user = \Illuminate\Support\Facades\DB::transaction(function () use ($data) {
            $user = User::create($data + ['is_active' => true]);
            $user->assignRole(\Spatie\Permission\Models\Role::findOrCreate(Access::CUSTOMER, 'web'));

            return $user;
        });

        $sent = $this->sendActivation($user);

        return redirect()->route('verification.notice')
            ->with('activation_email', $user->email)
            ->with($sent ? 'status' : 'warning', $sent
                ? 'Account created! We sent an activation link to '.$user->email.'.'
                : 'Your account was created, but we could not send the activation email right now. Please use “Resend activation link” below in a minute.');
    }

    public function showActivationNotice(Request $request)
    {
        return view('auth.verify-email', ['email' => session('activation_email', $request->query('email'))]);
    }

    public function resendActivation(Request $request)
    {
        $email = $request->validate(['email' => ['required', 'email', 'max:255']])['email'];
        $user = User::where('email', $email)->where('is_active', true)->first();

        if ($user && ! $user->hasVerifiedEmail()) {
            $key = 'activation-mail:'.sha1(mb_strtolower($email));
            if (! \Illuminate\Support\Facades\RateLimiter::tooManyAttempts($key, 3)) {
                \Illuminate\Support\Facades\RateLimiter::hit($key, 600);
                $this->sendActivation($user);
            }
        }

        return redirect()->route('verification.notice')->with('activation_email', $email)
            ->with('status', 'If that account is waiting for activation, a new link is on its way to '.$email.'. Check your inbox and Spam folder.');
    }

    public function activate(Request $request, string $id, string $hash)
    {
        $user = User::find($id);

        if (! $user || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return redirect()->route('verification.notice')
                ->with('warning', 'This activation link is not valid. Enter your email below and we will send you a new one.');
        }

        if ($user->hasVerifiedEmail()) {
            return redirect()->route('login')->withInput(['email' => $user->email])
                ->with('status', 'Your account is already active. Please sign in.');
        }

        if (! $request->hasValidSignature()) {
            return redirect()->route('verification.notice')->with('activation_email', $user->email)
                ->with('warning', 'This activation link has expired. Press “Resend activation link” and we will email you a new one.');
        }

        $user->markEmailAsVerified();
        event(new \Illuminate\Auth\Events\Verified($user));

        try {
            \Illuminate\Support\Facades\Mail::to($user)->queue(new \App\Mail\WelcomeMail($user));
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            app(\App\Services\Notifications\NotificationCenter::class)->record('customer.registered', 'user:'.$user->id, subject: $user);
        } catch (\Throwable $e) {
            report($e);
        }

        return redirect()->route('login')->withInput(['email' => $user->email])
            ->with('status', 'Your account is activated. Karibu, '.Str::before($user->name, ' ').'! Please sign in.');
    }

    private function sendActivation(User $user): bool
    {
        try {
            $user->sendEmailVerificationNotification();

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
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
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60), 'email_verified_at' => $user->email_verified_at ?? now()])->save();
            event(new PasswordReset($user));
        });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', 'Your password has been reset. Please sign in.')
            : back()->withErrors(['email' => __($status)]);
    }
}

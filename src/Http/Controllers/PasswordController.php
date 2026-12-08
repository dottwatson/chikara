<?php

namespace Chikara\Http\Controllers;

use Chikara\Http\AttemptLimiter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * The forgot-password and reset-password pages.
 *
 * request() shows the email form. email() rate-limits, then asks Laravel to send the reset link
 * and always counts the attempt. reset() shows the form for a token. update() rate-limits, resets
 * the password through Laravel, and clears the limiter only when the reset succeeds.
 */
class PasswordController
{
    /**
     * Show the form that asks for the reset email.
     *
     * @return View The chikara::auth.forgot view.
     */
    public function request(): View
    {
        return view('chikara::auth.forgot');
    }

    /**
     * Send the reset link for the posted email.
     *
     * @param  Request  $request  The request carrying the email field.
     * @return RedirectResponse Back to the form, with a status or an email error from the password broker.
     */
    public function email(Request $request): RedirectResponse
    {
        AttemptLimiter::ensure($request, 'password-email');

        $request->validate([
            'email' => ['required', 'email'],
        ]);

        AttemptLimiter::hit($request, 'password-email');

        $status = Password::sendResetLink($request->only('email'));

        return $status === Password::RESET_LINK_SENT
            ? back()->with('status', __($status))
            : back()->withErrors(['email' => __($status)]);
    }

    /**
     * Show the form that chooses a new password.
     *
     * @param  string  $token  The reset token from the URL.
     * @return View The chikara::auth.reset view, with the token.
     */
    public function reset(string $token): View
    {
        return view('chikara::auth.reset', ['token' => $token]);
    }

    /**
     * Store the new password when the token is valid.
     *
     * @param  Request  $request  Token, email, password, and password confirmation.
     * @return RedirectResponse The login page after a successful reset, or back to the form with an email error.
     */
    public function update(Request $request): RedirectResponse
    {
        AttemptLimiter::ensure($request, 'password-reset');

        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, string $password): void {
                $user->forceFill(['password' => Hash::make($password)])->save();
            },
        );

        if ($status === Password::PASSWORD_RESET) {
            AttemptLimiter::clear($request, 'password-reset');
        } else {
            AttemptLimiter::hit($request, 'password-reset');
        }

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('chikara.login')->with('status', __($status))
            : back()->withErrors(['email' => __($status)]);
    }
}

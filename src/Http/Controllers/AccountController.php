<?php

namespace Chikara\Http\Controllers;

use Chikara\Chikara;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * The signed-in user edits their own name, email, and password.
 *
 * The user is the one on the Chikara guard. Changing the email or setting a new password requires
 * the current password. The password field is optional; when it is filled it must be confirmed and
 * pass the default password rule.
 */
class AccountController
{
    /**
     * Show the account form for the current user.
     *
     * @param  Request  $request  The current request. The user is taken from the Chikara guard.
     * @return View The chikara::account view, with the user.
     */
    public function edit(Request $request): View
    {
        return view('chikara::account', [
            'user' => $request->user(Chikara::guardName()),
        ]);
    }

    /**
     * Validate and save the account form.
     *
     * @param  Request  $request  The submitted name, email, current password, and optional new password.
     * @return RedirectResponse Back to the account page with the saved status message.
     */
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user(Chikara::guardName());
        $guard = Chikara::guardName();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique($user::class, 'email')->ignore($user->getKey(), $user->getKeyName())],
            'current_password' => [
                Rule::requiredIf(fn (): bool => $request->filled('password') || $request->input('email') !== $user->email),
                'nullable',
                $guard === null ? 'current_password' : 'current_password:'.$guard,
            ],
            'password' => ['nullable', 'confirmed', Password::defaults()],
        ]);

        $user->name = $data['name'];
        $user->email = $data['email'];

        if (! empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }

        $user->save();

        return back()->with('status', __('chikara::chikara.saved'));
    }
}

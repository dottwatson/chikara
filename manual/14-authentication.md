# Authentication

The panel has login, password recovery, reset, logout, and an account page. It uses the application’s Laravel users.

## Guard

`config('chikara.auth.guard')`:

| Value | Effect |
| --- | --- |
| `null` or `""` | Application default guard |
| guard name | That guard for login, logout, and authenticated middleware |

The login field is always `email`. The user model is the one of the chosen guard’s provider.

`Chikara::guardName()` returns the configured name, or `null` when the default must be used.

## Guest routes

Default prefix `admin`:

| Method and path | Name |
| --- | --- |
| `GET /admin/login` | `chikara.login` |
| `POST /admin/login` | `chikara.login.store` |
| `GET /admin/password/forgot` | `chikara.password.request` |
| `POST /admin/password/forgot` | `chikara.password.email` |
| `GET /admin/password/reset/{token}` | `chikara.password.reset` |
| `POST /admin/password/reset` | `chikara.password.update` |

An already authenticated user who opens login or recovery is redirected.

The login form includes **Remember me**. A successful login regenerates the session and redirects to `intended` or to the dashboard.

Logout: `POST /admin/logout` (`chikara.logout`). It invalidates the session and returns to login.

Laravel’s reset-password notification points at the panel reset route. That happens when `Chikara::routes()` runs.

## Throttle

Login and password reset: **5 attempts / 60 seconds** per email + IP combination. A successful login or a successful reset clears that limiter.

Sending the reset email also uses 5 / 60 seconds per email + IP. **Every send attempt counts**, including a successful one. After five requests the form is blocked even if the previous emails were sent.

Over the limit, the form shows `chikara::chikara.auth.throttle` with the wait in seconds.

## Account

| Method and path | Name |
| --- | --- |
| `GET /admin/account` | `chikara.account` |
| `PUT /admin/account` | `chikara.account.update` |

Fields: name, email, and optionally a password change (`current_password`, `password`, `password_confirmation`).

`current_password` is required when the email changes **or** a new password is filled. Name-only updates do not ask for the current password. The new password must be confirmed and must pass the application’s default password rule.

## Entry gate

`config('chikara.gate')` may require an ability on the **whole** authenticated group. See [Configuration](02-configuration.md) and [Permissions](12-permissions.md).

Individual screens stay protected by their own `can*` methods, even when `gate` is `null`.

## Group middleware

Order: `web`, panel locale, then every entry of `config('chikara.middleware')`.

You may add application middleware (tenant, targeted maintenance, audit). Do not remove `web`: session and CSRF are required for login and forms.

## Ajax requests

Without a session, an Ajax or JSON request receives `401` with no redirect. The panel JS, on `401`, sends the browser to login.

## Scenarios

### Panel on the default guard

Leave `auth.guard` at `null`. Users sign in with the same accounts as the rest of the application. Use `gate` or screen permissions to keep ordinary users out of the back office.

### Panel on a dedicated guard

1. Guard `admin` in `config/auth.php`.
2. `'auth' => ['guard' => 'admin']`.
3. Users of that provider with an `email` field.

Account updates check `current_password` against that guard.

### Staff-only back office

Set `'gate' => 'access-panel'` and assign the ability. Screen permissions still apply inside. Panel superadmin does not skip `gate`.

## QA

**Login fails with correct credentials.**  
The guard is not the right one, or the user provider does not find the email. Check `auth.guard` and `config/auth.php`.

**After login I return to login.**  
Session cookie, `APP_URL`, domain, or `SESSION_DOMAIN` do not match. The prefix must be reachable on the same host.

**“Too many attempts”.**  
Wait 60 seconds. The limit is per email and IP. Reset-email sends count even when the email was delivered.

**The reset link opens a page outside the panel.**  
`Chikara::routes()` must be called: that is where the reset URL is pointed at the panel.

**`gate` also blocks panel superadmin.**  
That is intended. `gate` is Laravel middleware. Assign that ability to superadmins too, or leave `gate` at `null` and use screen permissions.

**Account does not save the password.**  
You need a correct `current_password`, matching `password` and `password_confirmation`, and the application password rules.

**Account does not save a new email.**  
Changing the email requires `current_password`.

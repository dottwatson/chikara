<?php

namespace Chikara\Install;

use Chikara\Chikara;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Throwable;

/**
 * Database and first-account checks used by chikara:install.
 *
 * missingTables() lists the guard user table, the password-reset table, the sessions table when
 * the session driver is database, the package attachment tables, and the Laravel AI conversation
 * tables used by the panel assistant. userCount() reads the guard model. createUser() stores one
 * account after validation. A failed schema lookup is treated as a missing table. Superadmin
 * remains whatever App\Acl\AclAdapter::superadmin() returns.
 */
class Readiness
{
    /**
     * Report whether the default database connection answers.
     *
     * @return bool True when the connection PDO can be opened.
     */
    public function connected(): bool
    {
        try {
            DB::connection()->getPdo();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * List required tables that are absent.
     *
     * @return list<string> Table names still missing. Empty when every required table exists.
     */
    public function missingTables(): array
    {
        $missing = [];

        foreach ($this->requiredTables() as $table) {
            if (! $this->hasTable($table)) {
                $missing[] = $table;
            }
        }

        return $missing;
    }

    /**
     * Count rows on the guard user table.
     *
     * @return int|null The row count, or null when the model or the table cannot be read.
     */
    public function userCount(): ?int
    {
        $model = $this->userModel();

        if ($model === null) {
            return null;
        }

        $table = (new $model)->getTable();

        if (! $this->hasTable($table)) {
            return null;
        }

        try {
            return $model::query()->count();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Validate and store the first panel account.
     *
     * The password is hashed with Hash::make(). A model that casts password as hashed keeps a
     * value that is already hashed. Superadmin is not written here: the application adapter decides it.
     *
     * @param  string  $name  Display name.
     * @param  string  $email  Login email.
     * @param  string  $password  Plain password.
     * @param  string  $passwordConfirmation  Repeated password.
     * @return list<string> Validation or write errors. Empty when the account was stored.
     */
    public function createUser(string $name, string $email, string $password, string $passwordConfirmation): array
    {
        $model = $this->userModel();

        if ($model === null) {
            return ['The panel guard has no Eloquent user model.'];
        }

        $table = (new $model)->getTable();
        $validator = Validator::make(
            [
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'password_confirmation' => $passwordConfirmation,
            ],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:'.$table.',email'],
                'password' => ['required', 'confirmed', Password::defaults()],
            ],
        );

        if ($validator->fails()) {
            return array_values($validator->errors()->all());
        }

        try {
            $user = new $model;
            $user->forceFill([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
            ])->save();
        } catch (Throwable $exception) {
            return [$exception->getMessage()];
        }

        return [];
    }

    /**
     * Tables the panel needs before login, attachments, and assistant conversations can run.
     *
     * @return list<string> Unique table names.
     */
    public function requiredTables(): array
    {
        $tables = [];
        $userTable = $this->userTable();

        if (is_string($userTable) && $userTable !== '') {
            $tables[] = $userTable;
        }

        $tables[] = $this->passwordResetTable();

        if (config('session.driver') === 'database') {
            $sessionTable = config('session.table', 'sessions');
            $tables[] = is_string($sessionTable) && $sessionTable !== '' ? $sessionTable : 'sessions';
        }

        $tables[] = 'entity_attachments';
        $tables[] = 'entity_attachment_refs';
        $tables[] = $this->conversationTable();
        $tables[] = $this->conversationMessagesTable();

        return array_values(array_unique($tables));
    }

    /**
     * Resolve the Eloquent model of the panel guard.
     *
     * @return class-string<Model>|null The provider model, or null when the guard has no Eloquent model.
     */
    public function userModel(): ?string
    {
        $guard = Chikara::guardName() ?? config('auth.defaults.guard');
        $provider = is_string($guard) ? config('auth.guards.'.$guard.'.provider') : null;
        $model = is_string($provider) ? config('auth.providers.'.$provider.'.model') : null;

        if (! is_string($model) || ! is_a($model, Model::class, true)) {
            return null;
        }

        return $model;
    }

    /**
     * Read the guard user table name.
     *
     * @return string|null The model table, or null when the model is missing.
     */
    private function userTable(): ?string
    {
        $model = $this->userModel();

        if ($model === null) {
            return null;
        }

        return (new $model)->getTable();
    }

    /**
     * Read the password-reset table of the default broker.
     *
     * @return string The configured table, or password_reset_tokens.
     */
    private function passwordResetTable(): string
    {
        $broker = config('auth.defaults.passwords', 'users');
        $table = is_string($broker) ? config('auth.passwords.'.$broker.'.table') : null;

        return is_string($table) && $table !== '' ? $table : 'password_reset_tokens';
    }

    /**
     * Read the Laravel AI conversations table.
     *
     * @return string The configured table, or agent_conversations.
     */
    private function conversationTable(): string
    {
        $table = config('ai.conversations.tables.conversations', 'agent_conversations');

        return is_string($table) && $table !== '' ? $table : 'agent_conversations';
    }

    /**
     * Read the Laravel AI conversation messages table.
     *
     * @return string The configured table, or agent_conversation_messages.
     */
    private function conversationMessagesTable(): string
    {
        $table = config('ai.conversations.tables.messages', 'agent_conversation_messages');

        return is_string($table) && $table !== '' ? $table : 'agent_conversation_messages';
    }

    /**
     * Report whether one table exists.
     *
     * @param  string  $table  Table name.
     * @return bool True when Schema::hasTable() succeeds. False when the table is absent or the lookup throws.
     */
    private function hasTable(string $table): bool
    {
        try {
            return Schema::hasTable($table);
        } catch (Throwable) {
            return false;
        }
    }
}

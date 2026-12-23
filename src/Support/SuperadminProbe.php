<?php

namespace Chikara\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Str;

/**
 * Sample the configured ACL adapter for an always-open superadmin answer.
 *
 * chikara:doctor asks superadmin() with ten random users. When every sample returns true, the
 * adapter is still the install stub or an equivalent open rule, and the command reports it.
 */
class SuperadminProbe
{
    /**
     * Number of random users passed to superadmin().
     */
    public const int SAMPLES = 10;

    /**
     * Report whether the configured adapter accepts every sampled user as superadmin.
     *
     * @return bool True when Access::adapter()::superadmin() returns true for every sample.
     */
    public function alwaysAccepts(): bool
    {
        $adapter = Access::adapter();

        for ($sample = 0; $sample < self::SAMPLES; $sample++) {
            if (! $adapter::superadmin($this->randomUser())) {
                return false;
            }
        }

        return true;
    }

    /**
     * Build one Authenticatable with a random identifier.
     *
     * The probe does not load application users. An adapter that looks up a real account
     * therefore denies these samples unless it accepts every user.
     *
     * @return Authenticatable A user whose identifier is a random positive integer.
     */
    private function randomUser(): Authenticatable
    {
        $id = random_int(1, 1_000_000_000);
        $token = Str::random(12);

        return new class($id, $token) implements Authenticatable
        {
            /**
             * @param  int  $id  Random identifier for this sample.
             * @param  string  $token  Random remember token, unused by the probe.
             */
            public function __construct(private int $id, private string $token) {}

            public function getAuthIdentifierName(): string
            {
                return 'id';
            }

            public function getAuthIdentifier(): int
            {
                return $this->id;
            }

            public function getAuthPasswordName(): string
            {
                return 'password';
            }

            public function getAuthPassword(): string
            {
                return '';
            }

            public function getRememberToken(): ?string
            {
                return $this->token;
            }

            public function setRememberToken($value): void {}

            public function getRememberTokenName(): string
            {
                return 'remember_token';
            }
        };
    }
}

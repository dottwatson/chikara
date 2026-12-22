<?php

namespace Chikara\Embed;

use Chikara\EntityDefinition;
use Chikara\Http\Entities\Screen;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use JsonException;

/**
 * Signed mark of an embedded form. It travels as the hidden _chikara_embed field, distinct from
 * the listing constraint token that uses the same name on the rows query.
 *
 * The payload carries the definition class, the operation, the optional record id, the optional
 * allow lists, the optional with() bag, and an expiry 24 hours ahead. decrypt() and a present but
 * unreadable mark abort with 404. A missing with key is an empty bag. A malformed with key is 404.
 * fromRequest() returns null when the field is absent. hold() keeps the mark of the form being
 * rendered so relation and attachment URLs can carry it.
 */
final class Sign
{
    public const FIELD = '_chikara_embed';

    private const HELD = 'chikara.embed.sign';

    /**
     * Store one verified form mark.
     *
     * @param  class-string<EntityDefinition>  $definition  Definition the form belongs to.
     * @param  string  $operation  create, update, or delete.
     * @param  string|null  $id  Record id for update and delete. Null for create.
     * @param  Allow|null  $allow  Extra declaration from the embed, or null when none was called.
     * @param  array<string, mixed>  $with  JSON-safe bag from Form::with(). Defaults to an empty bag.
     */
    public function __construct(
        public string $definition,
        public string $operation,
        public ?string $id,
        public ?Allow $allow,
        public array $with = [],
    ) {}

    /**
     * Encrypt this mark for 24 hours.
     *
     * @return string The encrypted JSON payload.
     */
    public function token(): string
    {
        $payload = json_encode([
            'definition' => $this->definition,
            'operation' => $this->operation,
            'id' => $this->id,
            'allow' => $this->allow?->payload(),
            'with' => $this->with,
            'exp' => now()->addHours(24)->getTimestamp(),
        ], JSON_THROW_ON_ERROR);

        return Crypt::encryptString($payload);
    }

    /**
     * Read a mark back from its token.
     *
     * @param  string  $token  Encrypted payload from the request.
     * @return self The mark. Aborts 404 when the token cannot be decrypted, is expired, or does not match the expected shape.
     */
    public static function decrypt(string $token): self
    {
        try {
            $decoded = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            abort(404);
        }

        if (! is_array($decoded)) {
            abort(404);
        }

        $expires = $decoded['exp'] ?? null;

        if (! is_numeric($expires) || (int) $expires < now()->getTimestamp()) {
            abort(404);
        }

        $definition = $decoded['definition'] ?? null;
        $operation = $decoded['operation'] ?? null;
        $id = array_key_exists('id', $decoded) ? $decoded['id'] : null;
        $allow = array_key_exists('allow', $decoded) ? $decoded['allow'] : null;
        $with = array_key_exists('with', $decoded) ? $decoded['with'] : null;

        if (! is_string($definition) || ! is_a($definition, EntityDefinition::class, true)) {
            abort(404);
        }

        if (! is_string($operation) || ! in_array($operation, ['create', 'update', 'delete'], true)) {
            abort(404);
        }

        if ($id !== null && ! is_string($id) && ! is_int($id)) {
            abort(404);
        }

        if ($operation === 'create' && $id !== null) {
            abort(404);
        }

        if ($operation !== 'create' && ($id === null || $id === '')) {
            abort(404);
        }

        try {
            $lists = Allow::fromToken($allow);
            $bag = Bag::fromToken($with);
        } catch (\InvalidArgumentException) {
            abort(404);
        }

        return new self($definition, $operation, $id === null ? null : (string) $id, $lists, $bag);
    }

    /**
     * Read the mark on the current request, when one is present.
     *
     * Query and body are both read. A missing or empty field returns null. A present field that
     * cannot be decrypted aborts 404. Plain permission names on the request are ignored.
     *
     * @param  Request|null  $request  Request to read. Null uses the current request when one is bound.
     * @return self|null The mark, or null when the field is absent.
     */
    public static function fromRequest(?Request $request = null): ?self
    {
        if ($request === null) {
            if (! app()->bound('request')) {
                return null;
            }

            $request = request();
        }

        $token = $request->query(self::FIELD);

        if (! is_string($token) || $token === '') {
            $token = $request->input(self::FIELD);
        }

        if (! is_string($token) || $token === '') {
            return null;
        }

        return self::decrypt($token);
    }

    /**
     * Abort 404 unless this mark names the given definition, operation, and id.
     *
     * @param  string  $definition  Definition class expected by the request.
     * @param  string  $operation  create, update, or delete.
     * @param  string|null  $id  Record id, or null for create.
     */
    public function assertFits(string $definition, string $operation, ?string $id): void
    {
        if ($this->definition !== $definition || $this->operation !== $operation || $this->id !== $id) {
            abort(404);
        }
    }

    /**
     * Abort 404 unless this mark belongs to the Screen definition.
     *
     * Relation lookup accepts a create or update mark of that definition.
     *
     * @param  class-string<Screen>  $screen  Screen named in the relation URL.
     */
    public function assertScreen(string $screen): void
    {
        $definition = $screen::definition();

        if (! is_string($definition) || $this->definition !== $definition) {
            abort(404);
        }

        if (! in_array($this->operation, ['create', 'update'], true)) {
            abort(404);
        }
    }

    /**
     * Keep the mark of the form being rendered.
     *
     * @param  string|null  $token  Encrypted mark, or null to forget the current one.
     */
    public static function hold(?string $token): void
    {
        if ($token === null || $token === '') {
            app()->forgetInstance(self::HELD);

            return;
        }

        app()->instance(self::HELD, $token);
    }

    /**
     * Return the mark held for the form being rendered.
     *
     * @return string|null The encrypted mark, or null when none is held.
     */
    public static function held(): ?string
    {
        if (! app()->bound(self::HELD)) {
            return null;
        }

        $token = app(self::HELD);

        return is_string($token) && $token !== '' ? $token : null;
    }

    /**
     * Append the held mark to a URL when a form embed is being rendered.
     *
     * @param  string  $url  Relation or attachment URL.
     * @return string The URL, with _chikara_embed when a mark is held.
     */
    public static function attach(string $url): string
    {
        $token = self::held();

        if ($token === null) {
            return $url;
        }

        return $url.(str_contains($url, '?') ? '&' : '?').http_build_query([self::FIELD => $token]);
    }
}

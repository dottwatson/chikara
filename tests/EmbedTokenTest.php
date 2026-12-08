<?php

namespace Chikara\Tests;

use Chikara\Embed\Constraint;
use Chikara\Tables\StaticAdapter;
use Chikara\Tests\Fixtures\Tokens\Definition;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\HttpKernel\Exception\HttpException;

class EmbedTokenTest extends TestCase
{
    public function test_a_token_round_trips_through_the_public_api(): void
    {
        $this->travelTo('2026-01-01 00:00:00');

        $token = $this->constraint()->token();
        $decoded = Constraint::decrypt($token);

        $this->assertSame(Definition::class, $decoded->definition);
        $this->assertSame(['name'], $decoded->columns);
        $this->assertFalse($decoded->actions);
        $this->assertSame('Ada', $decoded->wheres[0]['value']);
        $this->assertSame(StaticAdapter::class, $decoded->adapter);
    }

    public function test_an_expired_token_is_not_found(): void
    {
        $this->travelTo('2026-01-01 00:00:00');
        $token = $this->constraint()->token();

        $this->travelTo('2026-01-02 00:00:01');

        $this->assertNotFound(fn () => Constraint::decrypt($token));
    }

    public function test_a_legacy_serialized_token_is_not_found(): void
    {
        $token = encrypt([
            'definition' => Definition::class,
            'columns' => ['name'],
            'wheres' => [],
            'actions' => true,
            'adapter' => StaticAdapter::class,
            'context' => null,
        ]);

        $this->assertNotFound(fn () => Constraint::decrypt($token));
    }

    public function test_a_token_for_an_unknown_definition_is_not_found(): void
    {
        $token = Crypt::encryptString((string) json_encode([
            'definition' => \stdClass::class,
            'columns' => null,
            'wheres' => [],
            'actions' => true,
            'adapter' => StaticAdapter::class,
            'context' => null,
            'exp' => now()->addHour()->getTimestamp(),
        ]));

        $this->assertNotFound(fn () => Constraint::decrypt($token));
    }

    private function constraint(): Constraint
    {
        return new Constraint(
            definition: Definition::class,
            columns: ['name'],
            wheres: [['column' => 'name', 'operator' => '=', 'value' => 'Ada']],
            actions: false,
            adapter: StaticAdapter::class,
        );
    }

    private function assertNotFound(callable $callback): void
    {
        try {
            $callback();
            $this->fail('Il token doveva rispondere 404.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }
    }
}

namespace Chikara\Tests\Fixtures\Tokens;

use Chikara\Entities\EntityBlueprint;
use Chikara\EntityDefinition;
use Illuminate\Database\Eloquent\Model;

class Definition extends EntityDefinition
{
    public static ?string $model = Model::class;

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();

        return $scheme;
    }
}

<?php

namespace Chikara\Tests;

use Chikara\Entities\EntitiesDescriptor;
use Chikara\Http\Entities\Screens;
use Chikara\Tests\Fixtures\Entities\Widget;
use Chikara\Tests\Fixtures\Entities\WidgetEntity;
use InvalidArgumentException;

class EntitiesDescriptorTest extends TestCase
{
    public function test_a_missing_file_rejects_the_lookup(): void
    {
        config(['chikara.entities' => $this->entitiesFile.'.missing']);
        $this->app->make(EntitiesDescriptor::class)->flush();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('does not exist');

        Screens::find('widgets');
    }

    public function test_an_unknown_slug_is_absent_and_installed_operations_follow_the_entry(): void
    {
        $this->app->make(EntitiesDescriptor::class)->put('widgets', [
            'screen' => WidgetEntity::class,
            'model' => Widget::class,
            'definition' => WidgetEntity::definition(),
            'listing' => null,
            'operations' => ['list', 'update', 'inline', 'delete'],
            'soft_deletes' => true,
        ]);

        $this->assertSame(WidgetEntity::class, Screens::find('widgets'));
        $this->assertNull(Screens::find('missing'));

        $entry = $this->app->make(EntitiesDescriptor::class)->describe('widgets');

        $this->assertNotNull($entry);
        $this->assertTrue($entry->installed('list'));
        $this->assertTrue($entry->installed('update'));
        $this->assertTrue($entry->installed('edit'));
        $this->assertTrue($entry->installed('inline'));
        $this->assertTrue($entry->installed('softDelete'));
        $this->assertFalse($entry->installed('show'));
    }

    public function test_a_stored_class_that_is_not_a_screen_is_rejected(): void
    {
        file_put_contents($this->entitiesFile, "<?php\n\nreturn ".var_export([
            'widgets' => [
                'screen' => Widget::class,
                'model' => Widget::class,
                'definition' => null,
                'listing' => null,
                'operations' => [],
                'soft_deletes' => false,
            ],
        ], true).";\n");
        $this->app->make(EntitiesDescriptor::class)->flush();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(Widget::class);

        Screens::find('widgets');
    }
}

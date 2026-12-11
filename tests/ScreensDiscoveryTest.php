<?php

namespace Chikara\Tests;

use Chikara\Entities\EntitiesDescriptor;
use Chikara\Http\Entities\Screens;
use Chikara\Tests\Fixtures\Entities\Widget;
use InvalidArgumentException;

class ScreensDiscoveryTest extends TestCase
{
    private ?string $directory = null;

    protected function tearDown(): void
    {
        if (is_string($this->directory) && is_dir($this->directory)) {
            foreach (glob($this->directory.'/*.php') ?: [] as $file) {
                unlink($file);
            }

            rmdir($this->directory);
        }

        parent::tearDown();
    }

    public function test_a_screen_that_extends_a_base_is_found_from_the_configured_path(): void
    {
        $directory = $this->prepareDirectory();
        $this->write($directory, 'Family.php', <<<'PHP'
<?php

namespace Chikara\Tests\Discovery;

use Chikara\Http\Entities\Screen;

abstract class BaseScreen implements Screen
{
    public static function slug(): string
    {
        return 'base-screen';
    }

    public static function model(): string
    {
        return \Chikara\Tests\Fixtures\Entities\Widget::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return null;
    }


    public function singular(): string
    {
        return 'Base';
    }

    public function plural(): string
    {
        return 'Basi';
    }
}

class ChildScreen extends BaseScreen
{
    public static function slug(): string
    {
        return 'child-screen';
    }
}
PHP);

        config(['chikara.screens' => [$directory]]);

        $map = $this->app->make(Screens::class)->discover();

        $this->assertSame('Chikara\\Tests\\Discovery\\ChildScreen', $map['child-screen'] ?? null);
        $this->assertArrayNotHasKey('base-screen', $map);
    }

    public function test_a_custom_screen_path_is_the_only_place_that_is_read(): void
    {
        $directory = $this->prepareDirectory();
        $this->write($directory, 'Only.php', <<<'PHP'
<?php

namespace Chikara\Tests\Discovery;

use Chikara\Http\Entities\Screen;

class OnlyScreen implements Screen
{
    public static function slug(): string
    {
        return 'only-screen';
    }

    public static function model(): string
    {
        return \Chikara\Tests\Fixtures\Entities\Widget::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return null;
    }


    public function singular(): string
    {
        return 'Solo';
    }

    public function plural(): string
    {
        return 'Soli';
    }
}
PHP);

        config(['chikara.screens' => [$directory]]);

        $map = $this->app->make(Screens::class)->discover();

        $this->assertSame('Chikara\\Tests\\Discovery\\OnlyScreen', $map['only-screen'] ?? null);
    }

    public function test_a_duplicate_slug_is_rejected(): void
    {
        $directory = $this->prepareDirectory();
        $this->write($directory, 'Duplicate.php', <<<'PHP'
<?php

namespace Chikara\Tests\Discovery;

use Chikara\Http\Entities\Screen;

class FirstDuplicate implements Screen
{
    public static function slug(): string
    {
        return 'dup-screen';
    }

    public static function model(): string
    {
        return \Chikara\Tests\Fixtures\Entities\Widget::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return null;
    }


    public function singular(): string
    {
        return 'Uno';
    }

    public function plural(): string
    {
        return 'Uni';
    }
}

class SecondDuplicate implements Screen
{
    public static function slug(): string
    {
        return 'dup-screen';
    }

    public static function model(): string
    {
        return \Chikara\Tests\Fixtures\Entities\Widget::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return null;
    }


    public function singular(): string
    {
        return 'Due';
    }

    public function plural(): string
    {
        return 'Due';
    }
}
PHP);

        config(['chikara.screens' => [$directory]]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('dup-screen');

        $this->app->make(Screens::class)->discover();
    }

    public function test_find_reads_the_directory_and_ignores_a_class_that_is_only_on_disk(): void
    {
        $directory = $this->prepareDirectory();
        $this->write($directory, 'Early.php', <<<'PHP'
<?php

namespace Chikara\Tests\Discovery;

use Chikara\Http\Entities\Screen;

class EarlyScreen implements Screen
{
    public static function slug(): string
    {
        return 'early-screen';
    }

    public static function model(): string
    {
        return \Chikara\Tests\Fixtures\Entities\Widget::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return null;
    }


    public function singular(): string
    {
        return 'Prima';
    }

    public function plural(): string
    {
        return 'Prime';
    }
}
PHP);

        config(['chikara.screens' => [$directory]]);
        $discovered = $this->app->make(Screens::class)->discover();
        $this->app->make(EntitiesDescriptor::class)->write([
            'early-screen' => [
                'screen' => $discovered['early-screen'],
                'model' => $discovered['early-screen']::model(),
                'definition' => null,
                'listing' => null,
                'operations' => [],
                'soft_deletes' => false,
            ],
        ]);

        $this->assertSame('Chikara\\Tests\\Discovery\\EarlyScreen', Screens::find('early-screen'));

        $this->write($directory, 'Late.php', <<<'PHP'
<?php

namespace Chikara\Tests\Discovery;

use Chikara\Http\Entities\Screen;

class LateScreen implements Screen
{
    public static function slug(): string
    {
        return 'late-screen';
    }

    public static function model(): string
    {
        return \Chikara\Tests\Fixtures\Entities\Widget::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return null;
    }


    public function singular(): string
    {
        return 'Dopo';
    }

    public function plural(): string
    {
        return 'Dopo';
    }
}
PHP);

        $this->assertNull(Screens::find('late-screen'));
    }

    public function test_a_configured_class_that_is_not_a_screen_is_rejected(): void
    {
        config(['chikara.screens' => [Widget::class]]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(Widget::class);

        $this->app->make(Screens::class)->discover();
    }

    private function prepareDirectory(): string
    {
        $this->directory = sys_get_temp_dir().'/chikara-screens-'.uniqid();
        mkdir($this->directory, 0777, true);

        return $this->directory;
    }

    private function write(string $directory, string $filename, string $source): void
    {
        file_put_contents($directory.'/'.$filename, $source);
    }
}

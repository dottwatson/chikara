<?php

namespace Chikara\Tests;

use Chikara\DataTables\DatatablesAdapter;
use Chikara\Embed\Form;
use Chikara\Embed\Listing;
use Chikara\Entities\EntitiesDescriptor;
use Chikara\EntityIndex;
use Chikara\Http\Entities\Screen;
use Chikara\Http\Entities\Screens;
use Composer\Autoload\ClassLoader;
use EmbedFixture\Collide\Listing as CollideListing;
use EmbedFixture\Warehouse\Definition;
use EmbedFixture\Warehouse\EmbedRecord;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use ReflectionClass;
use ReflectionProperty;
use RuntimeException;

class EmbedCommandTest extends TestCase
{
    private string $root = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir().'/chikara-embed-'.uniqid('', true);
        File::ensureDirectoryExists($this->root);
        $this->loader()->setPsr4('EmbedFixture\\', $this->root.'/');
    }

    protected function tearDown(): void
    {
        $this->loader()->setPsr4('EmbedFixture\\', []);

        if ($this->root !== '' && is_dir($this->root)) {
            File::deleteDirectory($this->root);
        }

        parent::tearDown();
    }

    public function test_it_creates_a_list_embed_beside_the_definition_namespace(): void
    {
        $this->directory(EmbedSupplierScreen::class);

        $this->artisan('chikara:embed', [
            'slug' => 'suppliers',
            'type' => 'list',
            'name' => 'notes',
        ])->assertSuccessful();

        $path = $this->root.'/Warehouse/Embed/List/Notes.php';
        $this->assertFileExists($path);

        $class = 'EmbedFixture\\Warehouse\\Embed\\List\\Notes';
        $this->assertTrue(class_exists($class));

        $reflection = new ReflectionClass($class);
        $this->assertSame('EmbedFixture\\Warehouse\\Embed\\List', $reflection->getNamespaceName());
        $this->assertTrue($reflection->isSubclassOf(EntityIndex::class));

        $listing = $class::listing();
        $this->assertInstanceOf(Listing::class, $listing);
        $this->assertSame($class, (new ReflectionProperty($listing, 'contextClass'))->getValue($listing));
        $this->assertSame(DatatablesAdapter::class, (new ReflectionProperty($listing, 'adapterClass'))->getValue($listing));
    }

    public function test_it_creates_a_form_embed(): void
    {
        $this->directory(EmbedSupplierScreen::class);

        $this->artisan('chikara:embed', [
            'slug' => 'suppliers',
            'type' => 'form',
            'name' => 'Sheet',
        ])->assertSuccessful();

        $path = $this->root.'/Warehouse/Embed/Form/Sheet.php';
        $this->assertFileExists($path);

        $class = 'EmbedFixture\\Warehouse\\Embed\\Form\\Sheet';
        $this->assertTrue(class_exists($class));

        $reflection = new ReflectionClass($class);
        $this->assertSame('EmbedFixture\\Warehouse\\Embed\\Form', $reflection->getNamespaceName());
        $this->assertFalse($reflection->isSubclassOf(EntityIndex::class));
        $this->assertSame(Form::class, $reflection->getMethod('form')->getReturnType()->getName());

        try {
            $class::form();
            $this->fail('form() should call Form::create().');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('operazione create', $exception->getMessage());
        }
    }

    public function test_it_aliases_a_definition_named_listing(): void
    {
        $this->directory(EmbedCollideScreen::class);

        $this->artisan('chikara:embed', [
            'slug' => 'parts',
            'type' => 'list',
            'name' => 'Notes',
        ])->assertSuccessful();

        $path = $this->root.'/Collide/Embed/List/Notes.php';
        $source = (string) file_get_contents($path);
        $this->assertStringContainsString('as ListingDefinition', $source);
        $this->assertStringContainsString('ListingDefinition::class', $source);

        $class = 'EmbedFixture\\Collide\\Embed\\List\\Notes';
        $listing = $class::listing();
        $this->assertSame($class, (new ReflectionProperty($listing, 'contextClass'))->getValue($listing));
    }

    public function test_it_refuses_to_overwrite_an_existing_embed(): void
    {
        $this->directory(EmbedSupplierScreen::class);
        $path = $this->root.'/Warehouse/Embed/List/Kept.php';
        File::ensureDirectoryExists(dirname($path));
        File::put($path, "<?php\n// unchanged\n");
        $before = (string) file_get_contents($path);

        $this->artisan('chikara:embed', [
            'slug' => 'suppliers',
            'type' => 'list',
            'name' => 'Kept',
        ])->expectsOutputToContain('already exists')
            ->assertFailed();

        $this->assertSame($before, (string) file_get_contents($path));
    }

    public function test_it_refuses_a_name_that_is_not_a_class(): void
    {
        $this->directory(EmbedSupplierScreen::class);

        $this->artisan('chikara:embed', [
            'slug' => 'suppliers',
            'type' => 'list',
            'name' => '123',
        ])->expectsOutputToContain('The name must be a PHP class name.')
            ->assertFailed();

        $this->assertDirectoryDoesNotExist($this->root.'/Warehouse/Embed');
    }

    public function test_it_refuses_an_unknown_slug(): void
    {
        $this->directory(EmbedSupplierScreen::class);

        $this->artisan('chikara:embed', [
            'slug' => 'missing',
            'type' => 'list',
            'name' => 'Notes',
        ])->expectsOutputToContain('Unknown screen [missing].')
            ->assertFailed();

        $this->assertDirectoryDoesNotExist($this->root.'/Warehouse/Embed');
    }

    public function test_it_refuses_a_screen_without_a_definition(): void
    {
        $this->directory(EmbedBareScreen::class);

        $this->artisan('chikara:embed', [
            'slug' => 'bare',
            'type' => 'form',
            'name' => 'Notes',
        ])->expectsOutputToContain('has no definition')
            ->assertFailed();

        $this->assertDirectoryDoesNotExist($this->root.'/Warehouse/Embed');
    }

    public function test_it_refuses_a_definition_that_is_not_an_entity(): void
    {
        $this->directory(EmbedModelScreen::class);

        $this->artisan('chikara:embed', [
            'slug' => 'models',
            'type' => 'list',
            'name' => 'Notes',
        ])->expectsOutputToContain('not an entity definition')
            ->assertFailed();

        $this->assertDirectoryDoesNotExist($this->root.'/Warehouse/Embed');
    }

    public function test_it_refuses_a_type_other_than_list_or_form(): void
    {
        $this->directory(EmbedSupplierScreen::class);

        $this->artisan('chikara:embed', [
            'slug' => 'suppliers',
            'type' => 'grid',
            'name' => 'Notes',
        ])->expectsOutputToContain('The type must be list or form.')
            ->assertFailed();

        $this->assertDirectoryDoesNotExist($this->root.'/Warehouse/Embed');
    }

    public function test_it_requires_arguments_when_the_terminal_is_not_interactive(): void
    {
        $this->artisan('chikara:embed', ['--no-interaction' => true])
            ->expectsOutputToContain('The slug is required.')
            ->assertFailed();
    }

    public function test_it_does_not_rewrite_the_entity_directory_or_the_menus(): void
    {
        $this->directory(EmbedSupplierScreen::class);
        $paths = [
            (string) $this->entitiesFile,
            base_path('bootstrap/chikara-entities.php'),
            config_path('menu/top.php'),
            config_path('menu/sidebar.php'),
        ];
        $before = $this->capture($paths);

        $this->artisan('chikara:embed', [
            'slug' => 'suppliers',
            'type' => 'list',
            'name' => 'Quiet',
        ])->assertSuccessful();

        $this->assertSame($before, $this->capture($paths));
    }

    /**
     * Store screens in the entity directory without the package writer.
     *
     * @param  class-string<Screen>  ...$screens
     */
    private function directory(string ...$screens): void
    {
        $entries = [];

        foreach ($screens as $screen) {
            $entries[$screen::slug()] = [
                'screen' => $screen,
                'model' => $screen::model(),
                'definition' => $screen::definition(),
                'listing' => $screen::listing(),
                'operations' => [],
                'soft_deletes' => false,
            ];
        }

        file_put_contents($this->entitiesFile, "<?php\n\nreturn ".var_export($entries, true).";\n");
        app(EntitiesDescriptor::class)->flush();

        if (app()->resolved(Screens::class)) {
            app(Screens::class)->flush();
        }
    }

    /**
     * @param  list<string>  $paths
     * @return array<string, string|null>
     */
    private function capture(array $paths): array
    {
        $captured = [];

        foreach ($paths as $path) {
            $captured[$path] = is_file($path) ? (string) file_get_contents($path) : null;
        }

        return $captured;
    }

    private function loader(): ClassLoader
    {
        foreach (spl_autoload_functions() ?: [] as $autoloader) {
            if (! is_array($autoloader) || ! ($autoloader[0] ?? null) instanceof ClassLoader) {
                continue;
            }

            if (array_key_exists('Chikara\\', $autoloader[0]->getPrefixesPsr4())) {
                return $autoloader[0];
            }
        }

        throw new RuntimeException('Composer autoload is not registered.');
    }
}

class EmbedSupplierScreen implements Screen
{
    public static function slug(): string
    {
        return 'suppliers';
    }

    public static function model(): string
    {
        return EmbedRecord::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return Definition::class;
    }

    public function singular(): string
    {
        return 'Supplier';
    }

    public function plural(): string
    {
        return 'Suppliers';
    }
}

class EmbedCollideScreen implements Screen
{
    public static function slug(): string
    {
        return 'parts';
    }

    public static function model(): string
    {
        return EmbedRecord::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return CollideListing::class;
    }

    public function singular(): string
    {
        return 'Part';
    }

    public function plural(): string
    {
        return 'Parts';
    }
}

class EmbedBareScreen implements Screen
{
    public static function slug(): string
    {
        return 'bare';
    }

    public static function model(): string
    {
        return EmbedRecord::class;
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
        return 'Bare';
    }

    public function plural(): string
    {
        return 'Bare';
    }
}

class EmbedModelScreen implements Screen
{
    public static function slug(): string
    {
        return 'models';
    }

    public static function model(): string
    {
        return EmbedRecord::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return EmbedRecord::class;
    }

    public function singular(): string
    {
        return 'Model';
    }

    public function plural(): string
    {
        return 'Models';
    }
}

namespace EmbedFixture\Warehouse;

use Chikara\Entities\EntityBlueprint;
use Chikara\EntityDefinition;
use Illuminate\Database\Eloquent\Model;

class Definition extends EntityDefinition
{
    public static ?string $model = EmbedRecord::class;

    public function scheme(): EntityBlueprint
    {
        return new EntityBlueprint;
    }
}

class EmbedRecord extends Model
{
    protected $table = 'embed_records';

    public $timestamps = false;
}

namespace EmbedFixture\Collide;

use Chikara\Entities\EntityBlueprint;
use Chikara\EntityDefinition;
use EmbedFixture\Warehouse\EmbedRecord;

class Listing extends EntityDefinition
{
    public static ?string $model = EmbedRecord::class;

    public function scheme(): EntityBlueprint
    {
        return new EntityBlueprint;
    }
}

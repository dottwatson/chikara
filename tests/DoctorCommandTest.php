<?php

namespace Chikara\Tests;

use Chikara\Chikara;
use Chikara\Entities\EntitiesDescriptor;
use Chikara\Support\AclAdapter;
use Chikara\Tests\Doctor\BrokenScreen;
use Chikara\Tests\Doctor\Entities\MissingEntity;
use Chikara\Tests\Doctor\Entities\OrphanEntity;
use Chikara\Tests\Doctor\KeptNote;
use Chikara\Tests\Doctor\KeptScreen;
use Chikara\Tests\Doctor\MismatchScreen;
use Chikara\Tests\Doctor\OpenNote;
use Chikara\Tests\Doctor\OpenScreen;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

class DoctorCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('doctor_open', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        Schema::create('doctor_kept', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('doctor_broken', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamp('deleted_at')->nullable();
        });
    }

    public function test_matching_models_and_soft_deletes_let_the_command_succeed(): void
    {
        Chikara::routes();
        $this->screens(OpenScreen::class, KeptScreen::class);

        $this->artisan('chikara:doctor')
            ->doesntExpectOutputToContain('permission()')
            ->doesntExpectOutputToContain('Modelli con la colonna deleted_at')
            ->doesntExpectOutputToContain('Screen e Definition')
            ->assertSuccessful();
    }

    public function test_deleted_at_without_soft_deletes_fails_the_command(): void
    {
        Chikara::routes();
        $this->screens(OpenScreen::class, BrokenScreen::class);

        $this->artisan('chikara:doctor')
            ->expectsOutputToContain(BrokenScreen::model())
            ->assertFailed();
    }

    public function test_a_screen_model_that_differs_from_the_definition_fails_the_command(): void
    {
        Chikara::routes();
        $this->screens(MismatchScreen::class);

        $this->artisan('chikara:doctor')
            ->expectsOutputToContain(OpenNote::class)
            ->expectsOutputToContain(KeptNote::class)
            ->expectsOutputToContain('Screens and Definitions')
            ->assertFailed();
    }

    public function test_missing_package_routes_fail_the_command(): void
    {
        $this->artisan('chikara:doctor')
            ->expectsOutputToContain('chikara.login is missing')
            ->assertFailed();
    }

    public function test_duplicate_package_routes_fail_the_command(): void
    {
        Chikara::routes();
        Route::get('another-login', fn () => 'login')->name('chikara.login');

        $this->artisan('chikara:doctor')
            ->expectsOutputToContain('chikara.login is duplicated')
            ->assertFailed();
    }

    public function test_a_declared_list_without_its_class_fails_the_command(): void
    {
        Chikara::routes();
        $this->screens(OrphanEntity::class);
        $entities = app(EntitiesDescriptor::class);
        $entry = $entities->get('orphan-route');
        $entry['operations'] = ['list'];
        $entities->put('orphan-route', $entry);

        $this->artisan('chikara:doctor')
            ->expectsOutputToContain('orphan-route: operation list without the class')
            ->expectsOutputToContain('orphan-route: operation list without the controller')
            ->assertFailed();
    }

    public function test_a_declared_update_without_the_edit_method_fails_the_command(): void
    {
        Chikara::routes();
        $this->screens(MissingEntity::class);
        $entities = app(EntitiesDescriptor::class);
        $entry = $entities->get('missing-route');
        $entry['operations'] = ['update'];
        $entities->put('missing-route', $entry);

        $this->artisan('chikara:doctor')
            ->expectsOutputToContain('missing-route: operation update without the method edit')
            ->assertFailed();
    }

    public function test_an_adapter_that_always_accepts_superadmin_fails_the_command(): void
    {
        Chikara::routes();
        config(['chikara.acl' => DoctorOpenSuperadminAclAdapter::class]);

        $this->artisan('chikara:doctor')
            ->expectsOutputToContain('superadmin() accepted 10 random users')
            ->assertFailed();
    }

    public function test_an_adapter_that_denies_superadmin_does_not_fail_that_check(): void
    {
        Chikara::routes();
        $this->screens(OpenScreen::class, KeptScreen::class);
        config(['chikara.acl' => DoctorClosedSuperadminAclAdapter::class]);

        $this->artisan('chikara:doctor')
            ->doesntExpectOutputToContain('superadmin() accepted')
            ->assertSuccessful();
    }

    private function screens(string ...$screens): void
    {
        $this->registerScreens(...$screens);
    }
}

class DoctorOpenSuperadminAclAdapter extends AclAdapter
{
    public static function role(string $role, ?Authenticatable $user): bool
    {
        return false;
    }

    public static function permission(string $permission, ?Authenticatable $user): bool
    {
        return false;
    }

    public static function superadmin(?Authenticatable $user): bool
    {
        return true;
    }
}

class DoctorClosedSuperadminAclAdapter extends AclAdapter
{
    public static function role(string $role, ?Authenticatable $user): bool
    {
        return false;
    }

    public static function permission(string $permission, ?Authenticatable $user): bool
    {
        return false;
    }

    public static function superadmin(?Authenticatable $user): bool
    {
        return false;
    }
}

namespace Chikara\Tests\Doctor;

use Chikara\Entities\EntityBlueprint;
use Chikara\EntityDefinition;
use Chikara\Http\Entities\Screen;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class OpenNote extends Model
{
    protected $table = 'doctor_open';

    protected $guarded = [];

    public $timestamps = false;
}

class KeptNote extends Model
{
    use SoftDeletes;

    protected $table = 'doctor_kept';

    protected $guarded = [];

    public $timestamps = false;
}

class BrokenNote extends Model
{
    protected $table = 'doctor_broken';

    protected $guarded = [];

    public $timestamps = false;
}

class OpenScreen implements Screen
{
    public static function slug(): string
    {
        return 'doctor-open';
    }

    public static function model(): string
    {
        return OpenNote::class;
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
        return 'Aperta';
    }

    public function plural(): string
    {
        return 'Aperte';
    }
}

class KeptScreen implements Screen
{
    public static function slug(): string
    {
        return 'doctor-kept';
    }

    public static function model(): string
    {
        return KeptNote::class;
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
        return 'Tenuta';
    }

    public function plural(): string
    {
        return 'Tenute';
    }
}

class BrokenScreen implements Screen
{
    public static function slug(): string
    {
        return 'doctor-broken';
    }

    public static function model(): string
    {
        return BrokenNote::class;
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
        return 'Rotta';
    }

    public function plural(): string
    {
        return 'Rotte';
    }
}

class MismatchDefinition extends EntityDefinition
{
    public static ?string $model = KeptNote::class;

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();

        return $scheme;
    }
}

class MismatchScreen implements Screen
{
    public static function slug(): string
    {
        return 'doctor-mismatch';
    }

    public static function model(): string
    {
        return OpenNote::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return MismatchDefinition::class;
    }

    public function singular(): string
    {
        return 'Diversa';
    }

    public function plural(): string
    {
        return 'Diverse';
    }
}

namespace Chikara\Tests\Doctor\Entities\Missing;

use Chikara\Entities\EntityBlueprint;
use Chikara\EntityDefinition;
use Chikara\Tests\Doctor\OpenNote;

class Definition extends EntityDefinition
{
    public static ?string $model = OpenNote::class;

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();

        return $scheme;
    }
}

class Index {}

class Edit {}

namespace Chikara\Tests\Doctor\Http\Controllers\Entities\Missing;

class MissingIndexController {}

class MissingEditController {}

namespace Chikara\Tests\Doctor\Entities\Orphan;

use Chikara\Entities\EntityBlueprint;
use Chikara\EntityDefinition;
use Chikara\Tests\Doctor\OpenNote;

class Definition extends EntityDefinition
{
    public static ?string $model = OpenNote::class;

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();

        return $scheme;
    }
}

namespace Chikara\Tests\Doctor\Entities;

use Chikara\Http\Entities\Screen;
use Chikara\Tests\Doctor\Entities\Missing\Definition as MissingDefinition;
use Chikara\Tests\Doctor\Entities\Orphan\Definition as OrphanDefinition;
use Chikara\Tests\Doctor\OpenNote;

class MissingEntity implements Screen
{
    public static function slug(): string
    {
        return 'missing-route';
    }

    public static function model(): string
    {
        return OpenNote::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return MissingDefinition::class;
    }

    public function singular(): string
    {
        return 'Mancante';
    }

    public function plural(): string
    {
        return 'Mancanti';
    }
}

class OrphanEntity implements Screen
{
    public static function slug(): string
    {
        return 'orphan-route';
    }

    public static function model(): string
    {
        return OpenNote::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return OrphanDefinition::class;
    }

    public function singular(): string
    {
        return 'Orfana';
    }

    public function plural(): string
    {
        return 'Orfane';
    }
}

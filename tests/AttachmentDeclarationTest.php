<?php

namespace Chikara\Tests;

use Chikara\Attachments\AttachmentScheme;
use Chikara\Attachments\DraftStore;
use Chikara\Chikara;
use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\FormLayout;
use Chikara\EntityAttachment;
use Chikara\EntityCreate;
use Chikara\EntityDefinition;
use Chikara\Tests\Fixtures\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use InvalidArgumentException;

class AttachmentDeclarationTest extends TestCase
{
    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->operator = new User;
        $this->operator->id = 1;
        $this->app['session']->start();
        Storage::disk('local')->deleteDirectory('draft');
        Chikara::routes();
        Route::post('/bare-notes', fn () => 'store')->name('chikara.bare-notes.store');
        Route::post('/slotted-notes', fn () => 'store')->name('chikara.slotted-notes.store');
        view()->share('errors', new ViewErrorBag);
    }

    protected function tearDown(): void
    {
        Storage::disk('local')->deleteDirectory('draft');

        parent::tearDown();
    }

    public function test_an_attachment_whose_entity_is_not_the_definition_model_is_rejected(): void
    {
        $this->assertInvalid(
            fn () => (new DeclarationMismatchDefinition)->attachmentTypes(),
            DeclarationMismatchAttachment::class.' non appartiene a '.DeclarationNote::class.'.',
        );
    }

    public function test_columns_default_to_four(): void
    {
        $this->assertSame(4, (new DeclarationListedAttachment)->columns());
    }

    public function test_fewer_than_one_column_is_rejected(): void
    {
        $this->assertInvalid(
            fn () => (new DeclarationZeroColumnsAttachment)->assertDeclared(),
            'Il numero di colonne [0] è minore di 1.',
        );
    }

    public function test_a_null_byte_ceiling_and_a_null_chunk_are_allowed(): void
    {
        $attachment = new DeclarationMismatchAttachment;
        $attachment->assertDeclared();
        $this->assertNull($attachment->maxBytes());
        $this->assertNull($attachment->chunkBytes());
    }

    public function test_a_byte_ceiling_below_one_is_rejected(): void
    {
        $this->assertInvalid(
            fn () => (new DeclarationZeroBytesAttachment)->assertDeclared(),
            'Il tetto in byte [0] è minore di 1.',
        );
    }

    public function test_a_chunk_below_one_is_rejected(): void
    {
        $this->assertInvalid(
            fn () => (new DeclarationZeroChunkAttachment)->assertDeclared(),
            'Il pezzo [0] è minore di 1.',
        );
    }

    public function test_a_view_other_than_gallery_or_grid_is_rejected(): void
    {
        $this->assertInvalid(
            fn () => (new DeclarationCardsAttachment)->assertDeclared(),
            'La vista [cards] non è gallery o grid.',
        );
    }

    public function test_an_empty_mime_list_is_rejected(): void
    {
        $this->assertInvalid(
            fn () => (new DeclarationEmptyMimeAttachment)->assertDeclared(),
            'L\'elenco dei mime è vuoto.',
        );
    }

    public function test_belongs_to_without_on_delete_is_rejected(): void
    {
        $this->assertInvalid(
            fn () => (new DeclarationMissingDeleteAttachment)->assertDeclared(),
            'onDelete di [owner] è obbligatorio.',
        );
    }

    public function test_belongs_to_with_an_unknown_on_delete_is_rejected(): void
    {
        $this->assertInvalid(
            fn () => (new DeclarationCascadeAttachment)->assertDeclared(),
            'onDelete di [owner] non è restrict o nullify.',
        );
    }

    public function test_nullify_on_a_required_field_is_rejected(): void
    {
        $this->assertInvalid(
            fn () => (new DeclarationRequiredNullifyAttachment)->assertDeclared(),
            'nullify non è ammesso sul campo obbligatorio [owner].',
        );
    }

    public function test_restrict_on_a_nullable_field_is_allowed(): void
    {
        $attachment = new DeclarationNullableRestrictAttachment;

        $attachment->assertDeclared();

        $this->assertSame('restrict', $attachment->describedScheme()->onDelete('owner'));
    }

    public function test_an_attachment_node_outside_attachments_is_rejected_when_the_layout_is_bound(): void
    {
        $layout = FormLayout::build(FormLayout::attachment(DeclarationUnlistedAttachment::class));
        $definition = new DeclarationBareDefinition;

        $this->assertInvalid(
            fn () => $layout->bind($definition),
            'L\'allegato ['.DeclarationUnlistedAttachment::class.'] non è dichiarato.',
        );
    }

    public function test_a_form_without_attachments_opens_no_draft_and_no_folder(): void
    {
        $form = (new DeclarationBareCreate(new DeclarationBareDefinition))->buildForm();

        $this->assertNull($form->attachmentDraft);
        $this->assertNull(session(DraftStore::SESSION));
        $this->assertSame([], Storage::disk('local')->directories('draft'));

        $html = view('chikara::components.form', ['form' => $form])->render();

        $this->assertStringNotContainsString('name="attachment_draft"', $html);
    }

    public function test_a_form_with_attachments_stores_the_id_and_does_not_create_the_folder(): void
    {
        $definition = new DeclarationSlottedDefinition;
        $first = (new DeclarationSlottedCreate($definition))->buildForm();
        $second = (new DeclarationSlottedCreate($definition))->buildForm();
        $id = $first->attachmentDraft;

        $this->assertIsString($id);
        $this->assertMatchesRegularExpression('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $id);
        $this->assertNotSame($id, $second->attachmentDraft);
        $this->assertArrayHasKey($id, session(DraftStore::SESSION));
        $this->assertFalse(is_dir(app(DraftStore::class)->directory($id)));

        $html = view('chikara::components.form', ['form' => $first])->render();

        $this->assertStringContainsString('name="attachment_draft"', $html);
        $this->assertStringContainsString($id, $html);
    }

    public function test_an_id_outside_the_session_is_not_found_and_its_folder_is_not_read(): void
    {
        $id = (string) Str::uuid();
        Storage::disk('local')->put('draft/'.$id.'/marker.txt', 'keep');

        $response = $this->actingAs($this->operator)->post('/admin/attachments/'.$id, [
            'slot' => 'files',
        ]);

        $response->assertNotFound();
        $this->assertSame(
            ['status', 'message', 'meta', 'file', 'preview', 'icon', 'type', 'fileSize'],
            array_keys($response->json()),
        );
        $this->assertSame('error', $response->json('status'));
        $this->assertNull($response->json('preview'));
        $this->assertNull($response->json('icon'));
        $this->assertNull($response->json('type'));
        $this->assertNull($response->json('fileSize'));
        $this->assertSame('keep', Storage::disk('local')->get('draft/'.$id.'/marker.txt'));
    }

    public function test_the_package_does_not_name_a_product(): void
    {
        $package = dirname(__DIR__);

        foreach (File::allFiles($package.'/src') as $file) {
            $this->assertDoesNotMatchRegularExpression('/\bProduct\b/', $file->getContents(), $file->getRelativePathname());
        }
    }

    private function assertInvalid(callable $callback, string $message): void
    {
        try {
            $callback();
            $this->fail('Attesa InvalidArgumentException.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame($message, $exception->getMessage());
        }
    }
}

class DeclarationNote extends Model
{
    protected $table = 'declaration_notes';

    protected $guarded = [];

    public $timestamps = false;
}

class DeclarationOther extends Model
{
    protected $table = 'declaration_others';

    protected $guarded = [];

    public $timestamps = false;
}

class DeclarationMismatchAttachment extends EntityAttachment
{
    public function entity(): string
    {
        return DeclarationOther::class;
    }

    public function name(): string
    {
        return 'files';
    }

    public function mime(): array
    {
        return ['text/plain'];
    }
}

class DeclarationCardsAttachment extends EntityAttachment
{
    public function entity(): string
    {
        return DeclarationNote::class;
    }

    public function name(): string
    {
        return 'files';
    }

    public function view(): string
    {
        return 'cards';
    }

    public function mime(): array
    {
        return ['text/plain'];
    }
}

class DeclarationZeroBytesAttachment extends EntityAttachment
{
    public function entity(): string
    {
        return DeclarationNote::class;
    }

    public function name(): string
    {
        return 'files';
    }

    public function mime(): array
    {
        return ['text/plain'];
    }

    public function maxBytes(): ?int
    {
        return 0;
    }
}

class DeclarationZeroChunkAttachment extends EntityAttachment
{
    public function entity(): string
    {
        return DeclarationNote::class;
    }

    public function name(): string
    {
        return 'files';
    }

    public function mime(): array
    {
        return ['text/plain'];
    }

    public function chunkBytes(): ?int
    {
        return 0;
    }
}

class DeclarationZeroColumnsAttachment extends EntityAttachment
{
    public function entity(): string
    {
        return DeclarationNote::class;
    }

    public function name(): string
    {
        return 'files';
    }

    public function mime(): array
    {
        return ['text/plain'];
    }

    public function columns(): int
    {
        return 0;
    }
}

class DeclarationEmptyMimeAttachment extends EntityAttachment
{
    public function entity(): string
    {
        return DeclarationNote::class;
    }

    public function name(): string
    {
        return 'files';
    }

    public function mime(): array
    {
        return [];
    }
}

class DeclarationMissingDeleteAttachment extends EntityAttachment
{
    public function entity(): string
    {
        return DeclarationNote::class;
    }

    public function name(): string
    {
        return 'files';
    }

    public function mime(): array
    {
        return ['text/plain'];
    }

    public function scheme(AttachmentScheme $scheme): void
    {
        $scheme->belongsTo('owner', DeclarationNote::class);
    }
}

class DeclarationCascadeAttachment extends EntityAttachment
{
    public function entity(): string
    {
        return DeclarationNote::class;
    }

    public function name(): string
    {
        return 'files';
    }

    public function mime(): array
    {
        return ['text/plain'];
    }

    public function scheme(AttachmentScheme $scheme): void
    {
        $scheme->belongsTo('owner', DeclarationNote::class)->onDelete('cascade');
    }
}

class DeclarationRequiredNullifyAttachment extends EntityAttachment
{
    public function entity(): string
    {
        return DeclarationNote::class;
    }

    public function name(): string
    {
        return 'files';
    }

    public function mime(): array
    {
        return ['text/plain'];
    }

    public function scheme(AttachmentScheme $scheme): void
    {
        $scheme->belongsTo('owner', DeclarationNote::class)->onDelete('nullify');
    }
}

class DeclarationNullableRestrictAttachment extends EntityAttachment
{
    public function entity(): string
    {
        return DeclarationNote::class;
    }

    public function name(): string
    {
        return 'files';
    }

    public function mime(): array
    {
        return ['text/plain'];
    }

    public function scheme(AttachmentScheme $scheme): void
    {
        $scheme->belongsTo('owner', DeclarationNote::class)->nullable()->onDelete('restrict');
    }
}

class DeclarationUnlistedAttachment extends EntityAttachment
{
    public function entity(): string
    {
        return DeclarationNote::class;
    }

    public function name(): string
    {
        return 'files';
    }

    public function mime(): array
    {
        return ['text/plain'];
    }
}

class DeclarationBareDefinition extends EntityDefinition
{
    public static ?string $model = DeclarationNote::class;

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->string('title');

        return $scheme;
    }

    public function slug(): string
    {
        return 'bare-notes';
    }
}

class DeclarationMismatchDefinition extends EntityDefinition
{
    public static ?string $model = DeclarationNote::class;

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();

        return $scheme;
    }

    public function slug(): string
    {
        return 'mismatch-notes';
    }

    public function attachments(): array
    {
        return [DeclarationMismatchAttachment::class];
    }
}

class DeclarationSlottedDefinition extends EntityDefinition
{
    public static ?string $model = DeclarationNote::class;

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->string('title');

        return $scheme;
    }

    public function slug(): string
    {
        return 'slotted-notes';
    }

    public function attachments(): array
    {
        return [DeclarationListedAttachment::class];
    }
}

class DeclarationListedAttachment extends EntityAttachment
{
    public function entity(): string
    {
        return DeclarationNote::class;
    }

    public function name(): string
    {
        return 'files';
    }

    public function mime(): array
    {
        return ['text/plain'];
    }
}

class DeclarationBareCreate extends EntityCreate
{
    public function scheme(): array
    {
        return $this->definition()->scheme()->all();
    }
}

class DeclarationSlottedCreate extends EntityCreate
{
    public function scheme(): array
    {
        return $this->definition()->scheme()->all();
    }
}

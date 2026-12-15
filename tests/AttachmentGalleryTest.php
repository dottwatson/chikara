<?php

namespace Chikara\Tests;

use Chikara\Attachments\AttachmentBoard;
use Chikara\Attachments\DraftStore;
use Chikara\Chikara;
use Chikara\Entities\EntityBlueprint;
use Chikara\EntityAttachment;
use Chikara\EntityCreate;
use Chikara\EntityDefinition;
use Chikara\Tests\Fixtures\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

class AttachmentGalleryTest extends TestCase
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
        Route::post('/gallery-notes', fn () => 'store')->name('chikara.gallery-notes.store');
    }

    protected function tearDown(): void
    {
        Storage::disk('local')->deleteDirectory('draft');

        parent::tearDown();
    }

    public function test_the_board_payload_reports_the_type_and_the_human_size(): void
    {
        $seeded = $this->seeded();
        $byName = [];

        foreach ($seeded['files']['items'] as $item) {
            $byName[$item['file']['name']] = $item;
        }

        $this->assertSame(3, $seeded['files']['columns']);
        $this->assertSame(4, $seeded['rows']['columns']);
        $this->assertSame('PDF', $byName['report.pdf']['type']);
        $this->assertSame('1 KB', $byName['report.pdf']['fileSize']);
        $this->assertSame(1024, $byName['report.pdf']['file']['size']);
        $this->assertSame('JPEG', $byName['scan']['type']);
        $this->assertSame('5 B', $byName['scan']['fileSize']);
        $this->assertSame('XLS', $byName['sheet']['type']);
        $this->assertSame('1 KB', $byName['sheet']['fileSize']);
        $this->assertSame('XLSX', $byName['book']['type']);
        $this->assertSame('1 MB', $byName['book']['fileSize']);
        $this->assertSame(1048576, $byName['book']['file']['size']);

        $raw = (string) file_get_contents(app(DraftStore::class)->directory($seeded['id']).'/attachments.json');

        $this->assertStringNotContainsString('fileSize', $raw);
        $this->assertStringNotContainsString('"type"', $raw);
    }

    public function test_gallery_markup_uses_the_declared_columns_and_the_shared_box(): void
    {
        $seeded = $this->seeded();
        $gallery = view('chikara::attachments.board', ['board' => $seeded['files']])->render();
        $grid = view('chikara::attachments.board', ['board' => $seeded['rows']])->render();
        $show = view('chikara::attachments.item', [
            'file' => ['id' => 'show', 'name' => 'report.pdf'],
            'layout' => 'gallery',
            'preview' => null,
            'icon' => 'file-type-pdf',
            'type' => 'PDF',
            'fileSize' => '1 KB',
            'sortable' => false,
            'deletable' => false,
            'editable' => false,
            'fields' => [[
                'name' => 'caption',
                'label' => 'Caption',
                'type' => 'text',
                'required' => false,
                'choices' => [],
                'value' => 'kept',
            ]],
        ])->render();
        $script = (string) file_get_contents(dirname(__DIR__).'/resources/js/attachments.js');
        $css = (string) file_get_contents(dirname(__DIR__).'/resources/css/chikara.css');

        $this->assertStringContainsString('data-columns="3"', $gallery);
        $this->assertStringContainsString('--chikara-attachment-columns: 3', $gallery);
        $this->assertStringContainsString('title="report.pdf"', $gallery);
        $this->assertStringContainsString('chikara-attachment-type">PDF', $gallery);
        $this->assertStringContainsString('chikara-attachment-size">1 KB', $gallery);
        $this->assertStringContainsString('chikara-attachment-bar', $gallery);
        $this->assertStringContainsString('chikara-attachment-media', $gallery);
        $this->assertStringContainsString('chikara-attachment-facts', $gallery);
        $this->assertStringNotContainsString('chikara-attachment-main', $gallery);
        $this->assertStringNotContainsString('chikara-attachment-body', $gallery);
        $this->assertStringContainsString('data-columns="4"', $grid);
        $this->assertStringContainsString('chikara-attachment-body', $grid);
        $this->assertStringContainsString('chikara-attachment-specs', $grid);
        $this->assertStringContainsString('title="row.txt"', $grid);
        $this->assertStringContainsString('chikara-attachment-type">TXT', $grid);
        $this->assertStringContainsString('chikara-attachment-size">5 B', $grid);
        $this->assertStringNotContainsString('chikara-attachment-main', $grid);
        $this->assertStringNotContainsString('chikara-attachment-facts', $grid);
        $this->assertStringNotContainsString('chikara-attachment-bar', $grid);
        $this->assertStringContainsString('chikara-attachment-bar', $show);
        $this->assertStringNotContainsString('data-chikara-handle', $show);
        $this->assertStringNotContainsString('data-chikara-remove', $show);
        $this->assertStringNotContainsString('data-chikara-meta-field', $show);

        foreach (['chikara-attachment-bar', 'chikara-attachment-media', 'chikara-attachment-facts', 'chikara-attachment-type', 'chikara-attachment-size'] as $class) {
            $this->assertStringContainsString($class, $script);
        }

        $this->assertStringContainsString('dataset.columns', $script);
        $this->assertStringContainsString('chikara-attachment-body', $script);
        $this->assertStringContainsString('chikara-attachment-slot', $script);
        $this->assertStringNotContainsString('chikara-attachment-main', $script);
        $this->assertStringContainsString('repeat(var(--chikara-attachment-columns, 4), minmax(0, 1fr))', $css);
        $this->assertStringContainsString('grid-template-columns: auto minmax(0, 1fr) auto', $css);
        $this->assertStringContainsString('justify-content: space-between', $css);
        $this->assertStringContainsString('justify-content: flex-start', $css);
        $this->assertStringContainsString('button.btn.chikara-attachment-handle', $css);
        $this->assertStringContainsString('cursor: grab', $css);
        $this->assertStringContainsString('cursor: grabbing', $css);
        $this->assertStringContainsString('data-chikara-placeholder', $script);
        $this->assertStringContainsString('chikara-attachment-placeholder', $css);
    }

    public function test_list_row_keeps_the_meta_inside_the_center_column(): void
    {
        $list = $this->listItem([
            'icon' => 'file-type-pdf',
            'preview' => 'https://example.test/thumb.png',
            'editable' => true,
        ]);
        $preview = $this->listItem([
            'icon' => null,
            'preview' => 'https://example.test/thumb.png',
            'editable' => false,
        ]);
        $body = strpos($list, 'chikara-attachment-body');
        $meta = strpos($list, 'chikara-attachment-meta');
        $firstSlot = strpos($list, 'chikara-attachment-slot');
        $secondSlot = strpos($list, 'chikara-attachment-slot', (int) $firstSlot + 1);

        $this->assertNotFalse($body);
        $this->assertNotFalse($meta);
        $this->assertNotFalse($firstSlot);
        $this->assertNotFalse($secondSlot);
        $this->assertSame(2, substr_count($list, 'chikara-attachment-slot'));
        $this->assertGreaterThan($body, $meta);
        $this->assertGreaterThan($meta, $secondSlot);
        $this->assertStringNotContainsString('data-chikara-handle', $list);
        $this->assertStringNotContainsString('data-chikara-remove', $list);
        $this->assertStringContainsString('title="report.pdf"', $list);
        $this->assertStringContainsString('ti ti-file-type-pdf', $list);
        $this->assertStringNotContainsString('<img', $list);
        $this->assertStringContainsString('chikara-attachment-type">PDF', $list);
        $this->assertStringContainsString('chikara-attachment-size">1 KB', $list);
        $this->assertStringContainsString('data-chikara-meta-field="caption"', $list);
        $this->assertStringNotContainsString('chikara-attachment-facts', $list);
        $this->assertStringContainsString('src="https://example.test/thumb.png"', $preview);
        $this->assertStringNotContainsString('chikara-attachment-icon', $preview);
    }

    public function test_the_list_markup_links_the_download_and_the_gallery_markup_does_not(): void
    {
        $this->assertSame('Scarica', trans('chikara::chikara.attachment.download', [], 'it'));
        $this->assertSame('Download', trans('chikara::chikara.attachment.download', [], 'en'));

        $url = 'https://example.test/files/9';
        $list = $this->listItem(['downloadUrl' => $url]);
        $bare = $this->listItem([]);
        $gallery = view('chikara::attachments.item', [
            'file' => ['id' => 'card', 'name' => 'report.pdf'],
            'layout' => 'gallery',
            'preview' => null,
            'icon' => 'file-type-pdf',
            'type' => 'PDF',
            'fileSize' => '1 KB',
            'sortable' => false,
            'deletable' => false,
            'editable' => false,
            'fields' => [],
            'downloadUrl' => $url,
        ])->render();
        $label = __('chikara::chikara.attachment.download');

        $this->assertStringContainsString('href="'.$url.'"', $list);
        $this->assertStringContainsString('class="chikara-attachment-download"', $list);
        $this->assertStringContainsString('ti ti-download', $list);
        $this->assertStringContainsString('aria-label="'.$label.'"', $list);
        $this->assertStringContainsString('visually-hidden">'.$label, $list);
        $this->assertStringContainsString('data-download-url="'.$url.'"', $list);
        $this->assertStringContainsString('<span class="chikara-attachment-name" title="report.pdf">report.pdf</span>', $list);
        $this->assertStringNotContainsString('ti-download', $bare);
        $this->assertStringNotContainsString('ti-download', $gallery);
        $this->assertStringNotContainsString('chikara-attachment-download', $gallery);
        $this->assertStringContainsString('<span class="chikara-attachment-name" title="report.pdf">report.pdf</span>', $gallery);

        $seeded = $this->seeded();
        $rows = view('chikara::attachments.board', ['board' => $seeded['rows']])->render();
        $files = view('chikara::attachments.board', ['board' => $seeded['files']])->render();

        $this->assertStringContainsString('/items/row', $rows);
        $this->assertStringContainsString('ti-download', $rows);
        $this->assertStringNotContainsString('ti-download', $files);
        $this->assertStringNotContainsString('chikara-attachment-download', $files);

        $script = (string) file_get_contents(dirname(__DIR__).'/resources/js/attachments.js');
        $galleryStart = strpos($script, 'function galleryBody');
        $gridStart = strpos($script, 'function gridBody');
        $readStart = strpos($script, 'function readItem');
        $this->assertNotFalse($galleryStart);
        $this->assertNotFalse($gridStart);
        $this->assertNotFalse($readStart);
        $galleryBody = substr($script, $galleryStart, $gridStart - $galleryStart);
        $gridBody = substr($script, $gridStart, $readStart - $gridStart);

        $this->assertStringNotContainsString('ti-download', $galleryBody);
        $this->assertStringNotContainsString('downloadUrl', $galleryBody);
        $this->assertStringContainsString('downloadUrl', $gridBody);
        $this->assertStringContainsString('ti-download', $script);
        $this->assertStringContainsString('dataset.downloadUrl', $script);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function listItem(array $overrides): string
    {
        return view('chikara::attachments.item', array_merge([
            'file' => ['id' => 'list', 'name' => 'report.pdf'],
            'layout' => 'grid',
            'preview' => null,
            'icon' => 'file-type-pdf',
            'type' => 'PDF',
            'fileSize' => '1 KB',
            'sortable' => false,
            'deletable' => false,
            'editable' => false,
            'fields' => [[
                'name' => 'caption',
                'label' => 'Caption',
                'type' => 'text',
                'required' => false,
                'choices' => [],
                'value' => 'kept',
            ]],
        ], $overrides))->render();
    }

    public function test_upload_json_includes_the_type_and_the_human_size(): void
    {
        $form = (new GalleryCreate(new GalleryDefinition))->buildForm();
        $id = $form->attachmentDraft;
        $this->assertIsString($id);
        $path = tempnam(sys_get_temp_dir(), 'att');
        $this->assertNotFalse($path);
        file_put_contents($path, 'hello');

        $response = $this->actingAs($this->operator)->withSession([
            DraftStore::SESSION => session(DraftStore::SESSION, []),
        ])->post('/admin/attachments/'.$id, [
            'slot' => 'files',
            'name' => 'note.txt',
            'size' => 5,
            'offset' => 0,
            'file' => new UploadedFile($path, 'note.txt', null, null, true),
        ]);

        $response->assertOk();
        $this->assertSame(
            ['status', 'message', 'meta', 'file', 'preview', 'icon', 'type', 'fileSize'],
            array_keys($response->json()),
        );
        $this->assertSame('TXT', $response->json('type'));
        $this->assertSame('5 B', $response->json('fileSize'));
        $this->assertSame(5, $response->json('file.size'));
        $this->assertSame(
            ['id', 'slot', 'source', 'stored_id', 'name', 'mime', 'size', 'position', 'temp', 'thumb', 'icon', 'meta', 'removed'],
            array_keys($response->json('file')),
        );

        $raw = (string) file_get_contents(app(DraftStore::class)->directory($id).'/attachments.json');

        $this->assertStringNotContainsString('fileSize', $raw);
        $this->assertStringNotContainsString('"type"', $raw);
    }

    public function test_deletion_uses_the_attachment_confirmation_copy(): void
    {
        $this->assertSame('Eliminare questo file?', trans('chikara::chikara.attachment.delete_confirm', [], 'it'));
        $this->assertSame('Delete this file?', trans('chikara::chikara.attachment.delete_confirm', [], 'en'));

        $seeded = $this->seeded();
        $html = view('chikara::attachments.board', ['board' => $seeded['files']])->render();
        $script = (string) file_get_contents(dirname(__DIR__).'/resources/js/attachments.js');

        $this->assertStringContainsString('data-delete-confirm="'.__('chikara::chikara.attachment.delete_confirm').'"', $html);
        $this->assertStringContainsString('data-cancel-label="'.__('chikara::chikara.cancel').'"', $html);
        $this->assertStringContainsString('data-delete-label="'.__('chikara::chikara.delete').'"', $html);
        $this->assertStringNotContainsString('window.confirm', $script);
        $this->assertStringContainsString('dataset.deleteConfirm', $script);
        $this->assertStringContainsString('data-bs-dismiss="modal"', $script);
        $this->assertStringContainsString("from 'bootstrap'", $script);
    }

    /**
     * @return array{id: string, files: array<string, mixed>, rows: array<string, mixed>}
     */
    private function seeded(): array
    {
        $form = (new GalleryCreate(new GalleryDefinition))->buildForm();
        $id = $form->attachmentDraft;
        $this->assertIsString($id);
        app(DraftStore::class)->mutate($id, fn (): array => [
            $this->entry('report', 'files', 'report.pdf', 'application/pdf', 1024, 0),
            $this->entry('scan', 'files', 'scan', 'image/jpeg', 5, 1),
            $this->entry('sheet', 'files', 'sheet', 'application/vnd.ms-excel', 1024, 2),
            $this->entry('book', 'files', 'book', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 1048576, 3),
            $this->entry('row', 'rows', 'row.txt', 'text/plain', 5, 0),
        ]);

        return [
            'id' => $id,
            'files' => AttachmentBoard::forForm($form, GalleryFilesAttachment::class),
            'rows' => AttachmentBoard::forForm($form, GalleryRowsAttachment::class),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(string $id, string $slot, string $name, string $mime, int $size, int $position): array
    {
        return [
            'id' => $id,
            'slot' => $slot,
            'source' => 'draft',
            'stored_id' => null,
            'name' => $name,
            'mime' => $mime,
            'size' => $size,
            'position' => $position,
            'temp' => null,
            'thumb' => null,
            'icon' => null,
            'meta' => [],
            'removed' => false,
        ];
    }
}

class GalleryNote extends Model
{
    protected $table = 'gallery_notes';

    protected $guarded = [];

    public $timestamps = false;
}

class GalleryFilesAttachment extends EntityAttachment
{
    public function entity(): string
    {
        return GalleryNote::class;
    }

    public function name(): string
    {
        return 'files';
    }

    public function view(): string
    {
        return 'gallery';
    }

    public function columns(): int
    {
        return 3;
    }

    public function mime(): array
    {
        return ['text/plain', 'image/jpeg', 'application/pdf'];
    }
}

class GalleryRowsAttachment extends EntityAttachment
{
    public function entity(): string
    {
        return GalleryNote::class;
    }

    public function name(): string
    {
        return 'rows';
    }

    public function mime(): array
    {
        return ['text/plain'];
    }
}

class GalleryDefinition extends EntityDefinition
{
    public static ?string $model = GalleryNote::class;

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->string('title');

        return $scheme;
    }

    public function slug(): string
    {
        return 'gallery-notes';
    }

    public function attachments(): array
    {
        return [GalleryFilesAttachment::class, GalleryRowsAttachment::class];
    }
}

class GalleryCreate extends EntityCreate
{
    public function scheme(): array
    {
        return $this->definition()->scheme()->all();
    }
}

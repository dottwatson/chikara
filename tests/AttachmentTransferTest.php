<?php

namespace Chikara\Tests;

use Chikara\Attachments\AttachmentBoard;
use Chikara\Attachments\AttachmentOutcome;
use Chikara\Attachments\AttachmentRecord;
use Chikara\Attachments\AttachmentReference;
use Chikara\Attachments\AttachmentScheme;
use Chikara\Attachments\AttachmentThumbnail;
use Chikara\Attachments\DraftStore;
use Chikara\Chikara;
use Chikara\Entities\EntityBlueprint;
use Chikara\EntityAttachment;
use Chikara\EntityCreate;
use Chikara\EntityDefinition;
use Chikara\EntityEdit;
use Chikara\EntityShow;
use Chikara\Http\Entities\EntityScreen;
use Chikara\Http\Entities\Screens;
use Chikara\Tests\Fixtures\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AttachmentTransferTest extends TestCase
{
    private User $operator;

    private string $diskRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->operator = new User;
        $this->operator->id = 1;
        $this->diskRoot = storage_path('framework/testing/attachment-disk');
        File::deleteDirectory($this->diskRoot);
        config([
            'filesystems.disks.attachment_disk' => [
                'driver' => 'local',
                'root' => $this->diskRoot,
                'throw' => true,
            ],
            'chikara.attachments.disk' => 'attachment_disk',
        ]);
        Schema::create('attachment_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('attachment_plain_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->timestamps();
        });
        Schema::create('attachment_tags', function (Blueprint $table): void {
            $table->id();
            $table->string('label');
            $table->timestamps();
            $table->softDeletes();
        });
        $this->artisan('migrate', [
            '--path' => dirname(__DIR__).'/database/migrations',
            '--realpath' => true,
        ]);
        $this->registerScreens(AttachmentNoteScreen::class, AttachmentPlainScreen::class);
        $this->app->make(Screens::class)->flush();
        $this->app['session']->start();
        Storage::disk('local')->deleteDirectory('draft');
        Chikara::routes();
        Route::get('/attachment-notes', fn () => 'index')->name('chikara.attachment-notes.index');
        Route::post('/attachment-notes', fn () => 'store')->name('chikara.attachment-notes.store');
        Route::put('/attachment-notes/{id}', fn () => 'update')->name('chikara.attachment-notes.update');
        $this->resetSlots();
    }

    protected function tearDown(): void
    {
        Storage::disk('local')->deleteDirectory('draft');
        File::deleteDirectory($this->diskRoot);
        $this->resetSlots();

        parent::tearDown();
    }

    public function test_a_rejected_mime_writes_neither_an_entry_nor_a_file(): void
    {
        NoteSheets::$mime = ['image/png'];
        $draft = $this->open();

        $response = $this->upload($draft, 'note.txt', 'hello');

        $this->assertError($response);
        $this->assertFalse(app(DraftStore::class)->hasDirectory($draft));
        $this->assertSame([], Storage::disk('attachment_disk')->allFiles());
    }

    public function test_the_ceiling_rejects_the_extra_file_and_keeps_the_one_already_stored(): void
    {
        NoteSheets::$ceiling = 1;
        $draft = $this->open();

        $first = $this->upload($draft, 'one.txt', 'one');
        $second = $this->upload($draft, 'two.txt', 'two');

        $this->assertOkEntry($first);
        $this->assertError($second);
        $entries = app(DraftStore::class)->read($draft);
        $this->assertCount(1, $entries);
        $this->assertSame('one.txt', $entries[0]['name']);
        $this->assertSame(['one.txt'], $this->byteNames($draft));
    }

    public function test_a_failing_process_writes_neither_an_entry_nor_a_file(): void
    {
        NoteSheets::$reject = 'struttura non valida';
        $draft = $this->open();

        $response = $this->upload($draft, 'note.txt', 'hello');

        $this->assertError($response);
        $this->assertSame('struttura non valida', $response->json('message'));
        $this->assertFalse(app(DraftStore::class)->hasDirectory($draft));
    }

    public function test_a_process_that_rewrites_the_file_stores_the_new_mime_and_extension(): void
    {
        NoteSheets::$rewrite = $this->png();
        $draft = $this->open();

        $body = $this->assertOkEntry($this->upload($draft, 'photo.txt', 'hello'));

        $this->assertSame('image/png', $body['file']['mime']);
        $this->assertSame('photo.png', $body['file']['name']);
    }

    public function test_a_declared_size_above_max_bytes_writes_nothing(): void
    {
        NoteSheets::$maxBytes = 4;
        $draft = $this->open();

        $response = $this->piece($draft, 'note.txt', 'hello', 0, 5);

        $this->assertError($response);
        $this->assertSame(__('chikara::chikara.attachment.size'), $response->json('message'));
        $this->assertFalse(app(DraftStore::class)->hasDirectory($draft));
    }

    public function test_a_chunk_whose_offset_is_not_the_current_size_does_not_append(): void
    {
        config(['chikara.attachments.chunk' => 4]);
        $draft = $this->open();
        $first = $this->piece($draft, 'note.txt', 'ab', 0, 4);
        $first->assertOk();
        $temp = $first->json('temp');
        $this->assertIsString($temp);
        $path = app(DraftStore::class)->directory($draft).'/'.$temp;

        $second = $this->piece($draft, 'note.txt', 'zz', 0, 4, $temp);

        $this->assertError($second);
        $this->assertSame(__('chikara::chikara.attachment.offset'), $second->json('message'));
        $this->assertSame(2, filesize($path));
        $this->assertSame('ab', file_get_contents($path));
        $this->assertSame([], app(DraftStore::class)->read($draft));
    }

    public function test_two_chunks_in_order_store_one_entry_the_size_of_their_sum(): void
    {
        config(['chikara.attachments.chunk' => 4]);
        $draft = $this->open();
        $first = $this->piece($draft, 'note.txt', 'abcd', 0, 7);
        $first->assertOk();
        $this->assertSame(4, $first->json('received'));
        $this->assertSame([], $first->json('file'));
        $temp = $first->json('temp');
        $this->assertIsString($temp);

        $second = $this->piece($draft, 'note.txt', 'efg', 4, 7, $temp);
        $body = $this->assertOkEntry($second);
        $entries = app(DraftStore::class)->read($draft);

        $this->assertSame(7, $body['file']['size']);
        $this->assertCount(1, $entries);
        $this->assertSame(7, $entries[0]['size']);
        $this->assertSame('abcdefg', file_get_contents(app(DraftStore::class)->directory($draft).'/'.$temp));

        (new AttachmentNoteCreate(new AttachmentNoteDefinition))->persist(Request::create('http://localhost/notes', 'POST', [
            'title' => 'Ada',
            DraftStore::FIELD => $draft,
        ]));

        $row = AttachmentRecord::query()->first();
        $this->assertNotNull($row);
        $this->assertSame(7, $row->size);
        $this->assertSame('abcdefg', Storage::disk('attachment_disk')->get($row->path));
    }

    public function test_finfo_mime_outside_the_slot_deletes_the_file_and_skips_the_entry(): void
    {
        NoteSheets::$mime = ['image/png'];
        $draft = $this->open();

        $response = $this->upload($draft, 'pixel.png', 'not-an-image');

        $this->assertError($response);
        $this->assertSame(__('chikara::chikara.attachment.mime'), $response->json('message'));
        $this->assertFalse(app(DraftStore::class)->hasDirectory($draft));
        $this->assertSame([], app(DraftStore::class)->read($draft));
    }

    public function test_a_null_chunk_uses_the_config(): void
    {
        config(['chikara.attachments.chunk' => 3]);
        $this->assertNull((new NoteSheets)->chunkBytes());
        $this->assertSame(3, (new NoteSheets)->chunk());
        $draft = $this->open();

        $tooBig = $this->piece($draft, 'note.txt', 'abcd', 0, 4);

        $this->assertError($tooBig);
        $this->assertFalse(app(DraftStore::class)->hasDirectory($draft));

        $form = (new AttachmentNoteCreate(new AttachmentNoteDefinition))->buildForm();
        $html = view('chikara::attachments.board', [
            'board' => AttachmentBoard::forForm($form, NoteSheets::class),
        ])->render();
        $this->assertStringContainsString('data-chunk="3"', $html);
        $this->assertStringNotContainsString('data-max-bytes=', $html);

        $this->assertOkEntry($this->piece($draft, 'note.txt', 'abc', 0, 3));
    }

    public function test_the_class_chunk_wins_over_the_config(): void
    {
        config(['chikara.attachments.chunk' => 8]);
        NoteSheets::$chunk = 2;
        $this->assertSame(2, (new NoteSheets)->chunk());
        $draft = $this->open();

        $tooBig = $this->piece($draft, 'note.txt', 'abc', 0, 3);

        $this->assertError($tooBig);
        $this->assertFalse(app(DraftStore::class)->hasDirectory($draft));

        $first = $this->piece($draft, 'note.txt', 'ab', 0, 3);
        $first->assertOk();
        $temp = $first->json('temp');
        $this->assertIsString($temp);
        $body = $this->assertOkEntry($this->piece($draft, 'note.txt', 'c', 2, 3, $temp));

        $this->assertSame(3, $body['file']['size']);
        $this->assertCount(1, app(DraftStore::class)->read($draft));
    }

    public function test_a_successful_upload_keeps_the_file_and_an_image_gets_a_preview(): void
    {
        $draft = $this->open();
        $png = $this->png();

        $text = $this->upload($draft, 'note.txt', 'hello');
        $image = $this->upload($draft, 'pixel.png', $png);

        $textBody = $this->assertOkEntry($text);
        $this->assertNull($textBody['preview']);
        $this->assertContains($textBody['icon'], ['file', 'file-type-pdf', 'file-type-xls', 'file-spreadsheet']);
        $this->assertSame('file', $textBody['icon']);
        $this->assertFileExists(app(DraftStore::class)->directory($draft).'/'.$textBody['file']['temp']);

        $imageBody = $this->assertOkEntry($image);
        $this->assertNull($imageBody['icon']);
        $this->assertSame('image/png', $imageBody['file']['mime']);
        $this->assertGreaterThan($textBody['file']['position'], $imageBody['file']['position']);

        if (function_exists('imagecreatefromstring') && function_exists('imagepng')) {
            $this->assertIsString($imageBody['preview']);
            $this->assertStringStartsWith('data:image/png;base64,', $imageBody['preview']);
            $this->assertIsString($imageBody['file']['thumb']);
            $this->assertFileExists(app(DraftStore::class)->directory($draft).'/'.$imageBody['file']['thumb']);
        } else {
            $this->assertNull($imageBody['preview']);
            $this->assertNull($imageBody['file']['thumb']);
        }
    }

    public function test_deleting_a_draft_entry_removes_the_file_and_the_entry(): void
    {
        $draft = $this->open();
        $uploaded = $this->assertOkEntry($this->upload($draft, 'note.txt', 'hello'));
        $temp = app(DraftStore::class)->directory($draft).'/'.$uploaded['file']['temp'];

        $response = $this->gesture('delete', '/admin/attachments/'.$draft.'/items/'.$uploaded['file']['id']);

        $this->assertContract($response);
        $response->assertOk();
        $this->assertSame('ok', $response->json('status'));
        $this->assertFileDoesNotExist($temp);
        $this->assertFalse(app(DraftStore::class)->hasDirectory($draft));
    }

    public function test_deleting_a_stored_entry_marks_it_removed_and_keeps_the_permanent_file(): void
    {
        $note = AttachmentNote::query()->create(['title' => 'Ada']);
        $row = $this->storeRow($note, 'kept.txt', 'hello');
        $form = (new AttachmentNoteEdit(new AttachmentNoteDefinition))->buildForm((string) $note->getKey());
        $html = view('chikara::attachments.board', [
            'board' => AttachmentBoard::forForm($form, NoteSheets::class),
        ])->render();
        $this->assertSame(1, preg_match('/data-chikara-item="([^"]+)"/', $html, $match));
        $item = $match[1];

        $response = $this->gesture('delete', '/admin/attachments/'.$form->attachmentDraft.'/items/'.$item);

        $body = $this->assertContract($response);
        $response->assertOk();
        $this->assertTrue($body['file']['removed']);
        $this->assertTrue(Storage::disk('attachment_disk')->exists($row->path));
        $this->assertNotNull(AttachmentRecord::query()->find($row->getKey()));
    }

    public function test_a_meta_gesture_updates_only_the_draft_json(): void
    {
        $draft = $this->open();
        $uploaded = $this->assertOkEntry($this->upload($draft, 'note.txt', 'hello'));

        $response = $this->gesture('patch', '/admin/attachments/'.$draft.'/items/'.$uploaded['file']['id'], [
            'meta' => ['caption' => 'Ciao'],
        ]);

        $body = $this->assertContract($response);
        $response->assertOk();
        $this->assertSame('Ciao', $body['meta']['caption']);
        $stored = app(DraftStore::class)->read($draft);
        $this->assertSame('Ciao', $stored[0]['meta']['caption']);
        $this->assertSame(0, AttachmentRecord::query()->count());
        $this->assertSame(0, AttachmentReference::query()->count());
    }

    public function test_persist_promotes_a_new_file_and_a_belongs_to_reference_then_drops_the_folder(): void
    {
        $tag = AttachmentTag::query()->create(['label' => 'rosso']);
        $draft = $this->open();
        $this->assertOkEntry($this->upload($draft, 'note.txt', 'hello', 'linked'));
        $item = app(DraftStore::class)->read($draft)[0]['id'];
        $this->gesture('patch', '/admin/attachments/'.$draft.'/items/'.$item, [
            'meta' => ['tag' => $tag->getKey()],
        ])->assertOk();

        (new AttachmentNoteCreate(new AttachmentNoteDefinition))->persist(Request::create('http://localhost/notes', 'POST', [
            'title' => 'Ada',
            DraftStore::FIELD => $draft,
        ]));

        $note = AttachmentNote::query()->first();
        $row = AttachmentRecord::query()->first();
        $reference = AttachmentReference::query()->first();
        $this->assertNotNull($note);
        $this->assertNotNull($row);
        $this->assertNotNull($reference);
        $this->assertSame((string) $row->getKey().'.txt', $row->path);
        $this->assertSame('hello', Storage::disk('attachment_disk')->get($row->path));
        $this->assertSame([], NoteSheets::$stored);
        $this->assertSame([(int) $row->getKey()], NoteLinked::$stored);
        $this->assertSame('tag', $reference->field);
        $this->assertSame(AttachmentTag::class, $reference->related_type);
        $this->assertSame((string) $tag->getKey(), (string) $reference->related_id);
        $this->assertFalse(app(DraftStore::class)->hasDirectory($draft));
    }

    public function test_stored_is_called_only_for_a_new_entry(): void
    {
        $note = AttachmentNote::query()->create(['title' => 'Ada']);
        $existing = $this->storeRow($note, 'kept.txt', 'old');
        $form = (new AttachmentNoteEdit(new AttachmentNoteDefinition))->buildForm((string) $note->getKey());
        $this->assertOkEntry($this->upload($form->attachmentDraft, 'fresh.txt', 'new'));

        (new AttachmentNoteEdit(new AttachmentNoteDefinition))->persist(Request::create('http://localhost/notes/'.$note->getKey(), 'PUT', [
            'title' => 'Ada',
            DraftStore::FIELD => $form->attachmentDraft,
        ]), (string) $note->getKey());

        $this->assertSame(2, AttachmentRecord::query()->count());
        $this->assertNotContains((int) $existing->getKey(), NoteSheets::$stored);
        $this->assertCount(1, NoteSheets::$stored);
    }

    public function test_a_rollback_keeps_the_draft_folder_and_does_not_keep_the_permanent_file(): void
    {
        NoteSheets::$failStored = true;
        $draft = $this->open();
        $this->assertOkEntry($this->upload($draft, 'note.txt', 'hello'));

        try {
            (new AttachmentNoteCreate(new AttachmentNoteDefinition))->persist(Request::create('http://localhost/notes', 'POST', [
                'title' => 'Ada',
                DraftStore::FIELD => $draft,
            ]));
            $this->fail('stored() doveva interrompere il salvataggio.');
        } catch (RuntimeException $exception) {
            $this->assertSame('stored', $exception->getMessage());
        }

        $this->assertSame(0, AttachmentNote::query()->count());
        $this->assertSame(0, AttachmentRecord::query()->count());
        $this->assertTrue(app(DraftStore::class)->hasDirectory($draft));
        $this->assertSame([], Storage::disk('attachment_disk')->allFiles());
    }

    public function test_a_failed_validation_keeps_the_draft_and_the_same_id(): void
    {
        $draft = $this->open();
        $this->assertOkEntry($this->upload($draft, 'note.txt', 'hello'));
        $request = Request::create('http://localhost/notes', 'POST', [
            DraftStore::FIELD => $draft,
        ]);

        try {
            (new AttachmentNoteCreate(new AttachmentNoteDefinition))->persist($request);
            $this->fail('Il titolo doveva mancare.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('title', $exception->errors());
        }

        $this->assertTrue(app(DraftStore::class)->hasDirectory($draft));
        $this->app->instance('request', $request);
        $again = (new AttachmentNoteCreate(new AttachmentNoteDefinition))->buildForm();

        $this->assertSame($draft, $again->attachmentDraft);
    }

    public function test_persist_without_a_folder_does_not_change_existing_rows(): void
    {
        $note = AttachmentNote::query()->create(['title' => 'Ada']);
        $row = $this->storeRow($note, 'kept.txt', 'hello');
        $form = (new AttachmentNoteEdit(new AttachmentNoteDefinition))->buildForm((string) $note->getKey());
        $this->assertFalse(app(DraftStore::class)->hasDirectory((string) $form->attachmentDraft));

        (new AttachmentNoteEdit(new AttachmentNoteDefinition))->persist(Request::create('http://localhost/notes/'.$note->getKey(), 'PUT', [
            'title' => 'Bea',
            DraftStore::FIELD => $form->attachmentDraft,
        ]), (string) $note->getKey());

        $fresh = AttachmentRecord::query()->find($row->getKey());
        $this->assertNotNull($fresh);
        $this->assertSame('kept.txt', $fresh->original_name);
        $this->assertSame(1, AttachmentRecord::query()->count());
        $this->assertSame([], NoteSheets::$stored);
    }

    public function test_inline_editing_does_not_promote_the_draft(): void
    {
        $note = AttachmentNote::query()->create(['title' => 'Ada']);
        $draft = $this->open();
        $this->assertOkEntry($this->upload($draft, 'note.txt', 'hello'));
        $request = Request::create('http://localhost/notes/'.$note->getKey(), 'PUT', [
            'title' => 'Ada',
            DraftStore::FIELD => $draft,
        ]);

        (new AttachmentNoteEdit(new AttachmentNoteDefinition))->writeAttribute(
            $request,
            $note,
            (new AttachmentNoteDefinition)->scheme()->attribute('title'),
            'Bea',
        );

        $this->assertSame('Bea', $note->fresh()->title);
        $this->assertSame(0, AttachmentRecord::query()->count());
        $this->assertTrue(app(DraftStore::class)->hasDirectory($draft));
        $this->assertSame([], Storage::disk('attachment_disk')->allFiles());
    }

    public function test_a_draft_id_outside_the_session_aborts_the_save_and_is_not_read(): void
    {
        $id = '11111111-1111-4111-8111-111111111111';
        Storage::disk('local')->put('draft/'.$id.'/marker.txt', 'keep');

        try {
            (new AttachmentNoteCreate(new AttachmentNoteDefinition))->persist(Request::create('http://localhost/notes', 'POST', [
                'title' => 'Ada',
                DraftStore::FIELD => $id,
            ]));
            $this->fail('La bozza doveva rispondere 404.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }

        $this->assertSame(0, AttachmentNote::query()->count());
        $this->assertSame('keep', Storage::disk('local')->get('draft/'.$id.'/marker.txt'));
    }

    public function test_archiving_the_parent_keeps_rows_and_files(): void
    {
        $note = AttachmentNote::query()->create(['title' => 'Ada']);
        $row = $this->storeRow($note, 'kept.txt', 'hello');

        $note->delete();

        $this->assertNotNull(AttachmentNote::withTrashed()->find($note->getKey())?->deleted_at);
        $this->assertNotNull(AttachmentRecord::query()->find($row->getKey()));
        $this->assertTrue(Storage::disk('attachment_disk')->exists($row->path));
        $this->assertSame([], NoteSheets::$deleting);
    }

    public function test_force_deleting_the_parent_removes_the_row_calls_deleting_and_drops_the_file_after_commit(): void
    {
        $note = AttachmentNote::query()->create(['title' => 'Ada']);
        $row = $this->storeRow($note, 'kept.txt', 'hello');
        $path = $row->path;

        $note->forceDelete();

        $this->assertNull(AttachmentRecord::query()->find($row->getKey()));
        $this->assertSame([(int) $row->getKey()], NoteSheets::$deleting);
        $this->assertFalse(Storage::disk('attachment_disk')->exists($path));
    }

    public function test_a_rolled_back_force_delete_keeps_the_row_and_the_file(): void
    {
        $note = AttachmentNote::query()->create(['title' => 'Ada']);
        $row = $this->storeRow($note, 'kept.txt', 'hello');

        DB::beginTransaction();
        $note->forceDelete();
        DB::rollBack();

        $this->assertNotNull(AttachmentRecord::query()->find($row->getKey()));
        $this->assertTrue(Storage::disk('attachment_disk')->exists($row->path));
    }

    public function test_a_definitive_delete_of_a_model_without_soft_deletes_removes_the_file(): void
    {
        $note = AttachmentPlainNote::query()->create(['title' => 'Ada']);
        $row = new AttachmentRecord;
        $row->type = PlainSheets::class;
        $row->slot = 'sheets';
        $row->disk = 'attachment_disk';
        $row->path = 'plain.txt';
        $row->original_name = 'plain.txt';
        $row->mime = 'text/plain';
        $row->size = 5;
        $row->position = 0;
        $row->meta = [];
        $row->attachable()->associate($note);
        $row->save();
        Storage::disk('attachment_disk')->put('plain.txt', 'hello');

        $note->delete();

        $this->assertSame(0, AttachmentPlainNote::query()->count());
        $this->assertNull(AttachmentRecord::query()->find($row->getKey()));
        $this->assertSame([(int) $row->getKey()], PlainSheets::$deleting);
        $this->assertFalse(Storage::disk('attachment_disk')->exists('plain.txt'));
    }

    public function test_archiving_a_related_row_keeps_the_meta_and_the_reference(): void
    {
        [$row, $tag] = $this->linkedRow();

        $tag->delete();

        $fresh = AttachmentRecord::query()->find($row->getKey());
        $this->assertNotNull($fresh);
        $this->assertSame($tag->getKey(), $fresh->meta['tag']);
        $this->assertNotNull(AttachmentReference::query()->where('attachment_id', $row->getKey())->first());
        $this->assertNotNull(AttachmentTag::withTrashed()->find($tag->getKey())?->deleted_at);
    }

    public function test_force_deleting_a_restricted_related_row_is_rejected(): void
    {
        [$row, $tag] = $this->linkedRow();

        try {
            $tag->forceDelete();
            $this->fail('restrict doveva rifiutare la cancellazione.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('tag', $exception->getMessage());
        }

        $this->assertNotNull(AttachmentTag::query()->find($tag->getKey()));
        $this->assertSame($tag->getKey(), AttachmentRecord::query()->find($row->getKey())?->meta['tag']);
        $this->assertNotNull(AttachmentReference::query()->where('attachment_id', $row->getKey())->first());
    }

    public function test_nullify_clears_the_meta_and_the_reference_in_the_delete_transaction(): void
    {
        NoteLinked::$onDelete = 'nullify';
        [$row, $tag] = $this->linkedRow();

        DB::beginTransaction();
        $tag->forceDelete();
        DB::rollBack();

        $this->assertNotNull(AttachmentTag::query()->find($tag->getKey()));
        $this->assertSame($tag->getKey(), AttachmentRecord::query()->find($row->getKey())?->meta['tag']);
        $this->assertNotNull(AttachmentReference::query()->where('attachment_id', $row->getKey())->first());

        AttachmentTag::query()->findOrFail($tag->getKey())->forceDelete();

        $this->assertNull(AttachmentTag::query()->find($tag->getKey()));
        $this->assertNull(AttachmentRecord::query()->find($row->getKey())?->meta['tag']);
        $this->assertNull(AttachmentReference::query()->where('attachment_id', $row->getKey())->first());
    }

    public function test_show_forces_the_flags_off_and_does_not_open_a_draft(): void
    {
        $note = AttachmentNote::query()->create(['title' => 'Ada']);
        $png = $this->widePng();
        $image = $this->storeRow($note, 'pixel.png', $png, 'image/png');
        $text = $this->storeRow($note, 'note.txt', 'hello');
        $before = Storage::disk('local')->directories('draft');

        $boards = (new AttachmentNoteShow(new AttachmentNoteDefinition))->boards($note);
        $board = null;

        foreach ($boards as $candidate) {
            if ($candidate['slot'] === 'sheets') {
                $board = $candidate;
            }
        }

        $this->assertIsArray($board);
        $this->assertFalse($board['sortable']);
        $this->assertFalse($board['deletable']);
        $this->assertFalse($board['uploadable']);
        $this->assertFalse($board['editable']);
        $this->assertNull($board['draft']);
        $this->assertCount(2, $board['items']);

        foreach ($board['items'] as $item) {
            $this->assertFalse($item['sortable']);
            $this->assertFalse($item['deletable']);
            $this->assertFalse($item['uploadable']);
            $this->assertFalse($item['editable']);
        }

        $byName = [];

        foreach ($board['items'] as $item) {
            $byName[$item['file']['name']] = $item;
        }

        $this->assertStringStartsWith('data:image/png;base64,', $byName['pixel.png']['preview']);
        $preview = base64_decode(substr($byName['pixel.png']['preview'], strlen('data:image/png;base64,')), true);
        $this->assertIsString($preview);
        $this->assertNotSame($png, $preview);
        $thumb = imagecreatefromstring($preview);
        $this->assertNotFalse($thumb);
        $this->assertSame(AttachmentThumbnail::EDGE, imagesx($thumb));
        $this->assertLessThanOrEqual(AttachmentThumbnail::EDGE, imagesy($thumb));
        imagedestroy($thumb);
        $this->assertNull($byName['pixel.png']['icon']);
        $this->assertNull($byName['note.txt']['preview']);
        $this->assertSame('file', $byName['note.txt']['icon']);
        $this->assertSame($before, Storage::disk('local')->directories('draft'));
        $this->assertNull(session(DraftStore::SESSION));

        $html = view('chikara::attachments.board', ['board' => $board])->render();

        $this->assertStringNotContainsString('type="file"', $html);
        $this->assertStringContainsString('data-readonly="1"', $html);
        $this->assertNotNull($image);
        $this->assertNotNull($text);
    }

    public function test_reorder_rewrites_positions_from_the_posted_ids(): void
    {
        $draft = $this->open();
        $first = $this->assertOkEntry($this->upload($draft, 'one.txt', 'one'));
        $second = $this->assertOkEntry($this->upload($draft, 'two.txt', 'two'));

        $response = $this->gesture('put', '/admin/attachments/'.$draft.'/order', [
            'order' => [$second['file']['id'], $first['file']['id']],
        ]);

        $this->assertContract($response);
        $response->assertOk();
        $positions = [];

        foreach (app(DraftStore::class)->read($draft) as $entry) {
            $positions[$entry['id']] = $entry['position'];
        }

        $this->assertLessThan($positions[$first['file']['id']], $positions[$second['file']['id']]);
    }

    public function test_a_draft_download_returns_the_temporary_bytes_and_the_original_name(): void
    {
        $draft = $this->open();
        $uploaded = $this->assertOkEntry($this->upload($draft, 'note.txt', 'hello'));

        $response = $this->gesture('get', '/admin/attachments/'.$draft.'/items/'.$uploaded['file']['id']);

        $response->assertOk();
        $response->assertDownload('note.txt');
        $this->assertSame('hello', $response->streamedContent());
        $this->assertSame($uploaded['file']['mime'], $this->mediaType($response));
    }

    public function test_a_stored_download_returns_the_permanent_file_and_rejects_another_model(): void
    {
        $note = AttachmentNote::query()->create(['title' => 'Ada']);
        $row = $this->storeRow($note, 'kept.txt', 'permanent');
        $form = (new AttachmentNoteEdit(new AttachmentNoteDefinition))->buildForm((string) $note->getKey());
        $draft = $form->attachmentDraft;
        $this->assertIsString($draft);
        $item = DraftStore::localId((string) $row->getKey());
        $board = AttachmentBoard::forForm($form, NoteSheets::class);

        $this->assertSame(
            route('chikara.attachments.download', ['draft' => $draft, 'item' => $item]),
            $board['items'][0]['downloadUrl'],
        );

        $response = $this->gesture('get', '/admin/attachments/'.$draft.'/items/'.$item);

        $response->assertOk();
        $response->assertDownload('kept.txt');
        $this->assertSame('permanent', $response->streamedContent());

        $plain = AttachmentPlainNote::query()->create(['title' => 'Bea']);
        $foreign = new AttachmentRecord;
        $foreign->type = NoteSheets::class;
        $foreign->slot = 'sheets';
        $foreign->disk = 'attachment_disk';
        $foreign->path = 'foreign.txt';
        $foreign->original_name = 'foreign.txt';
        $foreign->mime = 'text/plain';
        $foreign->size = 7;
        $foreign->position = 0;
        $foreign->meta = [];
        $foreign->attachable()->associate($plain);
        $foreign->save();
        Storage::disk('attachment_disk')->put('foreign.txt', 'foreign');

        app(DraftStore::class)->mutate($draft, function (array $items) use ($item, $foreign): array {
            foreach ($items as $index => $entry) {
                if ($entry['id'] === $item) {
                    $items[$index]['stored_id'] = $foreign->getKey();
                }
            }

            return $items;
        });

        $this->gesture('get', '/admin/attachments/'.$draft.'/items/'.$item)->assertNotFound();
        $this->assertSame('foreign', Storage::disk('attachment_disk')->get('foreign.txt'));

        $create = $this->open();
        app(DraftStore::class)->mutate($create, fn (): array => [[
            'id' => 'stored-on-create',
            'slot' => 'sheets',
            'source' => 'stored',
            'stored_id' => $row->getKey(),
            'name' => 'kept.txt',
            'mime' => 'text/plain',
            'size' => 9,
            'position' => 0,
            'temp' => null,
            'thumb' => null,
            'icon' => null,
            'meta' => [],
            'removed' => false,
        ]]);

        $this->gesture('get', '/admin/attachments/'.$create.'/items/stored-on-create')->assertNotFound();
    }

    public function test_an_unknown_draft_download_is_not_found(): void
    {
        $id = '11111111-1111-4111-8111-111111111111';
        Storage::disk('local')->put('draft/'.$id.'/marker.txt', 'keep');

        $response = $this->gesture('get', '/admin/attachments/'.$id.'/items/22222222-2222-4222-8222-222222222222');

        $response->assertNotFound();
        $this->assertSame('keep', Storage::disk('local')->get('draft/'.$id.'/marker.txt'));
    }

    public function test_a_removed_entry_download_is_not_found(): void
    {
        $note = AttachmentNote::query()->create(['title' => 'Ada']);
        $row = $this->storeRow($note, 'kept.txt', 'hello');
        $form = (new AttachmentNoteEdit(new AttachmentNoteDefinition))->buildForm((string) $note->getKey());
        $item = DraftStore::localId((string) $row->getKey());

        $this->gesture('delete', '/admin/attachments/'.$form->attachmentDraft.'/items/'.$item)->assertOk();

        $response = $this->gesture('get', '/admin/attachments/'.$form->attachmentDraft.'/items/'.$item);

        $response->assertNotFound();
        $this->assertTrue(Storage::disk('attachment_disk')->exists((string) $row->path));
    }

    public function test_the_file_route_downloads_with_show_and_forbids_without(): void
    {
        $note = AttachmentNote::query()->create(['title' => 'Ada']);
        $row = $this->storeRow($note, 'kept.txt', 'permanent');
        $url = '/admin/attachments/files/'.$row->getKey();
        AttachmentNoteScreen::$allowShow = true;
        AttachmentNoteScreen::$allowEdit = false;

        $allowed = $this->gesture('get', $url);

        $allowed->assertOk();
        $allowed->assertDownload('kept.txt');
        $this->assertSame('permanent', $allowed->streamedContent());
        $this->assertSame('text/plain', $this->mediaType($allowed));

        $boards = (new AttachmentNoteShow(new AttachmentNoteDefinition))->boards($note);
        $shown = null;

        foreach ($boards as $candidate) {
            if ($candidate['slot'] === 'sheets') {
                $shown = $candidate;
            }
        }

        $this->assertIsArray($shown);
        $this->assertSame(route('chikara.attachments.file', ['attachment' => $row->getKey()]), $shown['items'][0]['downloadUrl']);
        $this->assertStringContainsString(
            'ti-download',
            view('chikara::attachments.board', ['board' => $shown])->render(),
        );

        AttachmentNoteScreen::$allowShow = false;
        AttachmentNoteScreen::$allowEdit = true;
        $this->gesture('get', $url)->assertOk();

        AttachmentNoteScreen::$allowShow = false;
        AttachmentNoteScreen::$allowEdit = false;
        $this->gesture('get', $url)->assertForbidden();

        $this->gesture('get', '/admin/attachments/files/999999')->assertNotFound();

        $plain = AttachmentPlainNote::query()->create(['title' => 'Bea']);
        $foreign = new AttachmentRecord;
        $foreign->type = NoteSheets::class;
        $foreign->slot = 'sheets';
        $foreign->disk = 'attachment_disk';
        $foreign->path = 'foreign.txt';
        $foreign->original_name = 'foreign.txt';
        $foreign->mime = 'text/plain';
        $foreign->size = 7;
        $foreign->position = 0;
        $foreign->meta = [];
        $foreign->attachable()->associate($plain);
        $foreign->save();
        Storage::disk('attachment_disk')->put('foreign.txt', 'foreign');

        $this->gesture('get', '/admin/attachments/files/'.$foreign->getKey())->assertNotFound();

        $row->type = AttachmentNote::class;
        $row->save();
        AttachmentNoteScreen::$allowShow = true;
        $this->gesture('get', $url)->assertNotFound();
    }

    private function mediaType(TestResponse $response): string
    {
        return trim(explode(';', (string) $response->headers->get('content-type'))[0]);
    }

    private function open(): string
    {
        $form = (new AttachmentNoteCreate(new AttachmentNoteDefinition))->buildForm();
        $this->assertIsString($form->attachmentDraft);

        return $form->attachmentDraft;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function gesture(string $method, string $uri, array $payload = []): TestResponse
    {
        $pending = $this->actingAs($this->operator)->withSession([
            DraftStore::SESSION => session(DraftStore::SESSION, []),
        ]);

        return match ($method) {
            'post' => $pending->post($uri, $payload),
            'patch' => $pending->patch($uri, $payload),
            'put' => $pending->put($uri, $payload),
            'delete' => $pending->delete($uri, $payload),
            'get' => $pending->get($uri),
            default => throw new RuntimeException($method),
        };
    }

    private function upload(string $draft, string $name, string $bytes, string $slot = 'sheets'): TestResponse
    {
        return $this->piece($draft, $name, $bytes, 0, strlen($bytes), '', $slot);
    }

    private function piece(string $draft, string $name, string $bytes, int $offset, int $size, string $temp = '', string $slot = 'sheets'): TestResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'att');
        $this->assertNotFalse($path);
        file_put_contents($path, $bytes);
        $payload = [
            'slot' => $slot,
            'name' => $name,
            'size' => $size,
            'offset' => $offset,
            'file' => new UploadedFile($path, $name, null, null, true),
        ];

        if ($temp !== '') {
            $payload['temp'] = $temp;
        }

        return $this->gesture('post', '/admin/attachments/'.$draft, $payload);
    }

    /**
     * @return array<string, mixed>
     */
    private function assertContract(TestResponse $response): array
    {
        $payload = $response->json();
        $this->assertIsArray($payload);
        $this->assertSame(
            ['status', 'message', 'meta', 'file', 'preview', 'icon', 'type', 'fileSize'],
            array_keys($payload),
        );

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function assertOkEntry(TestResponse $response): array
    {
        $payload = $this->assertContract($response);
        $response->assertOk();
        $this->assertSame('ok', $payload['status']);
        $this->assertSame('', $payload['message']);
        $this->assertIsArray($payload['file']);
        $this->assertSame(
            ['id', 'slot', 'source', 'stored_id', 'name', 'mime', 'size', 'position', 'temp', 'thumb', 'icon', 'meta', 'removed'],
            array_keys($payload['file']),
        );

        return $payload;
    }

    private function assertError(TestResponse $response): void
    {
        $payload = $this->assertContract($response);
        $response->assertUnprocessable();
        $this->assertSame('error', $payload['status']);
        $this->assertNotSame('', $payload['message']);
        $this->assertSame([], $payload['meta']);
        $this->assertSame([], $payload['file']);
        $this->assertNull($payload['preview']);
        $this->assertNull($payload['icon']);
        $this->assertNull($payload['type']);
        $this->assertNull($payload['fileSize']);
    }

    /**
     * @return list<string>
     */
    private function byteNames(string $draft): array
    {
        $names = [];

        foreach (scandir(app(DraftStore::class)->directory($draft)) ?: [] as $name) {
            if ($name === '.' || $name === '..' || $name === '.lock' || $name === 'attachments.json') {
                continue;
            }

            $names[] = pathinfo($name, PATHINFO_FILENAME) === '' ? $name : $this->originalName($draft, $name);
        }

        return $names;
    }

    private function originalName(string $draft, string $file): string
    {
        foreach (app(DraftStore::class)->read($draft) as $entry) {
            if ($entry['temp'] === $file) {
                return (string) $entry['name'];
            }
        }

        return $file;
    }

    private function storeRow(AttachmentNote $note, string $name, string $bytes, string $mime = 'text/plain'): AttachmentRecord
    {
        $row = new AttachmentRecord;
        $row->type = NoteSheets::class;
        $row->slot = 'sheets';
        $row->disk = 'attachment_disk';
        $row->path = $name;
        $row->original_name = $name;
        $row->mime = $mime;
        $row->size = strlen($bytes);
        $row->position = (int) AttachmentRecord::query()->count();
        $row->meta = [];
        $row->attachable()->associate($note);
        $row->save();
        Storage::disk('attachment_disk')->put($name, $bytes);

        return $row;
    }

    /**
     * @return array{0: AttachmentRecord, 1: AttachmentTag}
     */
    private function linkedRow(): array
    {
        $note = AttachmentNote::query()->create(['title' => 'Ada']);
        $tag = AttachmentTag::query()->create(['label' => 'rosso']);
        $row = new AttachmentRecord;
        $row->type = NoteLinked::class;
        $row->slot = 'linked';
        $row->disk = 'attachment_disk';
        $row->path = 'linked.txt';
        $row->original_name = 'linked.txt';
        $row->mime = 'text/plain';
        $row->size = 5;
        $row->position = 0;
        $row->meta = ['tag' => $tag->getKey()];
        $row->attachable()->associate($note);
        $row->save();
        Storage::disk('attachment_disk')->put('linked.txt', 'hello');
        AttachmentReference::query()->create([
            'attachment_id' => $row->getKey(),
            'field' => 'tag',
            'related_type' => AttachmentTag::class,
            'related_id' => $tag->getKey(),
        ]);

        return [$row, $tag];
    }

    private function widePng(): string
    {
        $image = imagecreatetruecolor(320, 20);
        $this->assertNotFalse($image);
        ob_start();
        imagepng($image);
        imagedestroy($image);
        $bytes = ob_get_clean();
        $this->assertIsString($bytes);

        return $bytes;
    }

    private function png(): string
    {
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);
        $this->assertIsString($bytes);

        return $bytes;
    }

    private function resetSlots(): void
    {
        NoteSheets::$ceiling = null;
        NoteSheets::$maxBytes = null;
        NoteSheets::$chunk = null;
        NoteSheets::$mime = ['text/plain', 'image/png', 'application/pdf'];
        NoteSheets::$reject = null;
        NoteSheets::$rewrite = null;
        NoteSheets::$failStored = false;
        NoteSheets::$stored = [];
        NoteSheets::$deleting = [];
        NoteLinked::$onDelete = 'restrict';
        NoteLinked::$stored = [];
        PlainSheets::$deleting = [];
        AttachmentNoteScreen::$allowShow = true;
        AttachmentNoteScreen::$allowEdit = true;
    }
}

class AttachmentNote extends Model
{
    use SoftDeletes;

    protected $table = 'attachment_notes';

    protected $guarded = [];
}

class AttachmentPlainNote extends Model
{
    protected $table = 'attachment_plain_notes';

    protected $guarded = [];
}

class AttachmentTag extends Model
{
    use SoftDeletes;

    protected $table = 'attachment_tags';

    protected $guarded = [];
}

class NoteSheets extends EntityAttachment
{
    public static ?int $ceiling = null;

    public static ?int $maxBytes = null;

    public static ?int $chunk = null;

    /** @var list<string> */
    public static array $mime = ['text/plain', 'image/png', 'application/pdf'];

    public static ?string $reject = null;

    public static ?string $rewrite = null;

    public static bool $failStored = false;

    /** @var list<int> */
    public static array $stored = [];

    /** @var list<int> */
    public static array $deleting = [];

    public function entity(): string
    {
        return AttachmentNote::class;
    }

    public function name(): string
    {
        return 'sheets';
    }

    public function mime(): array
    {
        return self::$mime;
    }

    public function max(): ?int
    {
        return self::$ceiling;
    }

    public function maxBytes(): ?int
    {
        return self::$maxBytes;
    }

    public function chunkBytes(): ?int
    {
        return self::$chunk;
    }

    public function scheme(AttachmentScheme $scheme): void
    {
        $scheme->string('caption')->nullable();
    }

    public function process(string $path): AttachmentOutcome
    {
        if (is_string(self::$reject)) {
            return AttachmentOutcome::reject(self::$reject);
        }

        if (is_string(self::$rewrite) && file_put_contents($path, self::$rewrite) === false) {
            return AttachmentOutcome::reject('rewrite');
        }

        return parent::process($path);
    }

    public function stored(AttachmentRecord $row): void
    {
        if (self::$failStored) {
            throw new RuntimeException('stored');
        }

        self::$stored[] = (int) $row->getKey();
    }

    public function deleting(AttachmentRecord $row): void
    {
        self::$deleting[] = (int) $row->getKey();
    }
}

class NoteLinked extends EntityAttachment
{
    public static string $onDelete = 'restrict';

    /** @var list<int> */
    public static array $stored = [];

    public function entity(): string
    {
        return AttachmentNote::class;
    }

    public function name(): string
    {
        return 'linked';
    }

    public function mime(): array
    {
        return ['text/plain'];
    }

    public function scheme(AttachmentScheme $scheme): void
    {
        $scheme->belongsTo('tag', AttachmentTag::class)->nullable()->onDelete(self::$onDelete);
    }

    public function stored(AttachmentRecord $row): void
    {
        self::$stored[] = (int) $row->getKey();
    }
}

class PlainSheets extends EntityAttachment
{
    /** @var list<int> */
    public static array $deleting = [];

    public function entity(): string
    {
        return AttachmentPlainNote::class;
    }

    public function name(): string
    {
        return 'sheets';
    }

    public function mime(): array
    {
        return ['text/plain'];
    }

    public function deleting(AttachmentRecord $row): void
    {
        self::$deleting[] = (int) $row->getKey();
    }
}

class AttachmentNoteDefinition extends EntityDefinition
{
    public static ?string $model = AttachmentNote::class;

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->string('title');

        return $scheme;
    }

    public function slug(): string
    {
        return 'attachment-notes';
    }

    public function attachments(): array
    {
        return [NoteSheets::class, NoteLinked::class];
    }
}

class AttachmentPlainDefinition extends EntityDefinition
{
    public static ?string $model = AttachmentPlainNote::class;

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->string('title');

        return $scheme;
    }

    public function slug(): string
    {
        return 'attachment-plain-notes';
    }

    public function attachments(): array
    {
        return [PlainSheets::class];
    }
}

class AttachmentNoteCreate extends EntityCreate
{
    public function scheme(): array
    {
        return $this->definition()->scheme()->all();
    }
}

class AttachmentNoteEdit extends EntityEdit
{
    public function scheme(): array
    {
        return $this->definition()->scheme()->all();
    }
}

class AttachmentNoteShow extends EntityShow
{
    public function scheme(): array
    {
        return $this->definition()->scheme()->all();
    }
}

class AttachmentNoteScreen extends EntityScreen
{
    public static function slug(): string
    {
        return 'attachment-notes';
    }

    public static function model(): string
    {
        return AttachmentNote::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return AttachmentNoteDefinition::class;
    }

    public function singular(): string
    {
        return 'Nota';
    }

    public function plural(): string
    {
        return 'Note';
    }

    public static bool $allowShow = true;

    public static bool $allowEdit = true;

    public function canCreate(?Authenticatable $user): bool
    {
        return true;
    }

    public function canEdit(?Authenticatable $user): bool
    {
        return self::$allowEdit;
    }

    public function canShow(?Authenticatable $user): bool
    {
        return self::$allowShow;
    }
}

class AttachmentPlainScreen extends EntityScreen
{
    public static function slug(): string
    {
        return 'attachment-plain-notes';
    }

    public static function model(): string
    {
        return AttachmentPlainNote::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return AttachmentPlainDefinition::class;
    }

    public function singular(): string
    {
        return 'Nota';
    }

    public function plural(): string
    {
        return 'Note';
    }

    public function canCreate(?Authenticatable $user): bool
    {
        return true;
    }

    public function canEdit(?Authenticatable $user): bool
    {
        return true;
    }

    public function canShow(?Authenticatable $user): bool
    {
        return true;
    }
}

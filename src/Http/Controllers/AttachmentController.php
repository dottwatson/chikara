<?php

namespace Chikara\Http\Controllers;

use Chikara\Attachments\AttachmentFacts;
use Chikara\Attachments\AttachmentIcon;
use Chikara\Attachments\AttachmentRecord;
use Chikara\Attachments\AttachmentThumbnail;
use Chikara\Attachments\DraftStore;
use Chikara\Embed\Allow;
use Chikara\Embed\Sign;
use Chikara\EntityAttachment;
use Chikara\EntityCreate;
use Chikara\EntityDefinition;
use Chikara\EntityEdit;
use Chikara\Http\Entities\Screens;
use Chikara\Support\Allowable;
use Chikara\Support\OperationGate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Ajax gestures on one attachment draft, and the two file downloads.
 *
 * Ajax responses use the same JSON keys. A download streams the file and is not JSON. An id that
 * is not in the session is 404 and the folder is not read. process() runs outside the lock that
 * writes attachments.json.
 */
class AttachmentController
{
    use Allowable;

    public function __construct(
        private DraftStore $drafts,
        private AttachmentThumbnail $thumbnails,
    ) {}

    /**
     * Store one piece of an uploaded file on the draft.
     *
     * The same route receives every piece. The first piece has no temp token. Later pieces send the
     * token this action returned. The file is finished only when the bytes on disk equal the
     * declared size.
     *
     * @param  Request  $request  Multipart request with slot, file, name, size, offset, and temp.
     * @param  string  $draft  Draft id from the form.
     */
    public function upload(Request $request, string $draft): JsonResponse
    {
        $context = $this->context($draft);

        if ($context instanceof JsonResponse) {
            return $context;
        }

        $denied = $this->authorize($context);

        if ($denied instanceof JsonResponse) {
            return $denied;
        }

        $attachment = $this->slot($context, $request->string('slot')->toString());

        if (! $attachment instanceof EntityAttachment) {
            return $this->error(__('chikara::chikara.attachment.slot'));
        }

        $this->touch($draft);

        $file = $request->file('file');

        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            return $this->error(__('chikara::chikara.attachment.missing'));
        }

        $size = $this->wholeNumber($request->input('size'));
        $offset = $this->wholeNumber($request->input('offset'));
        $rawName = $request->input('name');

        if ($size === null || $offset === null || ! is_string($rawName)) {
            return $this->error(__('chikara::chikara.attachment.rejected'));
        }

        $name = $this->filename($rawName);
        $maxBytes = $attachment->maxBytes();

        if ($maxBytes !== null && $size > $maxBytes) {
            return $this->error(__('chikara::chikara.attachment.size'));
        }

        $length = $file->getSize();

        if (! is_int($length) || $length < 0) {
            return $this->error(__('chikara::chikara.attachment.missing'));
        }

        if ($length > $attachment->chunk() || ($length === 0 && $size !== 0)) {
            return $this->error(__('chikara::chikara.attachment.chunk'));
        }

        if ($offset > $size) {
            return $this->error(__('chikara::chikara.attachment.offset'));
        }

        $posted = $request->input('temp');
        $token = is_string($posted) && $posted !== '' ? $posted : null;

        if ($token === null && $posted !== null && $posted !== '') {
            return $this->error(__('chikara::chikara.attachment.rejected'));
        }

        $directory = $this->drafts->directory($draft);

        if ($token === null) {
            if ($offset !== 0) {
                return $this->error(__('chikara::chikara.attachment.offset'));
            }

            $max = $attachment->max();

            if ($max !== null && $this->count($draft, $attachment->name()) >= $max) {
                return $this->error(__('chikara::chikara.attachment.max'));
            }

            $token = $this->freshToken($name);
        } elseif (! $this->knownToken($token) || ! is_file($directory.'/'.$token)) {
            return $this->error(__('chikara::chikara.attachment.rejected'));
        }

        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            return $this->error(__('chikara::chikara.attachment.rejected'));
        }

        $chunkPath = $file->getRealPath();

        if (! is_string($chunkPath) || ! is_file($chunkPath)) {
            return $this->error(__('chikara::chikara.attachment.missing'));
        }

        $piece = $this->appendPiece($directory.'/'.$token, $offset, $length, $chunkPath, $size, $maxBytes);

        if ($piece['result'] === 'offset') {
            return $this->error(__('chikara::chikara.attachment.offset'));
        }

        if ($piece['result'] === 'bytes') {
            $this->discard($draft, $token);

            return $this->error(__('chikara::chikara.attachment.size'));
        }

        if ($piece['result'] !== 'ok') {
            $this->discard($draft, $token);

            return $this->error(__('chikara::chikara.attachment.rejected'));
        }

        $received = $piece['received'];

        if ($received < $size) {
            return $this->pending($received, $token);
        }

        if ($received !== $size) {
            $this->discard($draft, $token);

            return $this->error(__('chikara::chikara.attachment.rejected'));
        }

        $path = $directory.'/'.$token;
        $mime = $this->measuredMime($path);

        if ($mime === null || ! in_array($mime, $attachment->mime(), true)) {
            $this->discard($draft, $token);

            return $this->error(__('chikara::chikara.attachment.mime'));
        }

        $outcome = $attachment->process($path);

        if (! $outcome->accepted) {
            $this->discard($draft, $token);

            return $this->error($outcome->message !== '' ? $outcome->message : __('chikara::chikara.attachment.rejected'));
        }

        $converted = $this->measuredMime($path);

        if ($converted === null || ! in_array($converted, $attachment->mime(), true)) {
            $this->discard($draft, $token);

            return $this->error(__('chikara::chikara.attachment.mime'));
        }

        if ($converted !== $mime) {
            $name = $this->nameForMime($name, $converted);
        }

        return $this->keep($draft, $attachment, $path, $token, $name, $converted);
    }

    /**
     * Replace the positions with the order of local ids sent by the board.
     *
     * Positions are rewritten from zero in the order received. Ids that were not sent keep
     * their relative order after those.
     *
     * @param  Request  $request  JSON or form body whose order key is the list of local ids.
     * @param  string  $draft  Draft id.
     */
    public function order(Request $request, string $draft): JsonResponse
    {
        $context = $this->context($draft);

        if ($context instanceof JsonResponse) {
            return $context;
        }

        $denied = $this->authorize($context);

        if ($denied instanceof JsonResponse) {
            return $denied;
        }

        $order = $request->input('order', []);

        if (! is_array($order)) {
            return $this->error(__('chikara::chikara.attachment.order'));
        }

        $this->drafts->mutate($draft, function (array $items) use ($order): array {
            $byId = [];

            foreach ($items as $item) {
                $byId[$item['id']] = $item;
            }

            $placed = [];
            $position = 0;

            foreach ($order as $id) {
                if (! is_string($id) || ! isset($byId[$id])) {
                    continue;
                }

                $byId[$id]['position'] = $position;
                $placed[$id] = true;
                $position++;
            }

            foreach ($items as $item) {
                if (isset($placed[$item['id']])) {
                    continue;
                }

                $byId[$item['id']]['position'] = $position;
                $position++;
            }

            return array_values($byId);
        });

        return $this->ok([]);
    }

    /**
     * Replace the metadata of one entry in the draft JSON.
     *
     * References are not written here. They are written when the parent row is saved.
     *
     * @param  Request  $request  Body whose meta key is the field map.
     * @param  string  $draft  Draft id.
     * @param  string  $item  Local id of the entry.
     */
    public function meta(Request $request, string $draft, string $item): JsonResponse
    {
        $context = $this->context($draft);

        if ($context instanceof JsonResponse) {
            return $context;
        }

        $denied = $this->authorize($context);

        if ($denied instanceof JsonResponse) {
            return $denied;
        }

        $incoming = $request->input('meta', []);

        if (! is_array($incoming)) {
            return $this->error(__('chikara::chikara.attachment.meta'));
        }

        $current = null;

        foreach ($this->drafts->read($draft) as $entry) {
            if ($entry['id'] === $item) {
                $current = $entry;
            }
        }

        if ($current === null && ! $this->drafts->hasDirectory($draft)) {
            $this->touch($draft);

            foreach ($this->drafts->read($draft) as $entry) {
                if ($entry['id'] === $item) {
                    $current = $entry;
                }
            }
        }

        if ($current === null) {
            return $this->error(__('chikara::chikara.attachment.item'), 404);
        }

        $attachment = $this->slot($context, (string) $current['slot']);

        if (! $attachment instanceof EntityAttachment) {
            return $this->error(__('chikara::chikara.attachment.slot'));
        }

        try {
            $meta = $this->validatedMeta($attachment, $incoming);
        } catch (ValidationException $exception) {
            return $this->error($exception->validator->errors()->first() ?: __('chikara::chikara.attachment.meta'));
        }

        $updated = null;
        $this->drafts->mutate($draft, function (array $items) use ($item, $meta, &$updated): array {
            foreach ($items as $index => $entry) {
                if ($entry['id'] !== $item) {
                    continue;
                }

                $items[$index]['meta'] = $meta;
                $updated = $items[$index];
            }

            return $items;
        });

        if (! is_array($updated)) {
            return $this->error(__('chikara::chikara.attachment.item'), 404);
        }

        return $this->ok($updated, $this->preview($draft, $updated), $updated['icon'] ?? null);
    }

    /**
     * Remove a draft file, or mark a stored file removed until the parent is saved.
     *
     * @param  string  $draft  Draft id.
     * @param  string  $item  Local id of the entry.
     */
    public function destroy(string $draft, string $item): JsonResponse
    {
        $context = $this->context($draft);

        if ($context instanceof JsonResponse) {
            return $context;
        }

        $denied = $this->authorize($context);

        if ($denied instanceof JsonResponse) {
            return $denied;
        }

        $updated = null;
        $missing = false;
        $temps = [];

        $this->drafts->mutate($draft, function (array $items) use ($item, &$updated, &$missing, &$temps): array {
            $found = false;

            foreach ($items as $index => $entry) {
                if ($entry['id'] !== $item) {
                    continue;
                }

                $found = true;

                if ($entry['source'] === 'draft') {
                    $temps = [$entry['temp'] ?? null, $entry['thumb'] ?? null];
                    unset($items[$index]);
                    $updated = [];

                    continue;
                }

                $items[$index]['removed'] = true;
                $updated = $items[$index];
            }

            if (! $found) {
                $missing = true;
            }

            return array_values($items);
        });

        foreach ($temps as $name) {
            $this->drafts->deleteBytes($draft, is_string($name) ? $name : null);
        }

        if ($missing || $updated === null) {
            return $this->error(__('chikara::chikara.attachment.item'), 404);
        }

        return $this->ok($updated);
    }

    /**
     * Stream one draft entry.
     *
     * The session and the create or edit gate are the same ones the other gestures use. A missing
     * id, a missing entry, and a removed entry are 404. A draft entry streams the temporary name
     * stored on that entry. A stored entry streams the permanent disk path after the row is checked
     * against the session model and key.
     *
     * @param  string  $draft  Draft id.
     * @param  string  $item  Local id of the entry.
     */
    public function download(string $draft, string $item): StreamedResponse
    {
        $context = $this->drafts->context($draft);

        if ($context === null) {
            abort(404);
        }

        $decision = $this->decision($context);

        if ($decision !== null) {
            abort($decision['status']);
        }

        $entry = $this->entry($draft, $item);

        if ($entry === null || ($entry['removed'] ?? false) === true) {
            abort(404);
        }

        if (($entry['source'] ?? null) === 'stored') {
            $row = $this->storedRow($context, $entry);

            return $this->stream((string) $row->disk, (string) $row->path, (string) ($entry['name'] ?? ''), (string) ($entry['mime'] ?? ''));
        }

        $relative = $this->drafts->temporary($draft, is_string($entry['temp'] ?? null) ? $entry['temp'] : null);

        if ($relative === null) {
            abort(404);
        }

        return $this->stream('local', $relative, (string) ($entry['name'] ?? ''), (string) ($entry['mime'] ?? ''));
    }

    /**
     * Stream one permanent file for a detail page that has no draft.
     *
     * A missing row, a type that is not an attachment slot, and a slot that no Screen declares on
     * the attachable model are 404. The file is sent when the Screen allows show or edit.
     *
     * @param  string  $attachment  Primary key of the attachment row.
     */
    public function file(string $attachment): StreamedResponse
    {
        $row = AttachmentRecord::query()->find($attachment);

        if (! $row instanceof AttachmentRecord) {
            abort(404);
        }

        $screen = $this->screenFor($row);

        if ($screen === null) {
            abort(404);
        }

        $gate = app(OperationGate::class);

        abort_unless($gate->allows($screen, 'show') || $gate->allows($screen, 'edit'), 403);

        return $this->stream((string) $row->disk, (string) $row->path, (string) $row->original_name, (string) $row->mime);
    }

    /**
     * Append one draft entry for the temporary file that is already on disk.
     *
     * The ceiling is checked again under the lock. A rejection deletes the temporary bytes. The
     * package does not copy the assembled file again.
     *
     * @param  string  $path  Absolute path process() already accepted.
     * @param  string  $temp  Temporary file name, without a directory.
     * @param  string  $name  Original file name.
     * @param  string  $mime  Mime measured with finfo before process().
     */
    private function keep(string $draft, EntityAttachment $attachment, string $path, string $temp, string $name, string $mime): JsonResponse
    {
        $thumb = null;
        $preview = null;
        $icon = AttachmentIcon::forMime($mime);

        if (str_starts_with($mime, 'image/')) {
            $thumb = $this->thumbnails->write($path, $this->drafts->directory($draft), $temp);
            $icon = null;

            if (is_string($thumb)) {
                try {
                    $preview = AttachmentThumbnail::dataUrl('image/png', $this->drafts->bytes($draft, $thumb));
                } catch (Throwable) {
                    $preview = null;
                }
            }
        }

        clearstatcache(true, $path);
        $size = filesize($path);

        if ($size === false) {
            $this->discard($draft, $temp, $thumb);

            return $this->error(__('chikara::chikara.attachment.rejected'));
        }

        $rejected = false;
        $entry = null;
        $this->drafts->mutate($draft, function (array $items) use ($attachment, $temp, $thumb, $icon, $mime, $name, $size, &$rejected, &$entry): array {
            $max = $attachment->max();
            $count = 0;

            foreach ($items as $item) {
                if ($item['slot'] === $attachment->name() && $item['removed'] !== true) {
                    $count++;
                }
            }

            if ($max !== null && $count >= $max) {
                $rejected = true;

                return $items;
            }

            $position = 0;

            foreach ($items as $item) {
                $position = max($position, ((int) $item['position']) + 1);
            }

            $entry = [
                'id' => (string) Str::uuid(),
                'slot' => $attachment->name(),
                'source' => 'draft',
                'stored_id' => null,
                'name' => $name,
                'mime' => $mime,
                'size' => (int) $size,
                'position' => $position,
                'temp' => $temp,
                'thumb' => $thumb,
                'icon' => $icon,
                'meta' => [],
                'removed' => false,
            ];
            $items[] = $entry;

            return $items;
        });

        if ($rejected || ! is_array($entry)) {
            $this->drafts->deleteBytes($draft, $temp);
            $this->drafts->deleteBytes($draft, $thumb);

            return $this->error(__('chikara::chikara.attachment.max'));
        }

        return $this->ok($entry, $preview, $icon);
    }

    /**
     * Append the piece when the file is still exactly at the expected offset.
     *
     * A sidecar lock is held across the size check and the append. The append is
     * file_put_contents() with FILE_APPEND | LOCK_EX, which locks the file for the write. A second
     * lock on that same file in this process would wait forever, so the check uses the sidecar.
     * A mismatched offset does not write and does not truncate.
     *
     * @param  string  $chunkPath  Absolute path of the uploaded piece, not the assembled file.
     * @return array{result: string, received: int}
     */
    private function appendPiece(string $path, int $offset, int $length, string $chunkPath, int $declared, ?int $maxBytes): array
    {
        $lockPath = $path.'.lock';
        $lock = fopen($lockPath, 'c');

        if ($lock === false) {
            return ['result' => 'failed', 'received' => 0];
        }

        $chunk = null;

        try {
            if (! flock($lock, LOCK_EX)) {
                return ['result' => 'failed', 'received' => 0];
            }

            clearstatcache(true, $path);
            $current = is_file($path) ? filesize($path) : 0;

            if ($current === false || (int) $current !== $offset) {
                return ['result' => 'offset', 'received' => $current === false ? 0 : (int) $current];
            }

            $next = $offset + $length;

            if ($next > $declared || ($maxBytes !== null && $next > $maxBytes)) {
                if (is_file($path)) {
                    unlink($path);
                }

                return ['result' => $next > $declared ? 'declared' : 'bytes', 'received' => 0];
            }

            $chunk = fopen($chunkPath, 'rb');

            if ($chunk === false) {
                return ['result' => 'failed', 'received' => 0];
            }

            $written = file_put_contents($path, $chunk, FILE_APPEND | LOCK_EX);

            if ($written !== $length) {
                if (is_file($path)) {
                    unlink($path);
                }

                return ['result' => 'failed', 'received' => 0];
            }

            clearstatcache(true, $path);
            $received = filesize($path);

            if ($received === false || (int) $received !== $next) {
                if (is_file($path)) {
                    unlink($path);
                }

                return ['result' => 'failed', 'received' => 0];
            }

            return ['result' => 'ok', 'received' => (int) $received];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);

            if (is_resource($chunk)) {
                fclose($chunk);
            }

            if (is_file($lockPath)) {
                unlink($lockPath);
            }
        }
    }

    /**
     * Replace the extension when process() changed the mime.
     *
     * The base name stays. A mime without a known extension keeps the original name.
     *
     * @param  string  $name  Original file name.
     * @param  string  $mime  Mime measured after process().
     */
    private function nameForMime(string $name, string $mime): string
    {
        $extension = match ($mime) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            'text/plain' => 'txt',
            default => null,
        };

        if ($extension === null) {
            return $name;
        }

        $base = pathinfo($name, PATHINFO_FILENAME);

        if (! is_string($base) || $base === '' || $base === '.' || $base === '..') {
            $base = 'file';
        }

        return $base.'.'.$extension;
    }

    /**
     * Mime type from the file header, without reading the file into a string.
     */
    private function measuredMime(string $path): ?string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);

        if (! is_string($mime) || $mime === '') {
            return null;
        }

        return $mime;
    }

    /**
     * JSON for a piece that is stored and is not the last one.
     *
     * file is empty. preview and icon are null. received is the size now on disk.
     */
    private function pending(int $received, string $temp): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'message' => '',
            'meta' => (object) [],
            'file' => (object) [],
            'preview' => null,
            'icon' => null,
            'type' => null,
            'fileSize' => null,
            'received' => $received,
            'temp' => $temp,
        ]);
    }

    /**
     * Delete a rejected temporary file. An unfinished draft folder is removed with it.
     */
    private function discard(string $draft, ?string $temp, ?string $thumb = null): void
    {
        $this->drafts->deleteBytes($draft, $temp);
        $this->drafts->deleteBytes($draft, $thumb);

        if (! $this->drafts->owns($draft)) {
            return;
        }

        $directory = $this->drafts->directory($draft);

        if (! is_dir($directory) || is_file($directory.'/attachments.json')) {
            return;
        }

        $this->drafts->forget($draft);
    }

    /**
     * Temporary name chosen by the server. The client does not send a path.
     */
    private function freshToken(string $name): string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $token = (string) Str::uuid();

        if (preg_match('/^[a-z0-9]{1,8}$/', $extension) === 1) {
            $token .= '.'.$extension;
        }

        return $token;
    }

    /**
     * Accept only a token this server could have issued.
     */
    private function knownToken(string $token): bool
    {
        return preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}(?:\.[a-z0-9]{1,8})?$/', $token) === 1;
    }

    /**
     * Non-negative integer from a JSON number or a decimal string.
     */
    private function wholeNumber(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }

        if (is_string($value) && preg_match('/^[0-9]+$/', $value) === 1) {
            return (int) $value;
        }

        return null;
    }

    /**
     * Seed the folder when this is the first gesture, then leave the entries unchanged.
     *
     * @param  string  $draft  Owned draft id.
     */
    private function touch(string $draft): void
    {
        if ($this->drafts->hasDirectory($draft)) {
            return;
        }

        $this->drafts->mutate($draft, fn (array $items): array => $items);
    }

    /**
     * Count the visible entries of one slot.
     *
     * @param  string  $draft  Owned draft id.
     * @param  string  $slot  Slot name.
     */
    private function count(string $draft, string $slot): int
    {
        $count = 0;

        foreach ($this->drafts->read($draft) as $item) {
            if ($item['slot'] === $slot && $item['removed'] !== true) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Return the session record, or the 404 contract when the id is not owned.
     *
     * @param  string  $draft  Draft id. The folder is not read when the id is missing.
     * @return array{definition: string, operation: string, key: mixed}|JsonResponse
     */
    private function context(string $draft): array|JsonResponse
    {
        $context = $this->drafts->context($draft);

        if ($context === null) {
            return $this->error(__('chikara::chikara.attachment.draft'), 404);
        }

        return $context;
    }

    /**
     * Allow the gesture with the same operation the form uses.
     *
     * @param  array{definition: string, operation: string, key: mixed}  $context  Session record.
     */
    private function authorize(array $context): ?JsonResponse
    {
        $decision = $this->decision($context);

        if ($decision === null) {
            return null;
        }

        return $this->error($decision['message'], $decision['status']);
    }

    /**
     * Decide the create or edit gate shared by the ajax gestures and the draft download.
     *
     * @param  array{definition: string, operation: string, key: mixed}  $context  Session record.
     * @return array{message: string, status: int}|null Null when the gate passes. 404 when the definition is not a definition. 403 when the operation is denied.
     */
    private function decision(array $context): ?array
    {
        $definition = $context['definition'];

        if (! is_a($definition, EntityDefinition::class, true)) {
            return [
                'message' => __('chikara::chikara.attachment.draft'),
                'status' => 404,
            ];
        }

        $operation = $context['operation'] === 'edit' ? 'edit' : 'create';
        $allowed = app(OperationGate::class)->allowsDefinition($definition, $operation);
        $sign = Sign::fromRequest();

        if ($sign instanceof Sign) {
            $expected = $operation === 'edit' ? 'update' : 'create';
            $id = $expected === 'create' ? null : (is_string($context['key']) || is_int($context['key']) ? (string) $context['key'] : null);
            $sign->assertFits($definition, $expected, $id);
            $allowed = $allowed || (
                $sign->allow instanceof Allow
                && $this->allowDeclared($sign->allow->method->value, $sign->allow->permissions, $sign->allow->roles)
            );
        }

        if (! $allowed) {
            return [
                'message' => __('chikara::chikara.attachment.forbidden'),
                'status' => 403,
            ];
        }

        $this->bindFormWith($definition, $operation, $sign instanceof Sign ? $sign->with : []);

        return null;
    }

    /**
     * Bind the form bag onto Create or Edit when a later read uses that scheme.
     *
     * @param  class-string<EntityDefinition>  $definition  Definition named by the draft.
     * @param  string  $operation  create or edit.
     * @param  array<string, mixed>  $bag  Bag from the form Sign, or an empty bag.
     */
    private function bindFormWith(string $definition, string $operation, array $bag): void
    {
        $instance = app($definition);

        if (! $instance instanceof EntityDefinition) {
            return;
        }

        $namespace = substr($definition, 0, (int) strrpos($definition, '\\'));
        $class = $operation === 'edit' ? $namespace.'\\Edit' : $namespace.'\\Create';
        $expected = $operation === 'edit' ? EntityEdit::class : EntityCreate::class;

        if (! class_exists($class) || ! is_subclass_of($class, $expected)) {
            return;
        }

        if ($operation === 'edit') {
            $instance->getEditDefinition()->useWith($bag);

            return;
        }

        $instance->getCreateDefinition()->useWith($bag);
    }

    /**
     * Find the slot class whose name() matches.
     *
     * @param  array{definition: string, operation: string, key: mixed}  $context  Session record.
     * @param  string  $slot  Slot name posted by the board.
     */
    private function slot(array $context, string $slot): ?EntityAttachment
    {
        $definition = $context['definition'];

        if (! is_a($definition, EntityDefinition::class, true)) {
            return null;
        }

        $instance = app($definition);

        if (! $instance instanceof EntityDefinition) {
            return null;
        }

        foreach ($instance->attachmentTypes() as $class) {
            $attachment = new $class;

            if ($attachment->name() === $slot) {
                return $attachment;
            }
        }

        return null;
    }

    /**
     * Validate metadata with the slot scheme and keep only those keys.
     *
     * @param  array<mixed>  $incoming  Posted meta map.
     * @return array<string, mixed> Validated values.
     */
    private function validatedMeta(EntityAttachment $attachment, array $incoming): array
    {
        $scheme = $attachment->describedScheme();
        $rules = [];
        $payload = [];

        foreach ($scheme->attributes() as $name => $attribute) {
            $rules[$name] = $attribute->rules();
            $value = $incoming[$name] ?? null;

            if ($value === '' && $attribute->field()->allowsEmpty()) {
                $value = null;
            }

            $payload[$name] = $value;
        }

        $validated = validator($payload, $rules)->validate();
        $meta = [];

        foreach ($scheme->attributes() as $name => $attribute) {
            $meta[$name] = $validated[$name] ?? null;
        }

        return $meta;
    }

    /**
     * Data URL of a draft thumbnail, when the entry has one.
     *
     * @param  array<string, mixed>  $item  Draft entry.
     */
    private function preview(string $draft, array $item): ?string
    {
        if (! is_string($item['thumb'] ?? null) || ! str_starts_with((string) ($item['mime'] ?? ''), 'image/')) {
            return null;
        }

        try {
            return AttachmentThumbnail::dataUrl('image/png', $this->drafts->bytes($draft, $item['thumb']));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Find one entry the draft currently serves.
     *
     * @param  string  $draft  Owned draft id.
     * @param  string  $item  Local id.
     * @return array<string, mixed>|null Null when the id is absent.
     */
    private function entry(string $draft, string $item): ?array
    {
        foreach ($this->drafts->entries($draft) as $entry) {
            if ($entry['id'] === $item) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Load the permanent row behind a stored draft entry.
     *
     * Create has no parent key, so a stored id is 404. The row must belong to the session model
     * and key, and its type must be a slot that definition declares.
     *
     * @param  array{definition: string, operation: string, key: mixed}  $context  Session record.
     * @param  array<string, mixed>  $entry  Stored draft entry.
     */
    private function storedRow(array $context, array $entry): AttachmentRecord
    {
        if ($context['key'] === null || $context['key'] === '') {
            abort(404);
        }

        $definition = $context['definition'];

        if (! is_a($definition, EntityDefinition::class, true)) {
            abort(404);
        }

        $instance = app($definition);

        if (! $instance instanceof EntityDefinition) {
            abort(404);
        }

        $row = AttachmentRecord::query()->find($entry['stored_id'] ?? null);

        if (! $row instanceof AttachmentRecord || ! $this->sameParent($instance, $row, $context['key'])) {
            abort(404);
        }

        try {
            $declared = in_array((string) $row->type, $instance->attachmentTypes(), true);
        } catch (InvalidArgumentException) {
            $declared = false;
        }

        if (! $declared) {
            abort(404);
        }

        return $row;
    }

    /**
     * Find the Screen that declares this row's slot on the attachable model.
     *
     * @return class-string|null Null when the type is not an attachment, or no Screen declares that slot on the row's model.
     */
    private function screenFor(AttachmentRecord $row): ?string
    {
        if (! is_string($row->type) || ! is_a($row->type, EntityAttachment::class, true)) {
            return null;
        }

        foreach (app(Screens::class)->map() as $screen) {
            $definition = $screen::definition();

            if (! is_string($definition) || ! is_a($definition, EntityDefinition::class, true)) {
                continue;
            }

            $instance = app($definition);

            if (! $instance instanceof EntityDefinition || ! $this->sameParent($instance, $row, $row->attachable_id)) {
                continue;
            }

            try {
                $declared = in_array($row->type, $instance->attachmentTypes(), true);
            } catch (InvalidArgumentException) {
                continue;
            }

            if ($declared) {
                return $screen;
            }
        }

        return null;
    }

    /**
     * Report whether the row hangs from this definition's model and the given key.
     *
     * @param  mixed  $key  Parent key from the session, or the row's own key when only the model is checked.
     */
    private function sameParent(EntityDefinition $definition, AttachmentRecord $row, mixed $key): bool
    {
        $model = new ($definition->getModel());

        if (! $model instanceof Model) {
            return false;
        }

        return (string) $row->attachable_type === $model->getMorphClass()
            && (string) $row->attachable_id === (string) $key;
    }

    /**
     * Stream a stored file without reading it into a string.
     *
     * The path is a disk path already accepted by the caller. A missing file is 404.
     */
    private function stream(string $disk, string $path, string $name, string $mime): StreamedResponse
    {
        if ($disk === '' || $path === '') {
            abort(404);
        }

        $storage = Storage::disk($disk);

        if (! $storage->exists($path)) {
            abort(404);
        }

        return $storage->download($path, $this->filename($name), [
            'Content-Type' => $this->contentType($mime),
        ]);
    }

    /**
     * Download name safe to put in Content-Disposition.
     */
    private function filename(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));

        if ($name === '' || $name === '.' || $name === '..') {
            return 'file';
        }

        return $name;
    }

    /**
     * Content-Type token, or the generic binary type when the mime is not a token.
     */
    private function contentType(string $mime): string
    {
        if (preg_match('/^[A-Za-z0-9!#$&^_.+-]+\/[A-Za-z0-9!#$&^_.+-]+$/', $mime) !== 1) {
            return 'application/octet-stream';
        }

        return $mime;
    }

    /**
     * Successful JSON body.
     *
     * @param  array<string, mixed>  $file  Entry that was written, or an empty array when the entry was removed.
     * @param  string|null  $icon  Tabler name, or null.
     */
    private function ok(array $file, ?string $preview = null, mixed $icon = null): JsonResponse
    {
        $meta = is_array($file['meta'] ?? null) ? $file['meta'] : [];

        return $this->json('ok', '', $meta, $file, $preview, is_string($icon) ? $icon : null, 200);
    }

    /**
     * Error JSON body. file and meta are empty objects.
     *
     * @param  string  $message  Text for the operator.
     * @param  int  $status  HTTP status. Defaults to 422.
     */
    private function error(string $message, int $status = 422): JsonResponse
    {
        return $this->json('error', $message, [], [], null, null, $status);
    }

    /**
     * Encode the ajax contract.
     *
     * type and fileSize describe the card. Both are null when file is empty. They are not written
     * into the draft.
     *
     * @param  array<string, mixed>  $meta  Metadata object.
     * @param  array<string, mixed>  $file  Entry object.
     */
    private function json(string $status, string $message, array $meta, array $file, ?string $preview, ?string $icon, int $http): JsonResponse
    {
        $type = null;
        $fileSize = null;

        if ($file !== []) {
            $type = AttachmentFacts::type((string) ($file['name'] ?? ''), (string) ($file['mime'] ?? ''));
            $bytes = $file['size'] ?? 0;
            $fileSize = AttachmentFacts::fileSize(is_int($bytes) || is_float($bytes) ? $bytes : 0);
            $file['meta'] = (object) (is_array($file['meta'] ?? null) ? $file['meta'] : []);
        }

        return response()->json([
            'status' => $status,
            'message' => $message,
            'meta' => (object) $meta,
            'file' => (object) $file,
            'preview' => $preview,
            'icon' => $icon,
            'type' => $type,
            'fileSize' => $fileSize,
        ], $http);
    }
}

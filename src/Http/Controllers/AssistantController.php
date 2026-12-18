<?php

namespace Chikara\Http\Controllers;

use Chikara\Ai\Assistant;
use Chikara\Ai\GeneratedFile;
use Chikara\Ai\IncomingAttachments;
use Chikara\Chikara;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Contracts\VerifiesConversationOwnership;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Responses\StreamableAgentResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Conversations of the signed-in user with the panel assistant.
 *
 * A conversation is listed, read, continued, and deleted only for its participant.
 * Another user's id answers 404. store() returns the agent stream.
 * download() returns a CSV, Excel, or PDF created for that same user.
 */
class AssistantController
{
    private const MESSAGE_MAX = 8000;

    /**
     * Remember the conversation store that checks ownership.
     *
     * @param  ConversationStore  $conversations  Store bound by laravel/ai. Ownership uses VerifiesConversationOwnership.
     */
    public function __construct(private ConversationStore $conversations) {}

    /**
     * List the signed-in user's conversations, newest first.
     *
     * @param  Request  $request  The current request. The user is taken from the Chikara guard.
     * @return JsonResponse id, title, and updated_at for each conversation.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user(Chikara::guardName());

        $conversations = Conversation::query()
            ->where('participant_type', Conversation::participantType($user))
            ->where('participant_id', Conversation::participantKey($user))
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get(['id', 'title', 'updated_at']);

        return response()->json($conversations);
    }

    /**
     * Read one conversation and its messages.
     *
     * @param  Request  $request  The current request. The user is taken from the Chikara guard.
     * @param  string  $conversation  Conversation id from the route.
     * @return JsonResponse The conversation title and messages. User messages include the user's name.
     */
    public function show(Request $request, string $conversation): JsonResponse
    {
        $user = $request->user(Chikara::guardName());
        $record = $this->conversationFor($user, $conversation);
        $name = trim((string) data_get($user, 'name', ''));

        $messages = $record->messages()
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'role', 'content', 'created_at'])
            ->map(function (ConversationMessage $message) use ($name): array {
                $row = [
                    'id' => $message->id,
                    'role' => $message->role,
                    'content' => $message->content,
                    'created_at' => $message->created_at,
                ];

                if ($message->role === 'user' && $name !== '') {
                    $row['name'] = $name;
                }

                return $row;
            })
            ->all();

        return response()->json([
            'id' => $record->id,
            'title' => $record->title,
            'messages' => $messages,
        ]);
    }

    /**
     * Delete one conversation and its messages.
     *
     * @param  Request  $request  The current request. The user is taken from the Chikara guard.
     * @param  string  $conversation  Conversation id from the route.
     * @return Response Empty 204.
     */
    public function destroy(Request $request, string $conversation): Response
    {
        $user = $request->user(Chikara::guardName());
        $record = $this->conversationFor($user, $conversation);
        $this->deleteStoredImages($user, $record);
        $record->messages()->delete();
        $record->delete();

        return response()->noContent();
    }

    /**
     * Send a message and stream the assistant reply.
     *
     * A conversation id continues that conversation. Without one, forUser() starts a new conversation.
     * The stream uses the Agent User Interaction protocol so the client can read the conversation id.
     *
     * @param  Request  $request  The message, optional files, and an optional conversation id.
     * @return StreamableAgentResponse The agent stream.
     */
    public function store(Request $request): StreamableAgentResponse
    {
        $data = $request->validate([
            'message' => ['nullable', 'string', 'max:'.self::MESSAGE_MAX, 'required_without:attachments'],
            'conversation' => ['nullable', 'uuid'],
            'attachments' => ['nullable', 'array', 'max:'.IncomingAttachments::MAX_FILES],
            'attachments.*' => ['file', 'max:'.(int) (IncomingAttachments::MAX_IMAGE_BYTES / 1024)],
        ], [
            'message.required_without' => __('validation.required', ['attribute' => 'message']),
        ]);

        $files = $request->file('attachments', []);
        $files = is_array($files) ? $files : [];
        $files = array_values(array_filter(
            $files,
            fn (mixed $file): bool => $file instanceof UploadedFile,
        ));
        $message = trim((string) ($data['message'] ?? ''));

        if ($message === '' && $files === []) {
            throw ValidationException::withMessages([
                'message' => [__('validation.required', ['attribute' => 'message'])],
            ]);
        }

        $user = $request->user(Chikara::guardName());
        $prepared = $files === []
            ? ['text' => $message, 'images' => []]
            : IncomingAttachments::prepare($user, $message, $files);
        $agent = new Assistant($user);
        $conversation = $data['conversation'] ?? null;

        if (is_string($conversation)) {
            $this->conversationFor($user, $conversation);
            $agent->continue($conversation, as: $user);
        } else {
            $agent->forUser($user);
        }

        return $agent->stream($prepared['text'], $prepared['images'])->usingAgentUserInteractionProtocol();
    }

    /**
     * Download a file the assistant created for the signed-in user.
     *
     * A missing file and a file stored for another user both answer 404.
     *
     * @param  Request  $request  The current request. The user is taken from the Chikara guard.
     * @param  string  $file  File uuid from the route.
     */
    public function download(Request $request, string $file): StreamedResponse
    {
        $export = GeneratedFile::forUser($request->user(Chikara::guardName()), $file);

        abort_if($export === null, 404);

        return Storage::disk(GeneratedFile::DISK)->download($export->path, $export->name, [
            'Content-Type' => $export->mime,
        ]);
    }

    /**
     * Delete images this conversation stored for the assistant.
     *
     * Only paths under this user's inbox are removed. A path that leaves that
     * directory is ignored.
     *
     * @param  object  $user  The signed-in user. It must be an Eloquent model or expose an id.
     * @param  Conversation  $record  The conversation about to be deleted.
     */
    private function deleteStoredImages(object $user, Conversation $record): void
    {
        $owner = method_exists($user, 'getKey') ? $user->getKey() : data_get($user, 'id');
        $owner = (string) $owner;

        if ($owner === '' || str_contains($owner, '/') || str_contains($owner, '\\') || str_contains($owner, '..')) {
            return;
        }

        $prefix = $owner.'/inbox/';
        $paths = [];

        foreach ($record->messages()->get(['attachments']) as $message) {
            foreach ($message->attachments ?? [] as $attachment) {
                if (! is_array($attachment)) {
                    continue;
                }

                $path = $attachment['path'] ?? '';

                if (($attachment['type'] ?? '') !== 'stored-image' || ($attachment['disk'] ?? '') !== GeneratedFile::DISK) {
                    continue;
                }

                if (! is_string($path) || ! str_starts_with($path, $prefix) || str_contains($path, '..')) {
                    continue;
                }

                $paths[] = $path;
            }
        }

        if ($paths !== []) {
            Storage::disk(GeneratedFile::DISK)->delete($paths);
        }
    }

    /**
     * Load a conversation that belongs to the user.
     *
     * @param  object  $user  The signed-in user. It must be an Eloquent model or expose an id.
     * @param  string  $conversation  Conversation id.
     * @return Conversation The owned conversation. Missing and foreign ids abort 404.
     */
    private function conversationFor(object $user, string $conversation): Conversation
    {
        $owned = $this->conversations instanceof VerifiesConversationOwnership
            && $this->conversations->conversationBelongsTo(
                $conversation,
                Conversation::participantType($user),
                Conversation::participantKey($user),
            );

        abort_unless($owned, 404);

        $record = Conversation::query()->find($conversation);

        abort_if($record === null, 404);

        return $record;
    }
}

<?php

namespace Chikara\Tests;

use Chikara\Ai\Assistant;
use Chikara\Ai\GeneratedFile;
use Chikara\Ai\Tools\GenerateFile;
use Chikara\Chikara;
use Chikara\ChikaraServiceProvider;
use Chikara\Tests\Fixtures\AssistantProfile;
use Chikara\Tests\Fixtures\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Laravel\Ai\AiServiceProvider;
use Laravel\Ai\Files\StoredImage;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Providers\Tools\WebSearch;
use Laravel\Ai\Skills\Skill;
use Laravel\Ai\Tools\Request as ToolRequest;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use PHPUnit\Framework\Attributes\DataProvider;
use ZipArchive;

class AssistantTest extends TestCase
{
    /**
     * @param  Application  $app
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            AiServiceProvider::class,
            ChikaraServiceProvider::class,
        ];
    }

    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.users.model', User::class);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
        });

        $migration = require dirname(__DIR__).'/vendor/laravel/ai/database/migrations/2026_01_11_000001_create_agent_conversations_table.php';
        $migration->up();
    }

    public function test_the_assistant_button_is_absent_when_ai_is_disabled(): void
    {
        config(['chikara.ai.enabled' => false]);
        Chikara::routes();

        $html = $this->actingAs($this->user('Ada', 'ada@example.com'))->get('/admin')->assertOk()->getContent();
        $this->assertIsString($html);

        $this->assertStringNotContainsString('chikara-ai-open', $html);
        $this->assertStringNotContainsString('chikara-ai-panel', $html);
        $this->assertNotContains('chikara.ai.messages.store', Chikara::packageRouteNames());
    }

    #[DataProvider('assistantRoutes')]
    public function test_assistant_routes_are_not_found_when_ai_is_disabled(string $method, string $uri): void
    {
        config(['chikara.ai.enabled' => false]);
        Chikara::routes();

        $this->json($method, $uri)->assertNotFound();
    }

    public function test_the_assistant_is_hidden_and_routes_return_403_without_the_permission(): void
    {
        $this->enableAssistant();
        config(['chikara.ai.permission' => 'assistant']);

        $html = $this->actingAs($this->user('Ada', 'ada@example.com'))->get('/admin')->assertOk()->getContent();
        $this->assertIsString($html);

        $this->assertStringNotContainsString('chikara-ai-open', $html);
        $this->assertStringNotContainsString('chikara-ai-panel', $html);

        $this->actingAs($this->user('Bea', 'bea@example.com'))
            ->getJson('/admin/ai/conversations')
            ->assertForbidden();
    }

    public function test_the_assistant_is_visible_when_the_user_has_the_permission(): void
    {
        $this->enableAssistant();
        config(['chikara.ai.permission' => 'assistant']);
        Gate::define('assistant', fn (): bool => true);

        $html = $this->actingAs($this->user('Ada', 'ada@example.com'))->get('/admin')->assertOk()->getContent();
        $this->assertIsString($html);

        $this->assertStringContainsString('chikara-ai-open', $html);
        $this->assertStringContainsString('chikara-ai-panel', $html);

        $this->actingAs($this->user('Bea', 'bea@example.com'))
            ->getJson('/admin/ai/conversations')
            ->assertOk();
    }

    public function test_the_assistant_button_is_visible_when_ai_is_enabled(): void
    {
        $this->enableAssistant();
        $this->get('/admin/login')->assertOk()->assertDontSee('chikara-ai-open', false);

        $html = $this->actingAs($this->user('Ada', 'ada@example.com'))->get('/admin')->assertOk()->getContent();
        $this->assertIsString($html);

        $this->assertStringContainsString('aria-label="Assistant"', $html);
        $this->assertStringContainsString('class="chikara-tool chikara-ai-open"', $html);
        $this->assertStringContainsString('offcanvas offcanvas-end chikara-ai-panel', $html);
        $this->assertStringContainsString('data-conversations-url', $html);
        $this->assertSame('Assistente', trans('chikara::chikara.assistant.open', [], 'it'));
        $this->assertSame('Assistant', trans('chikara::chikara.assistant.open', [], 'en'));

        $css = file_get_contents(dirname(__DIR__).'/resources/css/chikara.css');
        $this->assertIsString($css);
        $this->assertStringContainsString('--bs-offcanvas-width: 80vw', $css);
        $this->assertStringContainsString('data-chikara-ai-attach', $html);
        $this->assertStringContainsString('accept="image/jpeg,image/png,image/gif,image/webp,.csv,.xlsx"', $html);
        $this->assertStringContainsString('data-analyze="Analyze the attachments."', $html);
        $this->assertStringContainsString('data-chikara-ai-download', $html);
        $this->assertStringContainsString('chikara-ai-tools', $html);
        $this->assertStringContainsString('data-chikara-ai-ping', $html);
        $this->assertStringContainsString('border: 1px solid var(--bs-border-color)', $css);
        $this->assertStringContainsString('data-copy-label="Copy text"', $html);
        $this->assertSame('Scarica conversazione', trans('chikara::chikara.assistant.download', [], 'it'));
        $this->assertSame('Download conversation', trans('chikara::chikara.assistant.download', [], 'en'));
        $this->assertStringContainsString('.chikara-ai-copy', $css);
    }

    public function test_the_assistant_panel_escapes_the_user_name(): void
    {
        $this->enableAssistant();

        $html = $this->actingAs($this->user("Ada <script>alert('xss')</script>", 'ada@example.com'))
            ->get('/admin')
            ->assertOk()
            ->getContent();
        $this->assertIsString($html);

        $this->assertStringContainsString('Ada &lt;script&gt;', $html);
        $this->assertStringNotContainsString("<script>alert('xss')</script>", $html);
    }

    #[DataProvider('assistantRoutes')]
    public function test_a_guest_receives_401_on_assistant_routes(string $method, string $uri): void
    {
        $this->enableAssistant();

        $this->json($method, $uri)->assertUnauthorized();
    }

    public function test_a_missing_message_returns_the_required_validation_error(): void
    {
        $this->enableAssistant();

        $this->actingAs($this->user('Ada', 'ada@example.com'))
            ->postJson('/admin/ai/messages', [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.message.0', 'The message field is required.');
    }

    public function test_a_message_over_8000_characters_returns_the_max_validation_error(): void
    {
        $this->enableAssistant();

        $this->actingAs($this->user('Ada', 'ada@example.com'))
            ->postJson('/admin/ai/messages', ['message' => str_repeat('a', 8001)])
            ->assertUnprocessable()
            ->assertJsonPath('errors.message.0', 'The message field must not be greater than 8000 characters.');
    }

    public function test_an_invalid_conversation_id_returns_the_uuid_validation_error(): void
    {
        $this->enableAssistant();

        $this->actingAs($this->user('Ada', 'ada@example.com'))
            ->postJson('/admin/ai/messages', [
                'message' => 'Hello there',
                'conversation' => 'not-a-uuid',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.conversation.0', 'The conversation field must be a valid UUID.');
    }

    public function test_a_valid_message_creates_a_conversation_the_user_can_read(): void
    {
        $this->enableAssistant();
        Assistant::fake(['A useful reply']);
        $user = $this->user('Ada', 'ada@example.com');

        $body = $this->actingAs($user)
            ->post('/admin/ai/messages', ['message' => 'Hello there'])
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('TEXT_MESSAGE_CONTENT', $body);
        $this->assertSame('A useful reply', ConversationMessage::query()->where('role', 'assistant')->value('content'));
        Assistant::assertPrompted(fn ($prompt): bool => $prompt->provider->driver() === 'deepseek');

        $conversation = Conversation::query()->sole();
        $this->assertSame(User::class, $conversation->participant_type);
        $this->assertSame((string) $user->getKey(), (string) $conversation->participant_id);
        $this->assertStringContainsString($conversation->id, $body);
        $this->assertModelExists($conversation);
        $this->assertSame(1, ConversationMessage::query()->where('role', 'user')->where('content', 'Hello there')->count());

        $this->actingAs($user)
            ->getJson('/admin/ai/conversations/'.$conversation->id)
            ->assertOk()
            ->assertJsonPath('messages.0.role', 'user')
            ->assertJsonPath('messages.0.name', 'Ada')
            ->assertJsonPath('messages.0.content', 'Hello there')
            ->assertJsonPath('messages.1.content', 'A useful reply');

        $this->actingAs($user)
            ->getJson('/admin/ai/conversations')
            ->assertOk()
            ->assertJsonPath('0.id', $conversation->id);
    }

    public function test_a_second_message_continues_the_same_conversation(): void
    {
        $this->enableAssistant();
        Assistant::fake(['First reply', 'Second reply']);
        $user = $this->user('Ada', 'ada@example.com');

        $this->actingAs($user)
            ->post('/admin/ai/messages', ['message' => 'Hello there'])
            ->assertOk()
            ->streamedContent();

        $conversation = Conversation::query()->sole();

        $body = $this->actingAs($user)
            ->post('/admin/ai/messages', [
                'message' => 'Tell me more',
                'conversation' => $conversation->id,
            ])
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('TEXT_MESSAGE_CONTENT', $body);
        $this->assertSame('Second reply', ConversationMessage::query()->where('role', 'assistant')->orderByDesc('id')->value('content'));
        $this->assertSame(1, Conversation::query()->count());
        $this->assertSame(4, ConversationMessage::query()->count());
        $this->assertSame(1, ConversationMessage::query()->where('role', 'user')->where('content', 'Tell me more')->count());
    }

    public function test_another_user_receives_404_when_opening_a_conversation(): void
    {
        $conversation = $this->conversationForAda();
        $other = $this->user('Grace', 'grace@example.com');

        $this->actingAs($other)
            ->getJson('/admin/ai/conversations/'.$conversation->id)
            ->assertNotFound();

        $ids = collect($this->actingAs($other)->getJson('/admin/ai/conversations')->assertOk()->json())
            ->pluck('id')
            ->all();

        $this->assertNotContains($conversation->id, $ids);
    }

    public function test_another_user_receives_404_when_deleting_a_conversation(): void
    {
        $conversation = $this->conversationForAda();

        $this->actingAs($this->user('Grace', 'grace@example.com'))
            ->deleteJson('/admin/ai/conversations/'.$conversation->id)
            ->assertNotFound();

        $this->assertModelExists($conversation);
    }

    public function test_the_owner_can_delete_the_conversation(): void
    {
        $conversation = $this->conversationForAda();

        $this->actingAs(User::query()->where('email', 'ada@example.com')->firstOrFail())
            ->deleteJson('/admin/ai/conversations/'.$conversation->id)
            ->assertNoContent();

        $this->assertModelMissing($conversation);
        $this->assertSame(0, ConversationMessage::query()->count());
    }

    public function test_the_owner_can_download_csv_excel_and_pdf_files(): void
    {
        $this->enableAssistant();
        Storage::fake(GeneratedFile::DISK);
        $user = $this->user('Ada', 'ada@example.com');
        $other = $this->user('Grace', 'grace@example.com');
        $tool = new GenerateFile($user);

        foreach (['csv', 'xlsx', 'pdf'] as $format) {
            $result = (string) $tool->handle(new ToolRequest([
                'filename' => '../../segreti.'.$format,
                'format' => $format,
                'columns' => ['Nome', 'Quantità'],
                'rows' => [['Vite', 2]],
                'title' => 'Elenco',
            ]));

            $this->assertMatchesRegularExpression('#/admin/ai/files/([0-9a-f-]{36})#', $result);
            $this->assertStringContainsString('name=segreti.'.$format, $result);
            preg_match('#/admin/ai/files/([0-9a-f-]{36})#', $result, $matches);
            $id = $matches[1];

            $response = $this->actingAs($user)->get('/admin/ai/files/'.$id)->assertOk();
            $disposition = (string) $response->headers->get('content-disposition');
            $this->assertStringContainsString('segreti.'.$format, $disposition);
            $this->assertStringNotContainsString('..', $disposition);

            $body = $response->streamedContent();

            if ($format === 'csv') {
                $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
                $this->assertStringContainsString('Vite', $body);
                $this->assertStringContainsString('Quantità', $body);
            }

            if ($format === 'xlsx') {
                $this->assertStringStartsWith('PK', $body);
            }

            if ($format === 'pdf') {
                $this->assertStringStartsWith('%PDF', $body);
            }

            $this->actingAs($other)->get('/admin/ai/files/'.$id)->assertNotFound();
        }

        $this->actingAs($user)
            ->get('/admin/ai/files/00000000-0000-4000-8000-000000000099')
            ->assertNotFound();
    }

    public function test_a_profile_class_supplies_the_prompt_the_skills_and_the_extra_tools(): void
    {
        $this->enableAssistant();
        config(['chikara.ai.profile' => AssistantProfile::class]);
        $user = $this->user('Ada', 'ada@example.com');
        $agent = new Assistant($user);

        $this->assertSame('Profile instructions.', $agent->instructions());

        $skills = iterator_to_array($agent->skills());
        $this->assertInstanceOf(Skill::class, $skills[0]);
        $this->assertSame('house', $skills[0]->name);

        $tools = iterator_to_array($agent->tools());
        $this->assertInstanceOf(GenerateFile::class, $tools[0]);
        $this->assertInstanceOf(WebSearch::class, $tools[1]);
    }

    public function test_an_invalid_profile_class_is_rejected(): void
    {
        config(['chikara.ai.profile' => \stdClass::class]);

        $this->expectException(InvalidArgumentException::class);

        (new Assistant)->instructions();
    }

    public function test_a_file_tool_rejects_an_unknown_format(): void
    {
        $this->enableAssistant();
        Storage::fake(GeneratedFile::DISK);
        $tool = new GenerateFile($this->user('Ada', 'ada@example.com'));

        $this->expectException(ValidationException::class);

        $tool->handle(new ToolRequest([
            'filename' => 'export.txt',
            'format' => 'txt',
            'columns' => ['Nome'],
            'rows' => [],
        ]));
    }

    public function test_another_user_receives_404_when_continuing_a_conversation(): void
    {
        $conversation = $this->conversationForAda();
        Assistant::fake(['Should not be used']);

        $this->actingAs($this->user('Grace', 'grace@example.com'))
            ->postJson('/admin/ai/messages', [
                'message' => 'Stolen',
                'conversation' => $conversation->id,
            ])
            ->assertNotFound();

        Assistant::assertNotPrompted('Stolen');
        $this->assertSame(2, ConversationMessage::query()->count());
    }

    public function test_a_csv_attachment_is_inlined_and_a_semicolon_file_stays_in_columns(): void
    {
        $this->enableAssistant();
        Assistant::fake(['Read', 'Read again']);
        $user = $this->user('Ada', 'ada@example.com');

        $this->actingAs($user)
            ->post('/admin/ai/messages', [
                'attachments' => [
                    UploadedFile::fake()->createWithContent('listino.csv', "nome;qty\nVite;2\n"),
                ],
            ])
            ->assertOk()
            ->streamedContent();

        Assistant::assertPrompted(fn ($prompt): bool => str_contains($prompt->prompt, 'Analyze the attachments.')
            && str_contains($prompt->prompt, "nome\tqty")
            && str_contains($prompt->prompt, "Vite\t2")
            && str_contains($prompt->prompt, 'Attached spreadsheet: listino.csv')
            && $prompt->attachments->isEmpty());

        $this->assertStringContainsString('Vite', (string) ConversationMessage::query()->where('role', 'user')->value('content'));
    }

    public function test_a_csv_over_200_rows_tells_the_model_the_table_was_cut(): void
    {
        $this->enableAssistant();
        Assistant::fake(['Cut']);
        $lines = ['code'];

        for ($row = 1; $row <= 200; $row++) {
            $lines[] = 'R'.$row;
        }

        $this->actingAs($this->user('Ada', 'ada@example.com'))
            ->post('/admin/ai/messages', [
                'message' => 'conta',
                'attachments' => [
                    UploadedFile::fake()->createWithContent('lungo.csv', implode("\n", $lines)."\n"),
                ],
            ])
            ->assertOk()
            ->streamedContent();

        $content = (string) ConversationMessage::query()->where('role', 'user')->value('content');
        $this->assertStringContainsString('R199', $content);
        $this->assertStringNotContainsString('R200', $content);
        $this->assertStringContainsString(__('chikara::chikara.assistant.table_truncated'), $content);
    }

    public function test_an_xlsx_attachment_includes_every_sheet_name(): void
    {
        $this->enableAssistant();
        Assistant::fake(['Sheets']);
        $path = storage_path('framework/testing/assistant-sheets.xlsx');

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }

        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Prima');
        $writer->addRow(Row::fromValues(['alfa']));
        $writer->addNewSheetAndMakeItCurrent()->setName('Seconda');
        $writer->addRow(Row::fromValues(['beta']));
        $writer->close();

        $upload = new UploadedFile($path, 'cartella.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        try {
            $this->actingAs($this->user('Ada', 'ada@example.com'))
                ->post('/admin/ai/messages', [
                    'message' => 'fogli',
                    'attachments' => [$upload],
                ])
                ->assertOk()
                ->streamedContent();
        } finally {
            @unlink($path);
        }

        $content = (string) ConversationMessage::query()->where('role', 'user')->value('content');
        $this->assertStringContainsString('Sheet: Prima', $content);
        $this->assertStringContainsString('alfa', $content);
        $this->assertStringContainsString('Sheet: Seconda', $content);
        $this->assertStringContainsString('beta', $content);
    }

    public function test_an_image_is_stored_on_the_private_disk_and_sent_as_an_attachment(): void
    {
        $this->enableAssistant();
        Storage::fake('chikara-ai');
        Assistant::fake(['Seen']);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $image = UploadedFile::fake()->createWithContent('../../segreti.png', $png);

        $user = $this->user('Ada', 'ada@example.com');

        $this->actingAs($user)
            ->post('/admin/ai/messages', [
                'message' => 'cosa vedi',
                'attachments' => [$image],
            ])
            ->assertOk()
            ->streamedContent();

        Assistant::assertPrompted(function ($prompt): bool {
            $attachment = $prompt->attachments->first();

            return $attachment instanceof StoredImage
                && $attachment->name() === 'segreti.png'
                && ! str_contains($attachment->path, '..')
                && str_contains($attachment->path, '/inbox/')
                && str_contains($prompt->prompt, 'Attached image: segreti.png');
        });

        $stored = ConversationMessage::query()->where('role', 'user')->first();
        $this->assertIsArray($stored?->attachments);
        $this->assertSame('stored-image', $stored->attachments[0]['type']);
        $this->assertSame('segreti.png', $stored->attachments[0]['name']);
        $path = $stored->attachments[0]['path'];
        Storage::disk('chikara-ai')->assertExists($path);

        $this->actingAs($user)
            ->deleteJson('/admin/ai/conversations/'.Conversation::query()->sole()->id)
            ->assertNoContent();

        Storage::disk('chikara-ai')->assertMissing($path);
    }

    public function test_a_rejected_file_removes_an_image_stored_earlier_in_the_same_request(): void
    {
        $this->enableAssistant();
        Storage::fake('chikara-ai');
        Assistant::fake();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

        $this->actingAs($this->user('Ada', 'ada@example.com'))
            ->post('/admin/ai/messages', [
                'message' => 'misto',
                'attachments' => [
                    UploadedFile::fake()->createWithContent('foto.png', $png),
                    UploadedFile::fake()->create('note.pdf', 10, 'application/pdf'),
                ],
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.attachments.0', __('chikara::chikara.assistant.attachment_type'));

        $this->assertSame([], Storage::disk('chikara-ai')->allFiles());
        Assistant::assertNeverPrompted();
    }

    public function test_a_spreadsheet_over_2_megabytes_is_rejected(): void
    {
        $this->enableAssistant();
        Assistant::fake();

        $this->actingAs($this->user('Ada', 'ada@example.com'))
            ->post('/admin/ai/messages', [
                'message' => 'grande',
                'attachments' => [
                    UploadedFile::fake()->create('big.csv', 2049),
                ],
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.attachments.0', __('chikara::chikara.assistant.attachment_large'));
    }

    public function test_more_than_four_attachments_are_rejected(): void
    {
        $this->enableAssistant();
        Assistant::fake();
        $files = [];

        for ($index = 0; $index < 5; $index++) {
            $files[] = UploadedFile::fake()->createWithContent('f'.$index.'.csv', "a\n1\n");
        }

        $this->actingAs($this->user('Ada', 'ada@example.com'))
            ->post('/admin/ai/messages', [
                'message' => 'troppi',
                'attachments' => $files,
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.attachments.0', 'The attachments field must not have more than 4 items.');
    }

    public function test_an_xlsx_that_is_not_a_workbook_is_rejected(): void
    {
        $this->enableAssistant();
        Assistant::fake();
        $path = storage_path('framework/testing/assistant-rotto.xlsx');

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }

        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('hello.txt', 'hi');
        $zip->close();
        $upload = new UploadedFile($path, 'rotto.xlsx', null, null, true);

        try {
            $this->actingAs($this->user('Ada', 'ada@example.com'))
                ->post('/admin/ai/messages', [
                    'message' => 'rotto',
                    'attachments' => [$upload],
                ], ['Accept' => 'application/json'])
                ->assertUnprocessable()
                ->assertJsonPath('errors.attachments.0', __('chikara::chikara.assistant.attachment_unreadable'));
        } finally {
            @unlink($path);
        }
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function assistantRoutes(): array
    {
        return [
            'list' => ['GET', '/admin/ai/conversations'],
            'show' => ['GET', '/admin/ai/conversations/00000000-0000-4000-8000-000000000001'],
            'delete' => ['DELETE', '/admin/ai/conversations/00000000-0000-4000-8000-000000000001'],
            'message' => ['POST', '/admin/ai/messages'],
            'file' => ['GET', '/admin/ai/files/00000000-0000-4000-8000-000000000001'],
        ];
    }

    private function enableAssistant(): void
    {
        config([
            'chikara.ai.enabled' => true,
            'ai.conversations.generate_title' => false,
        ]);
        Chikara::routes();
    }

    private function conversationForAda(): Conversation
    {
        $this->enableAssistant();
        Assistant::fake(['A useful reply']);

        $this->actingAs($this->user('Ada', 'ada@example.com'))
            ->post('/admin/ai/messages', ['message' => 'Hello there'])
            ->assertOk()
            ->streamedContent();

        return Conversation::query()->sole();
    }

    private function user(string $name, string $email): User
    {
        return User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('secret-pass'),
        ]);
    }
}

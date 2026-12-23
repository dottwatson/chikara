# Enable and configure the assistant

The assistant is an optional side panel for authenticated operators. Start here to enable a provider, choose who can use it, or add an application profile.

## Configuration

```env
CHIKARA_AI_ENABLED=true
CHIKARA_AI_PROVIDER=deepseek
CHIKARA_AI_MODEL=
CHIKARA_AI_PROFILE=
CHIKARA_AI_PERMISSION=
DEEPSEEK_API_KEY=...
```

Configure the provider in Laravel AI's `config/ai.php` and set its key. Clear cached application config with `php artisan config:clear` after changes. Conversation storage needs `agent_conversations` and `agent_conversation_messages`. `chikara:install` copies the Laravel AI migrations when they are absent; run `php artisan migrate` if those tables are still missing.

| Key | Environment variable | Type | Default | Required / effect |
| --- | --- | --- | --- | --- |
| `ai.enabled` | `CHIKARA_AI_ENABLED` | bool | `false` | Enable for the button, panel, and assistant routes |
| `ai.provider` | `CHIKARA_AI_PROVIDER` | string | `deepseek` | Provider name in `config/ai.php` |
| `ai.model` | `CHIKARA_AI_MODEL` | string or `null` | `null` | Optional model; empty uses the provider's default text model |
| `ai.profile` | `CHIKARA_AI_PROFILE` | class-string or `null` | `null` | Optional `Chikara\Ai\Contracts\Profile`; empty selects `DefaultProfile` |
| `ai.permission` | `CHIKARA_AI_PERMISSION` | string or `null` | `null` | Optional ability; empty lets every authenticated panel user in |
| `ai.instructions` | `CHIKARA_AI_INSTRUCTIONS` | string | Package default text | System prompt for the default profile only |
| Provider credential | `DEEPSEEK_API_KEY` for DeepSeek | string | — | Required for DeepSeek; other providers use their Laravel AI credential settings |

When disabled, `chikara.ai.*` routes are absent (404). When enabled, the routes are registered. If a permission is set, the button is hidden and the endpoints return 403 for users without the ability, except panel superadmins. Use `use_assistant` as an example ability for support staff and assign it through the app. `Chikara::aiAllowed()` uses `Access`; `AuthorizeAssistant` checks with `Allowable::allowAny()`.

Set `CHIKARA_AI_ENABLED` to `true`, `1`, `on`, or `yes` to enable it through the published config. A missing or blank provider falls back to `deepseek`; the selected provider still needs working credentials.

## Supply a custom profile

```php
<?php

namespace App\Ai;

use Chikara\Ai\Contracts\Profile;

class PanelProfile implements Profile
{
    public function instructions(): string
    {
        return 'You are the back-office assistant. Answer in the user\'s language. '
            .'Do not invent records. If a CSV, Excel, or PDF file is needed, use the file tool.';
    }

    public function skills(): iterable
    {
        return [];
    }

    public function tools(): iterable
    {
        return [];
    }
}
```

Set `'profile' => App\Ai\PanelProfile::class` inside the published `ai` config group, preserving the other keys. Custom profiles supply their own instructions, so `ai.instructions` is ignored. A class that does not implement `Profile` throws when used.

| Profile method | Return | Meaning |
| --- | --- | --- |
| `instructions()` | `string` | System prompt for every conversation |
| `skills()` | `iterable` | Skill directories, Skill instances, or closures returning them |
| `tools()` | `iterable` | Additional tools; Chikara supplies the file-generation tool |

The default profile has no skills or extra tools and is instructed not to read or change application records. If an application profile must look up records, supply tools and describe their use in its instructions.

The published default for `ai.instructions` is:

> You are a helpful assistant inside an administration panel. Answer in the language used by the person you are talking with. Use only this conversation. Do not claim to look up records or change application data. Spreadsheets the user attaches arrive as text tables in the message. Images arrive as attachments. Do not invent cells past a truncation note. When the user asks for a CSV, Excel, or PDF file, call GenerateFile and paste the returned download URL in the reply exactly as given.

If that key is missing or blank, `DefaultProfile` uses `You are a helpful assistant. Answer in the language used by the person you are talking with.`

## Operate within the limits

Operators can open or delete conversations, send messages, attach images or spreadsheets, and request a CSV, Excel, or PDF file. A blank prompt is accepted if files are attached.

| Item | Limit |
| --- | --- |
| Message submissions | 30 requests per minute |
| Message length | 8000 characters |
| Attachments per message | 4 |
| Image | 4 MiB; `jpg`, `jpeg`, `png`, `gif`, `webp` |
| Spreadsheet | 2 MiB; `csv`, `xlsx` |
| Spreadsheet read as text | 40 columns, 200 rows, 200 characters per cell |
| Generated file | `csv`, `xlsx`, `pdf`; 40 columns, 2000 rows, 1000 characters per cell |

Generated files use the `chikara-ai` disk. The package defaults to `storage/app/private/chikara-ai` if the app does not define the disk. Only the user who generated a file can download it; another user's conversation or file returns 404.

### Submit an assistant message

| `POST /ai/messages` field | Type | Required | Effect |
| --- | --- | --- | --- |
| `message` | string | Yes, unless an attachment is supplied | Prompt text, trimmed before submission |
| `conversation` | UUID | No | Continues an owned conversation; omit it to start one |
| `attachments` | array of uploaded files | No | Images or spreadsheets, subject to the limits above |

The reply is streamed using Laravel AI's Agent User Interaction protocol. Deleting a conversation returns 204 and deletes its messages and stored conversation images.

See [assistant routes](reference.md#assistant-routes) and [assistant troubleshooting](troubleshooting.md#assistant-and-interface).

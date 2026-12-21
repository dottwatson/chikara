# Assistant

The assistant is a side panel in the authenticated layout. It is off by default.

## Turn it on

In `.env`:

```env
CHIKARA_AI_ENABLED=true
CHIKARA_AI_PROVIDER=deepseek
CHIKARA_AI_MODEL=
CHIKARA_AI_PROFILE=
CHIKARA_AI_PERMISSION=
DEEPSEEK_API_KEY=...
```

Then `php artisan config:clear` if config is cached.

| Condition | Result |
| --- | --- |
| `ai.enabled` false | No button. `chikara.ai.*` routes absent (404) |
| on, `ai.permission` empty | Every authenticated user |
| on, permission set | Only users with the ability, or panel superadmin |
| on, permission set, user without the ability | Button hidden, routes 403 |

`Chikara::aiEnabled()`, `aiPermission()`, and `aiAllowed()` read these conditions. `aiAllowed()` asks `Access`. `AuthorizeAssistant` asks `Allowable::allowAny()`.

## Configuration

Key detail: [Configuration](02-configuration.md#assistant).

The provider is a name from `config/ai.php` (Laravel AI). Publish and configure that file according to Laravel AI. An empty model uses the provider’s default text model.

Generated files live on the `chikara-ai` disk. If the application does not define it, the package uses `storage/app/private/chikara-ai`.

## Profile

Without `ai.profile`, the default profile uses `ai.instructions` as the system prompt, with no skills and no extra tools. The package still injects the file-generation tool.

For your own profile:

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

```php
// config/chikara.php
'ai' => [
    // ...
    'profile' => App\Ai\PanelProfile::class,
],
```

| Method | Content |
| --- | --- |
| `instructions()` | System prompt of every conversation |
| `skills()` | Skill directories, Skill instances, or closures that return them |
| `tools()` | Extra tools, besides the package file tool |

A class that does not implement `Profile` throws when used.

With a profile set, `ai.instructions` is not read.

## What the operator can do

- open and close conversations;
- send messages (limit 30 requests / minute);
- attach images and spreadsheets (spreadsheets arrive as text tables);
- ask for a CSV, Excel, or PDF file.

Limits:

| Limit | Value |
| --- | --- |
| Message length | 8000 characters |
| Attachments per message | 4 |
| Image size | 4 MiB (`jpg`, `jpeg`, `png`, `gif`, `webp`) |
| Spreadsheet size | 2 MiB (`csv`, `xlsx`) |
| Spreadsheet read | 40 columns, 200 rows, 200 characters per cell |
| Generated file | `csv`, `xlsx`, `pdf`; 40 columns, 2000 rows, 1000 characters per cell |

Download is on `chikara.ai.files.download`, only for the user who generated the file.

The default profile is instructed not to read and not to change application records. If your profile must do that, add tools in `tools()` and describe them in `instructions()`.

A blank message is accepted when attachments are present.

## Routes

Registered only when the assistant is on, in the authenticated group:

| Name | Use |
| --- | --- |
| `chikara.ai.conversations.index` | Conversation list |
| `chikara.ai.conversations.show` | One conversation |
| `chikara.ai.conversations.destroy` | Delete |
| `chikara.ai.messages.store` | Send a message |
| `chikara.ai.files.download` | Download a generated file |

Another user’s conversation or file answers 404.

## Scenarios

### Assistant for every signed-in operator

Set `CHIKARA_AI_ENABLED=true` and the provider key. Leave `ai.permission` empty.

### Assistant only for support staff

Set `ai.permission` to `use_assistant`, register that ability, and assign it. Panel superadmin still enters.

### Profile that may look up records

Implement `Profile`, add a tool that queries your models, and say in `instructions()` when to call it. The default profile will not do this for you.

## QA

**The button is missing.**  
`CHIKARA_AI_ENABLED` must be a true boolean (`true`, `1`, `on`, `yes`). Check `ai.permission` and config cache.

**Replies fail immediately.**  
The provider key is missing, or `config/ai.php` is not published/configured.

**403 on the assistant.**  
Permission configured and user without the ability. Panel superadmin passes.

**File download is 404.**  
The file belongs to another user, or the UUID does not exist.

**I set the profile and the config instructions do not change.**  
With `ai.profile` set, only the profile’s `instructions()` counts.

**A spreadsheet is rejected.**  
Check size (2 MiB), type (`csv` or `xlsx`), and the four-file cap.

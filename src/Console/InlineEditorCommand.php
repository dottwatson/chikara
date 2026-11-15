<?php

namespace Chikara\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class InlineEditorCommand extends Command
{
    protected $signature = 'chikara:inline-editor {name : Nome della classe, per esempio NotesEditor}';

    protected $description = 'Crea un inline editor e la sua view';

    public function handle(): int
    {
        $name = Str::studly(class_basename((string) $this->argument('name')));

        if (! preg_match('/^[A-Z][A-Za-z0-9_]*$/', $name)) {
            $this->components->error('Il nome deve essere un nome di classe PHP.');

            return self::FAILURE;
        }

        $view = Str::kebab($name);
        $classPath = app_path('DataTables/InlineEditor/'.$name.'.php');
        $viewPath = resource_path('views/chikara/inline-editor/'.$view.'.blade.php');

        if (File::exists($classPath)) {
            $this->components->error("{$name} esiste già.");

            return self::FAILURE;
        }

        if (File::exists($viewPath)) {
            $this->components->error("La view [{$view}] esiste già.");

            return self::FAILURE;
        }

        File::ensureDirectoryExists(dirname($classPath));
        File::ensureDirectoryExists(dirname($viewPath));
        File::put($classPath, $this->stub($name, $view));
        File::put($viewPath, $this->viewStub());
        $this->components->info("Inline editor [app/DataTables/InlineEditor/{$name}.php] creato.");
        $this->components->info("View [resources/views/chikara/inline-editor/{$view}.blade.php] creata.");

        return self::SUCCESS;
    }

    private function viewStub(): string
    {
        return <<<'BLADE'
<textarea class="form-control" rows="8" data-chikara-editor-input></textarea>
BLADE;
    }

    private function stub(string $name, string $view): string
    {
        return <<<PHP
<?php

namespace App\DataTables\InlineEditor;

use Chikara\DataTables\InlineEditor;
use Illuminate\Database\Eloquent\Model;

class {$name} extends InlineEditor
{
    public function __construct(string \$name, string \$label)
    {
        parent::__construct(\$name, \$label);

        \$this->modal();
    }

    public function render(mixed \$value): string
    {
        return view('chikara.inline-editor.{$view}', [
            'name' => \$this->name,
            'label' => \$this->label,
            'value' => \$value,
        ])->render();
    }

    public function validate(): array
    {
        return ['nullable', 'string'];
    }

    public function save(Model \$model, mixed \$value): void
    {
        \$model->update([
            \$this->name => \$value,
        ]);
    }
}

PHP;
    }
}

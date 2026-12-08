<?php

namespace Chikara\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Artisan command chikara:inline-editor.
 *
 * Creates app/DataTables/InlineEditor/{Name}.php and resources/views/chikara/inline-
 * editor/{name}.blade.php. The class extends InlineEditor, opens a modal, renders the view,
 * validates a nullable string, and updates the column named by the editor. The command refuses a
 * name that is not a PHP class name and refuses to overwrite an existing class or view.
 */
class InlineEditorCommand extends Command
{
    protected $signature = 'chikara:inline-editor {name : Nome della classe, per esempio NotesEditor}';

    protected $description = 'Crea un inline editor e la sua view';

    /**
     * Create the editor class and its Blade view.
     *
     * @return int Command::SUCCESS, or Command::FAILURE when the name is invalid or a file already exists.
     */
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

    /**
     * Return the starter textarea view.
     *
     * @return string A textarea marked data-chikara-editor-input.
     */
    private function viewStub(): string
    {
        return <<<'BLADE'
<textarea class="form-control" rows="8" data-chikara-editor-input></textarea>
BLADE;
    }

    /**
     * Return the starter editor class.
     *
     * @param  string  $name  Studly class name written into the file.
     * @param  string  $view  Kebab view name used by the render() method.
     * @return string The PHP source.
     */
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

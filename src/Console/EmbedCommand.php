<?php

namespace Chikara\Console;

use Chikara\DataTables\DatatablesAdapter;
use Chikara\Embed\Form;
use Chikara\Embed\Listing;
use Chikara\Entities\EntitiesDescriptor;
use Chikara\Entities\Filters;
use Chikara\EntityDefinition;
use Chikara\EntityIndex;
use Chikara\Http\Entities\Screens;
use Composer\Autoload\ClassLoader;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use ReflectionClass;
use Symfony\Component\Console\Input\StreamableInputInterface;

/**
 * Artisan command chikara:embed.
 *
 * Creates one list or form embed class beside the screen definition. The folder comes from that
 * definition's namespace. A list embed extends EntityIndex and returns Chikara\Embed\Listing. A form
 * embed returns Chikara\Embed\Form::create(). The command asks for a missing slug, type, or name
 * when the terminal is interactive. It refuses an unknown slug, a type other than list or form, a
 * name that is not a PHP class name, a screen without an EntityDefinition, and an existing file.
 */
class EmbedCommand extends Command
{
    protected $signature = 'chikara:embed {slug?} {type?} {name?}';

    protected $description = 'Create a list or form embed for a screen';

    /**
     * Ask for any missing argument and write one embed class.
     *
     * @return int Command::SUCCESS, or Command::FAILURE when the arguments, the screen, or the file are refused.
     */
    public function handle(): int
    {
        $slug = $this->value('slug');
        $type = $this->value('type');
        $name = $this->value('name');

        if ($slug === null) {
            $slug = $this->askSlug();

            if ($slug === null) {
                return self::FAILURE;
            }
        }

        $screen = Screens::find($slug);

        if ($screen === null) {
            $this->components->error("Unknown screen [{$slug}].");

            return self::FAILURE;
        }

        if ($type === null) {
            $type = $this->askType();

            if ($type === null) {
                return self::FAILURE;
            }
        }

        $type = strtolower($type);

        if (! in_array($type, ['list', 'form'], true)) {
            $this->components->error('The type must be list or form.');

            return self::FAILURE;
        }

        if ($name === null) {
            $name = $this->askName();

            if ($name === null) {
                return self::FAILURE;
            }
        }

        $name = Str::studly(class_basename($name));

        if (! $this->className($name)) {
            $this->components->error('The name must be a PHP class name.');

            return self::FAILURE;
        }

        $definition = $screen::definition();

        if ($definition === null) {
            $this->components->error("The screen [{$slug}] has no definition.");

            return self::FAILURE;
        }

        if (! is_string($definition) || ! is_a($definition, EntityDefinition::class, true)) {
            $this->components->error("The screen [{$slug}] definition is not an entity definition.");

            return self::FAILURE;
        }

        $namespace = (new ReflectionClass($definition))->getNamespaceName();

        if ($namespace === '') {
            $this->components->error("The definition [{$definition}] has no namespace.");

            return self::FAILURE;
        }

        $directory = $this->namespaceDirectory($namespace);

        if ($directory === null) {
            $this->components->error("The definition [{$definition}] is outside the application.");

            return self::FAILURE;
        }

        $segment = $type === 'list' ? 'List' : 'Form';
        $path = $directory.'/Embed/'.$segment.'/'.$name.'.php';

        if (File::exists($path)) {
            $this->components->error("{$name} already exists.");

            return self::FAILURE;
        }

        File::ensureDirectoryExists(dirname($path));
        File::put($path, $type === 'list'
            ? $this->listStub($namespace, $definition, $name)
            : $this->formStub($namespace, $definition, $name));
        $this->components->info('Embed ['.$this->displayPath($path).'] created.');

        return self::SUCCESS;
    }

    /**
     * Choose a screen slug from the entity directory.
     *
     * @return string|null The chosen slug, or null when the terminal is not interactive or there are no screens.
     */
    private function askSlug(): ?string
    {
        if (! $this->canAsk()) {
            $this->components->error('The slug is required.');

            return null;
        }

        $slugs = array_keys(app(EntitiesDescriptor::class)->all());

        if ($slugs === []) {
            $this->components->error('There are no screens.');

            return null;
        }

        $slug = $this->choice('Screen', $slugs);

        return is_string($slug) && $slug !== '' ? $slug : null;
    }

    /**
     * Choose list or form.
     *
     * @return string|null The chosen type, or null when the terminal is not interactive.
     */
    private function askType(): ?string
    {
        if (! $this->canAsk()) {
            $this->components->error('The type is required.');

            return null;
        }

        $type = $this->choice('Type', ['list', 'form']);

        return is_string($type) && $type !== '' ? $type : null;
    }

    /**
     * Ask for the embed class name.
     *
     * @return string|null The entered name, or null when the terminal is not interactive or the answer is empty.
     */
    private function askName(): ?string
    {
        if (! $this->canAsk()) {
            $this->components->error('The name is required.');

            return null;
        }

        $name = trim((string) $this->ask('Class name'));

        if ($name === '') {
            $this->components->error('The name must be a PHP class name.');

            return null;
        }

        return $name;
    }

    /**
     * Report whether the command can ask the user a question.
     *
     * A missing terminal, or --no-interaction, is a refusal when an argument was not passed.
     *
     * @return bool True when input is interactive and standard input is a terminal.
     */
    private function canAsk(): bool
    {
        if (! $this->input->isInteractive()) {
            return false;
        }

        $stream = defined('STDIN') ? STDIN : null;

        if ($this->input instanceof StreamableInputInterface) {
            $given = $this->input->getStream();

            if (is_resource($given)) {
                $stream = $given;
            }
        }

        return is_resource($stream) && stream_isatty($stream);
    }

    /**
     * Return one argument when it was passed as a non-empty string.
     *
     * @param  string  $argument  Signature argument: slug, type, or name.
     * @return string|null The trimmed argument, or null when it was omitted or blank.
     */
    private function value(string $argument): ?string
    {
        $value = $this->argument($argument);

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * Report whether the studly name can be a PHP class name.
     *
     * @param  string  $name  Studly name already passed through Str::studly().
     * @return bool True when it matches the inline-editor class-name pattern.
     */
    private function className(string $name): bool
    {
        return preg_match('/^[A-Z][A-Za-z0-9_]*$/', $name) === 1;
    }

    /**
     * Map a definition namespace to the directory that contains that class.
     *
     * The longest Composer PSR-4 prefix wins. When none matches, the application namespace is
     * mapped onto app_path(). The screen slug is not used.
     *
     * @param  string  $namespace  Namespace of the definition class, without a leading or trailing slash.
     * @return string|null Absolute directory, or null when the namespace is outside the application.
     */
    private function namespaceDirectory(string $namespace): ?string
    {
        $normalized = trim($namespace, '\\').'\\';
        $match = '';
        $base = null;

        foreach ($this->loaders() as $loader) {
            foreach ($loader->getPrefixesPsr4() as $prefix => $directories) {
                if ($directories === [] || ! str_starts_with($normalized, $prefix)) {
                    continue;
                }

                if (strlen($prefix) <= strlen($match)) {
                    continue;
                }

                $match = $prefix;
                $base = $directories[0];
            }
        }

        if (is_string($base) && $match !== '') {
            return $this->joinNamespace($base, trim(substr($normalized, strlen($match)), '\\'));
        }

        $root = trim(app()->getNamespace(), '\\').'\\';

        if (! str_starts_with($normalized, $root)) {
            return null;
        }

        return $this->joinNamespace(app_path(), trim(substr($normalized, strlen($root)), '\\'));
    }

    /**
     * Join a PSR-4 base directory and the remainder of a namespace.
     *
     * @param  string  $base  Prefix directory. A relative path is resolved from the application base path.
     * @param  string  $relative  Namespace remainder, using backslashes. Empty when the namespace is the prefix itself.
     * @return string Absolute or base-relative directory using forward slashes.
     */
    private function joinNamespace(string $base, string $relative): string
    {
        $base = str_replace('\\', '/', $base);

        if (! str_starts_with($base, '/')) {
            $base = base_path($base);
        }

        $base = rtrim($base, '/');

        if ($relative === '') {
            return $base;
        }

        return $base.'/'.str_replace('\\', '/', $relative);
    }

    /**
     * Return every Composer class loader registered with SPL.
     *
     * @return list<ClassLoader>
     */
    private function loaders(): array
    {
        $loaders = [];

        foreach (spl_autoload_functions() ?: [] as $autoloader) {
            if (is_array($autoloader) && ($autoloader[0] ?? null) instanceof ClassLoader) {
                $loaders[] = $autoloader[0];
            }
        }

        return $loaders;
    }

    /**
     * Return the list embed source.
     *
     * scheme() and order() are typed with Chikara\Entities\Listing. listing() returns
     * Chikara\Embed\Listing, imported as Listing. The definition import is aliased when its short
     * name is already used by the stub.
     *
     * @param  string  $namespace  Namespace of the definition class.
     * @param  class-string<EntityDefinition>  $definition  Definition class written into Listing::of().
     * @param  string  $name  Studly class name.
     * @return string PHP source.
     */
    private function listStub(string $namespace, string $definition, string $name): string
    {
        $imports = [
            'DatatablesAdapter' => DatatablesAdapter::class,
            'Listing' => Listing::class,
            'Filters' => Filters::class,
            'EntityIndex' => EntityIndex::class,
            'Builder' => Builder::class,
        ];
        $definitionAlias = $this->freeAlias(class_basename($definition), [...array_keys($imports), $name]);
        $imports[$definitionAlias] = $definition;
        $listing = $this->reference('Listing', $imports, $name);
        $adapter = $this->reference('DatatablesAdapter', $imports, $name);
        $filters = $this->reference('Filters', $imports, $name);
        $parent = $this->reference('EntityIndex', $imports, $name);
        $builder = $this->reference('Builder', $imports, $name);
        $uses = $this->useBlock($imports, $name);

        return <<<PHP
<?php

namespace {$namespace}\\Embed\\List;

{$uses}

class {$name} extends {$parent}
{
    public function scheme(\\Chikara\\Entities\\Listing \$list): void
    {
    }

    public function order(\\Chikara\\Entities\\Listing \$list): void
    {
    }

    public function filters({$filters} \$filters): void
    {
    }

    public function query({$builder} \$query): void
    {
    }

    public static function listing(): {$listing}
    {
        return {$listing}::of({$definitionAlias}::class)
            ->context(self::class)
            ->adapter({$adapter}::class);
    }
}

PHP;
    }

    /**
     * Return the form embed source.
     *
     * The class does not extend EntityIndex. form() returns Chikara\Embed\Form::create() so the
     * developer can change the operation later. The definition import is aliased when its short
     * name is already used by the stub.
     *
     * @param  string  $namespace  Namespace of the definition class.
     * @param  class-string<EntityDefinition>  $definition  Definition class written into Form::create().
     * @param  string  $name  Studly class name.
     * @return string PHP source.
     */
    private function formStub(string $namespace, string $definition, string $name): string
    {
        $imports = [
            'Form' => Form::class,
        ];
        $definitionAlias = $this->freeAlias(class_basename($definition), [...array_keys($imports), $name]);
        $imports[$definitionAlias] = $definition;
        $form = $this->reference('Form', $imports, $name);
        $uses = $this->useBlock($imports, $name);

        return <<<PHP
<?php

namespace {$namespace}\\Embed\\Form;

{$uses}

class {$name}
{
    public static function form(): {$form}
    {
        return {$form}::create({$definitionAlias}::class);
    }
}

PHP;
    }

    /**
     * Choose an import alias that does not collide with the stub.
     *
     * @param  string  $short  Basename of the definition class.
     * @param  list<string>  $taken  Aliases and the generated class name.
     * @return string The short name, or a suffixed alias when that name is taken.
     */
    private function freeAlias(string $short, array $taken): string
    {
        if (! in_array($short, $taken, true)) {
            return $short;
        }

        foreach ([$short.'Definition', $short.'Entity', $short.'Screen'] as $candidate) {
            if (! in_array($candidate, $taken, true)) {
                return $candidate;
            }
        }

        $suffix = 2;

        while (in_array($short.$suffix, $taken, true)) {
            $suffix++;
        }

        return $short.$suffix;
    }

    /**
     * Return the name used for a class inside the stub.
     *
     * @param  string  $alias  Import alias.
     * @param  array<string, class-string>  $imports  Alias to class name.
     * @param  string  $className  Generated class name. The same alias is written as a fully qualified name.
     * @return string The alias, or a leading-slash class name when the alias is the class itself.
     */
    private function reference(string $alias, array $imports, string $className): string
    {
        if ($alias === $className) {
            return '\\'.$imports[$alias];
        }

        return $alias;
    }

    /**
     * Build the sorted use block, omitting an alias that is the generated class name.
     *
     * @param  array<string, class-string>  $imports  Alias to class name.
     * @param  string  $className  Generated class name.
     * @return string Use statements separated by newlines, without a trailing blank line.
     */
    private function useBlock(array $imports, string $className): string
    {
        $lines = [];

        foreach ($imports as $alias => $class) {
            if ($alias === $className) {
                continue;
            }

            $lines[] = $alias === class_basename($class)
                ? "use {$class};"
                : "use {$class} as {$alias};";
        }

        sort($lines);

        return implode("\n", $lines);
    }

    /**
     * Show a path relative to the application when it lives there.
     *
     * @param  string  $path  Absolute path of the written file.
     * @return string Path with forward slashes.
     */
    private function displayPath(string $path): string
    {
        $normalized = str_replace('\\', '/', $path);
        $base = rtrim(str_replace('\\', '/', base_path()), '/').'/';

        if (str_starts_with($normalized, $base)) {
            return substr($normalized, strlen($base));
        }

        return $normalized;
    }
}

<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Commands;

use Closure;
use Illuminate\Console\Command;
use LaraDumps\LaraDumps\Lens\{Lens, LensPluginCatalog, LensPlugins};
use LaraDumps\LaraDumps\Lens\LensPlugin;
use LaraDumps\LaraDumpsCore\Actions\Config;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Process\Process;

use function Laravel\Prompts\multiselect;

#[AsCommand(
    name: 'lens:install',
    description: 'Configure official and third-party Lens plugins in laradumps.yaml',
    hidden: false
)]
class LensInstallCommand extends Command
{
    /** @var list<array{id: string, label: string, description: string, package: string, detects: list<string>}> */
    public const array THIRD_PARTY_CATALOG = [];

    /** @var null|list<array{id: string, label: string, description: string, package: string, detects: list<string>}> */
    private static ?array $catalogOverride = null;

    /** @var null|Closure(string): int */
    private static ?Closure $composerRunner = null;

    protected $signature = 'lens:install
        {--plugins= : Comma-separated plugin ids to enable}
        {--list : List available plugins}
        {--json : Output plugin catalog as JSON}';

    /**
     * @api
     *
     * @param  null|list<array{id: string, label: string, description: string, package: string, detects: list<string>}>  $catalog
     */
    public static function catalogUsing(?array $catalog): void
    {
        self::$catalogOverride = $catalog;
    }

    /**
     * @api
     *
     * @param  null|Closure(string): int  $runner
     */
    public static function composerUsing(?Closure $runner): void
    {
        self::$composerRunner = $runner;
    }

    public function handle(): int
    {
        $entries = LensPluginCatalog::merge(self::$catalogOverride ?? self::THIRD_PARTY_CATALOG);

        if ((bool) $this->option('list')) {
            return $this->renderList($entries);
        }

        if (! Config::exists()) {
            $this->components->error('laradumps.yaml not found. Run php artisan ds:init first.');

            return self::FAILURE;
        }

        $selected = $this->resolveSelection($entries);
        $this->applySelection($entries, $selected);

        return self::SUCCESS;
    }

    /** @param list<array{id: string, label: string, description: string, official: bool, package: ?string, detects: list<string>, installed: bool, enabled: bool, active: bool, compatible: bool, config_key: string, notice: ?string}> $entries */
    private function renderList(array $entries): int
    {
        if ((bool) $this->option('json')) {
            $this->line((string) json_encode([
                'api_version' => Lens::API_VERSION,
                'plugins' => $entries,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($entries as $entry) {
            $rows[] = [
                $entry['id'],
                $entry['label'],
                $entry['installed'] ? 'installed' : 'not installed',
                $entry['enabled'] ? 'enabled' : 'disabled',
                $entry['config_key'],
            ];
        }

        $this->table(['ID', 'Plugin', 'Package', 'Status', 'Config'], $rows);

        return self::SUCCESS;
    }

    /**
     * @param  list<array{id: string, label: string, description: string, official: bool, package: ?string, detects: list<string>, installed: bool, enabled: bool, active: bool, compatible: bool, config_key: string, notice: ?string}>  $entries
     * @return list<string>
     */
    private function resolveSelection(array $entries): array
    {
        $raw = $this->option('plugins');
        if (is_string($raw)) {
            return $this->parsePluginsOption($raw);
        }

        $defaults = $this->defaultSelectedIds($entries);
        if ((bool) $this->option('no-interaction') || ! $this->input->isInteractive()) {
            return $defaults;
        }

        return $this->promptSelection($entries, $defaults);
    }

    /** @return list<string> */
    private function parsePluginsOption(string $raw): array
    {
        $ids = [];
        foreach (explode(',', $raw) as $part) {
            $trimmed = strtolower(trim($part));
            if ($trimmed !== '') {
                $ids[] = $trimmed;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  list<array{id: string, label: string, description: string, official: bool, package: ?string, detects: list<string>, installed: bool, enabled: bool, active: bool, compatible: bool, config_key: string, notice: ?string}>  $entries
     * @return list<string>
     */
    private function defaultSelectedIds(array $entries): array
    {
        $ids = [];
        foreach ($entries as $entry) {
            if ($entry['official'] ? $entry['enabled'] : $entry['installed']) {
                $ids[] = $entry['id'];
            }
        }

        return $ids;
    }

    /**
     * @param  list<array{id: string, label: string, description: string, official: bool, package: ?string, detects: list<string>, installed: bool, enabled: bool, active: bool, compatible: bool, config_key: string, notice: ?string}>  $entries
     * @param  list<string>  $defaults
     * @return list<string>
     */
    private function promptSelection(array $entries, array $defaults): array
    {
        $options = [];
        foreach ($entries as $entry) {
            $suffix = $entry['official'] ? 'official' : ($entry['installed'] ? 'installed' : 'composer --dev');
            $options[$entry['id']] = $entry['label'].' ('.$suffix.')';
        }

        $chosen = multiselect(
            label: 'Select Lens plugins to enable',
            options: $options,
            default: $defaults,
        );

        $ids = [];
        foreach ($chosen as $id) {
            $ids[] = (string) $id;
        }

        return $ids;
    }

    /**
     * @param  list<array{id: string, label: string, description: string, official: bool, package: ?string, detects: list<string>, installed: bool, enabled: bool, active: bool, compatible: bool, config_key: string, notice: ?string}>  $entries
     * @param  list<string>  $selected
     */
    private function applySelection(array $entries, array $selected): void
    {
        foreach ($entries as $entry) {
            $wanted = in_array($entry['id'], $selected, true);

            if ($wanted && ! $entry['installed'] && is_string($entry['package']) && $entry['package'] !== '') {
                $this->maybeInstallPackage($entry['package']);
            }

            if ($entry['official'] || LensPlugins::get($entry['id']) instanceof LensPlugin) {
                LensPlugins::setEnabled($entry['id'], $wanted);
            }
        }

        $this->components->info('Lens plugins updated in laradumps.yaml.');
    }

    private function maybeInstallPackage(string $package): void
    {
        if (! $this->input->isInteractive() || (bool) $this->option('no-interaction')) {
            $this->components->warn("Skipped installing {$package}: composer require --dev requires confirmation.");

            return;
        }

        if (! $this->confirm("Install {$package} with composer require --dev? This modifies composer.json and composer.lock.", false)) {
            return;
        }

        $code = self::$composerRunner instanceof Closure
            ? (self::$composerRunner)($package)
            : $this->runComposerRequire($package);

        if ($code === 0) {
            $this->components->info("Installed {$package}.");

            return;
        }

        $this->components->error("composer require --dev {$package} exited with code {$code}.");
    }

    private function runComposerRequire(string $package): int
    {
        $process = new Process(['composer', 'require', '--dev', $package], base_path());
        $process->setTimeout(null);

        return $process->run(function (string $type, string $buffer): void {
            $this->output->write($buffer);
        });
    }
}

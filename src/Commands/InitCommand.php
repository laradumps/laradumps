<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Commands;

use Illuminate\Console\Command;
use LaraDumps\LaraDumps\Actions\{AppendLaradumpsYamlToGitignore, DefaultConfig};
use LaraDumps\LaraDumpsCore\Actions\Config;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Yaml\Yaml;

#[AsCommand(
    name: 'ds:init',
    description: 'Generate the "laradumps.yaml" file in the base path of the application',
    hidden: false
)]
class InitCommand extends Command
{
    protected $signature = 'ds:init {pwd?}';

    public function handle(): void
    {
        $pwd = $this->argument('pwd') ?? $_ENV['IGNITION_LOCAL_SITES_PATH'] ?? base_path();
        $pwd = rtrim(is_string($pwd) ? $pwd : base_path(), DIRECTORY_SEPARATOR);

        if (Config::exists()) {
            ds('Welcome back to the LaraDumps!');

            $this->components->info('laradumps.yaml has already been published');

            return;
        }

        $publish = Config::publish(
            pwd: $pwd.DIRECTORY_SEPARATOR,
            filepath: Config::baseConfigPath()
        );

        if (! $publish) {
            $this->components->error('Failed to publish the laradumps.yaml file. Please check your permissions or the provided path.');

            return;
        }

        $newYaml = appBasePath().'laradumps.yaml';

        $mergedYaml = DefaultConfig::toArray();

        if (isset($mergedYaml['project']) && is_array($mergedYaml['project'])) {
            $mergedYaml['project'] = [...$mergedYaml['project'], ...Config::detectedProject(), 'path' => $pwd.DIRECTORY_SEPARATOR];
        }

        $yaml = Yaml::dump($mergedYaml, 5, 2, Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE);
        file_put_contents($newYaml, $yaml);

        ds('Welcome to the LaraDumps!');

        $this->components->info('The <comment>laradumps.yaml</comment> configuration file was published at <comment>'.$newYaml.'</comment>');

        if (AppendLaradumpsYamlToGitignore::handle()) {
            $this->components->info('<comment>laradumps.yaml</comment> was added to <comment>.gitignore</comment>');
        }

        $this->components->info('Check out our documentation at <comment>https://laradumps.dev/</comment>');
        $this->offerLensInstall();
    }

    private function offerLensInstall(): void
    {
        if (! $this->getLaravel()->runningUnitTests() && $this->input->isInteractive() && ! (bool) $this->option('no-interaction') && function_exists('stream_isatty') && @stream_isatty(STDIN)) {
            if ($this->confirm('Configure Lens plugins now (php artisan lens:install)?', true)) {
                $this->call('lens:install');
            }

            return;
        }

        $this->components->info('Run <comment>php artisan lens:install</comment> to configure Lens plugins.');
    }
}

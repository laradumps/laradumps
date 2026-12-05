<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Actions;

final class AppendLaradumpsYamlToGitignore
{
    public static function handle(): bool
    {
        if (! file_exists('.gitignore')) {
            return false;
        }

        $content = (string) file_get_contents('.gitignore');

        // Whole lines only: `laradumps.yaml.bak` (added by the v2 migration) must not count as `laradumps.yaml`.
        $rawLines = preg_split('/\R/', $content);
        $lines = array_map(trim(...), is_array($rawLines) ? $rawLines : []);
        if (array_intersect(['laradumps.yaml', '/laradumps.yaml'], $lines) !== []) {
            return false;
        }

        $prefix = $content === '' || str_ends_with($content, "\n") ? '' : PHP_EOL;
        file_put_contents('.gitignore', $prefix.'laradumps.yaml'.PHP_EOL, FILE_APPEND);

        return true;
    }
}

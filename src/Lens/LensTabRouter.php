<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

final class LensTabRouter
{
    /**
     * @param  array<string, mixed>  $record
     * @param  array{browser?: string, url?: ?string, referer?: ?string, location?: ?string, navigation?: bool, gone?: list<string>}  $tab
     */
    public static function store(array $record, ?string $page, string $browser, array $tab): void
    {
        if ($page !== null) {
            self::storeOnPage($record, $page, $browser, $tab);

            return;
        }

        if (($tab['navigation'] ?? false) && ($record['kind'] ?? null) === 'redirect') {
            self::hold($record, $browser, $tab);

            return;
        }

        $owner = LensTabs::pageFor($browser, $tab['referer'] ?? null, $tab['gone'] ?? []);
        if ($owner !== null) {
            self::append($owner, $record);
        }
    }

    /**
     * @param  array<string, mixed>  $record
     * @param  array{browser?: string, url?: ?string, referer?: ?string, location?: ?string, navigation?: bool, gone?: list<string>}  $tab
     */
    private static function storeOnPage(array $record, string $page, string $browser, array $tab): void
    {
        if (($record['kind'] ?? null) === 'page') {
            $landed = $record['started_at'] ?? null;
            LensTabs::rememberPage($browser, $page, $tab['url'] ?? null, is_numeric($landed) ? (float) $landed : microtime(true));
        } else {
            LensTabs::rememberPage($browser, $page, $tab['referer'] ?? null);
        }

        self::append($page, $record);
    }

    /**
     * @param  array<string, mixed>  $record
     * @param  array{browser?: string, url?: ?string, referer?: ?string, location?: ?string, navigation?: bool, gone?: list<string>}  $tab
     */
    private static function hold(array $record, string $browser, array $tab): void
    {
        $from = $tab['url'] ?? null;
        $to = $tab['location'] ?? null;
        if ($from === null || $to === null) {
            return;
        }

        $line = LensStore::encode($record);
        $at = $record['started_at'] ?? null;
        if ($line !== null) {
            LensTabs::holdRedirect($browser, ['from' => $from, 'to' => $to, 'referer' => $tab['referer'] ?? null, 'at' => is_numeric($at) ? (float) $at : microtime(true)], $line);
        }
    }

    /** @param  array<string, mixed>  $record */
    private static function append(string $page, array $record): void
    {
        $record['cold'] = LensBaselines::observe($record);
        LensStore::append(page: $page, record: $record);
    }
}

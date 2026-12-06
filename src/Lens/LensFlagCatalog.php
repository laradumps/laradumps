<?php

declare(strict_types=1);

namespace LaraDumps\LaraDumps\Lens;

use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

final class LensFlagCatalog
{
    /** @return list<array{name: string, label: string, source: string, stored_active: bool|null}> */
    public static function build(): array
    {
        [$defined, $stored] = self::collectStoreFlags();
        $storedActive = self::collectDatabaseFlags($stored);

        return self::formatRows($defined, $stored, $storedActive);
    }

    /** @return array{0: array<string, bool>, 1: array<string, bool>} */
    private static function collectStoreFlags(): array
    {
        $defined = [];
        $stored = [];

        try {
            $store = Feature::store();
            $defined = self::stringSet($store, 'defined');
            $stored = self::stringSet($store, 'stored');
        } catch (\Throwable) {
        }

        return [$defined, $stored];
    }

    /** @return array<string, bool> */
    private static function stringSet(object $store, string $method): array
    {
        if (! method_exists($store, $method)) {
            return [];
        }

        $callback = [$store, $method];
        $values = is_callable($callback) ? (array) $callback() : [];
        $result = [];

        foreach ($values as $name) {
            if (is_string($name) && $name !== '') {
                $result[$name] = true;
            }
        }

        return $result;
    }

    /**
     * @param  array<string, bool>  $stored
     * @return array<string, bool|null>
     */
    private static function collectDatabaseFlags(array &$stored): array
    {
        $storedActive = [];

        try {
            $rows = self::queryDatabaseRows();
            foreach ($rows as $row) {
                self::accumulateDatabaseRow($row, $stored, $storedActive);
            }
        } catch (\Throwable) {
        }

        return $storedActive;
    }

    /** @return iterable<int, \stdClass> */
    private static function queryDatabaseRows(): iterable
    {
        $table = config('pennant.stores.database.table', 'features');
        if (! is_string($table) || $table === '') {
            return [];
        }

        $connection = config('pennant.stores.database.connection');
        $query = is_string($connection) && $connection !== ''
            ? DB::connection($connection)->table($table)
            : DB::table($table);

        return $query->select(['name', 'value'])->limit(300)->get();
    }

    /**
     * @param  array<string, bool>  $stored
     * @param  array<string, bool|null>  $storedActive
     */
    private static function accumulateDatabaseRow(\stdClass $row, array &$stored, array &$storedActive): void
    {
        $name = is_string($row->name ?? null) ? $row->name : '';
        if ($name === '') {
            return;
        }

        $stored[$name] = true;
        $rawValue = $row->value ?? null;
        $decoded = is_string($rawValue) ? json_decode($rawValue, true) : $rawValue;
        if (is_bool($decoded)) {
            $storedActive[$name] = ($storedActive[$name] ?? false) || $decoded;
        }
    }

    /**
     * @param  array<string, bool>  $defined
     * @param  array<string, bool>  $stored
     * @param  array<string, bool|null>  $storedActive
     * @return list<array{name: string, label: string, source: string, stored_active: bool|null}>
     */
    private static function formatRows(array $defined, array $stored, array $storedActive): array
    {
        $allNames = array_unique([...array_keys($defined), ...array_keys($stored)]);
        sort($allNames);

        $out = [];
        foreach ($allNames as $name) {
            $inDef = isset($defined[$name]);
            $inDb = isset($stored[$name]);
            $label = str_contains($name, '\\') ? substr($name, (int) strrpos($name, '\\') + 1) : $name;
            $out[] = [
                'name' => $name,
                'label' => $label,
                'source' => $inDef && $inDb ? 'both' : ($inDb ? 'database' : 'defined'),
                'stored_active' => $storedActive[$name] ?? null,
            ];
        }

        return $out;
    }
}

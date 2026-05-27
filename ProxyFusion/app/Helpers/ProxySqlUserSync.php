<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Compare mysql_users vs runtime_mysql_users using the (username, frontend, backend) identity.
 *
 * Passwords are excluded because ProxySQL may hash them at runtime only.
 */
final class ProxySqlUserSync
{
    /** @var list<string> */
    public const COMPARE_COLUMNS = [
        'username',
        'active',
        'use_ssl',
        'default_hostgroup',
        'default_schema',
        'schema_locked',
        'transaction_persistent',
        'fast_forward',
        'frontend',
        'backend',
        'max_connections',
    ];

    /** @var list<string> */
    private const INT_COLUMNS = [
        'active',
        'use_ssl',
        'default_hostgroup',
        'schema_locked',
        'transaction_persistent',
        'fast_forward',
        'frontend',
        'backend',
        'max_connections',
    ];

    public static function selectSql(string $table): string
    {
        return sprintf(
            'SELECT %s FROM %s ORDER BY username ASC, frontend ASC, backend ASC',
            implode(', ', self::COMPARE_COLUMNS),
            $table
        );
    }

    public static function compositeKey(array $row): string
    {
        return sprintf(
            '%s:%d:%d',
            (string) ($row['username'] ?? ''),
            (int) ($row['frontend'] ?? 0),
            (int) ($row['backend'] ?? 0)
        );
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<string, array<string, mixed>>
     */
    public static function indexByCompositeKey(array $rows): array
    {
        $indexed = [];
        foreach ($rows as $row) {
            $indexed[self::compositeKey($row)] = self::normalizeCompareRow($row);
        }

        return $indexed;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return list<string>
     */
    public static function duplicateCompositeKeys(array $rows): array
    {
        $counts = [];
        foreach ($rows as $row) {
            $key = self::compositeKey($row);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        $duplicateKeys = [];
        foreach ($counts as $key => $count) {
            if ($count > 1) {
                $duplicateKeys[] = $key;
            }
        }

        sort($duplicateKeys, SORT_NATURAL);

        return $duplicateKeys;
    }

    /**
     * @param array<int, array<string, mixed>> $diskRows
     * @param array<int, array<string, mixed>> $runtimeRows
     * @return array{disk_count: int, runtime_count: int, synced: bool}
     */
    public static function compareDiskRuntime(array $diskRows, array $runtimeRows): array
    {
        $disk = self::indexByCompositeKey($diskRows);
        $runtime = self::indexByCompositeKey($runtimeRows);
        ksort($disk);
        ksort($runtime);

        $duplicateKeys = array_merge(
            self::duplicateCompositeKeys($diskRows),
            self::duplicateCompositeKeys($runtimeRows)
        );

        return [
            'disk_count' => count($diskRows),
            'runtime_count' => count($runtimeRows),
            'synced' => $disk === $runtime && $duplicateKeys === [],
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $diskRows
     * @param array<int, array<string, mixed>> $runtimeRows
     * @return array{
     *     disk_count: int,
     *     runtime_count: int,
     *     disk_entries: int,
     *     runtime_entries: int,
     *     duplicate_usernames: list<string>,
     *     extra_runtime_usernames: list<string>,
     *     missing_runtime_usernames: list<string>,
     *     drift_detected: bool,
     *     content_synced: bool
     * }
     */
    public static function diagnostics(array $diskRows, array $runtimeRows): array
    {
        $diskIndexed = self::indexByCompositeKey($diskRows);
        $runtimeIndexed = self::indexByCompositeKey($runtimeRows);

        $duplicateKeys = array_values(array_unique(array_merge(
            self::duplicateCompositeKeys($diskRows),
            self::duplicateCompositeKeys($runtimeRows)
        )));
        sort($duplicateKeys, SORT_NATURAL);

        $extraRuntime = array_diff_key($runtimeIndexed, $diskIndexed);
        $missingRuntime = array_diff_key($diskIndexed, $runtimeIndexed);

        $contentSynced = $diskIndexed === $runtimeIndexed && $duplicateKeys === [];

        return [
            'disk_count' => count($diskRows),
            'runtime_count' => count($runtimeRows),
            'disk_entries' => count($diskIndexed),
            'runtime_entries' => count($runtimeIndexed),
            'duplicate_usernames' => array_map([self::class, 'formatKey'], $duplicateKeys),
            'extra_runtime_usernames' => array_map([self::class, 'formatKey'], array_keys($extraRuntime)),
            'missing_runtime_usernames' => array_map([self::class, 'formatKey'], array_keys($missingRuntime)),
            'drift_detected' => !$contentSynced,
            'content_synced' => $contentSynced,
        ];
    }

    public static function formatKey(string $key): string
    {
        $parts = explode(':', $key, 3);
        if (count($parts) !== 3) {
            return $key;
        }

        return sprintf('%s (frontend=%s, backend=%s)', $parts[0], $parts[1], $parts[2]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function normalizeCompareRow(array $row): array
    {
        $normalized = [];
        foreach (self::COMPARE_COLUMNS as $column) {
            $value = $row[$column] ?? null;
            if (in_array($column, self::INT_COLUMNS, true)) {
                $normalized[$column] = (int) $value;
                continue;
            }

            $normalized[$column] = $value === null ? '' : (string) $value;
        }

        return $normalized;
    }
}

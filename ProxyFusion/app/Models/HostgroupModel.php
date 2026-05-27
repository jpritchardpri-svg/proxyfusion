<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\Database;
use InvalidArgumentException;
use RuntimeException;

/**
 * ProxySQL mysql_replication_hostgroups management.
 */
final class HostgroupModel
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return Database::fetchAll(
            'SELECT writer_hostgroup, reader_hostgroup, comment
             FROM mysql_replication_hostgroups
             ORDER BY writer_hostgroup ASC'
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $writerHostgroup): ?array
    {
        return Database::fetchOne(
            'SELECT writer_hostgroup, reader_hostgroup, comment
             FROM mysql_replication_hostgroups
             WHERE writer_hostgroup = :writer_hostgroup
             LIMIT 1',
            ['writer_hostgroup' => $writerHostgroup]
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): void
    {
        $normalized = $this->normalize($data);

        Database::execute(
            'INSERT INTO mysql_replication_hostgroups (writer_hostgroup, reader_hostgroup, comment)
             VALUES (:writer_hostgroup, :reader_hostgroup, :comment)',
            $normalized
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $writerHostgroup, array $data): void
    {
        if ($this->find($writerHostgroup) === null) {
            throw new RuntimeException('Replication hostgroup mapping not found.');
        }

        $normalized = $this->normalize($data, fixedWriter: $writerHostgroup);

        Database::execute(
            'UPDATE mysql_replication_hostgroups
             SET reader_hostgroup = :reader_hostgroup,
                 comment = :comment
             WHERE writer_hostgroup = :writer_hostgroup',
            $normalized
        );
    }

    public function delete(int $writerHostgroup): void
    {
        if ($this->find($writerHostgroup) === null) {
            throw new RuntimeException('Replication hostgroup mapping not found.');
        }

        Database::execute(
            'DELETE FROM mysql_replication_hostgroups WHERE writer_hostgroup = :writer_hostgroup',
            ['writer_hostgroup' => $writerHostgroup]
        );
    }

    /**
     * @return array<int, int>
     */
    public function hostgroupOptions(): array
    {
        $fromServers = (new ServerModel())->hostgroupOptions();
        $fromMappings = array_merge(
            Database::fetchAll('SELECT writer_hostgroup FROM mysql_replication_hostgroups'),
            Database::fetchAll('SELECT reader_hostgroup AS writer_hostgroup FROM mysql_replication_hostgroups')
        );

        $ids = $fromServers;
        foreach ($fromMappings as $row) {
            $ids[] = (int) ($row['writer_hostgroup'] ?? 0);
        }

        $ids = array_values(array_unique($ids));
        sort($ids, SORT_NUMERIC);

        return $ids === [] ? [0, 1, 2] : $ids;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function normalize(array $data, ?int $fixedWriter = null): array
    {
        $writer = $fixedWriter ?? (int) ($data['writer_hostgroup'] ?? -1);
        $reader = (int) ($data['reader_hostgroup'] ?? -1);

        if ($writer < 0) {
            throw new InvalidArgumentException('Writer hostgroup must be zero or greater.');
        }
        if ($reader < 0) {
            throw new InvalidArgumentException('Reader hostgroup must be zero or greater.');
        }

        return [
            'writer_hostgroup' => $writer,
            'reader_hostgroup' => $reader,
            'comment' => trim((string) ($data['comment'] ?? '')),
        ];
    }
}

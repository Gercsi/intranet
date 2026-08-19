<?php

declare(strict_types=1);

namespace Intranet\Core\Database;

use PDO;
use RuntimeException;

final class MigrationRunner
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $migrationPath,
        private readonly SqlStatementParser $parser = new SqlStatementParser(),
    ) {
    }

    /** @return list<string> */
    public function migrate(): array
    {
        $this->ensureRepository();
        $applied = $this->applied();
        $executed = [];

        foreach ($this->files() as $version => $path) {
            $checksum = hash_file('sha256', $path);
            if (isset($applied[$version])) {
                if (!hash_equals($applied[$version], $checksum)) {
                    throw new RuntimeException("Applied migration checksum mismatch: {$version}");
                }
                continue;
            }

            foreach ($this->parser->parse($this->section($path, 'Up')) as $statement) {
                $this->connection->pdo()->exec($statement);
            }
            $query = $this->connection->pdo()->prepare(
                'INSERT INTO schema_migrations (version, checksum, applied_at) VALUES (:version, :checksum, UTC_TIMESTAMP(6))',
            );
            $query->execute(['version' => $version, 'checksum' => $checksum]);
            $executed[] = $version;
        }

        return $executed;
    }

    public function down(): ?string
    {
        $this->ensureRepository();
        $row = $this->connection->pdo()->query('SELECT version FROM schema_migrations ORDER BY version DESC LIMIT 1')->fetch();
        if (!$row) {
            return null;
        }
        $version = (string) $row['version'];
        $files = $this->files();
        if (!isset($files[$version])) {
            throw new RuntimeException("Migration file not found: {$version}");
        }
        foreach ($this->parser->parse($this->section($files[$version], 'Down')) as $statement) {
            $this->connection->pdo()->exec($statement);
        }
        $query = $this->connection->pdo()->prepare('DELETE FROM schema_migrations WHERE version = :version');
        $query->execute(['version' => $version]);
        return $version;
    }

    /** @return array<string, array{applied: bool, checksum_valid: bool}> */
    public function status(): array
    {
        $this->ensureRepository();
        $applied = $this->applied();
        $status = [];
        foreach ($this->files() as $version => $path) {
            $status[$version] = [
                'applied' => isset($applied[$version]),
                'checksum_valid' => !isset($applied[$version]) || hash_equals($applied[$version], hash_file('sha256', $path)),
            ];
        }
        return $status;
    }

    private function ensureRepository(): void
    {
        $this->connection->pdo()->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations ('
            . 'version VARCHAR(190) PRIMARY KEY, checksum CHAR(64) NOT NULL, applied_at DATETIME(6) NOT NULL'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        );
    }

    /** @return array<string, string> */
    private function applied(): array
    {
        $rows = $this->connection->pdo()->query('SELECT version, checksum FROM schema_migrations')->fetchAll(PDO::FETCH_KEY_PAIR);
        return is_array($rows) ? $rows : [];
    }

    /** @return array<string, string> */
    private function files(): array
    {
        $files = glob($this->migrationPath . DIRECTORY_SEPARATOR . '*.sql') ?: [];
        sort($files, SORT_NATURAL);
        $result = [];
        foreach ($files as $file) {
            $result[pathinfo($file, PATHINFO_FILENAME)] = $file;
        }
        return $result;
    }

    private function section(string $path, string $section): string
    {
        $sql = file_get_contents($path);
        if ($sql === false) {
            throw new RuntimeException("Cannot read migration: {$path}");
        }
        $pattern = '/--\s*\+migrate\s+' . preg_quote($section, '/') . '\s*(.*?)(?=--\s*\+migrate\s+(?:Up|Down)|\z)/si';
        if (!preg_match($pattern, $sql, $matches)) {
            throw new RuntimeException("Missing {$section} section in migration: {$path}");
        }
        return $matches[1];
    }
}

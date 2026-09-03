<?php

declare(strict_types=1);

namespace Intranet\Core\Theme;

use Intranet\Core\Database\Connection;
use InvalidArgumentException;

final class ThemeService
{
    public function __construct(private readonly Connection $connection) {}

    public function active(): string
    {
        try {
            $query = $this->connection->pdo()->prepare("SELECT JSON_UNQUOTE(setting_value) FROM system_settings WHERE setting_key='ui.theme.active'");
            $query->execute();
            $theme = (string) $query->fetchColumn();
            return ThemeCatalog::valid($theme) ? $theme : ThemeCatalog::DEFAULT;
        } catch (\Throwable) {
            return ThemeCatalog::DEFAULT;
        }
    }

    public function activate(string $theme, int $actorUserId): void
    {
        if (!ThemeCatalog::valid($theme)) {
            throw new InvalidArgumentException('Ismeretlen megjelenési téma.');
        }
        $query = $this->connection->pdo()->prepare(
            "INSERT INTO system_settings(setting_key,setting_value,is_sensitive,updated_by) VALUES('ui.theme.active',?,0,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)"
        );
        $query->execute([json_encode($theme, JSON_THROW_ON_ERROR), $actorUserId]);
    }
}

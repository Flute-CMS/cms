<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Site;

use Cycle\Database\Config\DatabaseConfig;
use Cycle\Database\Config\SQLite\MemoryConnectionConfig;
use Cycle\Database\Config\SQLiteDriverConfig;
use Cycle\Database\DatabaseInterface;
use Cycle\Database\DatabaseManager;

final class SiteDatabase
{
    /** Same columns as the site_layers / site_versions / studio_journal migrations, on in-memory SQLite. */
    public static function make(): DatabaseInterface
    {
        $db = ( new DatabaseManager(new DatabaseConfig([
            'default' => 'default',
            'databases' => ['default' => ['connection' => 'sqlite']],
            'connections' => ['sqlite' => new SQLiteDriverConfig(connection: new MemoryConnectionConfig())],
        ])) )->database();

        $db->execute(
            'CREATE TABLE site_layers (layer VARCHAR(32) PRIMARY KEY, draft TEXT NOT NULL, published TEXT NULL, '
            . 'revision INTEGER NOT NULL DEFAULT 0, published_revision INTEGER NOT NULL DEFAULT 0, '
            . 'updated_at DATETIME NULL, updated_by INTEGER NULL)',
        );
        $db->execute(
            'CREATE TABLE site_versions (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at DATETIME NOT NULL, '
            . "user_id INTEGER NULL, note VARCHAR(255) NOT NULL DEFAULT '', snapshot TEXT NOT NULL, "
            . "kind VARCHAR(16) NOT NULL DEFAULT 'publish', name VARCHAR(120) NULL, changed TEXT NULL, summary TEXT NULL)",
        );
        $db->execute(
            'CREATE TABLE site_share_links (id INTEGER PRIMARY KEY AUTOINCREMENT, token_hash VARCHAR(64) NOT NULL UNIQUE, '
            . "version_id INTEGER NULL, path VARCHAR(255) NOT NULL DEFAULT '/', created_by INTEGER NULL, "
            . 'created_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, revoked_at DATETIME NULL)',
        );
        $db->execute(
            'CREATE TABLE studio_journal (id INTEGER PRIMARY KEY AUTOINCREMENT, layer VARCHAR(191) NOT NULL, '
            . 'revision INTEGER NOT NULL, draft TEXT NOT NULL, created_at DATETIME NOT NULL, UNIQUE (layer, revision))',
        );
        $db->execute(
            'CREATE TABLE section_pages (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(255) NOT NULL DEFAULT \'\', '
            . 'draft TEXT NOT NULL, published TEXT NULL, revision INTEGER NOT NULL DEFAULT 0)',
        );

        return $db;
    }
}

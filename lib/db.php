<?php
declare(strict_types=1);

/**
 * Koneksi SQLite + fungsi penyimpanan link.
 * File database berada di folder /data yang diblokir dari akses web.
 */
function db(array $cfg): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (!extension_loaded('pdo_sqlite')) {
        throw new RuntimeException('Ekstensi PHP pdo_sqlite belum aktif.');
    }

    $file = (string) ($cfg['db_file'] ?? __DIR__ . '/../data/mashmaju.sqlite');
    $dir  = dirname($file);

    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('Folder data tidak dapat dibuat: ' . $dir);
    }

    $pdo = new PDO('sqlite:' . $file, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('PRAGMA foreign_keys = ON');

    init_db($pdo, $cfg);

    return $pdo;
}

function init_db(PDO $db, array $cfg): void
{
    $db->exec(
        "CREATE TABLE IF NOT EXISTS settings (
            name  TEXT PRIMARY KEY,
            value TEXT NOT NULL
        )"
    );

    $db->exec(
        "CREATE TABLE IF NOT EXISTS links (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            section    TEXT NOT NULL CHECK (section IN ('top', 'bottom')),
            label      TEXT NOT NULL,
            url        TEXT NOT NULL,
            sort_order INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )"
    );

    $db->exec(
        'CREATE INDEX IF NOT EXISTS idx_links_section_order
         ON links (section, sort_order, id)'
    );

    $db->exec(
        "CREATE TABLE IF NOT EXISTS admin_users (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            username      TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            created_at    TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )"
    );

    // Isi data awal hanya sekali, supaya link yang sengaja dikosongkan
    // dari admin panel tidak muncul lagi saat halaman dibuka ulang.
    if (setting_get($db, 'db_seeded') === null) {
        $db->beginTransaction();
        try {
            setting_set($db, 'bottom_title', (string) $cfg['grup']['judul']);

            $insert = $db->prepare(
                'INSERT INTO links (section, label, url, sort_order)
                 VALUES (?, ?, ?, ?)'
            );

            $order = 0;
            foreach ($cfg['tombol'] as $link) {
                $insert->execute(['top', $link['teks'], $link['url'], $order++]);
            }

            $order = 0;
            foreach ($cfg['grup']['tombol'] as $link) {
                $insert->execute(['bottom', $link['teks'], $link['url'], $order++]);
            }

            setting_set($db, 'db_seeded', '1');
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    // Buat akun admin awal dari config jika belum ada akun sama sekali.
    $jumlahAdmin = (int) $db->query('SELECT COUNT(*) FROM admin_users')->fetchColumn();
    if ($jumlahAdmin === 0) {
        $stmt = $db->prepare(
            'INSERT INTO admin_users (username, password_hash) VALUES (?, ?)'
        );
        $stmt->execute([
            (string) $cfg['admin']['username'],
            password_hash((string) $cfg['admin']['password'], PASSWORD_DEFAULT),
        ]);
    }
}

function setting_get(PDO $db, string $name): ?string
{
    $stmt = $db->prepare('SELECT value FROM settings WHERE name = ?');
    $stmt->execute([$name]);
    $value = $stmt->fetchColumn();

    return $value === false ? null : (string) $value;
}

function setting_set(PDO $db, string $name, string $value): void
{
    $stmt = $db->prepare(
        'INSERT INTO settings (name, value) VALUES (?, ?)
         ON CONFLICT(name) DO UPDATE SET value = excluded.value'
    );
    $stmt->execute([$name, $value]);
}

/**
 * @return array<int, array{id:int,label:string,url:string}>
 */
function links_get(PDO $db, string $section): array
{
    $stmt = $db->prepare(
        'SELECT id, label, url FROM links
         WHERE section = ?
         ORDER BY sort_order, id'
    );
    $stmt->execute([$section]);

    return $stmt->fetchAll();
}

/**
 * @param array<int, array{label:string,url:string}> $links
 */
function links_replace(PDO $db, string $section, array $links): void
{
    $db->beginTransaction();
    try {
        $delete = $db->prepare('DELETE FROM links WHERE section = ?');
        $delete->execute([$section]);

        $insert = $db->prepare(
            'INSERT INTO links (section, label, url, sort_order)
             VALUES (?, ?, ?, ?)'
        );

        $order = 0;
        foreach ($links as $link) {
            $insert->execute([
                $section,
                $link['label'],
                $link['url'],
                $order++,
            ]);
        }

        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

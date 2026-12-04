<?php
declare(strict_types=1);

/** JSON store used on production hosts without a database service. */
final class JsonStore
{
    public function __construct(public array $data, private string $file) {}

    public function save(): void
    {
        $json = json_encode($this->data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false || file_put_contents($this->file, $json . PHP_EOL, LOCK_EX) === false) {
            throw new RuntimeException('File JSON tidak dapat disimpan: ' . $this->file);
        }
    }
}

function db(array $cfg): PDO|JsonStore
{
    if (($cfg['app_env'] ?? 'local') === 'production') {
        return json_store($cfg);
    }

    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    if (!extension_loaded('pdo_sqlite')) throw new RuntimeException('Ekstensi PHP pdo_sqlite belum aktif.');
    $file = (string) ($cfg['db_file'] ?? __DIR__ . '/../data/mashmaju.sqlite');
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Folder data tidak dapat dibuat: ' . $dir);
    $pdo = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('PRAGMA foreign_keys = ON');
    init_db($pdo, $cfg);
    return $pdo;
}

function json_store(array $cfg): JsonStore
{
    $file = (string) ($cfg['json_file'] ?? __DIR__ . '/../site.json');
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Folder data tidak dapat dibuat: ' . $dir);
    if (is_file($file)) {
        $data = json_decode((string) file_get_contents($file), true);
        if (!is_array($data) || !isset($data['settings'], $data['links'])) throw new RuntimeException('Format file JSON penyimpanan tidak valid.');
    } else {
        $data = [
            'settings' => ['bottom_title' => (string) $cfg['grup']['judul']],
            'links' => [
                'top' => array_map(static fn($x) => ['label' => $x['teks'], 'url' => $x['url']], $cfg['tombol']),
                'bottom' => array_map(static fn($x) => ['label' => $x['teks'], 'url' => $x['url']], $cfg['grup']['tombol']),
            ],
        ];
    }
    if (!isset($data['admin'])) $data['admin'] = ['id' => 1, 'username' => (string) $cfg['admin']['username'], 'password_hash' => password_hash((string) $cfg['admin']['password'], PASSWORD_DEFAULT)];
    return new JsonStore($data, $file);
}

function init_db(PDO $db, array $cfg): void
{
    $db->exec("CREATE TABLE IF NOT EXISTS settings (name TEXT PRIMARY KEY, value TEXT NOT NULL)");
    $db->exec("CREATE TABLE IF NOT EXISTS links (id INTEGER PRIMARY KEY AUTOINCREMENT, section TEXT NOT NULL CHECK (section IN ('top','bottom')), label TEXT NOT NULL, url TEXT NOT NULL, sort_order INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_links_section_order ON links (section, sort_order, id)");
    $db->exec("CREATE TABLE IF NOT EXISTS admin_users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT NOT NULL UNIQUE, password_hash TEXT NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
    if (setting_get($db, 'db_seeded') === null) {
        setting_set($db, 'bottom_title', (string) $cfg['grup']['judul']);
        foreach (['top' => $cfg['tombol'], 'bottom' => $cfg['grup']['tombol']] as $section => $items) {
            $stmt = $db->prepare('INSERT INTO links (section,label,url,sort_order) VALUES (?,?,?,?)');
            foreach ($items as $i => $item) $stmt->execute([$section, $item['teks'], $item['url'], $i]);
        }
        setting_set($db, 'db_seeded', '1');
    }
    if ((int) $db->query('SELECT COUNT(*) FROM admin_users')->fetchColumn() === 0) {
        $stmt = $db->prepare('INSERT INTO admin_users (username,password_hash) VALUES (?,?)');
        $stmt->execute([(string) $cfg['admin']['username'], password_hash((string) $cfg['admin']['password'], PASSWORD_DEFAULT)]);
    }
}

function setting_get(PDO|JsonStore $db, string $name): ?string
{
    if ($db instanceof JsonStore) return isset($db->data['settings'][$name]) ? (string) $db->data['settings'][$name] : null;
    $stmt = $db->prepare('SELECT value FROM settings WHERE name = ?'); $stmt->execute([$name]); $v = $stmt->fetchColumn();
    return $v === false ? null : (string) $v;
}
function setting_set(PDO|JsonStore $db, string $name, string $value): void
{
    if ($db instanceof JsonStore) { $db->data['settings'][$name] = $value; $db->save(); return; }
    $stmt = $db->prepare('INSERT INTO settings (name,value) VALUES (?,?) ON CONFLICT(name) DO UPDATE SET value=excluded.value'); $stmt->execute([$name, $value]);
}
function links_get(PDO|JsonStore $db, string $section): array
{
    if ($db instanceof JsonStore) return array_values($db->data['links'][$section] ?? []);
    $stmt = $db->prepare('SELECT id,label,url FROM links WHERE section=? ORDER BY sort_order,id'); $stmt->execute([$section]); return $stmt->fetchAll();
}
function links_replace(PDO|JsonStore $db, string $section, array $links): void
{
    if ($db instanceof JsonStore) { $db->data['links'][$section] = array_values($links); $db->save(); return; }
    $db->beginTransaction();
    try {
        $stmt = $db->prepare('DELETE FROM links WHERE section=?'); $stmt->execute([$section]);
        $stmt = $db->prepare('INSERT INTO links (section,label,url,sort_order) VALUES (?,?,?,?)');
        foreach ($links as $i => $link) $stmt->execute([$section, $link['label'], $link['url'], $i]);
        $db->commit();
    } catch (Throwable $e) { $db->rollBack(); throw $e; }
}
function admin_by_username(PDO|JsonStore $db, string $username): ?array
{
    if ($db instanceof JsonStore) return ($db->data['admin']['username'] ?? null) === $username ? $db->data['admin'] : null;
    $stmt = $db->prepare('SELECT * FROM admin_users WHERE username=? LIMIT 1'); $stmt->execute([$username]); return $stmt->fetch() ?: null;
}
function admin_by_id(PDO|JsonStore $db, int $id): ?array
{
    if ($db instanceof JsonStore) return (int) ($db->data['admin']['id'] ?? 0) === $id ? $db->data['admin'] : null;
    $stmt = $db->prepare('SELECT * FROM admin_users WHERE id=? LIMIT 1'); $stmt->execute([$id]); return $stmt->fetch() ?: null;
}
function admin_password_set(PDO|JsonStore $db, int $id, string $hash): void
{
    if ($db instanceof JsonStore) { $db->data['admin']['password_hash'] = $hash; $db->save(); return; }
    $stmt = $db->prepare('UPDATE admin_users SET password_hash=? WHERE id=?'); $stmt->execute([$hash, $id]);
}

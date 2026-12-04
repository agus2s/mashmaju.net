<?php
declare(strict_types=1);

$cfg = require __DIR__ . '/config.php';
require __DIR__ . '/lib/db.php';

/* =====================================================
   SESI & UTILITAS
   ===================================================== */
$https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
    || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';

ini_set('session.use_strict_mode', '1');
session_name('mashmaju_admin');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $https,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

function e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $token = (string) ($_POST['csrf'] ?? '');
    if ($token === '' || !hash_equals(csrf_token(), $token)) {
        http_response_code(419);
        exit('Sesi tidak valid. Muat ulang halaman admin.');
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function is_valid_link_url(string $url): bool
{
    if ($url === '' || mb_strlen($url) > 500) {
        return false;
    }

    $first = $url[0];
    if ($first === '/' || $first === '#') {
        return true;
    }

    $parts = parse_url($url);
    if ($parts === false || empty($parts['scheme'])) {
        return false;
    }

    $scheme = strtolower((string) $parts['scheme']);
    if (!in_array($scheme, ['http', 'https', 'mailto', 'tel'], true)) {
        return false;
    }

    return !in_array($scheme, ['http', 'https'], true) || !empty($parts['host']);
}

/**
 * @return array{0: array<int, array{label:string,url:string}>, 1: array<int, string>}
 */
function parse_links_input(mixed $labels, mixed $urls): array
{
    $labels = is_array($labels) ? array_values($labels) : [];
    $urls   = is_array($urls) ? array_values($urls) : [];

    $links  = [];
    $errors = [];
    $total  = max(count($labels), count($urls));

    for ($i = 0; $i < $total; $i++) {
        $label = trim((string) ($labels[$i] ?? ''));
        $url   = trim((string) ($urls[$i] ?? ''));

        if ($label === '' && $url === '') {
            continue;
        }

        $links[] = ['label' => $label, 'url' => $url];
        $baris   = $i + 1;

        if ($label === '') {
            $errors[] = 'Teks link baris ' . $baris . ' belum diisi.';
        } elseif (mb_strlen($label) > 120) {
            $errors[] = 'Teks link baris ' . $baris . ' terlalu panjang (maksimal 120 karakter).';
        }

        if ($url === '') {
            $errors[] = 'URL link baris ' . $baris . ' belum diisi.';
        } elseif (!is_valid_link_url($url)) {
            $errors[] = 'URL link baris ' . $baris . ' tidak valid. Gunakan https://, http://, mailto:, tel:, atau /path.';
        }
    }

    return [$links, $errors];
}

/* =====================================================
   DATABASE & AUTENTIKASI
   ===================================================== */
$db = null;
$dbError = null;

try {
    $db = db($cfg);
} catch (Throwable $e) {
    $dbError = $e->getMessage();
}

$loginError     = '';
$currentAdmin   = null;
$topLinks       = null;
$bottomLinks    = null;
$bottomTitle    = null;
$topErrors      = [];
$bottomErrors   = [];
$passwordErrors = [];

if ($db instanceof PDO) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'logout') {
            $_SESSION = [];
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool) $params['secure'],
                (bool) $params['httponly']
            );
            session_destroy();
            redirect('admin.php');
        }

        if ($action === 'login') {
            $username = trim((string) ($_POST['username'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');

            $stmt = $db->prepare('SELECT * FROM admin_users WHERE username = ? LIMIT 1');
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, (string) $user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['admin_id'] = (int) $user['id'];
                flash('success', 'Selamat datang, ' . $user['username'] . '.');
                redirect('admin.php');
            }

            usleep(350000);
            $loginError = 'Username atau password salah.';
        }
    }

    $adminId = (int) ($_SESSION['admin_id'] ?? 0);
    if ($adminId > 0) {
        $stmt = $db->prepare('SELECT * FROM admin_users WHERE id = ? LIMIT 1');
        $stmt->execute([$adminId]);
        $currentAdmin = $stmt->fetch() ?: null;

        if ($currentAdmin === null) {
            unset($_SESSION['admin_id']);
        }
    }

    if ($currentAdmin !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'save_top') {
            [$topLinks, $topErrors] = parse_links_input(
                $_POST['label'] ?? [],
                $_POST['url'] ?? []
            );

            if (!$topErrors) {
                links_replace($db, 'top', $topLinks);
                flash('success', 'Link atas berhasil disimpan.');
                redirect('admin.php');
            }
        }

        if ($action === 'save_bottom') {
            $bottomTitle = trim((string) ($_POST['bottom_title'] ?? ''));
            [$bottomLinks, $bottomErrors] = parse_links_input(
                $_POST['label'] ?? [],
                $_POST['url'] ?? []
            );

            if ($bottomTitle === '') {
                $bottomErrors[] = 'Judul grup bawah belum diisi.';
            } elseif (mb_strlen($bottomTitle) > 120) {
                $bottomErrors[] = 'Judul grup bawah terlalu panjang (maksimal 120 karakter).';
            }

            if (!$bottomErrors) {
                setting_set($db, 'bottom_title', $bottomTitle);
                links_replace($db, 'bottom', $bottomLinks);
                flash('success', 'Link bawah berhasil disimpan.');
                redirect('admin.php');
            }
        }

        if ($action === 'change_password') {
            $current = (string) ($_POST['current_password'] ?? '');
            $new     = (string) ($_POST['new_password'] ?? '');
            $confirm = (string) ($_POST['confirm_password'] ?? '');

            if (!password_verify($current, (string) $currentAdmin['password_hash'])) {
                $passwordErrors[] = 'Password saat ini salah.';
            }
            if (mb_strlen($new) < 8) {
                $passwordErrors[] = 'Password baru minimal 8 karakter.';
            }
            if ($new !== $confirm) {
                $passwordErrors[] = 'Konfirmasi password baru tidak sama.';
            }

            if (!$passwordErrors) {
                $stmt = $db->prepare('UPDATE admin_users SET password_hash = ? WHERE id = ?');
                $stmt->execute([
                    password_hash($new, PASSWORD_DEFAULT),
                    (int) $currentAdmin['id'],
                ]);
                session_regenerate_id(true);
                flash('success', 'Password admin berhasil diubah.');
                redirect('admin.php');
            }
        }
    }

    if ($currentAdmin !== null) {
        if ($topLinks === null) {
            $topLinks = links_get($db, 'top');
        }
        if ($bottomLinks === null) {
            $bottomLinks = links_get($db, 'bottom');
        }
        if ($bottomTitle === null) {
            $bottomTitle = setting_get($db, 'bottom_title') ?? '';
        }
    }
}

$flashes = $_SESSION['flash'] ?? [];
unset($_SESSION['flash']);

$usingDefaultPassword = false;
if ($currentAdmin !== null && isset($cfg['admin']['password'])) {
    $usingDefaultPassword = password_verify(
        (string) $cfg['admin']['password'],
        (string) $currentAdmin['password_hash']
    );
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#ffffff">
<title>Admin Panel - <?= e((string) $cfg['nama']) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@100..900&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/app.css">
<link rel="icon" href="<?= e((string) $cfg['logo']) ?>">
</head>
<body class="min-h-screen bg-slate-100 px-4 py-8 font-inter text-slate-900">
<?php if ($dbError !== null): ?>
  <main class="mx-auto max-w-xl">
    <div class="rounded-2xl border border-red-200 bg-white p-6 shadow-sm">
      <h1 class="text-lg font-bold text-red-700">Database tidak dapat dibuka</h1>
      <p class="mt-2 text-sm leading-6 text-slate-600"><?= e($dbError) ?></p>
      <p class="mt-3 text-sm leading-6 text-slate-600">
        Pastikan ekstensi <code class="rounded bg-slate-100 px-1 py-0.5">pdo_sqlite</code> aktif
        dan folder <code class="rounded bg-slate-100 px-1 py-0.5">data/</code> dapat ditulis oleh PHP.
      </p>
      <a class="mt-5 inline-flex rounded-lg bg-[#15803d] px-4 py-2 text-sm font-semibold text-white hover:bg-[#166534]" href="index.php">Kembali ke situs</a>
    </div>
  </main>
<?php elseif ($currentAdmin === null): ?>
  <main class="mx-auto max-w-md">
    <div class="mb-6 text-center">
      <div class="mx-auto mb-3 grid h-12 w-12 place-items-center rounded-2xl bg-[#15803d] text-lg font-bold text-white shadow-lg shadow-[#15803d]/20">A</div>
      <h1 class="text-xl font-bold">Admin Panel</h1>
      <p class="mt-1 text-sm text-slate-500"><?= e((string) $cfg['nama']) ?></p>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
      <?php if ($loginError !== ''): ?>
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"><?= e($loginError) ?></div>
      <?php endif; ?>

      <form class="space-y-4" method="post" action="admin.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="login">
        <label class="block">
          <span class="mb-1.5 block text-sm font-semibold text-slate-700">Username</span>
          <input class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none transition focus:border-[#15803d] focus:ring-2 focus:ring-emerald-100" type="text" name="username" autocomplete="username" required autofocus>
        </label>
        <label class="block">
          <span class="mb-1.5 block text-sm font-semibold text-slate-700">Password</span>
          <input class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none transition focus:border-[#15803d] focus:ring-2 focus:ring-emerald-100" type="password" name="password" autocomplete="current-password" required>
        </label>
        <button class="w-full rounded-lg bg-[#15803d] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#166534] focus:outline-none focus:ring-2 focus:ring-emerald-200" type="submit">Masuk</button>
      </form>

      <p class="mt-4 text-center text-xs leading-5 text-slate-500">
        Akun awal diatur di <code class="rounded bg-slate-100 px-1 py-0.5">config.php</code>.
        Segera ganti password setelah masuk.
      </p>
    </div>

    <p class="mt-6 text-center text-sm"><a class="font-semibold text-[#15803d] hover:underline" href="index.php">&larr; Kembali ke situs</a></p>
  </main>
<?php else: ?>
  <header class="mx-auto mb-6 flex max-w-4xl flex-wrap items-center justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold">Admin Panel</h1>
      <p class="text-sm text-slate-500"><?= e((string) $cfg['nama']) ?></p>
    </div>
    <div class="flex items-center gap-2">
      <a class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50" href="index.php" target="_blank" rel="noopener">Lihat situs</a>
      <form method="post" action="admin.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="logout">
        <button class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50" type="submit">Keluar</button>
      </form>
    </div>
  </header>

  <main class="mx-auto max-w-4xl space-y-5">
    <?php foreach ($flashes as $f): ?>
      <div class="rounded-xl border px-4 py-3 text-sm <?= ($f['type'] ?? '') === 'success' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-red-200 bg-red-50 text-red-700' ?>">
        <?= e((string) ($f['message'] ?? '')) ?>
      </div>
    <?php endforeach; ?>

    <?php if ($usingDefaultPassword): ?>
      <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        Password admin masih memakai nilai awal. <a class="font-semibold underline" href="#password">Ganti password sekarang</a>.
      </div>
    <?php endif; ?>

    <!-- LINK ATAS -->
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
      <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 class="text-base font-bold">Link Atas</h2>
          <p class="mt-0.5 text-sm text-slate-500">Tombol utama di bawah media sosial.</p>
        </div>
        <button class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50" type="button" data-add-row>+ Tambah link</button>
      </div>

      <?php if ($topErrors): ?>
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
          <ul class="list-disc space-y-1 pl-4">
            <?php foreach ($topErrors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <form method="post" action="admin.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_top">
        <div class="space-y-3" data-rows>
          <?php foreach (($topLinks ?? []) as $link): ?>
            <div class="link-row grid gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3 sm:grid-cols-[1fr_1.6fr_auto] sm:items-end">
              <label class="block">
                <span class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">Teks tombol</span>
                <input class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none transition focus:border-[#15803d] focus:ring-2 focus:ring-emerald-100" type="text" name="label[]" value="<?= e((string) $link['label']) ?>" maxlength="120">
              </label>
              <label class="block">
                <span class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">URL</span>
                <input class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none transition focus:border-[#15803d] focus:ring-2 focus:ring-emerald-100" type="text" name="url[]" value="<?= e((string) $link['url']) ?>" maxlength="500" inputmode="url">
              </label>
              <button class="justify-self-start rounded-lg px-3 py-2 text-sm font-semibold text-red-600 transition hover:bg-red-50 hover:text-red-700" type="button" data-remove-row>Hapus</button>
            </div>
          <?php endforeach; ?>
        </div>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
          <p class="text-xs leading-5 text-slate-500">Gunakan https://, http://, mailto:, tel:, atau /path.</p>
          <button class="rounded-lg bg-[#15803d] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#166534] focus:outline-none focus:ring-2 focus:ring-emerald-200" type="submit">Simpan link atas</button>
        </div>
      </form>
    </section>

    <!-- LINK BAWAH -->
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
      <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 class="text-base font-bold">Link Bawah</h2>
          <p class="mt-0.5 text-sm text-slate-500">Judul grup dan tombol di bagian bawah halaman.</p>
        </div>
        <button class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50" type="button" data-add-row>+ Tambah link</button>
      </div>

      <?php if ($bottomErrors): ?>
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
          <ul class="list-disc space-y-1 pl-4">
            <?php foreach ($bottomErrors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <form method="post" action="admin.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_bottom">
        <label class="mb-4 block">
          <span class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">Judul grup</span>
          <input class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none transition focus:border-[#15803d] focus:ring-2 focus:ring-emerald-100" type="text" name="bottom_title" value="<?= e((string) ($bottomTitle ?? '')) ?>" maxlength="120">
        </label>

        <div class="space-y-3" data-rows>
          <?php foreach (($bottomLinks ?? []) as $link): ?>
            <div class="link-row grid gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3 sm:grid-cols-[1fr_1.6fr_auto] sm:items-end">
              <label class="block">
                <span class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">Teks tombol</span>
                <input class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none transition focus:border-[#15803d] focus:ring-2 focus:ring-emerald-100" type="text" name="label[]" value="<?= e((string) $link['label']) ?>" maxlength="120">
              </label>
              <label class="block">
                <span class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">URL</span>
                <input class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none transition focus:border-[#15803d] focus:ring-2 focus:ring-emerald-100" type="text" name="url[]" value="<?= e((string) $link['url']) ?>" maxlength="500" inputmode="url">
              </label>
              <button class="justify-self-start rounded-lg px-3 py-2 text-sm font-semibold text-red-600 transition hover:bg-red-50 hover:text-red-700" type="button" data-remove-row>Hapus</button>
            </div>
          <?php endforeach; ?>
        </div>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
          <p class="text-xs leading-5 text-slate-500">Kosongkan semua baris jika grup ingin disembunyikan.</p>
          <button class="rounded-lg bg-[#15803d] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#166534] focus:outline-none focus:ring-2 focus:ring-emerald-200" type="submit">Simpan link bawah</button>
        </div>
      </form>
    </section>

    <!-- PASSWORD -->
    <section id="password" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
      <h2 class="text-base font-bold">Ganti Password</h2>
      <p class="mt-0.5 text-sm text-slate-500">Disarankan memakai password minimal 8 karakter.</p>

      <?php if ($passwordErrors): ?>
        <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
          <ul class="list-disc space-y-1 pl-4">
            <?php foreach ($passwordErrors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <form class="mt-4 grid gap-3 sm:grid-cols-3" method="post" action="admin.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="change_password">
        <label class="block">
          <span class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">Password saat ini</span>
          <input class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none transition focus:border-[#15803d] focus:ring-2 focus:ring-emerald-100" type="password" name="current_password" autocomplete="current-password" required>
        </label>
        <label class="block">
          <span class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">Password baru</span>
          <input class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none transition focus:border-[#15803d] focus:ring-2 focus:ring-emerald-100" type="password" name="new_password" autocomplete="new-password" minlength="8" required>
        </label>
        <label class="block">
          <span class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">Ulangi password baru</span>
          <input class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none transition focus:border-[#15803d] focus:ring-2 focus:ring-emerald-100" type="password" name="confirm_password" autocomplete="new-password" minlength="8" required>
        </label>
        <div class="sm:col-span-3">
          <button class="rounded-lg bg-[#15803d] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#166534] focus:outline-none focus:ring-2 focus:ring-emerald-200" type="submit">Simpan password</button>
        </div>
      </form>
    </section>
  </main>

  <template id="link-row-template">
    <div class="link-row grid gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3 sm:grid-cols-[1fr_1.6fr_auto] sm:items-end">
      <label class="block">
        <span class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">Teks tombol</span>
        <input class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none transition focus:border-[#15803d] focus:ring-2 focus:ring-emerald-100" type="text" name="label[]" maxlength="120">
      </label>
      <label class="block">
        <span class="mb-1 block text-xs font-semibold uppercase tracking-wide text-slate-500">URL</span>
        <input class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none transition focus:border-[#15803d] focus:ring-2 focus:ring-emerald-100" type="text" name="url[]" maxlength="500" inputmode="url">
      </label>
      <button class="justify-self-start rounded-lg px-3 py-2 text-sm font-semibold text-red-600 transition hover:bg-red-50 hover:text-red-700" type="button" data-remove-row>Hapus</button>
    </div>
  </template>

  <script>
  (() => {
    'use strict';
    const template = document.getElementById('link-row-template');
    if (!template) return;

    document.addEventListener('click', (event) => {
      const addButton = event.target.closest('[data-add-row]');
      if (addButton) {
        const form = addButton.closest('section')?.querySelector('form');
        const rows = form?.querySelector('[data-rows]');
        if (!rows) return;
        const row = template.content.firstElementChild?.cloneNode(true);
        if (!row) return;
        rows.append(row);
        row.querySelector('input')?.focus();
        return;
      }

      const removeButton = event.target.closest('[data-remove-row]');
      if (removeButton) {
        removeButton.closest('.link-row')?.remove();
      }
    });
  })();
  </script>
<?php endif; ?>
</body>
</html>

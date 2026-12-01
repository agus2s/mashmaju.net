<?php
declare(strict_types=1);

/* =====================================================
   KONFIGURASI  (ubah di sini saja)
   ===================================================== */
$cfg = [
    'nama'      => 'MA Syamsul Huda Kedungreja',
    'alamat'    => 'Jl. Pesantren, Ciklapa Kec. Kedungreja Kab. Cilacap',
    'bio'       => 'Hubungi media sosial kami:',
    'logo'      => 'assets/img/banner.webp',
    'situs'     => 'https://masyamsulhuda.sch.id',
    'domain'    => 'mashmaju.net', // fallback alamat web jika HTTP_HOST tidak tersedia
    'jumlah_berita' => 6,        // jumlah berita yang ditampilkan
    'cache_menit'   => 15,       // lama cache berita
    'cache_file'    => __DIR__ . '/cache_berita.json',

    // Ikon sosial. Kosongkan URL untuk menyembunyikan ikon.
    'sosial' => [
        ['label' => 'Website',   'ikon' => 'globe',    'url' => 'https://masyamsulhuda.sch.id'],
        ['label' => 'WhatsApp',  'ikon' => 'whatsapp', 'url' => 'https://wa.me/6281224095867'],
        ['label' => 'Telegram',  'ikon' => 'telegram', 'url' => ''],   // isi: https://t.me/username
        ['label' => 'Facebook',  'ikon' => 'facebook', 'url' => 'https://www.facebook.com/masyamsulhuda.kedungreja/'],
        ['label' => 'Email',     'ikon' => 'mail',     'url' => 'mailto:info@masyamsulhuda.sch.id'],
        ['label' => 'Instagram', 'ikon' => 'instagram','url' => 'https://www.instagram.com/masyamsulhuda.official/'],
        ['label' => 'Google Maps', 'ikon' => 'map', 'url' => 'https://maps.app.goo.gl/nc1GPokFxnREqSbt5'],
    ],

    // Tombol utama
    'tombol' => [
        ['teks' => 'Formulir Pendaftaran', 'url' => 'https://docs.google.com/forms/d/e/1FAIpQLSca-cO6ZUZLT_DMDIPdCiFPti0JQaNqruvZrgkGzjO_c78ptA/viewform'],
        ['teks' => 'Informasi Pendaftaran','url' => 'https://www.masyamsulhuda.sch.id/daftar/'],
    ],

    // Grup tombol kedua
    'grup' => [
        'judul' => 'Lingkungan Pondok Pesantren',
        'tombol' => [
            ['teks' => 'Pondok Pesantren Syamsul Huda',    'url' => 'https://maps.app.goo.gl/VCKdeLTNHkKoeZS8A'],
            ['teks' => "Pondok Pesantren Assa'idiyyah",    'url' => 'https://goo.gl/maps/Pn5z9wQ8atY1ABBb7'],
            ['teks' => 'Pondok Pesantren Salafiyah Mewah', 'url' => 'https://goo.gl/maps/NFywiRNPt4aw43W7A'],
        ],
    ],
];

/* =====================================================
   FUNGSI
   ===================================================== */
function e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function http_get(string $url, int $timeout = 8): ?string
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; LinkPPDB/1.0)',
            CURLOPT_HTTPHEADER     => ['Accept: application/json, application/xml, text/xml, */*'],
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($body !== false && $code >= 200 && $code < 300) ? (string) $body : null;
    }
    $ctx = stream_context_create(['http' => [
        'timeout' => $timeout,
        'header'  => "User-Agent: Mozilla/5.0 (compatible; LinkPPDB/1.0)\r\n",
    ]]);
    $body = @file_get_contents($url, false, $ctx);
    return $body === false ? null : $body;
}

function bersihkan(string $html, int $maks = 120): string
{
    $t = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = trim(preg_replace('/\s+/u', ' ', $t) ?? '');
    $t = preg_replace('/\s*(\[…\]|\[&hellip;\]|Read more.*|Baca selengkapnya.*)$/iu', '', $t) ?? $t;
    if (mb_strlen($t) > $maks) {
        $t = rtrim(mb_substr($t, 0, $maks), " ,.;:-") . '…';
    }
    return $t;
}

function tanggal_id(string $tgl): string
{
    $ts = strtotime($tgl);
    if (!$ts) {
        return '';
    }
    $bulan = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return (int) date('j', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

/** Sumber 1: WordPress REST API */
function berita_dari_rest(string $situs, int $n): array
{
    $url = rtrim($situs, '/') . '/wp-json/wp/v2/posts?per_page=' . $n . '&_embed=wp:featuredmedia';
    $raw = http_get($url);
    if ($raw === null) {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return [];
    }
    $hasil = [];
    foreach ($data as $p) {
        if (!isset($p['link'], $p['title']['rendered'])) {
            continue;
        }
        $gambar = '';
        $media = $p['_embedded']['wp:featuredmedia'][0] ?? null;
        if (is_array($media)) {
            $gambar = $media['media_details']['sizes']['medium']['source_url']
                ?? $media['source_url']
                ?? '';
        }
        $hasil[] = [
            'judul'   => bersihkan((string) $p['title']['rendered'], 140),
            'url'     => (string) $p['link'],
            'tanggal' => tanggal_id((string) ($p['date'] ?? '')),
            'ringkas' => bersihkan((string) ($p['excerpt']['rendered'] ?? ''), 110),
            'gambar'  => (string) $gambar,
        ];
    }
    return $hasil;
}

/** Sumber 2 (cadangan): RSS feed */
function berita_dari_rss(string $situs, int $n): array
{
    $raw = http_get(rtrim($situs, '/') . '/feed/');
    if ($raw === null || !function_exists('simplexml_load_string')) {
        return [];
    }
    $prev = libxml_use_internal_errors(true);
    $xml = simplexml_load_string($raw);
    libxml_use_internal_errors($prev);
    if (!$xml || !isset($xml->channel->item)) {
        return [];
    }
    $hasil = [];
    foreach ($xml->channel->item as $it) {
        $hasil[] = [
            'judul'   => bersihkan((string) $it->title, 140),
            'url'     => (string) $it->link,
            'tanggal' => tanggal_id((string) $it->pubDate),
            'ringkas' => bersihkan((string) $it->description, 110),
            'gambar'  => '',
        ];
        if (count($hasil) >= $n) {
            break;
        }
    }
    return $hasil;
}

function ambil_berita(array $cfg): array
{
    $file = $cfg['cache_file'];
    $ttl  = $cfg['cache_menit'] * 60;

    if (is_file($file) && (time() - filemtime($file)) < $ttl) {
        $c = json_decode((string) file_get_contents($file), true);
        if (is_array($c) && $c) {
            return $c;
        }
    }

    $berita = berita_dari_rest($cfg['situs'], $cfg['jumlah_berita']);
    if (!$berita) {
        $berita = berita_dari_rss($cfg['situs'], $cfg['jumlah_berita']);
    }

    if ($berita) {
        @file_put_contents($file, json_encode($berita, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        return $berita;
    }

    // Gagal ambil: pakai cache lama kalau ada
    if (is_file($file)) {
        $c = json_decode((string) file_get_contents($file), true);
        if (is_array($c)) {
            return $c;
        }
    }
    return [];
}

/** Alamat web saat ini, dipakai untuk QR code dan teks tampilan */
function alamat_web(string $fallback): array
{
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $pola = '/^(?:localhost|(?:[a-z0-9-]+\.)+[a-z]{2,}|(?:\d{1,3}\.){3}\d{1,3})(?::\d+)?$/i';
    if (!preg_match($pola, $host)) {
        $host = $fallback;
    }

    $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';

    $path = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));
    if ($path === '.' || $path === '/') {
        $path = '';
    }

    $tampil = rtrim((preg_replace('/:\d+$/', '', $host) ?? $host) . $path, '/');

    return [
        'url'    => ($https ? 'https' : 'http') . '://' . $host . $path . '/',
        'tampil' => $tampil,
    ];
}

function ikon(string $nama): string
{
    $brands = [
        'whatsapp'  => 'fa-whatsapp',
        'telegram'  => 'fa-telegram',
        'facebook'  => 'fa-facebook-f',
        'instagram' => 'fa-instagram',
    ];
    if (isset($brands[$nama])) {
        return '<i class="fa-brands ' . $brands[$nama] . '" aria-hidden="true"></i>';
    }

    $icons = [
        'globe' => '<circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>',
        'mail'  => '<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/>',
        'map'   => '<path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0z"/><circle cx="12" cy="10" r="2.5"/>',
    ];
    return '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($icons[$nama] ?? $icons['globe']) . '</svg>';
}

/* =====================================================
   RUTE JSON: daftar berita, dimuat menyusul oleh JavaScript
   GET index.php?berita=1
   ===================================================== */
if (($_GET['berita'] ?? '') === '1') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(ambil_berita($cfg), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$alamat = alamat_web($cfg['domain']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>PMBM 2027 -  <?= e($cfg['nama']) ?></title>
<meta name="description" content="<?= e($cfg['bio']) ?>">
<meta property="og:title" content="<?= e($cfg['nama']) ?>">
<meta property="og:description" content="<?= e($cfg['bio']) ?>">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@100..900&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/app.css">
<meta property="og:image" content="<?= e($cfg['logo']) ?>">
<link rel="icon" href="<?= e($cfg['logo']) ?>">
</head>
<body class="min-h-screen px-4 pb-[max(32px,env(safe-area-inset-bottom))] pt-[max(32px,env(safe-area-inset-top))] font-inter text-white [background:linear-gradient(160deg,#000000,#071315)_fixed]">
<main class="mx-auto max-w-[680px] text-center">

  <img class="mx-auto mb-6 block h-auto w-full rounded-[14px]" src="<?= e($cfg['logo']) ?>" alt="Logo <?= e($cfg['nama']) ?>" width="1855" height="848">
  <h1 class="text-[1.35rem] font-bold leading-[1.3] text-[#fc9001]"><?= e($cfg['nama']) ?></h1>
  <p class="mx-auto mt-2 max-w-[520px] text-[0.95rem] leading-[1.5] text-white/70"><?= e($cfg['alamat']) ?></p>
  <p class="mx-auto mt-2 max-w-[520px] text-[0.95rem] leading-[1.5] text-white/70"><?= e($cfg['bio']) ?></p>

  <nav class="mb-[26px] mt-5 flex flex-wrap justify-center gap-2.5 md:[&_i]:text-[28px] md:[&_svg]:h-7 md:[&_svg]:w-7" aria-label="Media sosial">
    <?php foreach ($cfg['sosial'] as $s): if (trim($s['url']) === '') continue; ?>
      <a class="grid h-11 w-11 place-items-center rounded-full bg-[#016774]/50 text-[#fc9001] no-underline transition duration-150 hover:-translate-y-0.5 hover:bg-[#fc9001] hover:text-black focus-visible:-translate-y-0.5 focus-visible:bg-[#fc9001] focus-visible:text-black md:h-[54px] md:w-[54px]" href="<?= e($s['url']) ?>" target="_blank" rel="noopener" aria-label="<?= e($s['label']) ?>" title="<?= e($s['label']) ?>">
        <?= ikon($s['ikon']) ?>
      </a>
    <?php endforeach; ?>
  </nav>

  <?php foreach ($cfg['tombol'] as $t): ?>
    <a class="mb-3 block w-full rounded-[14px] bg-[#fc9001] px-5 py-4 text-center text-base font-semibold text-black no-underline transition duration-150 hover:scale-[1.015] hover:shadow-[0_6px_18px_rgba(252,144,1,0.25)] focus-visible:scale-[1.015] focus-visible:shadow-[0_6px_18px_rgba(252,144,1,0.25)]" href="<?= e($t['url']) ?>" target="_blank" rel="noopener"><?= e($t['teks']) ?></a>
  <?php endforeach; ?>

  <h2 class="mb-3 mt-[26px] border-b border-[#016774] pb-2 text-base font-bold tracking-[0.2px] text-[#fc9001]">Berita Terbaru</h2>
  <ul id="daftar-berita" class="list-none text-left" aria-busy="true" aria-live="polite">
    <?php for ($i = 0; $i < $cfg['jumlah_berita']; $i++): ?>
      <li class="mb-3" aria-hidden="true"><div class="h-24 animate-pulse rounded-[14px] border border-white/10 bg-white/[0.06]"></div></li>
    <?php endfor; ?>
  </ul>
  <div id="berita-kosong" class="hidden rounded-[14px] border border-white/10 bg-white/[0.06] p-4 text-center text-[0.92rem] text-white/70">Berita belum dapat dimuat saat ini.
    <a class="mt-1.5 inline-block text-[0.92rem] font-semibold text-[#fc9001] underline underline-offset-[3px]" href="<?= e($cfg['situs']) ?>/blog" target="_blank" rel="noopener">Buka situs sekolah &rarr;</a>
  </div>
  <a id="berita-selengkapnya" class="mt-1.5 hidden text-[0.92rem] font-semibold text-[#fc9001] underline underline-offset-[3px]" href="<?= e($cfg['situs']) ?>/blog" target="_blank" rel="noopener">Lihat semua berita &rarr;</a>
  <noscript>
    <style>#daftar-berita{display:none}</style>
    <p class="text-[0.92rem] text-white/70"><a class="font-semibold text-[#fc9001] underline underline-offset-[3px]" href="<?= e($cfg['situs']) ?>/blog" target="_blank" rel="noopener">Lihat semua berita di situs sekolah &rarr;</a></p>
  </noscript>

  <h2 class="mb-3 mt-[26px] border-b border-[#016774] pb-2 text-base font-bold tracking-[0.2px] text-[#fc9001]"><?= e($cfg['grup']['judul']) ?></h2>
  <?php foreach ($cfg['grup']['tombol'] as $t): ?>
    <a class="mb-3 block w-full rounded-[14px] bg-[#016774] px-5 py-4 text-center text-base font-semibold text-white no-underline transition duration-150 hover:scale-[1.015] hover:shadow-[0_6px_18px_rgba(1,103,116,0.35)] focus-visible:scale-[1.015] focus-visible:shadow-[0_6px_18px_rgba(1,103,116,0.35)]" href="<?= e($t['url']) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-map-location-dot mr-2 text-[#fc9001]" aria-hidden="true"></i><?= e($t['teks']) ?></a>
  <?php endforeach; ?>

  <div class="mx-auto mt-[30px] hidden text-[0.88rem] text-white/70 md:block">
    <img class="mx-auto mb-2.5 block h-36 w-36 rounded-xl bg-white p-2" src="https://api.qrserver.com/v1/create-qr-code/?size=160x160&amp;data=<?= e(rawurlencode($alamat['url'])) ?>" alt="QR code untuk membuka <?= e($alamat['tampil']) ?>" width="144" height="144" loading="lazy">
    <div class="text-base font-semibold text-[#fc9001] md:text-lg">Scan untuk mengakses <?= e($alamat['tampil']) ?> di ponsel!</div>
  </div>

  <footer class="mt-[34px] text-xs text-white/60">&copy; <?= date('Y') ?> <?= e($cfg['nama']) ?></footer>
</main>
<script>
(() => {
  'use strict';

  const list = document.getElementById('daftar-berita');
  const kosong = document.getElementById('berita-kosong');
  const selengkapnya = document.getElementById('berita-selengkapnya');
  if (!list) return;

  let sudahDimuat = false;

  const el = (tag, kelas = '', teks = '') => {
    const n = document.createElement(tag);
    if (kelas) n.className = kelas;
    if (teks) n.textContent = teks;
    return n;
  };

  async function muatBerita() {
    if (sudahDimuat) return;
    sudahDimuat = true;

    try {
      const res = await fetch('?berita=1', { headers: { Accept: 'application/json' } });
      if (!res.ok) throw new Error('HTTP ' + res.status);

      const data = await res.json();
      if (!Array.isArray(data) || data.length === 0) throw new Error('kosong');

      const frag = document.createDocumentFragment();
      for (const b of data) {
        const li = el('li', 'mb-3');
        const a = el('a', 'flex gap-3 overflow-hidden rounded-[14px] border border-white/10 bg-white/[0.06] text-white no-underline transition duration-150 hover:scale-[1.015] hover:border-[#016774] hover:shadow-[0_6px_18px_rgba(252,144,1,0.15)] focus-visible:scale-[1.015] focus-visible:border-[#016774] focus-visible:shadow-[0_6px_18px_rgba(252,144,1,0.15)]');
        a.href = b.url;
        a.target = '_blank';
        a.rel = 'noopener';

        if (b.gambar) {
          const img = el('img', 'w-24 min-h-24 shrink-0 bg-[#016774]/40 object-cover max-[420px]:w-20');
          img.src = b.gambar;
          img.alt = '';
          img.loading = 'lazy';
          a.append(img);
        }

        const isi = el('div', 'min-w-0 ' + (b.gambar ? 'p-3.5' : 'p-[14px_18px]'));
        if (b.tanggal) isi.append(el('div', 'text-xs font-semibold text-[#fc9001]', b.tanggal));
        isi.append(el('div', 'mt-0.5 text-[0.97rem] font-bold leading-[1.35]', b.judul));
        if (b.ringkas) isi.append(el('div', 'mt-1 hidden text-[0.82rem] leading-[1.4] text-white/60 min-[421px]:block', b.ringkas));

        a.append(isi);
        li.append(a);
        frag.append(li);
      }

      list.replaceChildren(frag);
      selengkapnya?.classList.remove('hidden');
    } catch (err) {
      list.replaceChildren();
      kosong?.classList.remove('hidden');
    } finally {
      list.setAttribute('aria-busy', 'false');
    }
  }

  if ('IntersectionObserver' in window) {
    const io = new IntersectionObserver((entries, obs) => {
      if (entries.some((en) => en.isIntersecting)) {
        obs.disconnect();
        muatBerita();
      }
    }, { rootMargin: '300px' });
    io.observe(list);
  } else {
    muatBerita();
  }
})();
</script>
</body>
</html>

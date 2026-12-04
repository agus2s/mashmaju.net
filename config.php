<?php
declare(strict_types=1);

/*
 * Konfigurasi default.
 *
 * APP_ENV=production memakai JSON; lingkungan lokal memakai SQLite.
 */

return [
    'nama'      => 'MA Syamsul Huda Kedungreja',
    'alamat'    => 'Jl. Pesantren, Ciklapa Kec. Kedungreja Kab. Cilacap',
    'bio'       => 'Hubungi media sosial kami:',
    'logo'      => 'assets/img/banner.webp',
    'situs'     => 'https://masyamsulhuda.sch.id',
    'domain'    => 'mashmaju.net', // fallback alamat web jika HTTP_HOST tidak tersedia
    'jumlah_berita' => 6,        // jumlah berita yang ditampilkan
    'cache_menit'   => 15,       // lama cache berita
    'cache_file'    => __DIR__ . '/cache_berita.json',

    'app_env'       => getenv('APP_ENV') ?: 'local',
    // Penyimpanan produksi berbasis JSON. Letakkan di folder data yang terlindungi.
    'json_file'     => __DIR__ . '/site.json',
    // Database hanya untuk pengembangan lokal.
    'db_file'       => __DIR__ . '/data/mashmaju.sqlite',

    // Akun admin awal. GANTI password ini sebelum/atau segera setelah upload.
    'admin' => [
        'username' => 'admin',
        'password' => 'admin123',
    ],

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

    // Tombol utama (bisa diubah dari admin panel)
    'tombol' => [
        ['teks' => 'Formulir Pendaftaran', 'url' => 'https://docs.google.com/forms/d/e/1FAIpQLSca-cO6ZUZLT_DMDIPdCiFPti0JQaNqruvZrgkGzjO_c78ptA/viewform'],
        ['teks' => 'Informasi Pendaftaran','url' => 'https://www.masyamsulhuda.sch.id/daftar/'],
    ],

    // Grup tombol kedua (bisa diubah dari admin panel)
    'grup' => [
        'judul' => 'Lingkungan Pondok Pesantren',
        'tombol' => [
            ['teks' => 'Pondok Pesantren Syamsul Huda',    'url' => 'https://maps.app.goo.gl/VCKdeLTNHkKoeZS8A'],
            ['teks' => "Pondok Pesantren Assa'idiyyah",    'url' => 'https://goo.gl/maps/Pn5z9wQ8atY1ABBb7'],
            ['teks' => 'Pondok Pesantren Salafiyah Mewah', 'url' => 'https://goo.gl/maps/NFywiRNPt4aw43W7A'],
        ],
    ],
];

<?php
/**
 * Layout Penghuni: <head>, sidebar, dan topbar.
 * Memakai komponen & stylesheet dashboard yang sama dengan sisi Admin
 * (assets/css/admin.css, assets/js/admin.js), tetapi menu sidebar dan
 * halaman yang bisa diakses TERPISAH dari /admin/ -- penghuni tidak
 * memiliki tautan ke menu admin mana pun.
 *
 * Variabel yang diatur sebelum include:
 *   $judulHalaman  string  Judul halaman (tab browser & topbar)
 *   $menuAktif     string  dashboard | kamar | tagihan | riwayat | notifikasi | profil
 */

$judulHalaman  = $judulHalaman ?? 'Dashboard';
$menuAktif     = $menuAktif ?? '';
$namaPenghuni  = pengguna_login()['nama'] ?? ($penghuniLogin['nama'] ?? 'Penghuni');

require_once __DIR__ . '/../../data/notifikasi.php';
$belumDibaca = $penghuniLogin ? jumlah_notifikasi_belum_dibaca($penghuniLogin['id']) : 0;
$menuPenghuni = [
    'dashboard'  => ['Dashboard',          'index.php'],
    'kamar'      => ['Kamar Saya',         'kamar.php'],
    'tagihan'    => ['Tagihan',            'tagihan.php'],
    'riwayat'    => ['Riwayat Pembayaran', 'riwayat.php'],
    'notifikasi' => ['Notifikasi',         'notifikasi.php'],
    'profil'     => ['Profil',             'profil.php'],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($judulHalaman) ?> - Penghuni <?= e(SITE_NAME) ?></title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@600;700&family=Poppins:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body class="admin-body">

<div class="admin-layout">
    <aside id="sidebar" class="sidebar" aria-label="Menu penghuni">
        <div class="sidebar__brand">
            <a href="index.php"><?= e(mb_strtoupper(SITE_NAME)) ?></a>
            <span>Penghuni</span>
        </div>
        <nav class="sidebar__nav">
            <ul>
                <?php foreach ($menuPenghuni as $kunci => [$label, $url]): ?>
                    <li>
                        <a href="<?= e($url) ?>"<?= $kunci === $menuAktif ? ' class="is-active" aria-current="page"' : '' ?>><?= e($label) ?><?php if ($kunci === 'notifikasi' && $belumDibaca): ?> <span class="notif-titik" aria-hidden="true"></span> <span class="badge badge--belum-dibaca" aria-label="<?= $belumDibaca ?> belum dibaca"><?= $belumDibaca ?></span><?php endif; ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>
    </aside>
    <div class="sidebar-backdrop" data-sidebar-close hidden></div>

    <div class="admin-main">
        <header class="topbar">
            <button type="button" class="topbar__toggle" aria-label="Buka menu" aria-expanded="false" aria-controls="sidebar" data-sidebar-toggle>
                <span></span><span></span><span></span>
            </button>
            <p class="topbar__title"><?= e($judulHalaman) ?></p>

            <a href="notifikasi.php" class="topbar__lonceng" aria-label="Notifikasi<?= $belumDibaca ? ', ' . $belumDibaca . ' belum dibaca' : '' ?>">
                <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"></path>
                    <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                </svg>
                <?php if ($belumDibaca): ?><span class="notif-titik" aria-hidden="true"></span><?php endif; ?>
            </a>

            <details class="topbar__user">
                <summary>
                    <span class="topbar__avatar" aria-hidden="true"><?= e(mb_substr($namaPenghuni, 0, 1)) ?></span>
                    <span class="topbar__nama"><?= e($namaPenghuni) ?></span>
                </summary>
                <ul class="topbar__menu">
                    <li><a href="profil.php">Profil</a></li>
                    <li>
                        <form method="post" action="../logout.php" class="form-logout">
                            <?= csrf_field() ?>
                            <button type="submit">Keluar</button>
                        </form>
                    </li>
                </ul>
            </details>
        </header>

        <main class="admin-content">

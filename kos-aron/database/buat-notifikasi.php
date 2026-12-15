<?php
// Generator harian (jalankan lewat Task Scheduler, mis. setiap hari pukul 06.00 WIB):
//   php database/buat-notifikasi.php
// Membuat tagihan bulanan lanjutan lalu notifikasi pengingat/jatuh tempo/terlambat.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
date_default_timezone_set('Asia/Jakarta');
try {
    require_once __DIR__ . '/../includes/koneksi.php';
    require_once __DIR__ . '/../includes/functions.php';
    require_once __DIR__ . '/../data/tagihan.php';
    $hasil = jalankan_otomasi_tagihan(date('Y-m-d'), true);
    echo date('Y-m-d H:i:s') . ' WIB | Tagihan baru: ' . ($hasil['tagihan'] ?? 0)
        . ' | Notifikasi baru: ' . ($hasil['notifikasi'] ?? 0) . ($hasil === null ? ' (sedang diproses lain)' : '') . "\n";
} catch (Throwable $e) {
    error_log('Otomasi tagihan gagal, ' . get_class($e) . ' kode ' . $e->getCode());
    exit(1);
}

<?php
/**
 * Konfigurasi koneksi database LOKAL (Laragon, mesin ini).
 * File ini TIDAK ikut Git (lihat .gitignore pola *.local.php).
 * Jangan isi kredensial produksi di sini.
 */

define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3306);
define('DB_NAME', 'db_kos_aron');
define('DB_USER', 'root');
define('DB_PASS', ''); // Default Laragon: root tanpa password.

<?php
require_once __DIR__ . '/penghuni.php';

function kueri_pemesanan(PDO $db, string $sql, array $parameter): PDOStatement
{
    $stmt = $db->prepare($sql);
    $stmt->execute($parameter);
    return $stmt;
}

function transaksi_pemesanan(callable $proses): mixed
{
    $db = koneksi_database();
    $db->beginTransaction();
    try {
        $hasil = $proses($db);
        $db->commit();
        return $hasil;
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

// Menyamakan format lokal 08..., +628..., dan 628... untuk pencocokan kontak.
function kontak_pemesanan(string $nomor): string
{
    $angka = preg_replace('/[^0-9]/', '', $nomor);
    return str_starts_with($angka, '0') ? '62' . substr($angka, 1) : $angka;
}

function teks_pemesanan(array $form, string $kunci, int $batas): string
{
    $nilai = $form[$kunci] ?? '';
    if (!is_string($nilai) || !mb_check_encoding($nilai, 'UTF-8') || mb_strlen($nilai) > $batas || str_contains($nilai, "\0")) {
        throw new DomainException('Periksa format dan panjang isian formulir.');
    }
    return trim($nilai);
}

function kunci_kamar_pemesanan(PDO $db, int $kamarId): string
{
    $kondisi = kueri_pemesanan($db, 'SELECT kondisi FROM kamar WHERE id = ? FOR UPDATE', [$kamarId])->fetchColumn();
    if ($kondisi === false) {
        throw new DomainException('Kamar tidak ditemukan.');
    }
    return $kondisi;
}

function pastikan_kamar_bebas(PDO $db, int $kamarId, string $kondisi): void
{
    $terisi = kueri_pemesanan($db, 'SELECT id FROM penyewaan WHERE kamar_aktif_unik = ? FOR UPDATE', [$kamarId])->fetchColumn();
    if ($kondisi !== 'aktif' || $terisi || pemesanan_penahan_kamar($db, $kamarId) !== null) {
        throw new DomainException('Kamar sudah tidak tersedia. Silakan pilih kamar lain.');
    }
}

/** Username/email login harus unik di users.username maupun penghuni.email (login menerima keduanya). */
function pastikan_identitas_login_baru(PDO $db, string $akun, string $email): void
{
    foreach (array_unique(array_filter([$akun, $email])) as $identitas) {
        $dipakai = kueri_pemesanan($db, 'SELECT 1 FROM users WHERE username = ?
            UNION SELECT 1 FROM penghuni WHERE email = ? LIMIT 1', [$identitas, $identitas])->fetchColumn();
        if ($dipakai) {
            throw new DomainException($identitas === $akun
                ? 'Username sudah terdaftar. Jika itu akun Anda, login terlebih dahulu lalu pesan kamar.'
                : 'Email sudah terdaftar. Jika itu akun Anda, login terlebih dahulu lalu pesan kamar.');
        }
    }
}

/**
 * Registrasi + pemesanan dalam SATU transaksi:
 * akun penghuni (baru, atau akun yang sedang login) -> calon_penghuni -> penyewaan
 * 'menunggu_pembayaran' -> tagihan pertama BELUM LUNAS -> pemesanan 'menunggu'
 * (kamar DIPESAN). Gagal di langkah mana pun = rollback, status kamar tidak berubah.
 *
 * @param int|null $userIdLogin akun penghuni yang sudah login & tervalidasi; null = buat akun baru
 */
function ajukan_pemesanan(int $kamarId, array $form, ?int $userIdLogin = null): string
{
    $tanggal = teks_pemesanan($form, 'rencana_tanggal_masuk', 10);
    $catatan = teks_pemesanan($form, 'catatan_pemesan', 500);
    $batasTanggal = (new DateTimeImmutable(tanggal_hari_ini()))->modify('+1 year')->format('Y-m-d');
    if (format_tanggal($tanggal) === '-' || $tanggal < tanggal_hari_ini() || $tanggal > $batasTanggal) {
        throw new DomainException('Pilih tanggal mulai sewa mulai hari ini dan paling lambat satu tahun ke depan.');
    }
    $db = koneksi_database();
    if ($userIdLogin !== null) {
        $profil = kueri_pemesanan($db, "SELECT p.nama, p.no_telepon, p.email FROM penghuni p
            JOIN users u ON u.id = p.user_id WHERE u.id = ? AND u.role = 'penghuni' AND u.status = 'aktif'",
            [$userIdLogin])->fetch();
        if (!$profil) {
            throw new DomainException('Akun penghuni tidak ditemukan. Silakan login ulang.');
        }
        [$nama, $telepon, $email, $akun, $password] = [$profil['nama'], $profil['no_telepon'], (string)$profil['email'], '', ''];
    } else {
        $nama = teks_pemesanan($form, 'nama_lengkap', 100);
        $telepon = teks_pemesanan($form, 'nomor_telepon', 20);
        $email = teks_pemesanan($form, 'email', 100);
        $akun = teks_pemesanan($form, 'akun', 50);
        $password = is_string($form['password'] ?? null) ? $form['password'] : '';
        $konfirmasi = is_string($form['password_konfirmasi'] ?? null) ? $form['password_konfirmasi'] : '';
        $angka = preg_replace('/[ -]/', '', $telepon);
        if ($nama === '' || !preg_match('/^\+?[0-9]{8,15}$/D', $angka)) {
            throw new DomainException('Isi nama lengkap dan nomor WhatsApp yang valid (8–15 digit).');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('Alamat email tidak valid.');
        }
        validasi_username_penghuni($akun);
        if (strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")) {
            throw new DomainException('Password akun harus 8–72 karakter.');
        }
        if (!hash_equals($password, $konfirmasi)) {
            throw new DomainException('Konfirmasi password tidak sama.');
        }
        $telepon = kontak_pemesanan($telepon);
    }
    // Satu antrean untuk semua pengajuan: mencegah username/email ganda dan pengajuan ganda.
    $kunci = hash('sha256', DB_NAME . '/pengajuan-kamar');
    if (!(int)kueri_pemesanan($db, 'SELECT GET_LOCK(?, 5)', [$kunci])->fetchColumn()) {
        throw new DomainException('Pengajuan sedang diproses. Silakan coba lagi.');
    }
    try {
        return transaksi_pemesanan(function (PDO $db) use ($kamarId, $nama, $telepon, $email, $tanggal, $catatan, $akun, $password, $userIdLogin) {
            $kondisi = kunci_kamar_pemesanan($db, $kamarId);
            pastikan_kamar_bebas($db, $kamarId, $kondisi);
            $jumlah = kueri_pemesanan($db, 'SELECT COUNT(*) FROM calon_penghuni
                WHERE nomor_telepon = ? AND created_at >= CURRENT_TIMESTAMP - INTERVAL 1 HOUR', [$telepon])->fetchColumn();
            if ((int)$jumlah >= 3) {
                throw new DomainException('Batas pengajuan tercapai. Coba kembali dalam satu jam.');
            }
            if ($userIdLogin !== null) {
                $penghuniId = (int)kueri_pemesanan($db, 'SELECT id FROM penghuni WHERE user_id = ? FOR UPDATE',
                    [$userIdLogin])->fetchColumn();
                $berjalan = kueri_pemesanan($db, "SELECT status FROM penyewaan WHERE penghuni_id = ?
                    AND status IN ('aktif','menunggu_pembayaran') LIMIT 1 FOR UPDATE", [$penghuniId])->fetchColumn();
                if ($berjalan !== false) {
                    throw new DomainException($berjalan === 'aktif'
                        ? 'Akun Anda masih memiliki penyewaan aktif. Hubungi Admin untuk pindah kamar.'
                        : 'Akun Anda sudah memiliki pemesanan yang menunggu pembayaran. Selesaikan atau hubungi Admin.');
                }
            } else {
                pastikan_identitas_login_baru($db, $akun, $email);
                kueri_pemesanan($db, "INSERT INTO users (username,password_hash,role,nama,status)
                    VALUES (?,?,'penghuni',?,'aktif')", [$akun, password_hash($password, PASSWORD_DEFAULT), $nama]);
                $userId = (int)$db->lastInsertId();
                kueri_pemesanan($db, 'INSERT INTO penghuni (user_id,nama,no_telepon,email) VALUES (?,?,?,?)',
                    [$userId, $nama, $telepon, $email === '' ? null : $email]);
                $penghuniId = (int)$db->lastInsertId();
            }
            kueri_pemesanan($db, 'INSERT INTO calon_penghuni (nama_lengkap,nomor_telepon,email,tanggal_daftar)
                VALUES (?,?,?,?)', [$nama, $telepon, $email === '' ? null : $email, tanggal_hari_ini()]);
            $calon = (int)$db->lastInsertId();
            // Harga dari baris kamar yang sudah dikunci, bukan dari browser.
            $harga = kueri_pemesanan($db, 'SELECT harga FROM kamar WHERE id = ?', [$kamarId])->fetchColumn();
            kueri_pemesanan($db, "INSERT INTO penyewaan
                (penghuni_id,kamar_id,harga_sewa_disepakati,hari_jatuh_tempo,tanggal_masuk,status,keterangan)
                VALUES (?,?,?,?,?,'menunggu_pembayaran','Menunggu pembayaran pertama')",
                [$penghuniId, $kamarId, $harga, (int)substr($tanggal, 8, 2), $tanggal]);
            $sewaId = (int)$db->lastInsertId();
            require_once __DIR__ . '/tagihan.php';
            buat_tagihan_pertama_pemesanan($db, $sewaId);
            $kode = 'KA-' . strtoupper(bin2hex(random_bytes(8)));
            kueri_pemesanan($db, 'INSERT INTO pemesanan (kode_pemesanan,calon_penghuni_id,kamar_id,
                tanggal_pengajuan,rencana_tanggal_masuk,catatan_pemesan,penyewaan_id) VALUES (?,?,?,?,?,?,?)',
                [$kode, $calon, $kamarId, date('Y-m-d H:i:s'), $tanggal, $catatan === '' ? null : $catatan, $sewaId]);
            return $kode;
        });
    } catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) === 1062) {
            throw new DomainException('Kamar baru saja dipesan atau username sudah dipakai. Periksa kembali pilihan Anda.', 0, $e);
        }
        throw $e;
    } finally {
        kueri_pemesanan($db, 'SELECT RELEASE_LOCK(?)', [$kunci]);
    }
}

/** Pemesanan alur online milik satu penghuni (riwayat tidak pernah dihapus). */
function pemesanan_penghuni(int $penghuniId): array
{
    return kueri_pemesanan(koneksi_database(), "SELECT m.id, m.kode_pemesanan, m.status, m.tanggal_pengajuan,
            m.rencana_tanggal_masuk, m.catatan_pemesan, m.catatan_admin, m.tanggal_diproses,
            k.nomor AS nomor_kamar, s.id AS penyewaan_id, s.status AS status_sewa, s.harga_sewa_disepakati,
            t.id AS tagihan_id, pb.id AS pembayaran_id, a.id AS pengajuan_menunggu_id, u.nama AS nama_admin
        FROM pemesanan m JOIN penyewaan s ON s.id = m.penyewaan_id JOIN kamar k ON k.id = m.kamar_id
        LEFT JOIN tagihan t ON t.id = (SELECT t2.id FROM tagihan t2 WHERE t2.penyewaan_id = s.id ORDER BY t2.periode LIMIT 1)
        LEFT JOIN pembayaran pb ON pb.tagihan_aktif_unik = t.id
        LEFT JOIN pengajuan_pembayaran a ON a.tagihan_menunggu_unik = t.id
        LEFT JOIN users u ON u.id = m.diproses_oleh
        WHERE s.penghuni_id = ? ORDER BY m.tanggal_pengajuan DESC, m.id DESC", [$penghuniId])->fetchAll();
}

/**
 * Admin membatalkan pemesanan online yang tidak dilanjutkan. Hanya untuk sewa yang
 * BELUM aktif dan tagihan pertama yang belum dibayar. Riwayat pemesanan, sewa, dan
 * tagihan tetap tersimpan (status 'dibatalkan'); kamar kembali TERSEDIA.
 * Urutan kunci sama dengan aktivasi: tagihan -> kamar -> penyewaan -> pemesanan.
 */
function batalkan_pemesanan_online(int $pemesananId, int $penghuniId, string $alasan, int $adminId): void
{
    $alasan = teks_pemesanan(['alasan' => $alasan], 'alasan', 255);
    if ($alasan === '') {
        throw new DomainException('Alasan pembatalan wajib diisi.');
    }
    transaksi_pemesanan(function (PDO $db) use ($pemesananId, $penghuniId, $alasan, $adminId) {
        $admin = kueri_pemesanan($db, "SELECT id FROM users WHERE id=? AND role='admin' AND status='aktif' LOCK IN SHARE MODE",
            [$adminId])->fetchColumn();
        if (!$admin) {
            throw new DomainException('Hanya Admin aktif yang dapat membatalkan pemesanan.');
        }
        $info = kueri_pemesanan($db, 'SELECT m.kamar_id, m.penyewaan_id FROM pemesanan m
            JOIN penyewaan s ON s.id = m.penyewaan_id WHERE m.id = ? AND s.penghuni_id = ?',
            [$pemesananId, $penghuniId])->fetch();
        if (!$info) {
            throw new DomainException('Pemesanan tidak ditemukan untuk penghuni ini.');
        }
        $tagihan = kueri_pemesanan($db, 'SELECT id FROM tagihan WHERE penyewaan_id = ? ORDER BY id FOR UPDATE',
            [$info['penyewaan_id']])->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tagihan as $tagihanId) {
            if (kueri_pemesanan($db, 'SELECT id FROM pembayaran WHERE tagihan_aktif_unik = ? FOR UPDATE', [$tagihanId])->fetchColumn()) {
                throw new DomainException('Tagihan pemesanan ini sudah dibayar. Pemesanan tidak dapat dibatalkan.');
            }
            if (kueri_pemesanan($db, 'SELECT id FROM pengajuan_pembayaran WHERE tagihan_menunggu_unik = ? FOR UPDATE', [$tagihanId])->fetchColumn()) {
                throw new DomainException('Masih ada bukti transfer yang menunggu verifikasi. Tolak atau terima pengajuan itu di menu Pembayaran terlebih dahulu.');
            }
        }
        kunci_kamar_pemesanan($db, (int)$info['kamar_id']);
        $sewa = kueri_pemesanan($db, 'SELECT status FROM penyewaan WHERE id = ? FOR UPDATE', [$info['penyewaan_id']])->fetchColumn();
        $pesan = kueri_pemesanan($db, 'SELECT status FROM pemesanan WHERE id = ? FOR UPDATE', [$pemesananId])->fetchColumn();
        if ($sewa !== 'menunggu_pembayaran' || $pesan !== 'menunggu') {
            throw new DomainException('Hanya pemesanan yang masih menunggu pembayaran pertama yang dapat dibatalkan.');
        }
        kueri_pemesanan($db, "UPDATE penyewaan SET status = 'dibatalkan', keterangan = ? WHERE id = ? AND status = 'menunggu_pembayaran'",
            [mb_substr('Pemesanan dibatalkan: ' . $alasan, 0, 255), $info['penyewaan_id']]);
        kueri_pemesanan($db, "UPDATE pemesanan SET status = 'dibatalkan', catatan_admin = ?, diproses_oleh = ?, tanggal_diproses = ?
            WHERE id = ? AND status = 'menunggu'", [$alasan, $adminId, date('Y-m-d H:i:s'), $pemesananId]);
    });
}

const SQL_RINCI_PEMESANAN = 'SELECT p.*, c.nama_lengkap, c.nomor_telepon, c.email,
    k.nomor AS nomor_kamar, k.harga AS harga_kamar, ' . SQL_KETERSEDIAAN_KAMAR . ' AS ketersediaan
    FROM pemesanan p JOIN calon_penghuni c ON c.id=p.calon_penghuni_id JOIN kamar k ON k.id=p.kamar_id';

function daftar_pemesanan(string $status = '', string $cari = ''): array
{
    $sql = SQL_RINCI_PEMESANAN . ' WHERE 1=1';
    $parameter = [];
    if ($status !== '') {
        $sql .= ' AND p.status = ?';
        $parameter[] = $status;
    }
    $cari = trim(preg_replace('/\s+/u', ' ', $cari) ?? $cari);
    if ($cari !== '') {
        // Kedua kolom memakai utf8mb4_unicode_ci. LOCATE juga mencari % dan _ secara harfiah.
        $sql .= " AND (LOCATE(?, p.kode_pemesanan) > 0
            OR LOCATE(?, REGEXP_REPLACE(c.nama_lengkap, '[[:space:]]+', ' ')) > 0)";
        array_push($parameter, $cari, $cari);
    }
    return kueri_pemesanan(koneksi_database(), $sql . ' ORDER BY p.tanggal_pengajuan DESC,p.id DESC', $parameter)->fetchAll();
}

/** Jumlah pemesanan online yang masih menunggu diproses Admin (untuk lencana notifikasi). */
function jumlah_pemesanan_menunggu(): int
{
    return (int) koneksi_database()->query("SELECT COUNT(*) FROM pemesanan WHERE status = 'menunggu'")->fetchColumn();
}

function detail_pemesanan(int $id): ?array
{
    $db = koneksi_database();
    $p = kueri_pemesanan($db, SQL_RINCI_PEMESANAN . ' WHERE p.id=?', [$id])->fetch();
    if (!$p || !$p['penyewaan_id']) {
        return $p ?: null;
    }

    // Gunakan sewa hasil konversi, termasuk bila kamar kini ditempati orang lain.
    $p['sewa'] = kueri_pemesanan($db, "SELECT s.penghuni_id, h.nama, s.status, s.tanggal_masuk,
            s.harga_sewa_disepakati, t.id AS tagihan_id, t.periode, t.jatuh_tempo
        FROM penyewaan s JOIN penghuni h ON h.id=s.penghuni_id
        LEFT JOIN tagihan t ON t.penyewaan_id=s.id AND t.periode=DATE_FORMAT(
            IF(DAY(s.tanggal_masuk) > s.hari_jatuh_tempo,
                DATE_ADD(s.tanggal_masuk, INTERVAL 1 MONTH), s.tanggal_masuk), '%Y-%m')
        WHERE s.id=? AND s.kamar_id=?", [$p['penyewaan_id'], $p['kamar_id']])->fetch() ?: null;
    return $p;
}

// Kamar menjadi kunci bersama untuk pengajuan publik, keputusan admin, dan penyewaan manual.
function kunci_pemesanan(PDO $db, int $id): array
{
    $kamarId = kueri_pemesanan($db, 'SELECT kamar_id FROM pemesanan WHERE id=?', [$id])->fetchColumn();
    if (!$kamarId) {
        throw new DomainException('Pemesanan tidak ditemukan.');
    }
    $kondisi = kunci_kamar_pemesanan($db, (int)$kamarId);
    $p = kueri_pemesanan($db, SQL_RINCI_PEMESANAN . ' WHERE p.id=? FOR UPDATE', [$id])->fetch();
    if (!$p || $p['penyewaan_id'] !== null) {
        throw new DomainException('Pemesanan sudah selesai atau tidak tersedia.');
    }
    return [$p, $kondisi];
}

function keputusan_pemesanan(int $id, string $aksi, string $catatan, int $adminId): void
{
    $status = ['setujui'=>'disetujui', 'tolak'=>'ditolak', 'batalkan'=>'dibatalkan'][$aksi] ?? null;
    $catatan = teks_pemesanan(['catatan'=>$catatan], 'catatan', 500);
    transaksi_pemesanan(function (PDO $db) use ($id, $adminId, $status, $catatan) {
        [$p, $kondisi] = kunci_pemesanan($db, $id);
        if ($status === null || $p['status'] !== ($status === 'dibatalkan' ? 'disetujui' : 'menunggu')) {
            throw new DomainException('Keputusan tidak sesuai status pemesanan terbaru.');
        }
        if ($status === 'disetujui') {
            pastikan_kamar_bebas($db, (int)$p['kamar_id'], $kondisi);
        }
        kueri_pemesanan($db, 'UPDATE pemesanan SET status=?,catatan_admin=?,diproses_oleh=?,tanggal_diproses=? WHERE id=?',
            [$status,$catatan === '' ? null : $catatan,$adminId,date('Y-m-d H:i:s'),$id]);
    });
}

/** Calon hanya menyampaikan kontak. Admin harus memeriksa identitas sebelum memakai profil lama. */
function profil_dengan_kontak(PDO $db, array $p, bool $kunci = false): array
{
    $internasional = kontak_pemesanan($p['nomor_telepon']);
    $lokal = str_starts_with($internasional, '62') ? '0' . substr($internasional, 2) : $internasional;
    $sql = "SELECT h.id,h.nama AS nama_lengkap,h.no_telepon,h.user_id,u.username
        FROM penghuni h LEFT JOIN users u ON u.id=h.user_id
        WHERE REPLACE(REPLACE(REPLACE(h.no_telepon,'+',''),'-',''),' ','') IN (?,?)
        OR (? IS NOT NULL AND (h.email=? OR u.username=?)) ORDER BY h.id";
    $email = $p['email'];
    return kueri_pemesanan($db, $sql . ($kunci ? ' FOR UPDATE' : ''),
        [$internasional,$lokal,$email,$email,$email])->fetchAll();
}

function pilihan_penghuni_pemesanan(int $id): array
{
    $p = detail_pemesanan($id);
    return $p ? profil_dengan_kontak(koneksi_database(), $p) : [];
}

function aktifkan_pemesanan(int $id, array $form, int $adminId): int
{
    return transaksi_pemesanan(function (PDO $db) use ($id, $form, $adminId) {
        [$p, $kondisi] = kunci_pemesanan($db, $id);
        if ($p['status'] !== 'disetujui' || $kondisi !== 'aktif') {
            throw new DomainException('Aktivasi memerlukan pemesanan disetujui pada kamar yang masih aktif.');
        }
        $pilihan = filter_var($form['penghuni_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
        $cocok = array_column(profil_dengan_kontak($db, $p, true), null, 'id');
        $profil = $cocok[$pilihan] ?? null;
        if ($pilihan === false || ($pilihan === 0 && $cocok) ||
            ($pilihan > 0 && (!$profil || ($form['identitas_terverifikasi'] ?? '') !== '1'))) {
            throw new DomainException('Periksa identitas dan pilih profil yang sesuai sebelum melanjutkan.');
        }
        $akunLama = $profil['user_id'] ?? null;
        $nilai = [
            'nama' => $profil['nama_lengkap'] ?? $p['nama_lengkap'],
            'no_telepon' => $profil['no_telepon'] ?? $p['nomor_telepon'],
            'akun' => $akunLama ? $profil['username'] : teks_pemesanan($form, 'akun', 50),
            'sewa_aktif' => '', 'mulai_sewa' => '1', 'kamar_id' => $p['kamar_id'],
            'tanggal_masuk' => teks_pemesanan($form, 'tanggal_masuk', 10),
            'harga_sewa_disepakati' => teks_pemesanan($form, 'harga_sewa_disepakati', 13),
            'hari_jatuh_tempo' => teks_pemesanan($form, 'hari_jatuh_tempo', 2),
        ];
        $password = !$akunLama && is_string($form['password'] ?? null) ? $form['password'] : '';
        $penghuni = simpan_penghuni($pilihan ?: null, $nilai, $password, $adminId, $id);
        if (!$profil && $p['email'] !== null) {
            $konflik = kueri_pemesanan($db, 'SELECT u.id FROM users u JOIN penghuni h ON h.id=?
                WHERE u.username=? AND u.id<>h.user_id FOR UPDATE', [$penghuni,$p['email']])->fetchColumn();
            if ($konflik) {
                throw new DomainException('Email terkait dengan akun lain. Periksa kembali identitas pemesan.');
            }
            kueri_pemesanan($db, 'UPDATE penghuni SET email=? WHERE id=?', [$p['email'],$penghuni]);
        }
        $sewa = kueri_pemesanan($db, 'SELECT id FROM penyewaan WHERE kamar_aktif_unik=? AND penghuni_id=? FOR UPDATE',
            [$p['kamar_id'],$penghuni])->fetchColumn();
        if (!$sewa) {
            throw new LogicException('Relasi penyewaan belum tersimpan.');
        }
        kueri_pemesanan($db, 'UPDATE pemesanan SET penyewaan_id=? WHERE id=?', [$sewa,$id]);
        return (int)$sewa;
    });
}

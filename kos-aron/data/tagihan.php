<?php
require_once __DIR__ . '/penghuni.php';

const SQL_RIWAYAT_TAGIHAN = 'SELECT t.*, s.penghuni_id, s.status AS status_sewa, s.hari_jatuh_tempo,
    p.nama AS nama_penghuni, k.nomor AS nomor_kamar,
    CASE WHEN pb.nominal_dibayar = t.jumlah THEN pb.tanggal_bayar END AS tanggal_bayar,
    a.id AS pengajuan_id, a.status_verifikasi AS status_pengajuan, a.catatan_admin AS alasan_pengajuan,
    pb.id AS pembayaran_sah_id FROM tagihan t JOIN penyewaan s ON s.id = t.penyewaan_id
    JOIN penghuni p ON p.id = s.penghuni_id JOIN kamar k ON k.id = s.kamar_id
    LEFT JOIN pembayaran pb ON pb.tagihan_aktif_unik = t.id
    LEFT JOIN pengajuan_pembayaran a ON a.id=(SELECT us.id FROM pengajuan_pembayaran us
        WHERE us.tagihan_id=t.id AND us.penghuni_id=s.penghuni_id ORDER BY us.id DESC LIMIT 1)';

function data_tagihan(): array
{
    return koneksi_database()->query(SQL_RIWAYAT_TAGIHAN . ' ORDER BY t.periode DESC, k.nomor, t.id')->fetchAll();
}

function status_tagihan(array $tagihan, ?string $hariIni = null): string
{
    if ($tagihan['tanggal_bayar'] !== null) {
        return 'lunas';
    }
    // Tagihan pertama dari pemesanan yang dibatalkan Admin tidak lagi ditagihkan.
    if (($tagihan['status_sewa'] ?? null) === 'dibatalkan') {
        return 'dibatalkan';
    }
    return ($hariIni ?? tanggal_hari_ini()) > $tagihan['jatuh_tempo'] ? 'terlambat' : 'belum_bayar';
}

function lengkapi_tagihan(array $tagihan): array
{
    $tagihan['status'] = status_tagihan($tagihan);
    return $tagihan;
}

function get_semua_tagihan(): array
{
    return array_map('lengkapi_tagihan', data_tagihan());
}

/** Tagihan terbaru (untuk dashboard). */
function get_tagihan_terbaru(int $batas, ?string $periode = null): array
{
    $sql = SQL_RIWAYAT_TAGIHAN . ($periode === null ? '' : ' WHERE t.periode=?')
        . ' ORDER BY t.periode DESC,t.id DESC LIMIT ?';
    $stmt = koneksi_database()->prepare($sql);
    if ($periode !== null) {
        $stmt->bindValue(1, $periode);
    }
    $stmt->bindValue($periode === null ? 1 : 2, $batas, PDO::PARAM_INT);
    $stmt->execute();
    return array_map('lengkapi_tagihan', $stmt->fetchAll());
}

/** Satu tagihan (sudah dilengkapi) berdasarkan id, atau null. */
function get_tagihan_by_id(int $id): ?array
{
    $stmt = koneksi_database()->prepare(SQL_RIWAYAT_TAGIHAN . ' WHERE t.id = ?');
    $stmt->execute([$id]);
    $tagihan = $stmt->fetch();
    return $tagihan ? lengkapi_tagihan($tagihan) : null;
}

/** Semua tagihan milik satu penghuni, periode terbaru di atas. */
function get_tagihan_by_penghuni(int $penghuniId, string $pola = '%'): array
{
    $stmt = koneksi_database()->prepare(SQL_RIWAYAT_TAGIHAN . ' WHERE s.penghuni_id = ? AND t.periode LIKE ? ORDER BY t.periode DESC, t.id DESC');
    $stmt->execute([$penghuniId, $pola]);
    return array_map('lengkapi_tagihan', $stmt->fetchAll());
}

/** Ringkasan sewa aktif. Riwayat sewa sebelumnya hanya muncul di daftar lengkap. */
function get_tagihan_berjalan(int $penghuniId, bool $sertakanTerbaru = false): ?array
{
    $periode = substr(tanggal_hari_ini(), 0, 7);
    $sql = SQL_RIWAYAT_TAGIHAN . " WHERE s.penghuni_id = ? AND s.status IN ('aktif','menunggu_pembayaran')";
    $params = [$penghuniId, $periode];
    if ($sertakanTerbaru) {
        $sql .= ' ORDER BY (pb.id IS NULL) DESC, (t.periode=?) DESC, (t.periode<=?) DESC,
            CASE WHEN t.periode>? THEN t.periode END ASC, t.periode DESC, t.id DESC LIMIT 1';
        array_push($params, $periode, $periode);
    } else {
        $sql .= ' AND t.periode=? LIMIT 1';
    }
    $stmt = koneksi_database()->prepare($sql);
    $stmt->execute($params);
    $baris = $stmt->fetch();
    return $baris ? lengkapi_tagihan($baris) : null;
}

/**
 * Semua tagihan yang BELUM lunas (belum_bayar atau terlambat), periode terbaru
 * di atas. Dipakai sebagai pilihan pada form "Catat Pembayaran".
 */
function get_tagihan_belum_lunas(): array
{
    return array_values(array_filter(get_semua_tagihan(), fn ($t) => !in_array($t['status'], ['lunas', 'dibatalkan'], true)));
}

/** Jatuh tempo bulan $periode untuk hari acuan sewa. Hari 29–31 memakai hari terakhir bulan pendek. */
function jatuh_tempo_periode(string $periode, int $hariAcuan): string
{
    $akhir = akhir_bulan_tagihan($periode);
    return sprintf('%s-%02d', $periode, min($hariAcuan, (int)substr($akhir, -2)));
}

function periode_berikutnya(string $periode): string
{
    return (new DateTimeImmutable($periode . '-01'))->modify('+1 month')->format('Y-m');
}

/**
 * Rentang satu siklus tagihan: dari jatuh tempo periode ini sampai sehari sebelum
 * jatuh tempo periode berikutnya. Contoh: mulai 14 Des 2026 -> 14 Des 2026 s.d. 13 Jan 2027.
 *
 * @return array{0:string,1:string}
 */
function rentang_periode_tagihan(array $tagihan): array
{
    $hari = (int)($tagihan['hari_jatuh_tempo'] ?? 0) ?: (int)substr($tagihan['jatuh_tempo'], 8, 2);
    $berikutnya = jatuh_tempo_periode(periode_berikutnya($tagihan['periode']), $hari);
    $akhir = (new DateTimeImmutable($berikutnya))->modify('-1 day')->format('Y-m-d');
    return [$tagihan['jatuh_tempo'], $akhir];
}

/** Kalender lengkap, termasuk tahun berjalan dan tahun tanpa transaksi bulan tertentu. */
function tahun_tagihan(?int $penghuniId = null): array
{
    $sql = 'SELECT DISTINCT LEFT(t.periode,4) FROM tagihan t';
    if ($penghuniId !== null) {
        $sql .= ' JOIN penyewaan s ON s.id=t.penyewaan_id WHERE s.penghuni_id=?';
    }
    $stmt = koneksi_database()->prepare($sql);
    $stmt->execute($penghuniId === null ? [] : [$penghuniId]);
    $tahun = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $tahun[] = substr(tanggal_hari_ini(), 0, 4);
    rsort($tahun);
    return array_unique($tahun);
}

function daftar_periode_tagihan(): array
{
    $periode = [];
    foreach (tahun_tagihan() as $tahun) {
        for ($bulan = 12; $bulan >= 1; $bulan--) {
            $periode[] = sprintf('%s-%02d', $tahun, $bulan);
        }
    }
    return $periode;
}

function filter_periode_tagihan(array $input): array
{
    $tahun = $input['tahun'] ?? '';
    $bulan = $input['bulan'] ?? '';
    $lama = $input['periode_pengajuan'] ?? $input['periode'] ?? '';
    if (!isset($input['tahun'], $input['bulan']) && is_string($lama)
        && preg_match('/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/D', $lama)) {
        [$tahun, $bulan] = explode('-', $lama);
    }
    $tahun = is_string($tahun) && preg_match('/^[1-9][0-9]{3}$/D', $tahun) ? $tahun : '';
    $bulan = is_string($bulan) && preg_match('/^(0?[1-9]|1[0-2])$/D', $bulan) ? sprintf('%02d', $bulan) : '';
    $pola = ($tahun ?: '____') . '-' . ($bulan ?: '__');
    return [$bulan, $tahun, $pola];
}

/** Satu periode kalender MySQL, misalnya 2026-11. */
function akhir_bulan_tagihan(string $periode): string
{
    if (!preg_match('/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/D', $periode)) {
        throw new DomainException('Pilih bulan dan tahun yang valid.');
    }
    return (new DateTimeImmutable($periode . '-01'))->format('Y-m-t');
}

/** Data yang ditinjau admin. Saat konfirmasi, baca ulang satu penyewaan dengan kunci transaksi. */
function calon_tagihan(string $periode, ?int $sewaId = null, bool $kunci = false): array
{
    $akhir = akhir_bulan_tagihan($periode);
    $sql = "SELECT s.id AS penyewaan_id, s.penghuni_id, s.kamar_id, p.nama, k.nomor,
                s.tanggal_masuk, s.tanggal_keluar, s.hari_jatuh_tempo, s.harga_sewa_disepakati,
                t.id AS tagihan_id, t.jumlah AS jumlah_lama, t.jatuh_tempo AS tempo_lama
            FROM penyewaan s JOIN penghuni p ON p.id = s.penghuni_id JOIN kamar k ON k.id = s.kamar_id
            LEFT JOIN tagihan t ON t.penyewaan_id = s.id AND t.periode = ?
            WHERE s.status = 'aktif' AND s.tanggal_masuk <= ?
                AND (s.tanggal_keluar IS NULL OR s.tanggal_keluar >= ?)";
    $params = [$periode, $akhir, $periode . '-01'];
    if ($sewaId !== null) {
        $sql .= ' AND s.id = ?';
        $params[] = $sewaId;
    }
    $sql .= ' ORDER BY s.id';
    if ($kunci) {
        $sql .= ' FOR UPDATE';
    }
    $stmt = koneksi_database()->prepare($sql);
    $stmt->execute($params);
    $hasil = [];
    foreach ($stmt as $sewa) {
        $hari = min((int)$sewa['hari_jatuh_tempo'], (int)substr($akhir, -2));
        $tempo = sprintf('%s-%02d', $periode, $hari);
        if ($tempo < $sewa['tanggal_masuk'] || ($sewa['tanggal_keluar'] !== null && $tempo > $sewa['tanggal_keluar'])) {
            continue;
        }
        $hasil[] = [
            'penyewaan_id' => (int)$sewa['penyewaan_id'],
            'penghuni_id' => (int)$sewa['penghuni_id'],
            'kamar_id' => (int)$sewa['kamar_id'],
            'nama' => $sewa['nama'],
            'nomor' => $sewa['nomor'],
            'hari_jatuh_tempo' => (int)$sewa['hari_jatuh_tempo'],
            'jumlah' => $sewa['jumlah_lama'] ?? $sewa['harga_sewa_disepakati'],
            'jatuh_tempo' => $sewa['tempo_lama'] ?? $tempo,
            'sudah_ada' => $sewa['tagihan_id'] !== null,
        ];
    }
    return $hasil;
}

function siapkan_insert_tagihan(PDO $db): PDOStatement
{
    return $db->prepare('INSERT INTO tagihan (penyewaan_id, periode, jumlah, jatuh_tempo, keterangan, dibuat_oleh)
        VALUES (?, ?, ?, ?, ?, ?)');
}

/**
 * Tagihan pertama alur pemesanan: dibuat SEKALI di transaksi pemesanan, untuk sewa
 * berstatus menunggu_pembayaran. Jatuh tempo = tanggal mulai sewa yang disepakati,
 * nominal = harga sewa tersimpan (bukan input browser). Unik (penyewaan_id, periode)
 * menolak duplikat.
 */
function buat_tagihan_pertama_pemesanan(PDO $db, int $sewaId): int
{
    if (!$db->inTransaction()) {
        throw new LogicException('Tagihan pertama memerlukan transaksi pemesanan.');
    }
    $stmt = $db->prepare("SELECT tanggal_masuk, harga_sewa_disepakati FROM penyewaan
        WHERE id=? AND status='menunggu_pembayaran' FOR UPDATE");
    $stmt->execute([$sewaId]);
    $sewa = $stmt->fetch();
    if (!$sewa) {
        throw new LogicException('Sewa pemesanan tidak ditemukan.');
    }
    $stmt = $db->prepare('SELECT COUNT(*) FROM tagihan WHERE penyewaan_id=?');
    $stmt->execute([$sewaId]);
    if ((int)$stmt->fetchColumn() > 0) {
        throw new LogicException('Tagihan pertama sudah ada.');
    }
    siapkan_insert_tagihan($db)->execute([$sewaId, substr($sewa['tanggal_masuk'], 0, 7),
        $sewa['harga_sewa_disepakati'], $sewa['tanggal_masuk'], 'Tagihan pertama pemesanan kamar', null]);
    return (int)$db->lastInsertId();
}

/**
 * Tagihan bulan berikutnya untuk sewa AKTIF hasil pemesanan online, mengikuti hari
 * mulai sewa. Dibuat paling lambat H-7 jatuh tempo, satu periode setelah tagihan
 * terakhir (tanpa membuat 12 bulan sekaligus). Sewa lama (input manual Admin) tetap
 * memakai fitur "Buat Tagihan" agar data lama tidak dikonversi otomatis.
 */
function buat_tagihan_lanjutan_otomatis(PDO $db, string $hari): int
{
    $batas = (new DateTimeImmutable($hari))->modify('+7 days')->format('Y-m-d');
    $daftar = $db->query("SELECT s.id, s.tanggal_keluar, s.hari_jatuh_tempo, s.harga_sewa_disepakati,
            MAX(t.periode) AS periode_terakhir
        FROM penyewaan s JOIN pemesanan m ON m.penyewaan_id = s.id
        JOIN tagihan t ON t.penyewaan_id = s.id
        WHERE s.status = 'aktif' GROUP BY s.id")->fetchAll();
    $insert = $db->prepare("INSERT INTO tagihan (penyewaan_id, periode, jumlah, jatuh_tempo, keterangan, dibuat_oleh)
        VALUES (?, ?, ?, ?, 'Tagihan bulanan otomatis', NULL) ON DUPLICATE KEY UPDATE id = id");
    $dibuat = 0;
    foreach ($daftar as $sewa) {
        $periode = $sewa['periode_terakhir'];
        // Batas 12 putaran hanya pengaman bila penjadwal lama tidak berjalan.
        for ($i = 0; $i < 12; $i++) {
            $periode = periode_berikutnya($periode);
            $tempo = jatuh_tempo_periode($periode, (int)$sewa['hari_jatuh_tempo']);
            if ($tempo > $batas || ($sewa['tanggal_keluar'] !== null && $tempo > $sewa['tanggal_keluar'])) {
                break;
            }
            $insert->execute([$sewa['id'], $periode, $sewa['harga_sewa_disepakati'], $tempo]);
            $dibuat += $insert->rowCount() === 1 ? 1 : 0;
        }
    }
    return $dibuat;
}

/**
 * Generator harian: tagihan lanjutan + notifikasi jatuh tempo. Dijalankan oleh
 * database/buat-notifikasi.php (Task Scheduler) dan, sebagai cadangan, sekali per hari
 * saat dashboard Admin / halaman penghuni dibuka. Aman dijalankan berulang.
 *
 * @return array{tagihan:int, notifikasi:int}|null null bila hari ini sudah dijalankan
 */
function jalankan_otomasi_tagihan(?string $hari = null, bool $paksa = false): ?array
{
    $hari ??= tanggal_hari_ini();
    $db = koneksi_database();
    $kunciPengaturan = 'otomasi_tagihan_terakhir';
    if (!$paksa) {
        $stmt = $db->prepare('SELECT nilai FROM pengaturan WHERE kunci = ?');
        $stmt->execute([$kunciPengaturan]);
        if ($stmt->fetchColumn() === $hari) {
            return null;
        }
    }
    $kunci = hash('sha256', DB_NAME . '/otomasi-tagihan');
    $stmt = $db->prepare('SELECT GET_LOCK(?, 0)');
    $stmt->execute([$kunci]);
    if (!(int)$stmt->fetchColumn()) {
        return null; // Proses lain sedang menjalankan generator.
    }
    try {
        $db->beginTransaction();
        $hasil = ['tagihan' => buat_tagihan_lanjutan_otomatis($db, $hari),
            'notifikasi' => buat_notifikasi_tagihan($db, $hari)];
        $db->prepare('INSERT INTO pengaturan (kunci, nilai) VALUES (?, ?) ON DUPLICATE KEY UPDATE nilai = ?')
            ->execute([$kunciPengaturan, $hari, $hari]);
        $db->commit();
        return $hasil;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    } finally {
        $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$kunci]);
    }
}

/** Pemanggil halaman web: kegagalan generator tidak boleh menggagalkan halaman. */
function jalankan_otomasi_tagihan_aman(): void
{
    try {
        jalankan_otomasi_tagihan();
    } catch (Throwable $e) {
        error_log('[Kos Aron] Otomasi tagihan gagal: ' . get_class($e) . ' ' . $e->getCode());
    }
}

/** Ikut transaksi aktivasi. Gunakan bulan berikutnya bila tempo bulan masuk sudah lewat. */
function buat_tagihan_pertama(PDO $db, int $sewaId, string $tanggalMasuk, int $adminId): void
{
    if (!$db->inTransaction()) {
        throw new LogicException('Tagihan pertama memerlukan transaksi aktivasi.');
    }
    $periode = substr($tanggalMasuk, 0, 7);
    $calon = calon_tagihan($periode, $sewaId, true)[0] ?? null;
    if ($calon === null) {
        $periode = (new DateTimeImmutable($periode . '-01'))->modify('+1 month')->format('Y-m');
        $calon = calon_tagihan($periode, $sewaId, true)[0] ?? null;
    }
    if (!$calon) {
        throw new DomainException('Tagihan pertama gagal dibuat. Periksa tanggal mulai dan jatuh tempo sewa.');
    }
    if (!$calon['sudah_ada']) {
        siapkan_insert_tagihan($db)->execute([$sewaId, $periode, $calon['jumlah'], $calon['jatuh_tempo'], null, $adminId]);
    }
}

/** Hanya baris dalam pratinjau sesi yang boleh dibuat. Kegagalan SQL membatalkan seluruh transaksi. */
function konfirmasi_tagihan(array $pratinjau, int $adminId): array
{
    $db = koneksi_database();
    $baris = $pratinjau['baris'];
    $hasil = ['berhasil' => 0, 'dilewati' => 0, 'gagal' => 0];
    // Baris yang sejak awal diberi label "dilewati" tidak pernah ditulis.
    $baru = array_filter($baris, fn ($r) => !$r['sudah_ada']);
    $hasil['dilewati'] = count($baris) - count($baru);
    try {
        $db->beginTransaction();
        $insert = siapkan_insert_tagihan($db);
        foreach ($baru as $lama) {
            $sekarang = calon_tagihan($pratinjau['periode'], $lama['penyewaan_id'], true)[0] ?? null;
            if ($sekarang !== null && $sekarang['sudah_ada']) {
                $hasil['dilewati']++;
                continue;
            }
            if ($sekarang !== $lama) {
                // Sewa berakhir atau data yang diperiksa admin berubah.
                $hasil['gagal']++;
                continue;
            }
            try {
                $insert->execute([$lama['penyewaan_id'], $pratinjau['periode'], $sekarang['jumlah'],
                    $sekarang['jatuh_tempo'], $pratinjau['keterangan'], $adminId]);
                $hasil['berhasil']++;
            } catch (PDOException $e) {
                if ((int)($e->errorInfo[1] ?? 0) !== 1062) {
                    throw $e;
                }
                $hasil['dilewati']++;
            }
        }
        $db->commit();
    } catch (PDOException $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('Konfirmasi tagihan gagal. SQLSTATE ' . $e->getCode());
        $hasil['berhasil'] = 0;
        $hasil['gagal'] = count($baris) - $hasil['dilewati'];
    }
    return $hasil;
}

/** Semua faktur pada periode tagihan, termasuk riwayat sewa selesai. Ikatan unik mencegah penghitungan ganda. */
function ringkasan_tagihan_periode(?string $periode = null, ?string $akhir = null, ?int $penghuniId = null, ?string $pola = null): array
{
    $sql = "SELECT COUNT(*) jumlah, COUNT(CASE WHEN s.status='aktif' THEN 1 END) jumlah_aktif,
        COALESCE(SUM(t.jumlah),0) total, COUNT(pb.id) jumlah_bayar, COALESCE(SUM(pb.nominal_dibayar),0) total_bayar,
        COUNT(*)-COUNT(pb.id) belum_lunas_jumlah, COALESCE(SUM(IF(pb.id IS NULL,t.jumlah,0)),0) belum_lunas_total,
        COUNT(CASE WHEN pb.id IS NULL AND t.jatuh_tempo < ? THEN 1 END) terlambat,
        COUNT(CASE WHEN pb.id IS NULL AND t.jatuh_tempo BETWEEN ? AND ? THEN 1 END) dekat,
        COUNT(a.id) menunggu
        FROM tagihan t JOIN penyewaan s ON s.id=t.penyewaan_id
        LEFT JOIN pembayaran pb ON pb.tagihan_aktif_unik=t.id AND pb.nominal_dibayar=t.jumlah
        LEFT JOIN pengajuan_pembayaran a ON a.tagihan_menunggu_unik=t.id WHERE s.status<>'dibatalkan'";
    $hari = tanggal_hari_ini();
    $params = [$hari,$hari,batas_pengingat_tagihan($hari)];
    if ($periode !== null) {
        $sql .= ' AND t.periode BETWEEN ? AND ?';
        array_push($params, $periode, $akhir ?? $periode);
    }
    if ($pola !== null) {
        $sql .= ' AND t.periode LIKE ?';
        $params[] = $pola;
    }
    if ($penghuniId !== null) {
        $sql .= ' AND s.penghuni_id=?';
        $params[] = $penghuniId;
    }
    $stmt = koneksi_database()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch();
}

function ringkasan_tagihan_belum_lunas(): array
{
    $hasil = ringkasan_tagihan_periode();
    return ['jumlah'=>$hasil['belum_lunas_jumlah'], 'total'=>$hasil['belum_lunas_total'], 'terlambat'=>$hasil['terlambat']];
}

require_once __DIR__ . '/pembayaran.php';

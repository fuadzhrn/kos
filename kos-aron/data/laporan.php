<?php
require_once __DIR__ . '/pembayaran.php';

/** Ringkasan dan daftar mencakup tagihan lunas maupun belum lunas pada periode yang sama. */
function data_laporan(string $pola, string $tanggalKamar): array
{
    $db = koneksi_database();
    $db->beginTransaction();
    try {
        $ringkasan = ringkasan_tagihan_periode(pola: $pola);
        $stmt = $db->prepare(SQL_RIWAYAT_TAGIHAN . ' WHERE t.periode LIKE ? ORDER BY t.periode DESC, k.nomor, t.id');
        $stmt->execute([$pola]);
        $tagihan = array_map('lengkapi_tagihan', $stmt->fetchAll());

        // Pada hari pindah, penyewa yang mulai paling akhir mewakili kamar itu.
        $stmt = $db->prepare("WITH hunian AS (
            SELECT s.*, ROW_NUMBER() OVER (PARTITION BY kamar_id ORDER BY tanggal_masuk DESC, id DESC) AS urutan
            FROM penyewaan s WHERE s.status IN ('aktif','selesai') -- pemesanan menunggu/batal belum menghuni
                AND (tanggal_masuk <= ? OR (s.status = 'aktif' AND ? = ?)) -- hari ini: sewa aktif mulai mendatang
                AND (tanggal_keluar IS NULL OR tanggal_keluar > ?)
        ), inventaris AS (
            SELECT k.nomor, COALESCE(h.harga_sewa_disepakati,k.harga) harga, p.nama,
                CASE WHEN ? = ? THEN " . SQL_KETERSEDIAAN_KAMAR . "
                     WHEN h.id IS NOT NULL THEN 'terisi' ELSE 'kosong' END AS status
            FROM kamar k LEFT JOIN hunian h ON h.kamar_id = k.id AND h.urutan = 1
            LEFT JOIN penghuni p ON p.id = h.penghuni_id
            WHERE DATE(k.created_at) <= ? OR EXISTS (
                SELECT 1 FROM penyewaan lama WHERE lama.kamar_id = k.id AND lama.tanggal_masuk <= ?)
        ) SELECT inventaris.*, COUNT(*) OVER () total, SUM(status='terisi') OVER () terisi,
            SUM(status='kosong') OVER () kosong, SUM(status='dipesan') OVER () dipesan, SUM(status='perawatan') OVER () perawatan FROM inventaris ORDER BY nomor");
        $hariIni = tanggal_hari_ini();
        $stmt->execute([$tanggalKamar, $tanggalKamar, $hariIni, $tanggalKamar, $tanggalKamar, $hariIni, $tanggalKamar, $tanggalKamar]);
        $kamar = $stmt->fetchAll();
        $db->commit();
        return [$ringkasan, $tagihan, $kamar];
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

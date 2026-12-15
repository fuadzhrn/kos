-- Alur final: akun + pemesanan + tagihan pertama dibuat bersamaan,
-- penyewaan aktif setelah pembayaran pertama disetujui Admin.
-- Jalankan SETELAH migrasi-pemesanan-pembayaran-pertama.sql dan setelah backup.
-- Tidak menghapus data. Tidak mengubah penyewaan lama.
-- Jalankan dengan: mysql --default-character-set=utf8mb4 -uroot db_kos_aron < file.sql

-- 1. Status 'dibatalkan' untuk sewa yang belum pernah aktif (pemesanan batal).
--    Riwayat tetap tersimpan; kamar dilepas karena tidak lagi ditahan.
ALTER TABLE penyewaan
    MODIFY status ENUM('aktif','menunggu_pembayaran','selesai','dibatalkan')
        NOT NULL DEFAULT 'aktif';

-- 2. Kamar DIPESAN hanya selama pemesanan belum selesai:
--    - alur baru : status 'menunggu' dengan sewa menunggu pembayaran;
--    - alur lama : status 'disetujui' yang belum dikonversi menjadi sewa.
--    Setelah pembayaran pertama disetujui (status 'disetujui' + penyewaan_id),
--    kamar tidak lagi "ditahan" melainkan TERISI lewat penyewaan aktif.
ALTER TABLE pemesanan
    DROP INDEX uq_pemesanan_tahan,
    DROP COLUMN kamar_ditahan_unik,
    ADD COLUMN kamar_ditahan_unik BIGINT UNSIGNED GENERATED ALWAYS AS (CASE
        WHEN status = 'menunggu' AND penyewaan_id IS NOT NULL THEN kamar_id
        WHEN status = 'disetujui' AND penyewaan_id IS NULL THEN kamar_id
        END) STORED,
    ADD UNIQUE KEY uq_pemesanan_tahan (kamar_ditahan_unik);

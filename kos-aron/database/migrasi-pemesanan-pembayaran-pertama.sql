-- Alur baru: akun dan tagihan pertama dibuat saat pemesanan.
-- Jalankan setelah backup database development.
ALTER TABLE penyewaan
    MODIFY status ENUM('aktif','menunggu_pembayaran','selesai')
        NOT NULL DEFAULT 'aktif';

ALTER TABLE pemesanan
    DROP INDEX uq_pemesanan_tahan,
    DROP COLUMN kamar_ditahan_unik,
    ADD COLUMN kamar_ditahan_unik BIGINT UNSIGNED GENERATED ALWAYS AS
        (CASE WHEN status IN ('menunggu','disetujui') THEN kamar_id END) STORED,
    ADD UNIQUE KEY uq_pemesanan_tahan (kamar_ditahan_unik);

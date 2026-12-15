-- Tambahkan penanda agar password sementara wajib diganti pada login berikutnya.
-- Migrasi ini tidak mengubah password atau data transaksi yang sudah ada.
ALTER TABLE users
    ADD COLUMN password_reset_required TINYINT(1) NOT NULL DEFAULT 0
        AFTER password_hash;

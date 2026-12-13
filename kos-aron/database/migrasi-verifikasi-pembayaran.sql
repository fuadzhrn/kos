ALTER TABLE pengajuan_pembayaran
    ADD COLUMN pembayaran_id BIGINT UNSIGNED NULL,
    ADD UNIQUE KEY uq_pengajuan_pembayaran_sah (pembayaran_id),
    ADD CONSTRAINT fk_pengajuan_pembayaran_sah FOREIGN KEY (pembayaran_id) REFERENCES pembayaran(id);

ALTER TABLE pembayaran_audit
    MODIFY pembayaran_id BIGINT UNSIGNED NULL,
    MODIFY aksi ENUM('catat','koreksi','batal','terima','tolak') NOT NULL,
    ADD COLUMN pengajuan_id BIGINT UNSIGNED NULL,
    ADD UNIQUE KEY uq_audit_keputusan_pengajuan (pengajuan_id),
    ADD CONSTRAINT fk_audit_pengajuan FOREIGN KEY (pengajuan_id) REFERENCES pengajuan_pembayaran(id),
    ADD CONSTRAINT chk_audit_referensi CHECK (
        (aksi='tolak' AND pengajuan_id IS NOT NULL AND pembayaran_id IS NULL)
        OR (aksi='terima' AND pengajuan_id IS NOT NULL AND pembayaran_id IS NOT NULL)
        OR (aksi IN ('catat','koreksi','batal') AND pembayaran_id IS NOT NULL AND pengajuan_id IS NULL)
    );

ALTER TABLE notifikasi MODIFY tipe ENUM('pengingat','terlambat','lunas','verifikasi') NOT NULL;

-- ============================================================
-- Sistem Informasi Kos Aron — Skema Database
-- db_kos_aron
-- ----------------------------------------------------------
-- File ini adalah SATU-SATUNYA sumber struktur database setelah
-- revisi alur (registrasi+pemesanan, pembayaran, aktivasi penyewaan).
-- Seluruh migrasi tahap pengembangan sudah DIGABUNG ke sini, jadi
-- cukup jalankan file ini untuk membuat database baru yang lengkap.
--
-- Nominal uang memakai DECIMAL(12,2); larangan nilai negatif dijaga
-- lewat CHECK constraint.
--
-- Urutan CREATE TABLE mengikuti dependensi FK (induk dahulu).
-- DROP TABLE di awal membuat file aman dijalankan ulang HANYA pada
-- database pengujian/baru — JANGAN jalankan ulang pada database yang
-- sudah berisi data sungguhan (lihat docs/05-panduan-import-database.md).
-- ============================================================

CREATE DATABASE IF NOT EXISTS db_kos_aron
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE db_kos_aron;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS notifikasi;
DROP TABLE IF EXISTS pembayaran_audit;
DROP TABLE IF EXISTS pemesanan;
DROP TABLE IF EXISTS pengajuan_pembayaran;
DROP TABLE IF EXISTS pembayaran;
DROP TABLE IF EXISTS tagihan;
DROP TABLE IF EXISTS penyewaan;
DROP TABLE IF EXISTS calon_penghuni;
DROP TABLE IF EXISTS penghuni;
DROP TABLE IF EXISTS kamar;
DROP TABLE IF EXISTS pengaturan;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- 1. users — akun login admin & penghuni
--    password_reset_required: 1 memaksa penghuni mengganti password
--    sementara (hasil reset Admin) pada login berikutnya.
-- ------------------------------------------------------------
CREATE TABLE users (
    id                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    username                VARCHAR(50)     NOT NULL,
    password_hash           VARCHAR(255)    NOT NULL,
    password_reset_required TINYINT(1)      NOT NULL DEFAULT 0,
    role                    ENUM('admin', 'penghuni') NOT NULL,
    nama                    VARCHAR(100)    NOT NULL,
    status                  ENUM('aktif', 'nonaktif') NOT NULL DEFAULT 'aktif',
    last_login_at           DATETIME        NULL,
    created_at              TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at              TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    KEY idx_users_role (role)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 2. kamar — status hunian DIHITUNG dari penyewaan aktif/pemesanan,
--    kolom `kondisi` (aktif/perawatan) diatur manual oleh admin.
-- ------------------------------------------------------------
CREATE TABLE kamar (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nomor       VARCHAR(10)     NOT NULL,
    harga       DECIMAL(12, 2)  NOT NULL,
    deskripsi   TEXT            NULL,
    fasilitas   JSON            NULL,
    foto_utama  VARCHAR(255)    NULL,
    galeri      JSON            NULL,
    kondisi     ENUM('aktif', 'perawatan') NOT NULL DEFAULT 'aktif',
    created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_kamar_nomor (nomor),
    KEY idx_kamar_kondisi (kondisi),
    CONSTRAINT chk_kamar_harga CHECK (harga >= 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3. penghuni — biodata (riwayat sewa ada di tabel penyewaan)
-- ------------------------------------------------------------
CREATE TABLE penghuni (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     BIGINT UNSIGNED NULL,
    nama        VARCHAR(100)    NOT NULL,
    no_telepon  VARCHAR(20)     NOT NULL,
    email       VARCHAR(100)    NULL,
    keterangan  VARCHAR(255)    NULL,
    created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_penghuni_user_id (user_id),
    KEY idx_penghuni_nama (nama),
    CONSTRAINT fk_penghuni_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 4. calon_penghuni — kontak pengaju pada setiap pemesanan publik
-- ------------------------------------------------------------
CREATE TABLE calon_penghuni (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nama_lengkap    VARCHAR(100)    NOT NULL,
    nomor_telepon   VARCHAR(20)     NOT NULL,
    email           VARCHAR(100)    NULL,
    tanggal_daftar  DATE            NOT NULL,
    created_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_calon_telepon (nomor_telepon, created_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 5. penyewaan — penempatan penghuni di kamar.
--    status 'menunggu_pembayaran': pemesanan online yang belum lunas;
--    'aktif': pembayaran pertama disetujui; 'dibatalkan': pemesanan batal.
--    Kolom generated menjamin hanya SATU sewa 'aktif' per kamar/penghuni.
-- ------------------------------------------------------------
CREATE TABLE penyewaan (
    id                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    penghuni_id             BIGINT UNSIGNED NOT NULL,
    kamar_id                BIGINT UNSIGNED NOT NULL,
    harga_sewa_disepakati   DECIMAL(12, 2)  NOT NULL,
    hari_jatuh_tempo        TINYINT UNSIGNED NOT NULL,
    tanggal_masuk           DATE            NOT NULL,
    tanggal_keluar          DATE            NULL,
    status                  ENUM('aktif', 'menunggu_pembayaran', 'selesai', 'dibatalkan') NOT NULL DEFAULT 'aktif',
    keterangan              VARCHAR(255)    NULL,
    dibuat_oleh             BIGINT UNSIGNED NULL,
    created_at              TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at              TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    kamar_aktif_unik        BIGINT UNSIGNED GENERATED ALWAYS AS (IF(status = 'aktif', kamar_id, NULL)) VIRTUAL,
    penghuni_aktif_unik     BIGINT UNSIGNED GENERATED ALWAYS AS (IF(status = 'aktif', penghuni_id, NULL)) VIRTUAL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_kamar_aktif (kamar_aktif_unik),
    UNIQUE KEY uq_penghuni_aktif (penghuni_aktif_unik),
    KEY idx_penyewaan_penghuni (penghuni_id, status),
    KEY idx_penyewaan_kamar (kamar_id, status),
    CONSTRAINT fk_penyewaan_penghuni
        FOREIGN KEY (penghuni_id) REFERENCES penghuni (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_penyewaan_kamar
        FOREIGN KEY (kamar_id) REFERENCES kamar (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_penyewaan_dibuat_oleh
        FOREIGN KEY (dibuat_oleh) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_penyewaan_harga CHECK (harga_sewa_disepakati >= 0),
    CONSTRAINT chk_penyewaan_hari_jatuh_tempo CHECK (hari_jatuh_tempo BETWEEN 1 AND 31),
    CONSTRAINT chk_penyewaan_tanggal CHECK (tanggal_keluar IS NULL OR tanggal_keluar >= tanggal_masuk)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 6. tagihan — status (lunas/terlambat/belum_bayar) DIHITUNG dari
--    ada-tidaknya pembayaran, tidak disimpan sebagai kolom.
-- ------------------------------------------------------------
CREATE TABLE tagihan (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    penyewaan_id    BIGINT UNSIGNED NOT NULL,
    periode         CHAR(7)         NOT NULL COMMENT 'Format YYYY-MM',
    jumlah          DECIMAL(12, 2)  NOT NULL,
    jatuh_tempo     DATE            NOT NULL,
    keterangan      VARCHAR(255)    NULL,
    dibuat_oleh     BIGINT UNSIGNED NULL,
    created_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tagihan_penyewaan_periode (penyewaan_id, periode),
    KEY idx_tagihan_periode (periode),
    KEY idx_tagihan_jatuh_tempo (jatuh_tempo),
    CONSTRAINT fk_tagihan_penyewaan
        FOREIGN KEY (penyewaan_id) REFERENCES penyewaan (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_tagihan_dibuat_oleh
        FOREIGN KEY (dibuat_oleh) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_tagihan_jumlah CHECK (jumlah >= 0),
    CONSTRAINT chk_tagihan_periode_format CHECK (periode REGEXP '^[0-9]{4}-(0[1-9]|1[0-2])$')
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 7. pembayaran — satu tagihan maksimal satu pembayaran sah.
-- ------------------------------------------------------------
CREATE TABLE pembayaran (
    id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tagihan_id          BIGINT UNSIGNED NOT NULL,
    tanggal_bayar       DATE            NOT NULL,
    nominal_dibayar     DECIMAL(12, 2)  NOT NULL,
    metode              ENUM('tunai', 'transfer') NOT NULL,
    keterangan          VARCHAR(255)    NULL,
    dicatat_oleh        BIGINT UNSIGNED NOT NULL,
    status              ENUM('sah', 'dibatalkan') NOT NULL DEFAULT 'sah',
    created_at          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    tagihan_aktif_unik  BIGINT UNSIGNED GENERATED ALWAYS AS (IF(status = 'sah', tagihan_id, NULL)) VIRTUAL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pembayaran_tagihan_aktif (tagihan_aktif_unik),
    KEY idx_pembayaran_tagihan (tagihan_id),
    KEY idx_pembayaran_tanggal (tanggal_bayar),
    CONSTRAINT fk_pembayaran_tagihan
        FOREIGN KEY (tagihan_id) REFERENCES tagihan (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_pembayaran_dicatat_oleh
        FOREIGN KEY (dicatat_oleh) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_pembayaran_nominal CHECK (nominal_dibayar >= 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 8. pengajuan_pembayaran — bukti transfer yang diunggah penghuni,
--    menunggu verifikasi admin. Bukti disimpan sebagai BLOB.
-- ------------------------------------------------------------
CREATE TABLE pengajuan_pembayaran (
    id                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tagihan_id              BIGINT UNSIGNED NOT NULL,
    penghuni_id             BIGINT UNSIGNED NOT NULL,
    tanggal_transfer        DATE            NOT NULL,
    nominal_diajukan      DECIMAL(12, 2)  NOT NULL,
    metode                  ENUM('transfer') NOT NULL DEFAULT 'transfer',
    nama_pengirim           VARCHAR(100)    NULL,
    nama_bukti              VARCHAR(40)     NOT NULL,
    mime_bukti              ENUM('image/jpeg', 'image/png', 'image/webp') NOT NULL,
    bukti_pembayaran        MEDIUMBLOB      NOT NULL,
    status_verifikasi       ENUM('menunggu', 'disetujui', 'ditolak') NOT NULL DEFAULT 'menunggu',
    keterangan              VARCHAR(255)    NULL,
    catatan_admin           VARCHAR(255)    NULL,
    diverifikasi_oleh       BIGINT UNSIGNED NULL,
    diverifikasi_pada       DATETIME        NULL,
    pembayaran_id           BIGINT UNSIGNED NULL,
    created_at              TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at              TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    tagihan_menunggu_unik   BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN status_verifikasi = 'menunggu' THEN tagihan_id END) STORED,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pengajuan_menunggu (tagihan_menunggu_unik),
    UNIQUE KEY uq_pengajuan_pembayaran_sah (pembayaran_id),
    KEY idx_pengajuan_penghuni (penghuni_id, id),
    KEY idx_pengajuan_status (status_verifikasi, id),
    KEY fk_pengajuan_tagihan (tagihan_id),
    KEY fk_pengajuan_admin (diverifikasi_oleh),
    CONSTRAINT fk_pengajuan_tagihan FOREIGN KEY (tagihan_id) REFERENCES tagihan (id),
    CONSTRAINT fk_pengajuan_penghuni FOREIGN KEY (penghuni_id) REFERENCES penghuni (id),
    CONSTRAINT fk_pengajuan_admin FOREIGN KEY (diverifikasi_oleh) REFERENCES users (id),
    CONSTRAINT fk_pengajuan_pembayaran_sah FOREIGN KEY (pembayaran_id) REFERENCES pembayaran (id),
    CONSTRAINT chk_pengajuan_nominal CHECK (nominal_diajukan > 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 9. pemesanan — pengajuan kamar dari website publik. Terhubung ke
--    penyewaan (menunggu_pembayaran) yang dibuat bersamaan. Kolom
--    generated menahan kamar selama pemesanan belum selesai.
-- ------------------------------------------------------------
CREATE TABLE pemesanan (
    id                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    kode_pemesanan          CHAR(19)        NOT NULL,
    calon_penghuni_id       BIGINT UNSIGNED NOT NULL,
    kamar_id                BIGINT UNSIGNED NOT NULL,
    tanggal_pengajuan       DATETIME        NOT NULL,
    rencana_tanggal_masuk   DATE            NOT NULL,
    status                  ENUM('menunggu', 'disetujui', 'ditolak', 'dibatalkan') NOT NULL DEFAULT 'menunggu',
    catatan_pemesan         VARCHAR(500)    NULL,
    catatan_admin           VARCHAR(500)    NULL,
    diproses_oleh           BIGINT UNSIGNED NULL,
    tanggal_diproses        DATETIME        NULL,
    penyewaan_id            BIGINT UNSIGNED NULL,
    created_at              TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at              TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    kamar_ditahan_unik      BIGINT UNSIGNED GENERATED ALWAYS AS (CASE
        WHEN status = 'menunggu' AND penyewaan_id IS NOT NULL THEN kamar_id
        WHEN status = 'disetujui' AND penyewaan_id IS NULL THEN kamar_id
        END) STORED,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pemesanan_kode (kode_pemesanan),
    UNIQUE KEY uq_pemesanan_sewa (penyewaan_id),
    UNIQUE KEY uq_pemesanan_tahan (kamar_ditahan_unik),
    KEY idx_pemesanan_antrian (status, tanggal_pengajuan),
    KEY fk_pemesanan_calon (calon_penghuni_id),
    KEY fk_pemesanan_kamar (kamar_id),
    KEY fk_pemesanan_admin (diproses_oleh),
    CONSTRAINT fk_pemesanan_calon FOREIGN KEY (calon_penghuni_id) REFERENCES calon_penghuni (id),
    CONSTRAINT fk_pemesanan_kamar FOREIGN KEY (kamar_id) REFERENCES kamar (id),
    CONSTRAINT fk_pemesanan_admin FOREIGN KEY (diproses_oleh) REFERENCES users (id),
    CONSTRAINT fk_pemesanan_sewa FOREIGN KEY (penyewaan_id) REFERENCES penyewaan (id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 10. pembayaran_audit — jejak keputusan pembayaran & verifikasi.
-- ------------------------------------------------------------
CREATE TABLE pembayaran_audit (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pembayaran_id   BIGINT UNSIGNED NULL,
    aksi            ENUM('catat', 'koreksi', 'batal', 'terima', 'tolak') NOT NULL,
    admin_id        BIGINT UNSIGNED NOT NULL,
    waktu           TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    alasan          VARCHAR(255)    NULL,
    sebelum         JSON            NULL,
    sesudah         JSON            NOT NULL,
    pengajuan_id    BIGINT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_audit_keputusan_pengajuan (pengajuan_id),
    KEY idx_audit_pembayaran (pembayaran_id, id),
    KEY fk_audit_admin (admin_id),
    CONSTRAINT fk_audit_pembayaran FOREIGN KEY (pembayaran_id) REFERENCES pembayaran (id) ON DELETE RESTRICT,
    CONSTRAINT fk_audit_admin FOREIGN KEY (admin_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT fk_audit_pengajuan FOREIGN KEY (pengajuan_id) REFERENCES pengajuan_pembayaran (id),
    CONSTRAINT chk_audit_referensi CHECK (
        (aksi = 'tolak' AND pengajuan_id IS NOT NULL AND pembayaran_id IS NULL)
        OR (aksi = 'terima' AND pengajuan_id IS NOT NULL AND pembayaran_id IS NOT NULL)
        OR (aksi IN ('catat', 'koreksi', 'batal') AND pembayaran_id IS NOT NULL AND pengajuan_id IS NULL)
    )
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 11. notifikasi — pengingat jatuh tempo & status pembayaran.
-- ------------------------------------------------------------
CREATE TABLE notifikasi (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    penghuni_id BIGINT UNSIGNED NOT NULL,
    tagihan_id  BIGINT UNSIGNED NULL,
    tipe        ENUM('pengingat', 'terlambat', 'lunas', 'verifikasi') NOT NULL,
    peristiwa   VARCHAR(40)     NOT NULL DEFAULT 'lama',
    judul       VARCHAR(100)    NOT NULL,
    pesan       TEXT            NOT NULL,
    tanggal     DATE            NOT NULL,
    dibaca      TINYINT(1)      NOT NULL DEFAULT 0,
    dibaca_pada DATETIME        NULL,
    created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_notifikasi_peristiwa (tagihan_id, tipe, peristiwa),
    KEY idx_notifikasi_penghuni_dibaca (penghuni_id, dibaca),
    CONSTRAINT fk_notifikasi_penghuni
        FOREIGN KEY (penghuni_id) REFERENCES penghuni (id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_notifikasi_tagihan
        FOREIGN KEY (tagihan_id) REFERENCES tagihan (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 12. pengaturan — key-value info kos yang dapat diubah admin.
--     (Juga menyimpan penanda otomasi tagihan harian.)
-- ------------------------------------------------------------
CREATE TABLE pengaturan (
    kunci           VARCHAR(50)     NOT NULL,
    nilai           TEXT            NULL,
    updated_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    updated_oleh    BIGINT UNSIGNED NULL,
    PRIMARY KEY (kunci),
    CONSTRAINT fk_pengaturan_updated_oleh
        FOREIGN KEY (updated_oleh) REFERENCES users (id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

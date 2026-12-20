<?php
/**
 * Modal "Lihat Bukti Pembayaran" (<dialog id="modal-bukti">).
 * Dipakai bersama oleh admin (admin/pembayaran.php) dan penghuni
 * (penghuni/riwayat.php, penghuni/tagihan.php). Perilaku ditentukan oleh
 * $untukAdmin: sisi admin menampilkan tombol Terima/Tolak yang mengirim ke
 * verifikasi-pembayaran.php, sisi penghuni hanya menampilkan bukti + status.
 *
 * Tanpa JavaScript modal ini tidak tampil (tidak ada atribut open); tombol
 * pembuka tetap berupa tautan biasa ke bukti-transfer.php / verifikasi-
 * pembayaran.php sebagai cadangan. Isi modal diisi oleh initModalBukti()
 * di assets/js/admin.js dari atribut data-lihat-bukti (lihat data_bukti_json()).
 */
$untukAdmin = $untukAdmin ?? false;
?>
<dialog id="modal-bukti" class="modal modal--bukti" aria-labelledby="modal-bukti-judul">
    <div class="modal__head">
        <h2 id="modal-bukti-judul">Bukti Pembayaran</h2>
        <button type="button" class="modal__tutup" data-tutup-modal aria-label="Tutup">&times;</button>
    </div>
    <div class="modal__body">
        <button type="button" class="bukti-gambar" data-bukti-zoom aria-label="Perbesar atau perkecil bukti transfer">
            <img data-bukti-img src="" alt="Bukti transfer" loading="lazy">
        </button>
        <p class="panel__kosong bukti-kosong" data-bukti-kosong hidden>Gambar bukti tidak dapat ditampilkan. <span data-bukti-kosong-link></span></p>
        <dl class="info-tabel info-tabel--panel modal__info">
            <?php if ($untukAdmin): ?>
                <div><dt>Nama Penghuni</dt><dd data-bukti-nama></dd></div>
            <?php endif; ?>
            <div><dt>Nomor Kamar</dt><dd data-bukti-kamar></dd></div>
            <div><dt>Periode Tagihan</dt><dd data-bukti-periode></dd></div>
            <?php if ($untukAdmin): ?>
                <div><dt>Nominal Tagihan</dt><dd data-bukti-nominal-tagihan></dd></div>
            <?php endif; ?>
            <div><dt>Nominal Diajukan</dt><dd data-bukti-nominal></dd></div>
            <div data-bukti-tanggal-baris><dt>Tanggal Transfer</dt><dd data-bukti-tanggal></dd></div>
            <div data-bukti-pengirim-baris><dt>Nama Pengirim</dt><dd data-bukti-pengirim></dd></div>
            <div data-bukti-metode-baris><dt>Metode</dt><dd data-bukti-metode></dd></div>
            <div><dt>Status</dt><dd><span class="badge" data-bukti-status></span></dd></div>
            <div data-bukti-keterangan-baris><dt>Keterangan</dt><dd data-bukti-keterangan></dd></div>
            <div data-bukti-catatan-baris><dt>Catatan Admin</dt><dd data-bukti-catatan></dd></div>
            <?php if ($untukAdmin): ?>
                <div data-bukti-admin-baris><dt>Admin Pemroses</dt><dd data-bukti-admin></dd></div>
            <?php endif; ?>
        </dl>
        <?php if ($untukAdmin): ?>
            <p class="notice notice--peringatan" data-bukti-peringatan hidden></p>
        <?php endif; ?>
    </div>
    <?php if ($untukAdmin): ?>
        <div class="modal__foot modal__foot--bukti">
            <form method="post" action="" data-bukti-terima data-konfirmasi="Terima bukti transfer ini dan catat pelunasan tagihan?" hidden>
                <?= csrf_field() ?>
                <button class="btn btn-primary" name="aksi" value="terima" type="submit">Terima Pembayaran</button>
            </form>
            <details class="bukti-tolak" data-bukti-tolak-wrap hidden>
                <summary class="btn btn-hapus">Tolak Pembayaran</summary>
                <form method="post" action="" data-bukti-tolak data-konfirmasi="Tolak pengajuan dan kirim alasan kepada penghuni?">
                    <?= csrf_field() ?>
                    <div class="form-group">
                        <label for="bukti-alasan">Alasan penolakan</label>
                        <textarea class="form-control" name="catatan_admin" id="bukti-alasan" maxlength="255" rows="2" required></textarea>
                    </div>
                    <button class="btn btn-hapus" name="aksi" value="tolak" type="submit">Kirim Penolakan</button>
                </form>
            </details>
            <a class="btn btn-outline" data-bukti-detail href="#">Detail Lengkap</a>
        </div>
    <?php else: ?>
        <div class="modal__foot">
            <a class="btn btn-outline" data-bukti-link-foot href="#" target="_blank" rel="noopener">Buka Gambar di Tab Baru</a>
            <button type="button" class="btn btn-primary" data-tutup-modal>Tutup</button>
        </div>
    <?php endif; ?>
</dialog>

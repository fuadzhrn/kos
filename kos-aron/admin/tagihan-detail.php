<?php
require_once __DIR__ . '/../includes/config.php';
require_role('admin', '../login.php');
require_once __DIR__ . '/../data/pengajuan-pembayaran.php'; // juga memuat tagihan & pembayaran

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$tagihan = $id ? get_tagihan_by_id($id) : null;
if ($tagihan === null) {
    http_response_code(404);
}
$pembayaran = $tagihan && $tagihan['pembayaran_sah_id'] ? get_pembayaran_by_id((int)$tagihan['pembayaran_sah_id']) : null;
$daftarPengajuan = $tagihan ? pengajuan_per_tagihan((int)$tagihan['id']) : [];
$judulHalaman = $tagihan ? 'Detail Tagihan' : 'Tagihan Tidak Ditemukan';
$menuAktif = 'tagihan';
require __DIR__ . '/includes/header.php';
?>
<nav aria-label="Breadcrumb"><ol class="breadcrumb">
    <li><a href="tagihan.php">Tagihan</a></li><li aria-current="page">Detail</li>
</ol></nav>
<?php if (!$tagihan): ?>
    <div class="admin-placeholder">
        <strong>Tagihan tidak ditemukan</strong>
        <p>Nomor tagihan tidak valid atau data sudah tidak tersedia.</p>
        <a class="btn btn-primary" href="tagihan.php">Kembali ke Tagihan</a>
    </div>
<?php else: ?>
    <?php [$mulai, $akhir] = rentang_periode_tagihan($tagihan); ?>
    <div class="admin-page-head admin-page-head--aksi">
        <div>
            <h1>Detail Tagihan #<?= (int)$tagihan['id'] ?></h1>
            <p><span class="badge badge--<?= e($tagihan['status']) ?>"><?= e(label_status_tagihan($tagihan['status'])) ?></span></p>
        </div>
        <a class="btn btn-outline" href="penghuni-detail.php?id=<?= (int)$tagihan['penghuni_id'] ?>">Detail Penghuni</a>
    </div>

    <section class="panel">
        <div class="panel__head"><h2>Informasi Tagihan</h2></div>
        <dl class="info-tabel info-tabel--panel">
            <div><dt>Nama penghuni</dt><dd><?= e($tagihan['nama_penghuni']) ?></dd></div>
            <div><dt>Nomor kamar</dt><dd><?= e($tagihan['nomor_kamar']) ?></dd></div>
            <div><dt>Status penyewaan</dt><dd><?= e(label_status_sewa($tagihan['status_sewa'])) ?></dd></div>
            <div><dt>Periode tagihan</dt><dd><?= e(format_periode($tagihan['periode'])) ?></dd></div>
            <div><dt>Tanggal mulai periode</dt><dd><?= e(format_tanggal($mulai)) ?></dd></div>
            <div><dt>Tanggal akhir periode</dt><dd><?= e(format_tanggal($akhir)) ?></dd></div>
            <div><dt>Jatuh tempo</dt><dd><?= e(format_tanggal($tagihan['jatuh_tempo'])) ?></dd></div>
            <div><dt>Nominal tagihan</dt><dd><?= e(format_rupiah($tagihan['jumlah'])) ?></dd></div>
            <div><dt>Status pembayaran</dt><dd><?= e(label_status_tagihan($tagihan['status'])) ?></dd></div>
            <div><dt>Tanggal pembayaran</dt><dd><?= e(format_tanggal($tagihan['tanggal_bayar'])) ?></dd></div>
            <?php if ($tagihan['keterangan'] !== null && $tagihan['keterangan'] !== ''): ?>
                <div><dt>Keterangan</dt><dd><?= e($tagihan['keterangan']) ?></dd></div>
            <?php endif; ?>
        </dl>
    </section>

    <section class="panel">
        <div class="panel__head"><h2>Pembayaran Sah</h2></div>
        <?php if (!$pembayaran): ?>
            <p class="panel__kosong">Belum ada pembayaran sah untuk tagihan ini.</p>
        <?php else: ?>
            <dl class="info-tabel info-tabel--panel">
                <div><dt>Tanggal bayar</dt><dd><?= e(format_tanggal($pembayaran['tanggal_bayar'])) ?></dd></div>
                <div><dt>Nominal dibayar</dt><dd><?= e(format_rupiah($pembayaran['nominal_dibayar'])) ?></dd></div>
                <div><dt>Metode</dt><dd><?= e(label_metode_pembayaran($pembayaran['metode'])) ?></dd></div>
                <div><dt>Dicatat/diverifikasi oleh</dt><dd><?= e($pembayaran['admin_pencatat']) ?></dd></div>
                <div><dt>Waktu pencatatan</dt><dd><?= e($pembayaran['created_at']) ?></dd></div>
            </dl>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="panel__head"><h2>Pengajuan Pembayaran</h2></div>
        <?php if (!$daftarPengajuan): ?>
            <p class="panel__kosong">Penghuni belum mengirim bukti pembayaran untuk tagihan ini.</p>
        <?php else: ?>
            <div class="tabel-wrap"><table class="tabel tabel--tumpuk">
                <thead><tr><th scope="col">No</th><th scope="col">Tanggal transfer</th><th scope="col" class="tabel__angka">Nominal</th>
                    <th scope="col">Status</th><th scope="col">Verifikasi Admin</th><th scope="col">Aksi</th></tr></thead>
                <tbody><?php foreach ($daftarPengajuan as $a): ?>
                    <tr>
                        <td data-label="No">#<?= (int)$a['id'] ?><span class="tabel__sub">Dikirim <?= e($a['created_at']) ?></span></td>
                        <td data-label="Tanggal transfer"><?= e(format_tanggal($a['tanggal_transfer'])) ?>
                            <?php if ($a['nama_pengirim']): ?><span class="tabel__sub">a.n. <?= e($a['nama_pengirim']) ?></span><?php endif; ?></td>
                        <td data-label="Nominal" class="tabel__angka"><?= e(format_rupiah($a['nominal_diajukan'])) ?></td>
                        <td data-label="Status"><?= e(label_status_pengajuan($a['status_verifikasi'])) ?>
                            <?php if ($a['catatan_admin']): ?><span class="tabel__sub"><?= e($a['catatan_admin']) ?></span><?php endif; ?></td>
                        <td data-label="Verifikasi Admin"><?= $a['nama_admin'] ? e($a['nama_admin']) . '<span class="tabel__sub">' . e($a['diverifikasi_pada']) . '</span>' : '-' ?></td>
                        <td data-label="Aksi"><a class="btn btn-outline btn-sm" href="verifikasi-pembayaran.php?id=<?= (int)$a['id'] ?>"><?= $a['status_verifikasi'] === 'menunggu' ? 'Periksa' : 'Lihat' ?></a></td>
                    </tr>
                <?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
    </section>

    <p><a href="tagihan.php" class="link-more"><span aria-hidden="true">&larr;</span> Kembali ke Tagihan</a></p>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>

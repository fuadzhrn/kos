<?php
require_once __DIR__ . '/includes/konteks.php';
require_once __DIR__ . '/../data/pengajuan-pembayaran.php'; // juga memuat data penghuni, kamar & pembayaran

$judulHalaman = 'Riwayat Pembayaran';
$menuAktif    = 'riwayat';

$untukAdmin = false;
[$bulan, $tahun, $pola] = filter_periode_tagihan($_GET);
$difilter = $bulan !== '' || $tahun !== '';
$daftarTahun = $penghuniLogin ? tahun_tagihan($penghuniLogin['id']) : [];
$pengajuanTransfer = $penghuniLogin ? daftar_pengajuan_transfer($penghuniLogin['id'], periode: $pola) : [];
$riwayatPembayaran = $penghuniLogin ? get_pembayaran_by_penghuni($penghuniLogin['id'], pola: $pola) : [];

// Detail pembayaran (hanya tampilan), dibuka lewat ?lihat=ID -- sama seperti admin/pembayaran.php.
$detailId         = filter_input(INPUT_GET, 'lihat', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$detailBuka = array_key_exists('lihat', $_GET);
$detailPembayaran = $detailId && $penghuniLogin ? get_detail_pembayaran_penghuni($detailId, $penghuniLogin['id']) : null;
if ($detailBuka && !$detailPembayaran) {
    http_response_code(404);
}
require __DIR__ . '/includes/header.php';
?>

<div class="admin-page-head">
    <h1>Riwayat Pembayaran</h1>
    <p>Lihat pembayaran yang sudah tercatat dan periksa status bukti transfer Anda.</p>
</div>

<?php if ($difilter || $riwayatPembayaran || $pengajuanTransfer): ?>
    <form class="panel toolbar" method="get" action="riwayat.php" role="search" aria-label="Filter riwayat berdasarkan periode tagihan">
        <?php require __DIR__ . '/../includes/filter-periode.php'; ?>
        <button class="btn btn-outline" type="submit">Tampilkan</button>
        <?php if ($difilter): ?><a href="riwayat.php" class="link-more">Semua periode</a><?php endif; ?>
    </form>
<?php endif; ?>

<?php if (!$riwayatPembayaran && !$difilter): ?>
    <section class="panel admin-placeholder">
        <strong>Belum Ada Riwayat Pembayaran</strong>
        <p>Riwayat pembayaran akan muncul setelah pembayaran Anda dicatat atau disetujui oleh Admin.</p>
        <a class="btn btn-primary" href="tagihan.php">Lihat Tagihan</a>
    </section>
<?php else: ?>
    <section class="panel">
        <div class="panel__head"><h2>Pembayaran Sah</h2></div>
        <?php if (!$riwayatPembayaran): ?>
            <p class="panel__kosong">Tidak ada data pada periode yang dipilih. <a href="tagihan.php">Lihat Tagihan</a></p>
        <?php else: ?>
            <div class="tabel-wrap">
                <table class="tabel tabel--keuangan tabel--tumpuk" id="tabel-riwayat">
                    <thead>
                        <tr>
                            <th scope="col">Periode Tagihan</th>
                            <th scope="col">Jatuh Tempo</th>
                            <th scope="col">Tanggal Pembayaran</th>
                            <th scope="col" class="tabel__angka">Nominal</th>
                            <th scope="col">Status</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($riwayatPembayaran as $p): ?>
                            <?php
                            $status = status_tagihan([
                                'tanggal_bayar' => $p['jumlah_tagihan'] === $p['nominal_dibayar'] ? $p['tanggal_bayar'] : null,
                                'jatuh_tempo' => $p['jatuh_tempo'],
                            ]);
                            $dataLihat = json_encode([
                                'nama_penghuni'          => $p['nama_penghuni'],
                                'nomor_kamar'             => $p['nomor_kamar'],
                                'periode_tampil'          => format_periode($p['periode_tagihan']),
                                'tanggal_tampil'          => format_tanggal($p['tanggal_bayar']),
                                'tempo_tampil'            => format_tanggal($p['jatuh_tempo']),
                                'nominal_tagihan_tampil'  => format_rupiah($p['jumlah_tagihan']),
                                'nominal_dibayar_tampil'  => format_rupiah($p['nominal_dibayar']),
                                'metode_tampil'           => label_metode_pembayaran($p['metode']),
                                'keterangan'              => $p['keterangan'],
                            ], JSON_UNESCAPED_UNICODE);
                            ?>
                            <tr>
                                <td data-label="Periode Tagihan"><?= e(format_periode($p['periode_tagihan'])) ?>
                                    <span class="tabel__sub">Kamar <?= e($p['nomor_kamar']) ?></span>
                                </td>
                                <td data-label="Jatuh Tempo"><?= e(format_tanggal($p['jatuh_tempo'])) ?></td>
                                <td data-label="Tanggal Pembayaran"><?= e(format_tanggal($p['tanggal_bayar'])) ?></td>
                                <td class="tabel__angka" data-label="Nominal"><?= e(format_rupiah($p['nominal_dibayar'])) ?></td>
                                <td data-label="Status"><span class="badge badge--<?= e($status) ?>"><?= e(label_status_tagihan($status)) ?></span></td>
                                <td data-label="Aksi">
                                    <a href="riwayat.php?lihat=<?= (int) $p['id'] ?>#modal-detail-pembayaran" class="btn btn-outline btn-sm"
                                       data-lihat-pembayaran="<?= e($dataLihat) ?>" aria-label="Detail pembayaran <?= e(format_periode($p['periode_tagihan'])) ?>">Detail</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

<?php endif; ?>

<?php if (!$pengajuanTransfer && !$difilter): ?>
    <section class="panel admin-placeholder">
        <strong>Belum Ada Pengajuan Pembayaran</strong>
        <p>Untuk melakukan pembayaran, buka menu Tagihan lalu pilih Ajukan Pembayaran.</p>
        <?php if ($riwayatPembayaran): ?><a class="btn btn-outline" href="tagihan.php">Lihat Tagihan</a><?php endif; ?>
    </section>
<?php else: ?>
    <?php require __DIR__ . '/../includes/daftar-pengajuan-transfer.php'; ?>
<?php endif; ?>

<!-- Modal Detail Pembayaran (hanya tampilan, sama seperti admin/pembayaran.php) -->
<dialog id="modal-detail-pembayaran" class="modal modal--detail" aria-labelledby="modal-detail-pembayaran-judul"<?= $detailBuka ? ' open data-buka-otomatis' : '' ?>>
    <div class="modal__head">
        <h2 id="modal-detail-pembayaran-judul">Detail Pembayaran</h2>
        <a href="riwayat.php" class="modal__tutup" data-tutup-modal aria-label="Tutup">&times;</a>
    </div>
    <div class="modal__body">
        <p class="panel__kosong" data-detail-kosong <?= $detailBuka && $detailPembayaran !== null ? 'hidden' : '' ?>>
            Data pembayaran tidak ditemukan.
        </p>
        <dl class="info-tabel info-tabel--panel" data-detail-isi <?= !($detailBuka && $detailPembayaran !== null) ? 'hidden' : '' ?>>
            <div><dt>Periode Tagihan</dt><dd data-detail-periode><?= $detailPembayaran ? e(format_periode($detailPembayaran['periode_tagihan'])) : '' ?></dd></div>
            <div><dt>Jatuh Tempo</dt><dd data-detail-tempo><?= e(format_tanggal($detailPembayaran['jatuh_tempo'] ?? null)) ?></dd></div>
            <div><dt>Nomor Kamar</dt><dd data-detail-kamar><?= $detailPembayaran ? 'Kamar ' . e($detailPembayaran['nomor_kamar']) : '' ?></dd></div>
            <div><dt>Nominal Tagihan</dt><dd data-detail-nominal-tagihan><?= $detailPembayaran ? e(format_rupiah($detailPembayaran['jumlah_tagihan'])) : '' ?></dd></div>
            <div><dt>Tanggal Pembayaran</dt><dd data-detail-tanggal><?= $detailPembayaran ? e(format_tanggal($detailPembayaran['tanggal_bayar'])) : '' ?></dd></div>
            <div><dt>Nominal Dibayar</dt><dd data-detail-nominal-dibayar><?= $detailPembayaran ? e(format_rupiah($detailPembayaran['nominal_dibayar'])) : '' ?></dd></div>
            <div><dt>Metode</dt><dd data-detail-metode><?= $detailPembayaran ? e(label_metode_pembayaran($detailPembayaran['metode'])) : '' ?></dd></div>
            <div data-detail-keterangan-baris <?= ($detailPembayaran['keterangan'] ?? '') === '' ? 'hidden' : '' ?>>
                <dt>Keterangan</dt><dd><?= e($detailPembayaran['keterangan'] ?? '') ?></dd>
            </div>
        </dl>
    </div>
    <div class="modal__foot">
        <a href="riwayat.php" class="btn btn-outline" data-tutup-modal>Tutup</a>
    </div>
</dialog>

<?php $untukAdmin = false; require __DIR__ . '/../includes/modal-bukti.php'; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>

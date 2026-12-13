<?php
require_once __DIR__ . '/includes/konteks.php';
require_once __DIR__ . '/../data/pengajuan-pembayaran.php'; // juga memuat data penghuni, kamar & pembayaran

$judulHalaman = 'Riwayat Pembayaran';
$menuAktif    = 'riwayat';


$untukAdmin = false;
[$bulan, $tahun, $pola] = filter_periode_tagihan($_GET);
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
    <p>Pembayaran sewa yang sudah dicatat Admin dan riwayat pengajuan bukti transfer Anda.</p>
</div>

<?php if ($penghuniLogin === null): ?>

    <div class="admin-placeholder">
        <strong>Belum ada data penghuni</strong>
        Tidak ada riwayat pembayaran yang bisa ditampilkan saat ini.
    </div>

<?php else: ?>

    <section class="panel">
        <form class="toolbar" method="get" action="riwayat.php" role="search">
            <?php require __DIR__ . '/../includes/filter-periode.php'; ?>
            <button class="btn btn-outline" type="submit">Tampilkan</button>
        </form>
        <div class="panel__head"><h2>Pembayaran Sah</h2></div>
        <?php if (empty($riwayatPembayaran)): ?>
            <p class="panel__kosong">Tidak ada data pada periode yang dipilih.</p>
        <?php else: ?>
            <div class="tabel-wrap">
                <table class="tabel tabel--keuangan tabel--tumpuk" id="tabel-riwayat">
                    <thead>
                        <tr>
                            <th scope="col" class="tabel__no">No</th>
                            <th scope="col">Tanggal Pembayaran</th>
                            <th scope="col">Periode Tagihan</th>
                            <th scope="col">Jatuh Tempo</th>
                            <th scope="col">Nomor Kamar</th>
                            <th scope="col" class="tabel__angka">Nominal</th>
                            <th scope="col">Metode</th>
                            <th scope="col">Status</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($riwayatPembayaran as $i => $p): ?>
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
                                <td class="tabel__no" data-label="No"><?= $i + 1 ?></td>
                                <td data-label="Tanggal Pembayaran"><?= e(format_tanggal($p['tanggal_bayar'])) ?></td>
                                <td data-label="Periode Tagihan"><?= e(format_periode($p['periode_tagihan'])) ?></td>
                                <td data-label="Jatuh Tempo"><?= e(format_tanggal($p['jatuh_tempo'])) ?></td>
                                <td data-label="Nomor Kamar">Kamar <?= e($p['nomor_kamar']) ?></td>
                                <td class="tabel__angka" data-label="Nominal"><?= e(format_rupiah($p['nominal_dibayar'])) ?></td>
                                <td data-label="Metode"><?= e(label_metode_pembayaran($p['metode'])) ?></td>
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

<?php if ($penghuniLogin): ?>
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

<?php require __DIR__ . '/includes/footer.php'; ?>

<?php
require_once __DIR__ . '/../includes/config.php';
require_role('admin', '../login.php');
require_once __DIR__ . '/../data/laporan.php';

$menuAktif = 'laporan';
[$bulan, $tahun, $pola] = filter_periode_tagihan($_GET);
$daftarTahun = tahun_tagihan();
$labelPeriode = trim(nama_bulan((int)$bulan) . ' ' . $tahun);
if ($tahun === '') {
    $labelPeriode = $bulan === '' ? 'Semua periode' : $labelPeriode . ' · semua tahun';
}
$tanggalKamar = $tahun === '' ? tanggal_hari_ini()
    : min(tanggal_hari_ini(), akhir_bulan_tagihan($tahun . '-' . ($bulan ?: '12')));
$jenisDipilih = $_GET['jenis'] ?? 'pembayaran';
if (!in_array($jenisDipilih, ['semua', 'pembayaran', 'kamar'], true)) {
    $jenisDipilih = 'pembayaran';
}
$tampilkanPembayaran = $jenisDipilih !== 'kamar';
$tampilkanKamar = $jenisDipilih !== 'pembayaran';
$judulHalaman = $tampilkanPembayaran ? 'Laporan Pembayaran Kos Aron' : 'Laporan Kamar Kos Aron';
[$ringkasanTagihan, $daftarTagihan, $daftarKamarLaporan] = data_laporan($pola, $tanggalKamar);
$statKamar = $daftarKamarLaporan[0] ?? ['terisi' => 0, 'kosong' => 0, 'total' => 0, 'dipesan' => 0, 'perawatan' => 0];

require __DIR__ . '/includes/header.php';
?>

<div class="laporan-kos">
<div class="admin-page-head">
    <h1><?= e($judulHalaman) ?></h1>
</div>
<form method="get" action="laporan.php" class="toolbar panel" role="search" aria-label="Filter laporan">
    <?php require __DIR__ . '/../includes/filter-periode.php'; ?>
    <div class="filter-field">
        <label for="jenis">Laporan</label>
        <select id="jenis" name="jenis" class="form-control">
            <?php foreach (['pembayaran'=>'Pembayaran', 'kamar'=>'Kamar', 'semua'=>'Pembayaran dan kamar'] as $kode => $nama): ?>
                <option value="<?= e($kode) ?>" <?= $jenisDipilih === $kode ? 'selected' : '' ?>><?= e($nama) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn btn-primary">Tampilkan</button>
    <button type="button" class="btn btn-outline" data-cetak-laporan>Cetak</button>
</form>

<p class="laporan-periode-cetak">Periode laporan: <strong><?= e($labelPeriode) ?></strong>
    <span class="khusus-cetak"> · Dicetak <?= e(format_tanggal(tanggal_hari_ini())) ?></span>
</p>

<?php if ($tampilkanPembayaran): ?>
    <section class="stat-grid" aria-label="Ringkasan keuangan">
        <?php foreach (['total'=>'Total Tagihan', 'total_bayar'=>'Total Pembayaran Sah', 'belum_lunas_total'=>'Total Belum Dibayar'] as $kolom => $label): ?>
            <div class="stat-card">
                <p class="stat-card__label"><?= e($label) ?></p>
                <p class="stat-card__nilai stat-card__nilai--rupiah"><?= e(format_rupiah($ringkasanTagihan[$kolom])) ?></p>
            </div>
        <?php endforeach; ?>
        <div class="stat-card">
            <p class="stat-card__label">Jumlah Tagihan Lunas</p>
            <p class="stat-card__nilai"><?= (int)$ringkasanTagihan['jumlah_bayar'] ?></p>
        </div>
    </section>
    <section class="panel">
        <?php if (!$daftarTagihan): ?>
            <p class="panel__kosong">Tidak ada data pada periode yang dipilih.</p>
        <?php else: ?>
            <div class="tabel-wrap">
                <table class="tabel tabel--keuangan tabel--laporan">
                    <thead>
                        <tr>
                            <th scope="col" class="tabel__no">No.</th>
                            <th scope="col">Nama Penghuni</th>
                            <th scope="col">Kamar</th>
                            <th scope="col">Periode Tagihan</th>
                            <th scope="col">Jatuh Tempo</th>
                            <th scope="col" class="tabel__angka">Nominal</th>
                            <th scope="col">Tanggal Bayar</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($daftarTagihan as $i => $t): ?>
                            <tr>
                                <td class="tabel__no"><?= $i + 1 ?></td>
                                <td class="tabel__utama"><?= e($t['nama_penghuni']) ?></td>
                                <td><?= e($t['nomor_kamar']) ?></td>
                                <td><?= e(format_periode($t['periode'])) ?></td>
                                <td><?= e(format_tanggal($t['jatuh_tempo'])) ?></td>
                                <td class="tabel__angka"><?= e(format_rupiah($t['jumlah'])) ?></td>
                                <td><?= e(format_tanggal($t['tanggal_bayar'])) ?></td>
                                <td><span class="badge badge--<?= e($t['status']) ?>"><?= e(label_status_tagihan($t['status'])) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($tampilkanKamar): ?>
    <section class="panel">
        <div class="panel__head">
            <h2>Laporan Kamar</h2>
            <span class="text-muted">Hunian per <?= e(format_tanggal($tanggalKamar)) ?></span>
        </div>
        <p class="ringkasan-kamar"><?= (int)$statKamar['terisi'] ?> terisi · <?= (int)$statKamar['kosong'] ?> <?= $tanggalKamar === tanggal_hari_ini() ? 'tersedia' : 'kosong' ?>
            <?php if ($tanggalKamar === tanggal_hari_ini()): ?> · <?= (int)$statKamar['dipesan'] ?> dipesan · <?= (int)$statKamar['perawatan'] ?> perawatan<?php endif; ?>
            · <?= (int)$statKamar['total'] ?> kamar
        </p>
        <div class="tabel-wrap">
            <table class="tabel tabel--keuangan">
                <thead>
                    <tr>
                        <th scope="col" class="tabel__no">No</th>
                        <th scope="col">Nomor Kamar</th>
                        <th scope="col" class="tabel__angka">Harga Sewa</th>
                        <th scope="col">Status</th>
                        <th scope="col">Penghuni</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($daftarKamarLaporan as $i => $k): ?>
                        <tr>
                            <td class="tabel__no" data-label="No"><?= $i + 1 ?></td>
                            <td class="tabel__utama" data-label="Nomor Kamar">Kamar <?= e($k['nomor']) ?></td>
                            <td class="tabel__angka" data-label="Harga Sewa"><?= e(format_rupiah($k['harga'])) ?></td>
                            <td data-label="Status"><span class="badge badge--<?= e($k['status']) ?>"><?= e($tanggalKamar === tanggal_hari_ini() ? label_status($k['status']) : ucfirst($k['status'])) ?></span></td>
                            <td data-label="Penghuni"><?= e($k['nama'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<?php if ($tampilkanKamar): ?>
    <p class="teks-catatan">Hunian mengikuti tanggal masuk dan keluar. Harga kamar kosong mengikuti daftar harga saat ini.</p>
<?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>

<?php
require_once __DIR__ . '/../includes/config.php';
require_role('admin', '../login.php');
require_once __DIR__ . '/../data/pemesanan.php';

$judulHalaman = 'Data Pemesanan';
$menuAktif = 'pemesanan';
$pilihanStatus = ['menunggu', 'disetujui', 'ditolak', 'dibatalkan'];
// Pencarian nama dari formulir tetap berada di body, sehingga URL tidak memuat identitas.
$filter = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$status = in_array($filter['status'] ?? '', $pilihanStatus, true) ? $filter['status'] : '';
$cari = is_string($filter['cari'] ?? null) ? mb_substr(trim($filter['cari']), 0, 100) : '';
$daftar = daftar_pemesanan($status, $cari);
require __DIR__ . '/includes/header.php';
?>
<div class="admin-page-head"><h1>Data Pemesanan</h1></div>
<section class="panel">
    <form method="post" action="pemesanan.php" class="toolbar filter-pemesanan" role="search" aria-label="Filter pemesanan">
        <div class="filter-field filter-field--cari">
            <label for="cari">Cari Pemesanan</label>
            <input id="cari" name="cari" type="search" class="form-control" maxlength="100"
                   placeholder="Nama atau kode pemesanan..." value="<?= e($cari) ?>">
        </div>
        <div class="filter-field">
            <label for="status">Status</label>
            <select id="status" name="status" class="form-control">
                <option value="">Semua</option>
                <?php foreach ($pilihanStatus as $opsi): ?>
                    <option value="<?= e($opsi) ?>" <?= $status === $opsi ? 'selected' : '' ?>><?= e(ucfirst($opsi)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="aksi-grup">
            <button class="btn btn-primary" type="submit">Tampilkan</button>
            <?php if ($status || $cari !== ''): ?><a class="btn btn-outline" href="pemesanan.php">Reset</a><?php endif; ?>
        </div>
    </form>
    <?php if (!$daftar): ?>
        <p class="panel__kosong">Data pemesanan tidak ditemukan.</p>
    <?php else: ?>
        <div class="tabel-wrap">
            <table class="tabel tabel--tumpuk tabel-pemesanan">
                <thead><tr>
                    <th scope="col">No.</th>
                    <th scope="col">Calon Penghuni</th>
                    <th scope="col">Kamar</th>
                    <th scope="col">Tanggal Pengajuan</th>
                    <th scope="col">Rencana Masuk</th>
                    <th scope="col">Status</th>
                    <th scope="col">Aksi</th>
                </tr></thead>
                <tbody>
                <?php foreach ($daftar as $i => $p): ?>
                    <tr>
                        <td data-label="No."><?= $i + 1 ?></td>
                        <td data-label="Calon Penghuni" class="tabel__utama">
                            <span><?= e($p['nama_lengkap']) ?>
                                <span class="tabel__sub kode-pemesanan" title="<?= e($p['kode_pemesanan']) ?>"><?= e($p['kode_pemesanan']) ?></span>
                            </span>
                        </td>
                        <td data-label="Kamar">
                            <span>Kamar <?= e($p['nomor_kamar']) ?>
                                <span class="tabel__sub"><?= e(label_status($p['ketersediaan'])) ?></span>
                            </span>
                        </td>
                        <td data-label="Tanggal Pengajuan"><?= e(format_tanggal(substr($p['tanggal_pengajuan'], 0, 10))) ?></td>
                        <td data-label="Rencana Masuk"><?= e(format_tanggal($p['rencana_tanggal_masuk'])) ?></td>
                        <td data-label="Status">
                            <span><?= e(ucfirst($p['status'])) ?>
                                <?php if ($p['penyewaan_id']): ?>
                                    <span class="tabel__sub">Sudah diproses menjadi penghuni</span>
                                <?php elseif ($p['status'] === 'disetujui'): ?>
                                    <span class="tabel__sub">Menunggu aktivasi sewa</span>
                                <?php endif; ?>
                            </span>
                        </td>
                        <td data-label="Aksi">
                            <a class="btn btn-outline btn-sm" href="pemesanan-detail.php?id=<?= (int)$p['id'] ?>"
                               aria-label="Detail pemesanan <?= e($p['kode_pemesanan']) ?>">Detail</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>

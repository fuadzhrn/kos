<?php
require_once __DIR__ . '/../includes/config.php';
require_role('admin', '../login.php');
require_once __DIR__ . '/../data/tagihan.php'; // juga memuat data penghuni & kamar
require_once __DIR__ . '/../data/pemesanan.php';

$menuAktif = 'penghuni';

$id       = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$penghuni = $id ? get_penghuni_by_id($id) : null;
if ($penghuni === null) {
    http_response_code(404);
}

$riwayat = $penghuni ? riwayat_sewa_penghuni($id) : [];
$pesan = $_SESSION['pesan_penghuni'] ?? null;
unset($_SESSION['pesan_penghuni']);
$tagihan = $penghuni ? get_tagihan_by_penghuni($penghuni['id']) : [];
$galat = '';
$passwordSementara = $_SESSION['password_sementara_penghuni'][$id] ?? null;
unset($_SESSION['password_sementara_penghuni'][$id]);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $penghuni !== null) {
    try {
        if (!csrf_valid(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null)) {
            http_response_code(403);
            throw new DomainException('Sesi formulir sudah tidak valid. Muat ulang halaman.');
        }
        $aksi = $_POST['aksi'] ?? '';
        if ($aksi === 'batalkan_pemesanan') {
            batalkan_pemesanan_online(
                (int)filter_input(INPUT_POST, 'pemesanan_id', FILTER_VALIDATE_INT),
                (int)$penghuni['id'],
                is_string($_POST['alasan'] ?? null) ? $_POST['alasan'] : '',
                pengguna_login()['id']
            );
            $_SESSION['pesan_penghuni'] = 'Pemesanan dibatalkan. Kamar kembali tersedia dan riwayat tetap tersimpan.';
            header('Location: penghuni-detail.php?id=' . $id . '#pemesanan', true, 303);
            exit;
        }
        if ($aksi !== 'reset_password') {
            throw new DomainException('Tindakan Admin tidak valid.');
        }
        $passwordSementara = reset_password_penghuni($penghuni['id'], pengguna_login()['id']);
        $_SESSION['password_sementara_penghuni'][$id] = $passwordSementara;
        header('Location: penghuni-detail.php?id=' . $id . '#reset-password', true, 303);
        exit;
    } catch (DomainException | PDOException $e) {
        $galat = $e instanceof DomainException ? $e->getMessage() : 'Perubahan gagal disimpan. Muat ulang halaman lalu coba lagi.';
    }
}
$daftarPemesanan = $penghuni ? pemesanan_penghuni((int)$penghuni['id']) : [];

$judulHalaman = $penghuni ? 'Detail Penghuni' : 'Penghuni Tidak Ditemukan';

require __DIR__ . '/includes/header.php';
?>

<?php if ($pesan): ?><p class="notice" role="status"><?= e($pesan) ?></p><?php endif; ?>
<?php if ($galat !== ''): ?><p class="notice notice--galat" role="alert"><?= e($galat) ?></p><?php endif; ?>
<nav aria-label="Breadcrumb">
    <ol class="breadcrumb">
        <li><a href="penghuni.php">Data Penghuni</a></li>
        <li aria-current="page">Detail</li>
    </ol>
</nav>

<?php if ($penghuni === null): ?>
    <div class="admin-placeholder">
        <strong>Penghuni tidak ditemukan</strong>
        <p>Data penghuni yang Anda cari tidak tersedia.</p>
        <a href="penghuni.php" class="btn btn-primary">Kembali ke Data Penghuni</a>
    </div>
<?php else: ?>
    <div class="admin-page-head admin-page-head--aksi">
        <div>
            <h1><?= e($penghuni['nama']) ?></h1>
            <p>
                <span class="badge badge--<?= e($penghuni['status']) ?>"><?= e(label_status_penghuni($penghuni['status'])) ?></span>
            </p>
        </div>
        <a href="penghuni-form.php?id=<?= (int) $penghuni['id'] ?>" class="btn btn-outline">Edit Data</a>
    </div>

    <section class="panel">
        <div class="panel__head">
            <h2>Informasi Penghuni</h2>
        </div>
        <dl class="info-tabel info-tabel--panel">
            <div><dt>Nama lengkap</dt><dd><?= e($penghuni['nama']) ?></dd></div>
            <div><dt>Nomor telepon</dt><dd><?= e($penghuni['no_telepon']) ?></dd></div>
            <div><dt>Email / username</dt><dd><?= e($penghuni['akun']) ?></dd></div>
            <div>
                <dt>Kamar</dt>
                <dd>
                    <?php if ($penghuni['kamar_id']): ?>
                        Kamar <?= e($penghuni['nomor']) ?> (<?= e(format_rupiah($penghuni['harga_sewa_disepakati'])) ?> / bulan)
                    <?php else: ?>
                        -
                    <?php endif; ?>
                </dd>
            </div>
            <div><dt>Tanggal mulai sewa</dt><dd><?= e(format_tanggal($penghuni['tanggal_masuk'])) ?></dd></div>
            <?php if ($penghuni['tanggal_keluar']): ?>
                <div><dt>Tanggal selesai sewa</dt><dd><?= e(format_tanggal($penghuni['tanggal_keluar'])) ?></dd></div>
            <?php endif; ?>
            <div><dt>Status</dt><dd><?= e(label_status_penghuni($penghuni['status'])) ?></dd></div>
            <div><dt>Status akun login</dt><dd><?= $penghuni['status_akun'] === null ? 'Belum punya akun' : e(ucfirst($penghuni['status_akun'])) ?></dd></div>
        </dl>
    </section>

    <?php if ($daftarPemesanan): ?>
        <section class="panel" id="pemesanan">
            <div class="panel__head"><h2>Pemesanan Kamar</h2></div>
            <div class="tabel-wrap"><table class="tabel tabel--tumpuk">
                <thead><tr><th scope="col">Kode</th><th scope="col">Kamar</th><th scope="col">Mulai sewa</th>
                    <th scope="col">Status</th><th scope="col">Tagihan pertama</th><th scope="col">Aksi</th></tr></thead>
                <tbody><?php foreach ($daftarPemesanan as $m): ?>
                    <tr>
                        <td data-label="Kode"><?= e($m['kode_pemesanan']) ?>
                            <span class="tabel__sub">Diajukan <?= e(format_tanggal(substr($m['tanggal_pengajuan'], 0, 10))) ?></span></td>
                        <td data-label="Kamar"><?= e($m['nomor_kamar']) ?> · <?= e(format_rupiah($m['harga_sewa_disepakati'])) ?></td>
                        <td data-label="Mulai sewa"><?= e(format_tanggal($m['rencana_tanggal_masuk'])) ?></td>
                        <td data-label="Status"><span class="badge badge--<?= e($m['status_sewa']) ?>"><?= e(label_status_sewa($m['status_sewa'])) ?></span>
                            <?php if ($m['catatan_admin']): ?><span class="tabel__sub"><?= e($m['catatan_admin']) ?></span><?php endif; ?></td>
                        <td data-label="Tagihan pertama">
                            <?php if ($m['tagihan_id']): ?>
                                <a href="tagihan-detail.php?id=<?= (int)$m['tagihan_id'] ?>">#<?= (int)$m['tagihan_id'] ?></a>
                                <span class="tabel__sub"><?= $m['pembayaran_id'] ? 'Lunas' : ($m['pengajuan_menunggu_id'] ? 'Bukti menunggu verifikasi' : 'Belum lunas') ?></span>
                            <?php else: ?>-<?php endif; ?>
                        </td>
                        <td data-label="Aksi">
                            <?php if ($m['pengajuan_menunggu_id']): ?>
                                <a class="btn btn-outline btn-sm" href="verifikasi-pembayaran.php?id=<?= (int)$m['pengajuan_menunggu_id'] ?>">Periksa Bukti</a>
                            <?php elseif ($m['status'] === 'menunggu' && $m['status_sewa'] === 'menunggu_pembayaran'): ?>
                                <form method="post" action="penghuni-detail.php?id=<?= (int)$id ?>#pemesanan"
                                      data-konfirmasi="Batalkan pemesanan <?= e($m['kode_pemesanan']) ?>? Kamar akan kembali tersedia.">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="aksi" value="batalkan_pemesanan">
                                    <input type="hidden" name="pemesanan_id" value="<?= (int)$m['id'] ?>">
                                    <label>Alasan pembatalan
                                        <input class="form-control" name="alasan" maxlength="255" required placeholder="Contoh: tidak melanjutkan pembayaran">
                                    </label>
                                    <button type="submit" class="btn btn-hapus btn-sm">Batalkan Pemesanan</button>
                                </form>
                            <?php else: ?>-<?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?></tbody>
            </table></div>
        </section>
    <?php endif; ?>

    <section class="panel form-panel" id="reset-password">
        <div class="panel__head"><h2>Atur Ulang Password Penghuni</h2></div>
        <?php if ($passwordSementara !== null): ?>
            <div class="notice notice--berhasil" role="status">
                <strong>Password sementara berhasil dibuat.</strong>
                <p>Berikan kepada penghuni melalui cara yang aman. Password ini hanya ditampilkan sekali.</p>
                <p class="password-sementara"><code><?= e($passwordSementara) ?></code></p>
                <p class="teks-catatan">Penghuni wajib menggantinya setelah login.</p>
            </div>
        <?php else: ?>
            <p class="teks-catatan">Gunakan setelah memverifikasi identitas penghuni. Password lama tidak dapat dilihat kembali.</p>
            <form method="post" data-konfirmasi="Buat password sementara baru untuk akun penghuni ini?">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="reset_password">
                <button type="submit" class="btn btn-outline">Reset Password</button>
            </form>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="panel__head"><h2>Riwayat Penyewaan</h2></div>
        <?php if (!$riwayat): ?>
            <p class="panel__kosong">Belum ada penyewaan.</p>
        <?php else: ?>
            <div class="tabel-wrap"><table class="tabel">
                <thead><tr><th>Kamar</th><th>Tanggal masuk</th><th>Tanggal keluar</th><th>Harga per bulan</th><th>Hari jatuh tempo</th><th>Status</th></tr></thead>
                <tbody><?php foreach ($riwayat as $sewa): ?>
                    <tr><td><?= e($sewa['nomor']) ?></td><td><?= e(format_tanggal($sewa['tanggal_masuk'])) ?></td>
                        <td><?= e(format_tanggal($sewa['tanggal_keluar'])) ?></td><td><?= e(format_rupiah($sewa['harga_sewa_disepakati'])) ?></td>
                        <td><?= (int)$sewa['hari_jatuh_tempo'] ?></td><td><?= e(label_status_sewa($sewa['status'])) ?></td></tr>
                <?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="panel__head">
            <h2>Riwayat Tagihan</h2>
        </div>
        <?php if (empty($tagihan)): ?>
            <p class="panel__kosong">Belum ada data tagihan untuk penghuni ini.</p>
        <?php else: ?>
            <div class="tabel-wrap">
                <table class="tabel tabel--tumpuk">
                    <thead>
                        <tr>
                            <th scope="col">Periode</th>
                            <th scope="col" class="tabel__angka">Jumlah Tagihan</th>
                            <th scope="col">Status</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tagihan as $t): ?>
                            <tr>
                                <td data-label="Periode"><?= e(format_periode($t['periode'])) ?>
                                    <span class="tabel__sub">Jatuh tempo <?= e(format_tanggal($t['jatuh_tempo'])) ?></span></td>
                                <td data-label="Jumlah Tagihan" class="tabel__angka"><?= e(format_rupiah($t['jumlah'])) ?></td>
                                <td data-label="Status"><span class="badge badge--<?= e($t['status']) ?>"><?= e(label_status_tagihan($t['status'])) ?></span></td>
                                <td data-label="Aksi"><a class="btn btn-outline btn-sm" href="tagihan-detail.php?id=<?= (int)$t['id'] ?>">Detail Tagihan</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <p><a href="penghuni.php" class="link-more"><span aria-hidden="true">&larr;</span> Kembali ke Data Penghuni</a></p>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>

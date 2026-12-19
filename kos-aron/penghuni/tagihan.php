<?php
require_once __DIR__ . '/includes/konteks.php';
require_once __DIR__ . '/../data/pengajuan-pembayaran.php';

$judulHalaman = 'Tagihan';
$menuAktif    = 'tagihan';

$sewaTerhubung = !empty($penghuniLogin['penyewaan_id']);
$sewaAktif = $penghuniLogin['status'] === 'aktif';
[$bulan, $tahun, $pola] = filter_periode_tagihan($_GET);
$daftarTahun = $penghuniLogin ? tahun_tagihan($penghuniLogin['id']) : [];
$riwayatTagihan = $penghuniLogin ? get_tagihan_by_penghuni($penghuniLogin['id'], $pola) : [];
$tanpaFilter = $bulan === '' && $tahun === '';
$tagihanBerjalan = $sewaAktif && $tanpaFilter ? get_tagihan_berjalan($penghuniLogin['id'], true) : null;

$ajukan = filter_input(INPUT_GET, 'ajukan', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$pilihan = $ajukan ? (array_column($riwayatTagihan, null, 'id')[$ajukan] ?? null) : null;
$galat = null;
$pesan = $_SESSION['pesan_pengajuan_transfer'] ?? null;
unset($_SESSION['pesan_pengajuan_transfer']);
$dapatDiajukan = static fn (array $tagihan): bool => !$tagihan['pembayaran_sah_id']
    && $tagihan['status'] !== 'dibatalkan'
    && $tagihan['jumlah'] !== '0.00' && $tagihan['status_pengajuan'] !== 'menunggu';
$bisaAjukan = $pilihan && $dapatDiajukan($pilihan);
if (isset($_GET['ajukan']) && !$pilihan) {
    http_response_code(404);
    $galat = 'Tagihan tidak ditemukan.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!csrf_valid(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null)) {
            http_response_code(403);
            throw new DomainException('Sesi formulir tidak valid. Muat ulang halaman.');
        }
        if (!$bisaAjukan) {
            throw new DomainException('Tagihan ini tidak dapat diajukan kembali. Periksa status tagihan dan pengajuannya.');
        }
        simpan_pengajuan_transfer($penghuniLogin['id'], $ajukan, $_POST, $_FILES['bukti_transfer'] ?? []);
        $_SESSION['pesan_pengajuan_transfer'] = 'Bukti pembayaran berhasil dikirim dan menunggu verifikasi Admin.';
        header('Location: tagihan.php', true, 303);
        exit;
    } catch (DomainException $e) {
        $galat = $e->getMessage();
    } catch (PDOException $e) {
        error_log('[Kos Aron] Penyimpanan pengajuan transfer gagal: ' . $e->getCode());
        $galat = 'Pengajuan gagal disimpan. Periksa riwayat sebelum mencoba kembali.';
    }
} elseif ($pilihan && !$bisaAjukan) {
    $galat = 'Periksa status tagihan dan pengajuan di bawah.';
}
require __DIR__ . '/includes/header.php';

if ($penghuniLogin !== null) {
    $petunjuk = trim($pengaturanSitus['informasi_pembayaran']);
    $kontak = link_hubungi_pemilik(
        $bisaAjukan
            ? 'Halo, saya ingin meminta informasi rekening untuk membayar tagihan kamar ' . $pilihan['nomor_kamar'] . ' periode ' . format_periode($pilihan['periode']) . '.'
            : 'Halo, saya ingin menanyakan tagihan sewa kamar saya.',
        '../kontak.php'
    );
    $atributLink = $kontak['eksternal'] ? ' target="_blank" rel="noopener"' : '';
}
?>

<div class="admin-page-head">
    <h1>Tagihan Saya</h1>
    <?php if (!$bisaAjukan && array_filter($riwayatTagihan, $dapatDiajukan)): ?>
        <p>Pilih Ajukan Pembayaran untuk melihat petunjuk transfer dan mengirim bukti. Pembayaran tunai dapat diserahkan langsung kepada pemilik kos.</p>
    <?php endif; ?>
</div>

<?php if ($pesan): ?><p class="notice notice--berhasil" role="status"><?= e($pesan) ?></p><?php endif; ?>
<?php if ($galat): ?><p class="notice notice--galat" role="alert"><?= e($galat) ?></p><?php endif; ?>
<?php if ($bisaAjukan): ?>
    <section id="pengajuan" class="panel form-panel">
        <h2>Ajukan Pembayaran</h2>
        <dl class="info-tabel info-tabel--panel">
            <div><dt>Nomor tagihan</dt><dd>#<?= (int)$pilihan['id'] ?></dd></div>
            <div><dt>Jatuh tempo</dt><dd><?= e(format_tanggal($pilihan['jatuh_tempo'])) ?></dd></div>
            <div><dt>Periode tagihan</dt><dd><?= e(format_periode($pilihan['periode'])) ?></dd></div>
            <div><dt>Nomor kamar</dt><dd><?= e($pilihan['nomor_kamar']) ?></dd></div>
            <div><dt>Nominal tagihan</dt><dd><?= e(format_rupiah($pilihan['jumlah'])) ?></dd></div>
        </dl>
        <div class="notice">
            <strong>Cara membayar</strong>
            <?php if ($petunjuk !== ''): ?>
                <p><?= nl2br(e($petunjuk)) ?></p>
            <?php else: ?>
                <p>Hubungi pemilik kos untuk meminta nomor rekening dan nama penerima sebelum melakukan transfer.
                    <a class="link-more" href="<?= e($kontak['url']) ?>"<?= $atributLink ?>><?= $kontak['eksternal'] ? 'Hubungi Pemilik' : 'Lihat Kontak Kos' ?></a>
                </p>
            <?php endif; ?>
            <p>Transfer sebesar <strong><?= e(format_rupiah($pilihan['jumlah'])) ?></strong> ke rekening pemilik.
                Isi tanggal transfer, unggah bukti, lalu pilih <strong>Kirim Bukti Pembayaran</strong>.</p>
            <p>Setelah dikirim, bukti akan diperiksa Admin. Tagihan menjadi lunas setelah pembayaran disetujui.</p>
        </div>
        <form method="post" enctype="multipart/form-data" action="tagihan.php?ajukan=<?= (int)$ajukan ?>#pengajuan">
            <?= csrf_field() ?>
            <div class="form-grid form-grid--2">
                <div class="form-group"><label for="tanggal-transfer">Tanggal transfer</label>
                    <input class="form-control" type="date" id="tanggal-transfer" name="tanggal_transfer" required max="<?= e(tanggal_hari_ini()) ?>" value="<?= e(is_string($_POST['tanggal_transfer'] ?? null) ? $_POST['tanggal_transfer'] : tanggal_hari_ini()) ?>"></div>
                <div class="form-group"><label for="pengirim">Nama pengirim (opsional)</label>
                    <input class="form-control" id="pengirim" name="nama_pengirim" maxlength="100" value="<?= e(is_string($_POST['nama_pengirim'] ?? null) ? $_POST['nama_pengirim'] : '') ?>"></div>
                <div class="form-group"><label for="bukti">Bukti transfer (JPG, JPEG, PNG, WEBP hingga 3 MB)</label>
                    <input class="form-control" type="file" id="bukti" name="bukti_transfer" accept="image/jpeg,image/png,image/webp" required></div>
                <div class="form-group"><label for="keterangan-transfer">Keterangan (opsional)</label>
                    <textarea class="form-control" id="keterangan-transfer" name="keterangan" maxlength="255" rows="2"><?= e(is_string($_POST['keterangan'] ?? null) ? $_POST['keterangan'] : '') ?></textarea></div>
            </div>
            <div class="form-aksi"><button class="btn btn-primary" type="submit">Kirim Bukti Pembayaran</button>
                <a class="btn btn-outline" href="tagihan.php">Kembali</a></div>
        </form>
    </section>
<?php else: ?>
    <?php if (!$sewaTerhubung): ?>
        <p class="notice">Anda belum memiliki penyewaan atau pemesanan yang berjalan. Pilih kamar di halaman <a href="../kamar.php">Kamar</a> untuk memesan.</p>
    <?php elseif (!$sewaAktif): ?>
        <p class="notice">Pemesanan Kamar <?= e($penghuniLogin['nomor']) ?> tersimpan. Bayar tagihan pertama di bawah lalu kirim bukti transfer;
            penyewaan aktif setelah pembayaran disetujui Admin.</p>
    <?php elseif ($tanpaFilter && !$tagihanBerjalan): ?>
        <div class="notice notice--peringatan">
            Penyewaan kamar <?= e($penghuniLogin['nomor']) ?> sudah aktif. Tagihan untuk sewa ini belum tersedia.
            Silakan hubungi Admin agar tagihan diperiksa.
            <a class="link-more" href="<?= e($kontak['url']) ?>"<?= $atributLink ?>><?= $kontak['eksternal'] ? 'Hubungi Pemilik' : 'Lihat Kontak Kos' ?></a>
        </div>
    <?php endif; ?>

    <?php if ($tagihanBerjalan): ?>
    <section class="panel">
        <div class="panel__head">
            <h2>Tagihan <?= e(format_periode($tagihanBerjalan['periode'])) ?></h2>
            <?php if ($dapatDiajukan($tagihanBerjalan)): ?>
                <a class="btn btn-primary" href="tagihan.php?ajukan=<?= (int)$tagihanBerjalan['id'] ?>#pengajuan"><?= $tagihanBerjalan['status_pengajuan'] === 'ditolak' ? 'Ajukan Ulang Pembayaran' : 'Ajukan Pembayaran' ?></a>
            <?php endif; ?>
        </div>
            <dl class="info-tabel info-tabel--panel">
                <div>
                    <dt>Periode Tagihan</dt>
                    <dd><?= e(format_periode($tagihanBerjalan['periode'])) ?></dd>
                </div>
                <div>
                    <dt>Nomor Kamar</dt>
                    <dd><?= 'Kamar ' . e($tagihanBerjalan['nomor_kamar']) ?></dd>
                </div>
                <div>
                    <dt>Nominal Tagihan</dt>
                    <dd><?= e(format_rupiah($tagihanBerjalan['jumlah'])) ?></dd>
                </div>
                <div>
                    <dt>Tanggal Jatuh Tempo</dt>
                    <dd><?= e(format_tanggal($tagihanBerjalan['jatuh_tempo'])) ?></dd>
                </div>
                <div>
                    <dt>Tanggal Bayar</dt>
                    <dd><?= e(format_tanggal($tagihanBerjalan['tanggal_bayar'])) ?></dd>
                </div>
                <div>
                    <dt>Status Pembayaran</dt>
                    <dd>
                        <span class="badge badge--<?= e($tagihanBerjalan['status']) ?>"><?= e(label_status_tagihan($tagihanBerjalan['status'])) ?></span>

                        <?php if ($tagihanBerjalan['status_pengajuan'] !== null): ?>
                            <span class="tabel__sub">Pengajuan transfer: <?= e(label_status_pengajuan($tagihanBerjalan['status_pengajuan'])) ?></span>
                        <?php endif; ?>
                        <?php if ($tagihanBerjalan['status_pengajuan'] === 'ditolak' && $tagihanBerjalan['alasan_pengajuan'] !== null): ?>
                            <span class="tabel__sub"><?= e($tagihanBerjalan['alasan_pengajuan']) ?></span>
                        <?php endif; ?>
                    </dd>
                </div>
            </dl>
    </section>
    <?php endif; ?>
    <?php if ($penghuniLogin && ($riwayatTagihan || !$tanpaFilter)): ?>
    <section class="panel">
        <div class="panel__head">
            <h2>Daftar Tagihan</h2>
            <a class="link-more" href="<?= e($kontak['url']) ?>"<?= $atributLink ?>><?= $kontak['eksternal'] ? 'Hubungi Pemilik' : 'Lihat Kontak Kos' ?></a>
        </div>
        <form class="toolbar" method="get" action="tagihan.php" role="search">
            <?php require __DIR__ . '/../includes/filter-periode.php'; ?>
            <button type="submit" class="btn btn-outline">Tampilkan</button>
        </form>
        <?php if (empty($riwayatTagihan)): ?>
            <p class="panel__kosong">Tidak ada data pada periode yang dipilih. <a href="tagihan.php">Lihat semua tagihan</a></p>
        <?php else: ?>
            <div class="tabel-wrap">
                <table class="tabel tabel--tumpuk tabel--keuangan">
                    <thead>
                        <tr>
                            <th scope="col" class="tabel__no">No</th>
                            <th scope="col">Periode Tagihan</th>
                            <th scope="col">Kamar</th>
                            <th scope="col" class="tabel__angka">Nominal</th>
                            <th scope="col">Jatuh Tempo</th>
                            <th scope="col">Tanggal Bayar</th>
                            <th scope="col">Status</th>
                            <th scope="col">Pengajuan transfer</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($riwayatTagihan as $i => $t): ?>
                            <tr>
                                <td class="tabel__no" data-label="No"><?= $i + 1 ?></td>
                                <td data-label="Periode"><?= e(format_periode($t['periode'])) ?></td>
                                <td data-label="Kamar"><?= e($t['nomor_kamar']) ?></td>
                                <td data-label="Nominal" class="tabel__angka"><?= e(format_rupiah($t['jumlah'])) ?></td>
                                <td data-label="Jatuh Tempo"><?= e(format_tanggal($t['jatuh_tempo'])) ?></td>
                                <td data-label="Tanggal Bayar"><?= e(format_tanggal($t['tanggal_bayar'])) ?></td>
                                <td data-label="Status">
                                    <span class="badge badge--<?= e($t['status']) ?>"><?= e(label_status_tagihan($t['status'])) ?></span>
                                </td>
                                <td data-label="Pengajuan transfer">

                                    <?php if ($t['status_pengajuan'] !== null): ?>
                                        <span><?= e(label_status_pengajuan($t['status_pengajuan'])) ?></span>
                                        <a class="tabel__sub" href="../bukti-transfer.php?pengajuan=<?= (int)$t['pengajuan_id'] ?>" data-lihat-bukti="<?= data_bukti_json(['id' => $t['pengajuan_id'], 'nomor_kamar' => $t['nomor_kamar'], 'periode' => $t['periode'], 'jumlah' => $t['jumlah'], 'status_pengajuan' => $t['status_pengajuan'], 'alasan_pengajuan' => $t['alasan_pengajuan']], false) ?>">Lihat bukti</a>
                                        <?php if ($t['status_pengajuan'] === 'ditolak' && $t['alasan_pengajuan'] !== null): ?>
                                            <span class="tabel__sub"><?= e($t['alasan_pengajuan']) ?></span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <?php if ($dapatDiajukan($t)): ?>
                                        <a class="btn btn-primary btn-sm" href="tagihan.php?ajukan=<?= (int)$t['id'] ?>#pengajuan"><?= $t['status_pengajuan'] === 'ditolak' ? 'Ajukan Ulang Pembayaran' : 'Ajukan Pembayaran' ?></a>
                                    <?php elseif ($t['status_pengajuan'] === null): ?>—<?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <?php endif; ?>
<?php endif; ?>

<?php $untukAdmin = false; require __DIR__ . '/../includes/modal-bukti.php'; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>

<?php if (!$untukAdmin): ?>
<section class="panel">
    <div class="panel__head"><h2>Riwayat Pengajuan Transfer</h2></div>
<?php endif; ?>
    <?php if (!$pengajuanTransfer): ?>
        <p class="panel__kosong">Tidak ada data pada periode yang dipilih.</p>
    <?php else: ?>
        <div class="tabel-wrap">
            <table class="tabel tabel--tumpuk tabel--keuangan">
                <thead><tr>
                    <?php if ($untukAdmin): ?><th scope="col">Nama Penghuni</th><th scope="col">Kamar</th><?php endif; ?>
                    <th scope="col">Periode Tagihan</th>
                    <?php if (!$untukAdmin): ?><th scope="col">Tanggal Transfer</th><?php endif; ?>
                    <th scope="col">Nominal</th><th scope="col">Status</th><th scope="col">Aksi</th>
                </tr></thead>
                <tbody>
                <?php $terlihat = []; ?>
                <?php foreach ($pengajuanTransfer as $baris): ?>
                    <?php $statusBaris = $baris['status_verifikasi']; $tagihanId = (int)$baris['tagihan_id']; ?>
                    <tr>
                        <?php if ($untukAdmin): ?>
                            <td data-label="Nama Penghuni"><?= e($baris['nama_penghuni']) ?></td>
                            <td data-label="Kamar"><?= e($baris['nomor_kamar']) ?></td>
                        <?php endif; ?>
                        <td data-label="Periode Tagihan"><?= e(format_periode($baris['periode'])) ?>
                            <?php if (!$untukAdmin): ?>
                                <span class="tabel__sub">#<?= $tagihanId ?> · Kamar <?= e($baris['nomor_kamar']) ?></span>
                                <span class="tabel__sub">Jatuh tempo <?= e(format_tanggal($baris['jatuh_tempo'])) ?></span>
                                <span class="tabel__sub">Tanggal bayar: <?= e(format_tanggal($baris['pembayaran_id'] === $baris['pembayaran_sah_id'] ? $baris['tanggal_bayar'] : null)) ?></span>
                            <?php endif; ?>
                        </td>
                        <?php if (!$untukAdmin): ?>
                            <td data-label="Tanggal Transfer"><?= e(format_tanggal($baris['tanggal_transfer'])) ?>
                                <?php if ($baris['nama_pengirim'] !== null): ?><span class="tabel__sub">Pengirim: <?= e($baris['nama_pengirim']) ?></span><?php endif; ?>
                            </td>
                        <?php endif; ?>
                        <td data-label="Nominal"><?= e(format_rupiah($baris['nominal_diajukan'])) ?></td>
                        <td data-label="Status pengajuan">
                            <span class="badge badge--<?= e(['menunggu'=>'belum_bayar','disetujui'=>'lunas','ditolak'=>'terlambat'][$statusBaris]) ?>"><?= e(label_status_pengajuan($statusBaris)) ?></span>
                            <?php if (!$untukAdmin && $statusBaris === 'disetujui'): ?>
                                <span class="tabel__sub"><?= $baris['pembayaran_id'] === $baris['pembayaran_sah_id'] && $baris['tanggal_bayar'] ? 'Lunas' : 'Periksa status transaksi terkini di Tagihan.' ?></span>
                            <?php elseif (!$untukAdmin && $statusBaris === 'ditolak' && $baris['catatan_admin'] !== null): ?>
                                <span class="tabel__sub"><?= e($baris['catatan_admin']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Aksi">
                            <?php if ($untukAdmin): ?><a class="btn btn-outline btn-sm" href="verifikasi-pembayaran.php?id=<?= (int)$baris['id'] ?>" data-lihat-bukti="<?= data_bukti_json($baris, true) ?>">Detail</a><?php endif; ?>
                            <?php if (!$untukAdmin && !isset($terlihat[$tagihanId]) && $statusBaris === 'ditolak' && !$baris['pembayaran_sah_id'] && $baris['jumlah'] !== '0.00'): ?>
                                <a class="btn btn-outline btn-sm" href="tagihan.php?ajukan=<?= $tagihanId ?>#pengajuan">Ajukan Ulang Pembayaran</a>
                            <?php endif; ?>
                            <?php if (!$untukAdmin): ?>
                                <a class="btn btn-outline btn-sm" href="../bukti-transfer.php?pengajuan=<?= (int)$baris['id'] ?>" data-lihat-bukti="<?= data_bukti_json($baris, false) ?>">Lihat bukti</a>
                                <?php if ($baris['keterangan'] !== null): ?><span class="tabel__sub"><?= e($baris['keterangan']) ?></span><?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php $terlihat[$tagihanId] = true; ?>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php if (!$untukAdmin): ?></section><?php endif; ?>

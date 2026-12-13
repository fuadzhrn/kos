<div class="filter-field">
    <label for="filter-bulan">Bulan tagihan</label>
    <select id="filter-bulan" name="bulan" class="form-control">
        <option value="">Semua bulan</option>
        <?php for ($nomorBulan = 1; $nomorBulan <= 12; $nomorBulan++): ?>
            <option value="<?= $nomorBulan ?>" <?= (int)$bulan === $nomorBulan ? 'selected' : '' ?>><?= e(nama_bulan($nomorBulan)) ?></option>
        <?php endfor; ?>
    </select>
</div>
<div class="filter-field">
    <label for="filter-tahun">Tahun</label>
    <select id="filter-tahun" name="tahun" class="form-control">
        <option value="">Semua tahun</option>
        <?php foreach ($daftarTahun as $opsiTahun): ?>
            <option value="<?= e($opsiTahun) ?>" <?= $tahun === $opsiTahun ? 'selected' : '' ?>><?= e($opsiTahun) ?></option>
        <?php endforeach; ?>
    </select>
</div>

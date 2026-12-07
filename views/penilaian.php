<?php
require_once __DIR__ . '/layout.php';
require_once BASE_DIR . '/src/deskripsi.php';

$anakId = (int)($_GET['anak_id'] ?? ($_POST['anak_id'] ?? 0));
$scope = anakScope($db);
$st = $db->prepare('SELECT id, nama_lengkap, nama_panggilan, kelompok FROM anak a
                    WHERE ' . $scope['where'] . ' ORDER BY nama_lengkap');
$st->execute($scope['params']);
$anakList = $st->fetchAll();

// ---- Simpan centang deskripsi (bebas, boleh banyak) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $anakId) {
    $act = $_POST['act'] ?? 'simpan';

    if ($act === 'simpan') {
        if (!canEditAnak($db, $anakId)) {
            flash('Anda tidak punya akses mengubah penilaian anak ini.', 'error');
            redirect('index.php?route=penilaian&anak_id=' . $anakId);
        }

        $posted = $_POST['centang'] ?? []; // deskripsi_id => '1'

        $old = [];
        $stOld = $db->prepare('SELECT deskripsi_id FROM penilaian_centang WHERE anak_id = ?');
        $stOld->execute([$anakId]);
        foreach ($stOld->fetchAll() as $r) $old[(int)$r['deskripsi_id']] = true;

        $new = [];
        foreach ($posted as $id => $v) {
            $id = (int)$id;
            if ($id > 0) $new[$id] = true;
        }

        $db->beginTransaction();
        $db->prepare('DELETE FROM penilaian_centang WHERE anak_id = ?')->execute([$anakId]);
        $ins = $db->prepare('INSERT INTO penilaian_centang (anak_id, deskripsi_id) VALUES (?, ?)');
        foreach (array_keys($new) as $id) $ins->execute([$anakId, $id]);
        $db->commit();

        // Ringkasan riwayat perubahan
        $teksMap = [];
        foreach ($db->query('SELECT id, teks FROM capaian_deskripsi') as $r) $teksMap[(int)$r['id']] = $r['teks'];
        $added = array_keys(array_diff_key($new, $old));
        $removed = array_keys(array_diff_key($old, $new));
        $parts = [];
        foreach (array_slice($added, 0, 4) as $id) {
            $parts[] = '+ ' . authz_trunc($teksMap[$id] ?? ('deskripsi #' . $id), 35);
        }
        foreach (array_slice($removed, 0, 4) as $id) {
            $parts[] = '- ' . authz_trunc($teksMap[$id] ?? ('deskripsi #' . $id), 35);
        }
        $sisa = (count($added) - min(4, count($added))) + (count($removed) - min(4, count($removed)));
        if ($sisa > 0) $parts[] = '+' . $sisa . ' lagi';
        $ringkasan = $parts ? 'centang: ' . implode(', ', $parts) : '';
        logRevisi($db, $anakId, 'penilaian', (string)$anakId, 'ubah', $ringkasan ?: 'Penilaian disimpan tanpa perubahan');

        flash('Penilaian disimpan. Deskripsi tercentang akan masuk raport.');
        redirect('index.php?route=penilaian&anak_id=' . $anakId);
    }
}

// Validasi akses SEBELUM output HTML (agar redirect berhasil)
$anak = null;
$canEdit = false;
$panggilan = '';
if ($anakId && $anakList) {
    $st = $db->prepare('SELECT * FROM anak WHERE id = ?');
    $st->execute([$anakId]);
    $anak = $st->fetch();
    if (!$anak) {
        flash('Anak tidak ditemukan.', 'error');
        redirect('index.php?route=penilaian');
    }
    $access = anakAccess($db, $anakId);
    if (!$access) {
        flash('Anda tidak punya akses ke data anak ini.', 'error');
        redirect('index.php?route=penilaian');
    }
    $canEdit = ($access === 'owner' || $access === 'editor');
    $panggilan = $anak['nama_panggilan'] ?: $anak['nama_lengkap'];
}

page_header('Penilaian Anak', 'penilaian');
?>
<form method="get" class="panel toolbar-form">
    <input type="hidden" name="route" value="penilaian">
    <label>Anak:</label>
    <select name="anak_id" onchange="this.form.submit()" required>
        <option value="">— pilih anak —</option>
        <?php foreach ($anakList as $a): ?>
        <option value="<?= (int)$a['id'] ?>" <?= $anakId === (int)$a['id'] ? 'selected' : '' ?>>
            <?= e($a['nama_lengkap']) ?><?= $a['kelompok'] ? ' (' . e($a['kelompok']) . ')' : '' ?>
        </option>
        <?php endforeach; ?>
    </select>
    <span class="muted">Semua Capaian Pembelajaran ditampilkan dalam satu halaman.</span>
</form>

<?php if (!$anakList): ?>
    <div class="panel muted">Belum ada data anak. Tambahkan lewat menu <a href="index.php?route=anak">Data Anak</a>.</div>
<?php elseif ($anakId): ?>
<?php
$centang = [];
$st = $db->prepare('SELECT deskripsi_id FROM penilaian_centang WHERE anak_id = ?');
$st->execute([$anakId]);
foreach ($st->fetchAll() as $r) $centang[(int)$r['deskripsi_id']] = true;

$cps = $db->query('SELECT * FROM cp ORDER BY urutan, id')->fetchAll();
// Sembunyikan CP AIK bila diaktifkan di Profil
$hideAik = !empty(getProfil($db)['hide_aik']);
if ($hideAik) {
    $cps = array_values(array_filter($cps, function ($cp) {
        $n = strtolower($cp['nama']);
        return !(strpos($n, 'al islam') !== false || strpos($n, 'kemuhammadiyahan') !== false);
    }));
}
$splitIds = [];
foreach ($cps as $c) {
    $n = strtolower($c['nama']);
    $splitIds[(int)$c['id']] = (strpos($n, 'jati diri') !== false) || (strpos($n, 'literasi') !== false);
}

// Ambil semua deskripsi capaian sekali, kelompokkan per sub-bidang
$descPerSub = [];
foreach ($db->query('SELECT * FROM capaian_deskripsi ORDER BY urutan, id') as $d) {
    $descPerSub[(int)$d['sub_cp_id']][] = $d;
}
?>
<div class="panel">
    <div class="penilaian-head">
        <div>
            <strong><?= e($anak['nama_lengkap']) ?></strong><br>
            <span class="muted">Kelompok: <?= e($anak['kelompok'] ?: '-') ?></span>
            <?php if (!$canEdit): ?>
                <span class="badge" style="background:#f1f5f9; color:#475569; margin-left:6px;">Lihat saja</span>
            <?php endif; ?>
        </div>
        <a class="btn btn-sm" href="index.php?route=foto&anak_id=<?= $anakId ?>">📷 Upload Foto Kegiatan</a>
    </div>

    <?php if (!$canEdit): ?>
        <div class="alert alert-error">Anda hanya punya akses <strong>lihat saja</strong> untuk anak ini — data tidak bisa diubah.</div>
    <?php endif; ?>

    <div class="level-legend">
        <?php foreach (capaianLevels() as $lvl => $label): ?>
        <span><b class="cap-lvl-<?= e($lvl) ?>"><?= e($lvl) ?></b> <?= e($label) ?></span>
        <?php endforeach; ?>
        <span class="legend-note">Centang deskripsi yang berlaku — yang tercentang masuk raport, sisanya tidak.</span>
    </div>

    <form method="post">
        <input type="hidden" name="anak_id" value="<?= $anakId ?>">
        <input type="hidden" name="act" value="simpan">

        <?php foreach ($cps as $cp): ?>
        <div class="cp-section">
            <div class="cp-section-head">
                <h3><?= e($cp['nama']) ?></h3>
                <?php if ($splitIds[(int)$cp['id']]): ?>
                    <span class="badge badge-green">Dicetak 2 Lembar A4</span>
                <?php else: ?>
                    <span class="badge">Dicetak 1 Lembar A4</span>
                <?php endif; ?>
            </div>

            <?php
            $subs = $db->prepare('SELECT * FROM sub_cp WHERE cp_id = ? ORDER BY urutan, id');
            $subs->execute([$cp['id']]);
            $subs = $subs->fetchAll();
            ?>
            <?php foreach ($subs as $sub): $descs = $descPerSub[(int)$sub['id']] ?? []; ?>
            <div class="sub-block">
                <div class="sub-head"><strong><?= e($sub['nama']) ?></strong></div>

                <?php if ($descs): ?>
                    <?php
                    $byLevel = [];
                    foreach ($descs as $d) $byLevel[$d['level']][] = $d;
                    ?>
                    <?php foreach (capaianLevels() as $lvl => $label): ?>
                        <?php if (empty($byLevel[$lvl])) continue; ?>
                        <div class="centang-group-head">
                            <span class="cap-lvl-badge cap-lvl-<?= e($lvl) ?>"><?= e($lvl) ?></span>
                            <?= e($label) ?>
                        </div>
                        <div class="centang-list">
                            <?php foreach ($byLevel[$lvl] as $d): $did = (int)$d['id']; $on = isset($centang[$did]); ?>
                            <label class="centang-row <?= $on ? 'on' : '' ?>">
                                <input type="checkbox" name="centang[<?= $did ?>]" value="1" <?= $on ? 'checked' : '' ?> <?= $canEdit ? '' : 'disabled' ?>>
                                <span><?= e($d['teks']) ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="muted">Belum ada deskripsi — tambahkan di menu Data Capaian.</p>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endforeach; ?>

        <div class="form-actions">
            <?php if ($canEdit): ?>
            <button class="btn btn-primary">Simpan Semua Penilaian</button>
            <?php endif; ?>
            <a class="btn" href="index.php?route=foto&anak_id=<?= $anakId ?>">Lanjut: Upload Foto →</a>
        </div>
    </form>
</div>

<!-- Preview teks raport semua CP -->
<div class="panel">
    <h2>Preview Deskripsi untuk Cetak</h2>
    <?php foreach ($cps as $cp): ?>
        <?php
        $subs = $db->prepare('SELECT * FROM sub_cp WHERE cp_id = ? ORDER BY urutan, id');
        $subs->execute([$cp['id']]);
        $subs = $subs->fetchAll();
        ?>
        <div style="margin-bottom:14px;">
            <strong style="color:var(--hijau-botol);"><?= e($cp['nama']) ?></strong>
            <?php foreach ($subs as $sub): ?>
                <?php
                $body = deskripsiCentangText((int)$sub['id'], $centang, $db);
                $text = $body !== '' ? 'Ananda ' . $panggilan . ' ' . $body . '.' : '';
                ?>
                <div class="preview-item">
                    <strong><?= e($sub['nama']) ?></strong>
                    <p><?= $text ? e($text) : '<span class="muted">— belum ada deskripsi tercentang —</span>' ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
</div>

<script>
document.addEventListener('change', function(e) {
    if (e.target.matches('.centang-row input')) {
        e.target.closest('.centang-row').classList.toggle('on', e.target.checked);
    }
});
</script>
<?php else: ?>
    <div class="panel muted">Pilih anak terlebih dahulu.</div>
<?php endif; ?>
<?php page_footer(); ?>

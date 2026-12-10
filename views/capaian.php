<?php
require_once __DIR__ . '/layout.php';
require_once BASE_DIR . '/src/deskripsi.php';

// ---- Aksi ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';

    if ($act === 'add_sub') {
        $cpId = (int)$_POST['cp_id'];
        $nama = trim($_POST['nama'] ?? '');
        if ($nama !== '') {
            $st = $db->prepare('SELECT COALESCE(MAX(urutan),0)+1 u FROM sub_cp WHERE cp_id=?');
            $st->execute([$cpId]);
            $urut = (int)$st->fetch()['u'];
            $db->prepare('INSERT INTO sub_cp (cp_id, urutan, nama) VALUES (?,?,?)')
               ->execute([$cpId, $urut, $nama]);
            flash('Sub-bidang ditambahkan.');
        }
    }

    if ($act === 'del_sub') {
        $db->prepare('DELETE FROM sub_cp WHERE id = ?')->execute([(int)$_POST['id']]);
        flash('Sub-bidang dihapus.');
    }

    if ($act === 'add_capdesc') {
        $subId = (int)$_POST['sub_cp_id'];
        $level = strtoupper(trim($_POST['level'] ?? ''));
        $teks = trim($_POST['teks'] ?? '');
        if ($teks !== '' && in_array($level, array_keys(capaianLevels()), true)) {
            $st = $db->prepare('SELECT COALESCE(MAX(urutan),0)+1 u FROM capaian_deskripsi WHERE sub_cp_id=? AND level=?');
            $st->execute([$subId, $level]);
            $urut = (int)$st->fetch()['u'];
            $db->prepare('INSERT INTO capaian_deskripsi (sub_cp_id, level, urutan, teks) VALUES (?,?,?,?)')
               ->execute([$subId, $level, $urut, $teks]);
            flash('Deskripsi ditambahkan.');
        }
    }

    if ($act === 'edit_capdesc') {
        $id = (int)$_POST['id'];
        $teks = trim($_POST['teks'] ?? '');
        if ($id > 0 && $teks !== '') {
            $db->prepare('UPDATE capaian_deskripsi SET teks = ? WHERE id = ?')->execute([$teks, $id]);
            flash('Deskripsi diubah.');
        }
    }

    if ($act === 'del_capdesc') {
        $db->prepare('DELETE FROM capaian_deskripsi WHERE id = ?')->execute([(int)$_POST['id']]);
        flash('Deskripsi dihapus.');
    }

    if ($act === 'add_cp') {
        $nama = trim($_POST['nama'] ?? '');
        if ($nama !== '') {
            $st = $db->prepare('SELECT COALESCE(MAX(urutan),0)+1 u FROM cp');
            $st->execute();
            $urut = (int)$st->fetch()['u'];
            $db->prepare('INSERT INTO cp (urutan, nama) VALUES (?,?)')->execute([$urut, $nama]);
            flash('CP ditambahkan.');
        }
    }

    if ($act === 'rename_cp') {
        $id = (int)$_POST['id'];
        $nama = trim($_POST['nama'] ?? '');
        if ($id > 0 && $nama !== '') {
            $db->prepare('UPDATE cp SET nama = ? WHERE id = ?')->execute([$nama, $id]);
            flash('Nama CP diubah.');
        }
    }

    if ($act === 'rename_sub') {
        $id = (int)$_POST['id'];
        $nama = trim($_POST['nama'] ?? '');
        if ($id > 0 && $nama !== '') {
            $db->prepare('UPDATE sub_cp SET nama = ? WHERE id = ?')->execute([$nama, $id]);
            flash('Nama sub-bidang diubah.');
        }
    }

    redirect('index.php?route=capaian');
}

page_header('Data Capaian', 'capaian');

$cps = $db->query('SELECT * FROM cp ORDER BY urutan, id')->fetchAll();
?>
<form method="post" class="panel toolbar-form">
    <input type="hidden" name="act" value="add_cp">
    <label>Tambah CP baru:</label>
    <input name="nama" placeholder="Nama Capaian Pembelajaran" required style="flex:1">
    <button class="btn btn-primary">Tambah CP</button>
</form>

<?php foreach ($cps as $cp): ?>
<div class="panel">
    <div class="cp-head">
        <h2><?= e($cp['nama']) ?></h2>
        <form method="post" class="inline cp-rename" style="margin-left:auto">
            <input type="hidden" name="act" value="rename_cp">
            <input type="hidden" name="id" value="<?= (int)$cp['id'] ?>">
            <input name="nama" value="<?= e($cp['nama']) ?>" required style="min-width:280px">
            <button class="btn btn-sm">Ubah</button>
        </form>
    </div>

    <?php
    $subs = $db->prepare('SELECT * FROM sub_cp WHERE cp_id = ? ORDER BY urutan, id');
    $subs->execute([$cp['id']]);
    $subs = $subs->fetchAll();
    ?>

    <?php if (!$subs): ?>
        <p class="muted">Belum ada sub-bidang.</p>
    <?php endif; ?>

    <?php foreach ($subs as $sub): ?>
    <div class="sub-block">
        <div class="sub-head">
            <form method="post" class="inline" style="flex:1; display:flex; gap:8px; align-items:center">
                <input type="hidden" name="act" value="rename_sub">
                <input type="hidden" name="id" value="<?= (int)$sub['id'] ?>">
                <input name="nama" value="<?= e($sub['nama']) ?>" required style="flex:1; min-width:200px; font-weight:600">
                <button class="btn btn-sm">Ubah</button>
            </form>
            <form method="post" class="inline" onsubmit="return confirm('Hapus sub-bidang ini?')">
                <input type="hidden" name="act" value="del_sub">
                <input type="hidden" name="id" value="<?= (int)$sub['id'] ?>">
                <button class="btn btn-sm btn-danger">Hapus</button>
            </form>
        </div>
        <?php
        $caps = $db->prepare('SELECT * FROM capaian_deskripsi WHERE sub_cp_id = ? ORDER BY urutan, id');
        $caps->execute([$sub['id']]);
        $byLevel = [];
        foreach ($caps->fetchAll() as $d) $byLevel[$d['level']][] = $d;
        ?>
        <div class="cap-levels">
            <?php foreach (capaianLevels() as $lvl => $label): ?>
            <div class="cap-level">
                <div class="cap-level-head">
                    <span class="cap-lvl-badge cap-lvl-<?= e($lvl) ?>"><?= e($lvl) ?></span>
                    <span><?= e($label) ?></span>
                </div>
                <ul class="cap-list">
                    <?php foreach ($byLevel[$lvl] ?? [] as $d): ?>
                    <li>
                        <form method="post" class="inline" style="flex:1; display:flex; gap:6px; align-items:flex-start">
                            <input type="hidden" name="act" value="edit_capdesc">
                            <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                            <textarea name="teks" required data-grow><?= e($d['teks']) ?></textarea>
                            <button class="btn btn-sm">Ubah</button>
                        </form>
                        <form method="post" class="inline" onsubmit="return confirm('Hapus deskripsi ini?')">
                            <input type="hidden" name="act" value="del_capdesc">
                            <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                            <button class="btn-link">hapus</button>
                        </form>
                    </li>
                    <?php endforeach; ?>
                    <?php if (empty($byLevel[$lvl])): ?><li class="muted">Belum ada deskripsi.</li><?php endif; ?>
                </ul>
                <form method="post" class="add-form add-form-sm">
                    <input type="hidden" name="act" value="add_capdesc">
                    <input type="hidden" name="sub_cp_id" value="<?= (int)$sub['id'] ?>">
                    <input type="hidden" name="level" value="<?= e($lvl) ?>">
                    <textarea name="teks" placeholder="Tambah deskripsi <?= e($lvl) ?>..." required data-grow></textarea>
                    <button class="btn btn-sm">Tambah</button>
                </form>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>

    <form method="post" class="add-form add-sub">
        <input type="hidden" name="act" value="add_sub">
        <input type="hidden" name="cp_id" value="<?= (int)$cp['id'] ?>">
        <input name="nama" placeholder="Tambah sub-bidang / nilai (mis. Emosional, Hubungan sosial)" required>
        <button class="btn btn-sm">Tambah Sub-bidang</button>
    </form>
</div>
<?php endforeach; ?>
<script>
function autoGrow(ta) {
    ta.style.height = 'auto';
    ta.style.height = ta.scrollHeight + 'px';
}
document.querySelectorAll('textarea[data-grow]').forEach(autoGrow);
document.addEventListener('input', function (e) {
    if (e.target.matches('textarea[data-grow]')) autoGrow(e.target);
});
</script>
<?php page_footer(); ?>

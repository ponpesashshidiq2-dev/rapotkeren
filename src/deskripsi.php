<?php
// Generator teks deskripsi raport dari deskripsi tercentang (level BB/MB/BSH/BSB).

/** Level deskripsi capaian → label lengkap. */
function capaianLevels(): array {
    return [
        'BB'  => 'Belum Berkembang',
        'MB'  => 'Mulai Berkembang',
        'BSH' => 'Berkembang Sesuai Harapan',
        'BSB' => 'Berkembang Sangat Baik',
    ];
}

function joinKalimat(array $arr): string {
    if (!$arr) return '';
    if (count($arr) === 1) return $arr[0];
    $last = array_pop($arr);
    return implode(', ', $arr) . ', dan ' . $last;
}

/**
 * Susun teks raport dari deskripsi yang dicentang pada satu sub-bidang.
 * $centang = [deskripsi_id => true] (dari tabel penilaian_centang)
 * Urutan: BSB → BSH → MB → BB, lalu urutan input.
 * Tiap deskripsi jadi kalimat terpisah diawali "Ananda"; hanya kalimat
 * pertama yang mendapat nama anak ($panggilan).
 * $awal = true → paragraf pertama tiap CP diawali kata "Alhamdulillah, ".
 * Hasil: "Alhamdulillah, Ananda Budi mulai berbagi dengan teman. Ananda menunggu giliran dengan sabar."
 */
function deskripsiCentangText(int $subId, array $centang, PDO $db, string $panggilan = '', bool $awal = false): string {
    if (!$centang) return '';
    $st = $db->prepare("SELECT id, teks FROM capaian_deskripsi
                        WHERE sub_cp_id = ?
                        ORDER BY CASE level WHEN 'BSB' THEN 0 WHEN 'BSH' THEN 1
                                             WHEN 'MB' THEN 2 ELSE 3 END, urutan, id");
    $st->execute([$subId]);
    $picked = [];
    foreach ($st->fetchAll() as $r) {
        if (isset($centang[(int)$r['id']])) {
            $teks = trim($r['teks']);
            if ($teks === '') continue;
            $teks = preg_replace('/^ananda\s+/i', '', $teks);
            $teks = preg_replace('/\s*\.+$/', '', $teks);
            $picked[] = $teks;
        }
    }
    if (!$picked) return '';
    $out = [];
    foreach ($picked as $i => $teks) {
        $out[] = $i === 0
            ? 'Ananda' . ($panggilan !== '' ? ' ' . $panggilan : '') . ' ' . $teks . '.'
            : 'Ananda ' . $teks . '.';
    }
    if ($awal) {
        $out[0] = 'Alhamdulillah, ' . $out[0];
    }
    return implode(' ', $out);
}

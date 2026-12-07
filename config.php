<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', '1');

define('BASE_DIR', __DIR__);
define('DB_PATH', BASE_DIR . '/data/raport.sqlite');
define('UPLOAD_DIR', BASE_DIR . '/uploads');

$db = new PDO('sqlite:' . DB_PATH);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$db->exec('PRAGMA foreign_keys = ON');

require_once __DIR__ . '/schema.php';
// Modul kompresi gambar otomatis (validasi + resize 1200px + quality 82%)
require_once __DIR__ . '/src/image_compress.php';

function e($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/**
 * Normalisasi nilai tanggal ke format Y-m-d agar selalu tampil terisi pada
 * <input type="date"> dan konsisten disimpan. Mendukung serial Excel,
 * Y-m-d (± waktu), d/m/Y | d-m-Y | d.m.Y, m/d/Y, serta tanggal berbahasa
 * ("15 Maret 2021", "Maret 15, 2021", "15-Dec-15").
 * @return string 'Y-m-d' atau '' bila tidak dikenali.
 */
function normalizeTanggal($val): string {
    $s = trim((string)$val);
    if ($s === '') return '';

    // 8 digit: 20210315 → 2021-03-15
    if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $s, $m)) {
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1])
            ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : '';
    }

    // Serial Excel (mis. 44271 → 2021-03-15)
    if (preg_match('/^\d+(\.\d+)?$/', $s)) {
        $n = (float)$s;
        if ($n >= 20000 && $n <= 60000) {
            return gmdate('Y-m-d', (int)round(($n - 25569) * 86400));
        }
        return '';
    }

    // Y-m-d / Y/m/d / Y.m.d (boleh diikuti waktu)
    if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})(?:[ T].*)?$/', $s, $m)) {
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1])
            ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : '';
    }

    // Tanggal berbahasa: "15 Maret 2021", "Maret 15, 2021", "15-Dec-15"
    $bulan = [
        'januari' => 1, 'january' => 1, 'jan' => 1,
        'februari' => 2, 'february' => 2, 'feb' => 2,
        'maret' => 3, 'march' => 3, 'mar' => 3,
        'april' => 4, 'apr' => 4,
        'mei' => 5, 'may' => 5,
        'juni' => 6, 'june' => 6, 'jun' => 6,
        'juli' => 7, 'july' => 7, 'jul' => 7,
        'agustus' => 8, 'agustus' => 8, 'august' => 8, 'aug' => 8,
        'september' => 9, 'september' => 9, 'sep' => 9, 'sept' => 9,
        'oktober' => 10, 'october' => 10, 'okt' => 10, 'oct' => 10,
        'november' => 11, 'nov' => 11,
        'desember' => 12, 'december' => 12, 'des' => 12, 'dec' => 12,
    ];
    $low = strtolower($s);
    if (preg_match('/^(\d{1,2})[\s\-\/.]+([a-z]+)[\s\-\/.]+(\d{2,4})$/', $low, $m) && isset($bulan[$m[2]])) {
        $y = (int)$m[3];
        if ($y < 100) $y += $y > 30 ? 1900 : 2000;
        if (checkdate($bulan[$m[2]], (int)$m[1], $y)) {
            return sprintf('%04d-%02d-%02d', $y, $bulan[$m[2]], (int)$m[1]);
        }
        return '';
    }
    if (preg_match('/^([a-z]+)[\s\-\/.]+(\d{1,2}),?\s+(\d{2,4})$/', $low, $m) && isset($bulan[$m[1]])) {
        $y = (int)$m[3];
        if ($y < 100) $y += $y > 30 ? 1900 : 2000;
        if (checkdate($bulan[$m[1]], (int)$m[2], $y)) {
            return sprintf('%04d-%02d-%02d', $y, $bulan[$m[1]], (int)$m[2]);
        }
        return '';
    }

    // d/m/Y (gaya Indonesia) — bila bagian kedua > 12 berarti gaya AS m/d/Y
    if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2,4})(?:[ T].*)?$/', $s, $m)) {
        $d = (int)$m[1];
        $mo = (int)$m[2];
        $y = (int)$m[3];
        if ($y < 100) $y += $y > 30 ? 1900 : 2000;
        if ($mo > 12) { $t = $d; $d = $mo; $mo = $t; }
        if (checkdate($mo, $d, $y)) return sprintf('%04d-%02d-%02d', $y, $mo, $d);
        return '';
    }

    return '';
}

function redirect($url) {
    header('Location: ' . $url);
    exit;
}

function isLoggedIn() {
    return !empty($_SESSION['user']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        redirect('index.php?route=login');
    }
}

/**
 * Upload gambar dengan kompresi otomatis.
 * - Validasi ketat: ekstensi whitelist + MIME nyata (bukan tebakan nama file)
 *   + batas ukuran 5 MB agar server aman dari file sampah.
 * - Kompresi: resize maksimum sisi terpanjang (default 1200 px) +
 *   quality 82% (rentang 80–85) agar hasil tetap tajam, target ≤ 150 KB.
 * - Transparansi PNG/WebP/GIF dijaga (output WebP ber-alpha).
 *
 * @param string $field    nama field di $_FILES
 * @param string $subdir   subfolder di uploads/
 * @param array  $allowedExt daftar ekstensi yang diizinkan
 * @param array  $opts     opsi kompresi (max_dim, quality, max_bytes, format) → diteruskan ke imgCompress()
 * @return string|null     path relatif 'uploads/...' atau null jika gagal/ditolak
 */
function uploadFile($field, $subdir, $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'gif'], array $opts = []) {
    // 1) Tolak bila tidak ada file atau kode error upload PHP (kecil, dsb.)
    if (empty($_FILES[$field]['name']) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
        return null;
    }
    $orig = $_FILES[$field]['name'];
    $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    // 2) Tolak ekstensi di luar daftar putih (sebelum proses apa pun)
    if (!in_array($ext, $allowedExt, true)) {
        return null;
    }
    // 3) Siapkan folder tujuan
    $dir = UPLOAD_DIR . '/' . $subdir;
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    // 4) Validasi + resize + kompresi (menulis file final sendiri, ekstensi bisa berubah .webp)
    $res = imgCompress($_FILES[$field]['tmp_name'], $orig, $dir, $opts);
    if ($res === null) {
        return null; // file ditolak (bukan gambar valid / terlalu besar / gagal proses)
    }
    // 5) Kembalikan path relatif yang sama seperti format lama aplikasi
    return 'uploads/' . $subdir . '/' . $res['file'];
}

function deleteUpload($relPath) {
    if (!$relPath) return;
    $p = BASE_DIR . '/' . $relPath;
    if (strpos($p, UPLOAD_DIR) === 0 && is_file($p)) {
        @unlink($p);
    }
}

/**
 * Ambil profil milik user tertentu (default: user di sesi login).
 * - Anti-IDOR: selalu query by user_id dari sesi/bukan dari request.
 * - Lazy create: bila user belum punya baris profil, buat default dulu.
 * - Halaman login (belum ada sesi): kembalikan profil pertama untuk branding, atau [].
 */
function getProfil(PDO $db, ?int $userId = null): array {
    static $cache = [];
    if ($userId === null) {
        $userId = 0;
        if (!empty($_SESSION['user'])) {
            $st = $db->prepare('SELECT id FROM users WHERE username = ?');
            $st->execute([$_SESSION['user']]);
            $row = $st->fetch();
            if ($row) $userId = (int)$row['id'];
        }
    }

    if ($userId > 0) {
        if (isset($cache[$userId])) return $cache[$userId];
        $st = $db->prepare('SELECT * FROM profil WHERE user_id = ?');
        $st->execute([$userId]);
        $row = $st->fetch();
        if (!$row) {
            // Lazy create baris profil kosong untuk user ini
            try {
                $db->prepare('INSERT INTO profil (user_id) VALUES (?)')->execute([$userId]);
                $st->execute([$userId]);
                $row = $st->fetch();
            } catch (Exception $e) {
                $row = null;
            }
        }
        return $cache[$userId] = $row ?: [];
    }

    // Belum login (halaman login): branding dari profil pertama bila ada
    if (array_key_exists('__public', $cache)) return $cache['__public'];
    $row = $db->query('SELECT * FROM profil WHERE user_id > 0 ORDER BY user_id LIMIT 1')->fetch();
    return $cache['__public'] = $row ?: [];
}

/** Pastikan user punya baris profil; kembalikan id profilnya. */
function ensureProfil(PDO $db, int $userId): int {
    $st = $db->prepare('SELECT id FROM profil WHERE user_id = ?');
    $st->execute([$userId]);
    $row = $st->fetch();
    if ($row) return (int)$row['id'];
    $db->prepare('INSERT INTO profil (user_id) VALUES (?)')->execute([$userId]);
    return (int)$db->lastInsertId();
}

function flash($msg = null, $type = 'success') {
    if ($msg !== null) {
        $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
        return null;
    }
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

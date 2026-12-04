<?php
/**
 * QRIS Helper - Shared dynamic QRIS payload & PNG generator
 */

// Hitung CRC16 CCITT
function calculateCRC16($str) {
    $crc = 0xFFFF;
    for ($c = 0; $c < strlen($str); $c++) {
        $crc ^= ord($str[$c]) << 8;
        for ($i = 0; $i < 8; $i++) {
            if ($crc & 0x8000) {
                $crc = ($crc << 1) ^ 0x1021;
            } else {
                $crc = $crc << 1;
            }
        }
    }
    $hex = $crc & 0xFFFF;
    return strtoupper(str_pad(dechex($hex), 4, '0', STR_PAD_LEFT));
}

// Sisipkan nominal ke String QRIS (Tag 54 sebelum Tag 5802ID)
function generateDynamicQRIS($qris_string, $nominal) {
    $qris_string = substr($qris_string, 0, -4);

    $nominal_str = (string) ((int) round((float) $nominal));
    $panjang_nominal = str_pad(strlen($nominal_str), 2, '0', STR_PAD_LEFT);
    $tag_54 = "54" . $panjang_nominal . $nominal_str;

    $parts = explode("5802ID", $qris_string);

    if (count($parts) >= 2) {
        $before_58 = $parts[0];
        if (preg_match('/54(\d{2})(\d+)$/', $before_58, $matches)) {
            $before_58 = substr($before_58, 0, -strlen($matches[0]));
        }
        $new_qris = $before_58 . $tag_54 . "5802ID" . $parts[1];
    } else {
        $new_qris = $qris_string;
    }

    return $new_qris . calculateCRC16($new_qris);
}

// Generate PNG bytes QR lokal via qrencode atau fetch quickchart.io (verifikasi magic bytes PNG)
function generateQRPngBytes($qris_text) {
    $qrencode_bin = '/usr/bin/qrencode';
    if (function_exists('proc_open') && is_executable($qrencode_bin)) {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w']
        ];
        $process = @proc_open("$qrencode_bin -t PNG -s 8 -m 2 -o -", $descriptors, $pipes);
        if (is_resource($process)) {
            fwrite($pipes[0], $qris_text);
            fclose($pipes[0]);
            $png = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exit_code = proc_close($process);
            if ($exit_code === 0 && is_string($png) && substr($png, 0, 8) === "\x89PNG\r\n\x1a\n") {
                return $png;
            }
        }
    }

    if (function_exists('curl_init')) {
        $url = 'https://quickchart.io/qr?size=400&margin=2&format=png&text=' . urlencode($qris_text);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $png = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($http_code === 200 && is_string($png) && substr($png, 0, 8) === "\x89PNG\r\n\x1a\n") {
            return $png;
        }
    }

    return null;
}

// Generate QR PNG lokal via qrencode (fallback ke quickchart.io jika tidak tersedia)
function generateQRImageSrc($qris_text) {
    $qrencode_bin = '/usr/bin/qrencode';
    if (function_exists('proc_open') && is_executable($qrencode_bin)) {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w']
        ];
        $process = @proc_open("$qrencode_bin -t PNG -s 8 -m 2 -o -", $descriptors, $pipes);
        if (is_resource($process)) {
            fwrite($pipes[0], $qris_text);
            fclose($pipes[0]);
            $png = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exit_code = proc_close($process);
            if ($exit_code === 0 && !empty($png)) {
                return 'data:image/png;base64,' . base64_encode($png);
            }
        }
    }
    return "https://quickchart.io/qr?size=400&margin=2&text=" . urlencode($qris_text);
}

// Bangun src gambar QRIS (support payload EMVCo mentah maupun path file gambar)
function buildQRISImageSrc($qris_raw, $nominal) {
    $qris_raw = trim((string) $qris_raw);
    if (preg_match('/\.(jpeg|jpg|gif|png)$/i', $qris_raw)) {
        return $qris_raw;
    }
    $qris_dinamis = generateDynamicQRIS($qris_raw, $nominal);
    return generateQRImageSrc($qris_dinamis);
}

// Hapus file cache QRIS yang lebih tua dari batas umur (default 48 jam)
function cleanupQRISCache($cache_dir, $max_age_seconds = 172800) {
    if (!is_dir($cache_dir)) {
        return;
    }
    $files = @glob(rtrim($cache_dir, '/') . '/qris_*.png');
    if (!is_array($files)) {
        return;
    }
    $cutoff = time() - (int) $max_age_seconds;
    foreach ($files as $file) {
        $mtime = @filemtime($file);
        if ($mtime !== false && $mtime < $cutoff) {
            @unlink($file);
        }
    }
}

// Bangun URL publik file .png QRIS di server sendiri untuk dikirim via WA OneSender
function buildQRISPublicUrl($qris_raw, $nominal, &$qr_type = null) {
    $qris_raw = trim((string) $qris_raw);
    $base_url = defined('BASE_URL') ? BASE_URL : '';

    if (preg_match('/\.(jpeg|jpg|gif|png)$/i', $qris_raw)) {
        $qr_type = 'png_url';
        if (preg_match('/^https?:\/\//i', $qris_raw)) {
            return $qris_raw;
        }
        return $base_url . ltrim($qris_raw, '/');
    }

    $qris_dinamis = generateDynamicQRIS($qris_raw, $nominal);
    $hash = md5($qris_dinamis);
    $cache_dir = __DIR__ . '/../assets/qris_cache';
    $rel_path = 'assets/qris_cache/qris_' . $hash . '.png';
    $file_path = $cache_dir . '/qris_' . $hash . '.png';

    if (!is_dir($cache_dir)) {
        @mkdir($cache_dir, 0755, true);
    }
    $index_file = $cache_dir . '/index.html';
    if (is_dir($cache_dir) && !is_file($index_file)) {
        @file_put_contents($index_file, '');
    }

    cleanupQRISCache($cache_dir);

    if (is_file($file_path) && filesize($file_path) > 8) {
        $qr_type = 'png_url';
        return $base_url . $rel_path;
    }

    $png = generateQRPngBytes($qris_dinamis);
    if ($png !== null) {
        if (is_dir($cache_dir) && @file_put_contents($file_path, $png, LOCK_EX) !== false && is_file($file_path)) {
            $qr_type = 'png_url';
            return $base_url . $rel_path;
        }
        $qr_type = 'raw_base64';
        return 'data:image/png;base64,' . base64_encode($png);
    }

    $qr_type = 'fallback';
    return 'https://quickchart.io/qr?size=400&margin=2&format=png&text=' . urlencode($qris_dinamis);
}

// Tempelkan footnote instruksi QRIS di pesan tagihan pending jika rekening QRIS aktif
function appendQRISFootnote($message, $force_refresh = false) {
    if (trim((string) $message) === '') {
        return $message;
    }

    static $has_qris = null;
    if ($force_refresh || $has_qris === null) {
        $has_qris = false;
        if (function_exists('fetchRow')) {
            $qris_row = fetchRow("
                SELECT id FROM rekening
                WHERE UPPER(TRIM(nama_bank)) = 'QRIS'
                  AND qr_image IS NOT NULL
                  AND qr_image != ''
                LIMIT 1
            ");
            $has_qris = !empty($qris_row);
        }
    }

    if (!$has_qris) {
        return $message;
    }

    if (
        stripos($message, 'ketik *QRIS*') !== false ||
        stripos($message, 'ketik QRIS') !== false ||
        stripos($message, 'Mau bayar pakai QRIS?') !== false
    ) {
        return $message;
    }

    return rtrim($message) . "\n\n---\nMau bayar pakai QRIS? Balas pesan ini dengan ketik *QRIS* untuk menampilkan QRIS dinamis.";
}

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

    return rtrim($message) . "\n\n---\nMau bayar pakai QRIS? Balas pesan ini dengan ketik *QRIS*";
}

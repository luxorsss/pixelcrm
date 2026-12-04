<?php
/**
 * OneSender 2.0 Incoming Webhook Handler - Auto-Reply QRIS Dinamis
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/whatsapp_helper.php';
require_once __DIR__ . '/../includes/qris_helper.php';

header('Content-Type: application/json');

function logWebhookEvent(array $data) {
    try {
        $log_dir = __DIR__ . '/../logs';
        if (!is_dir($log_dir)) {
            @mkdir($log_dir, 0755, true);
        }
        $log_file = $log_dir . '/whatsapp_webhook_' . date('Y-m') . '.log';
        $entry = array_merge(['timestamp' => date('Y-m-d H:i:s')], $data);
        @file_put_contents($log_file, json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL, FILE_APPEND | LOCK_EX);
    } catch (Throwable $e) {
        error_log('Webhook log error: ' . $e->getMessage());
    }
}

function respondWebhook($http_code, array $response, array $log_context = []) {
    $log_entry = [
        'status' => $response['status'] ?? 'unknown',
        'reason' => $response['reason'] ?? null,
        'from_raw' => $log_context['from_raw'] ?? null,
        'message_text' => isset($log_context['message_text']) ? substr((string) $log_context['message_text'], 0, 100) : null,
        'account_name' => $log_context['account_name'] ?? null,
        'send_success' => $log_context['send_success'] ?? null,
        'send_error' => $log_context['send_error'] ?? null,
    ];
    if (isset($log_context['qr_type'])) {
        $log_entry['qr_type'] = $log_context['qr_type'];
    }
    if (isset($log_context['payload_keys'])) {
        $log_entry['payload_keys'] = $log_context['payload_keys'];
    }
    if (isset($log_context['raw_preview'])) {
        $log_entry['raw_preview'] = $log_context['raw_preview'];
    }
    logWebhookEvent($log_entry);
    http_response_code($http_code);
    echo json_encode($response);
    exit;
}

function extractTextFromNode($node, $depth = 0) {
    if ($depth > 4) {
        return '';
    }
    if (is_string($node)) {
        return trim($node);
    }
    if (!is_array($node)) {
        return '';
    }

    $string_keys = ['message_text', 'msg', 'chat', 'content', 'conversation', 'caption', 'body', 'text', 'message'];
    foreach ($string_keys as $key) {
        if (isset($node[$key]) && is_string($node[$key]) && trim($node[$key]) !== '') {
            return trim($node[$key]);
        }
    }

    $nested_keys = ['message', 'text', 'data', 'extendedTextMessage', 'imageMessage', 'videoMessage'];
    foreach ($nested_keys as $key) {
        if (isset($node[$key]) && is_array($node[$key])) {
            $found = extractTextFromNode($node[$key], $depth + 1);
            if ($found !== '') {
                return $found;
            }
        }
    }

    if (isset($node['messages'][0]) && is_array($node['messages'][0])) {
        $found = extractTextFromNode($node['messages'][0], $depth + 1);
        if ($found !== '') {
            return $found;
        }
    }

    return '';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respondWebhook(405, ['status' => 'error', 'reason' => 'method_not_allowed', 'message' => 'Method not allowed']);
}

$raw_body = file_get_contents('php://input');
$payload = json_decode($raw_body, true);
if (!is_array($payload)) {
    $payload = $_POST;
}

if (empty($payload) || !is_array($payload)) {
    respondWebhook(200, ['status' => 'ignored', 'reason' => 'empty_payload']);
}

$event = (isset($payload['data']) && is_array($payload['data'])) ? $payload['data'] : $payload;

// 1. Abaikan pesan keluar (fromMe)
$is_from_me = $event['fromMe'] ?? $event['from_me'] ?? $event['is_from_me']
    ?? $payload['fromMe'] ?? $payload['from_me'] ?? $payload['is_from_me'] ?? false;
$from_raw = (string) ($event['from'] ?? $event['sender'] ?? $event['remoteJid'] ?? $payload['from'] ?? '');

if ($is_from_me === true || $is_from_me === 1 || $is_from_me === 'true' || $is_from_me === '1') {
    respondWebhook(200, ['status' => 'ignored', 'reason' => 'from_me'], ['from_raw' => $from_raw]);
}

// 2. Abaikan pesan grup (@g.us)
$is_group = $event['is_group'] ?? $event['isGroup'] ?? $payload['is_group'] ?? $payload['isGroup'] ?? false;
if ($is_group === true || $is_group === 1 || $is_group === 'true' || stripos($from_raw, '@g.us') !== false) {
    respondWebhook(200, ['status' => 'ignored', 'reason' => 'group_message'], ['from_raw' => $from_raw]);
}

// 3. Ekstrak teks pesan secara defensif (OneSender v1/v2)
$message_text = extractTextFromNode($event);
if ($message_text === '') {
    $message_text = extractTextFromNode($payload);
}

$message_text = trim((string) $message_text);
if ($message_text === '' || !preg_match('/\bqris\b/i', $message_text)) {
    $log_ctx = [
        'from_raw' => $from_raw,
        'message_text' => $message_text
    ];
    if ($message_text === '') {
        $log_ctx['payload_keys'] = array_keys($payload);
        $log_ctx['raw_preview'] = substr((string) $raw_body, 0, 300);
    }
    respondWebhook(200, ['status' => 'ignored', 'reason' => 'no_keyword'], $log_ctx);
}

// 4. Normalisasi nomor pengirim (628... dan 08...)
$sender_jid = explode('@', $from_raw)[0];
$digits = preg_replace('/[^0-9]/', '', $sender_jid);
if ($digits === '') {
    respondWebhook(200, ['status' => 'ignored', 'reason' => 'invalid_sender'], [
        'from_raw' => $from_raw,
        'message_text' => $message_text
    ]);
}

$phone_62 = formatWhatsAppNumber($digits);
$phone_08 = str_starts_with($phone_62, '62') ? ('0' . substr($phone_62, 2)) : $phone_62;

// 5. Cari transaksi pending terbaru milik nomor pengirim
$transaksi = fetchRow("
    SELECT t.*, p.nama AS nama_customer, p.nomor_wa
    FROM transaksi t
    JOIN pelanggan p ON t.pelanggan_id = p.id
    WHERE t.status = 'pending'
      AND REPLACE(REPLACE(REPLACE(REPLACE(p.nomor_wa, '+', ''), '-', ''), ' ', ''), '@s.whatsapp.net', '') IN (?, ?)
    ORDER BY t.id DESC
    LIMIT 1
", [$phone_62, $phone_08]);

if (!$transaksi) {
    respondWebhook(200, ['status' => 'ignored', 'reason' => 'no_pending_transaction'], [
        'from_raw' => $from_raw,
        'message_text' => $message_text
    ]);
}

// 6. Ambil rekening QRIS aktif
$qris_bank = fetchRow("
    SELECT * FROM rekening
    WHERE UPPER(TRIM(nama_bank)) = 'QRIS'
      AND qr_image IS NOT NULL
      AND qr_image != ''
    ORDER BY id ASC
    LIMIT 1
");

if (!$qris_bank) {
    respondWebhook(200, ['status' => 'ignored', 'reason' => 'no_qris_account'], [
        'from_raw' => $from_raw,
        'message_text' => $message_text
    ]);
}

// 7. Ambil detail produk & akun OneSender produk
$detail_produk = fetchAll("
    SELECT dt.harga, pr.nama, pr.onesender_account
    FROM detail_transaksi dt
    JOIN produk pr ON dt.produk_id = pr.id
    WHERE dt.transaksi_id = ?
", [$transaksi['id']]);

$nama_produk_list = [];
$account_name = 'default';
if (!empty($detail_produk)) {
    foreach ($detail_produk as $item) {
        $nama_produk_list[] = $item['nama'];
    }
    if (!empty($detail_produk[0]['onesender_account'])) {
        $account_name = $detail_produk[0]['onesender_account'];
    }
}

$invoice_code = !empty($transaksi['uuid']) ? $transaksi['uuid'] : ('#' . $transaksi['id']);
$produk_text = !empty($nama_produk_list) ? implode(', ', $nama_produk_list) : 'Pesanan Anda';

$qr_type = null;
$qr_src = buildQRISPublicUrl($qris_bank['qr_image'], $transaksi['total_harga'], $qr_type);

// Caption singkat tanpa URL
$caption = "Berikut QRIS untuk pembayaran pesanan Anda:\n\n"
    . "Invoice: #{$invoice_code}\n"
    . "Produk: {$produk_text}\n"
    . "Total Bayar: " . formatCurrency($transaksi['total_harga']) . "\n\n"
    . "Cara bayar dari HP:\n"
    . "Simpan gambar QR ini -> buka m-banking / e-wallet -> pilih Upload QR dari Galeri.";

$send_result = sendWhatsAppImage($transaksi['nomor_wa'], $qr_src, $caption, $account_name);

respondWebhook(
    200,
    [
        'status' => !empty($send_result['success']) ? 'sent' : 'error',
        'invoice' => $invoice_code,
        'message' => !empty($send_result['success']) ? 'QRIS sent' : ($send_result['error'] ?? 'Failed to send QRIS')
    ],
    [
        'from_raw' => $from_raw,
        'message_text' => $message_text,
        'account_name' => $account_name,
        'qr_type' => $qr_type,
        'send_success' => !empty($send_result['success']),
        'send_error' => !empty($send_result['success']) ? null : ($send_result['error'] ?? 'Unknown error')
    ]
);

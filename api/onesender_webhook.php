<?php
/**
 * OneSender 2.0 Incoming Webhook Handler - Auto-Reply QRIS Dinamis
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/whatsapp_helper.php';
require_once __DIR__ . '/../includes/qris_helper.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed']);
    exit;
}

$raw_body = file_get_contents('php://input');
$payload = json_decode($raw_body, true);
if (!is_array($payload)) {
    $payload = $_POST;
}

if (empty($payload) || !is_array($payload)) {
    http_response_code(200);
    echo json_encode(['status' => 'ignored', 'reason' => 'empty_payload']);
    exit;
}

$event = (isset($payload['data']) && is_array($payload['data'])) ? $payload['data'] : $payload;

// 1. Abaikan pesan keluar (fromMe)
$is_from_me = $event['fromMe'] ?? $event['from_me'] ?? $event['is_from_me']
    ?? $payload['fromMe'] ?? $payload['from_me'] ?? $payload['is_from_me'] ?? false;
if ($is_from_me === true || $is_from_me === 1 || $is_from_me === 'true' || $is_from_me === '1') {
    http_response_code(200);
    echo json_encode(['status' => 'ignored', 'reason' => 'from_me']);
    exit;
}

// 2. Ekstrak pengirim & abaikan pesan grup (@g.us)
$from_raw = (string) ($event['from'] ?? $event['sender'] ?? $event['remoteJid'] ?? $payload['from'] ?? '');
$is_group = $event['is_group'] ?? $event['isGroup'] ?? $payload['is_group'] ?? $payload['isGroup'] ?? false;
if ($is_group === true || $is_group === 1 || $is_group === 'true' || stripos($from_raw, '@g.us') !== false) {
    http_response_code(200);
    echo json_encode(['status' => 'ignored', 'reason' => 'group_message']);
    exit;
}

// 3. Ekstrak teks pesan secara defensif
$message_text = '';
if (isset($event['message']) && is_array($event['message'])) {
    $message_text = $event['message']['body']
        ?? $event['message']['conversation']
        ?? $event['message']['extendedTextMessage']['text']
        ?? '';
} elseif (isset($event['text']) && is_array($event['text'])) {
    $message_text = $event['text']['body'] ?? '';
} elseif (isset($event['body']) && is_string($event['body'])) {
    $message_text = $event['body'];
} elseif (isset($event['text']) && is_string($event['text'])) {
    $message_text = $event['text'];
} elseif (isset($event['message']) && is_string($event['message'])) {
    $message_text = $event['message'];
} elseif (isset($payload['message']) && is_array($payload['message'])) {
    $message_text = $payload['message']['body'] ?? '';
} elseif (isset($payload['text']) && is_array($payload['text'])) {
    $message_text = $payload['text']['body'] ?? '';
} elseif (isset($payload['message']) && is_string($payload['message'])) {
    $message_text = $payload['message'];
}

$message_text = trim((string) $message_text);
if ($message_text === '' || !preg_match('/\bqris\b/i', $message_text)) {
    http_response_code(200);
    echo json_encode(['status' => 'ignored', 'reason' => 'no_keyword']);
    exit;
}

// 4. Normalisasi nomor pengirim (628... dan 08...)
$sender_jid = explode('@', $from_raw)[0];
$digits = preg_replace('/[^0-9]/', '', $sender_jid);
if ($digits === '') {
    http_response_code(200);
    echo json_encode(['status' => 'ignored', 'reason' => 'invalid_sender']);
    exit;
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
    http_response_code(200);
    echo json_encode(['status' => 'ignored', 'reason' => 'no_pending_transaction']);
    exit;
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
    http_response_code(200);
    echo json_encode(['status' => 'ignored', 'reason' => 'no_qris_account']);
    exit;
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

$qr_src = buildQRISImageSrc($qris_bank['qr_image'], $transaksi['total_harga']);
if (!str_starts_with($qr_src, 'data:image/') && !preg_match('/^https?:\/\//i', $qr_src)) {
    $qr_src = BASE_URL . ltrim($qr_src, '/');
}

// Caption singkat tanpa URL
$caption = "Berikut QRIS untuk pembayaran pesanan Anda:\n\n"
    . "Invoice: #{$invoice_code}\n"
    . "Produk: {$produk_text}\n"
    . "Total Bayar: " . formatCurrency($transaksi['total_harga']) . "\n\n"
    . "Cara bayar dari HP:\n"
    . "Simpan gambar QR ini -> buka m-banking / e-wallet -> pilih Upload QR dari Galeri.";

$send_result = sendWhatsAppImage($transaksi['nomor_wa'], $qr_src, $caption, $account_name);

http_response_code(200);
echo json_encode([
    'status' => !empty($send_result['success']) ? 'sent' : 'error',
    'invoice' => $invoice_code,
    'message' => $send_result['success'] ? 'QRIS sent' : ($send_result['error'] ?? 'Failed to send QRIS')
]);

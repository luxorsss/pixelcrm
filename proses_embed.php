<?php
// proses_embed.php
$current_host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$cookie_domain = '.' . preg_replace('/^www\./', '', $current_host);
ini_set('session.cookie_domain', $cookie_domain);
session_set_cookie_params(0, '/', $cookie_domain);
session_start();

require_once 'includes/init.php';
require_once 'modules/followup/functions.php';

if (isPost()) {
    // Honeypot anti-bot
    if (!empty(post('website_url'))) {
        exit;
    }

    $raw_nama = trim(post('nama'));
    $raw_nomor_wa = trim(post('nomor_wa'));
    $produk_id = (int) post('produk_id'); // Ditangkap dari hidden input HTML

    // Sanitasi dan validasi Nama (selaras dengan co.php & co-free.php)
    $nama = preg_replace('/[^\p{L}\s\.\'\-]/u', '', $raw_nama);
    $nama = trim(preg_replace('/\s+/', ' ', $nama));
    $nama_clean_letters = preg_replace('/[^\p{L}]/u', '', $nama);
    $nama_lower = strtolower($nama);
    $spam_keywords = ['test', 'tes', 'testing', 'coba', 'asdf', 'qwerty', 'trial', 'null', 'undefined', 'demo', 'admin'];

    if (empty($nama) || mb_strlen($nama_clean_letters) < 3 || in_array($nama_lower, $spam_keywords) || in_array(strtolower($nama_clean_letters), $spam_keywords)) {
        die("Nama tidak valid. Mohon masukkan nama asli Anda (minimal 3 huruf).");
    }

    // Sanitasi dan validasi Nomor WA (hanya digit, awalan 08/628, 10-14 digit)
    $clean_phone = preg_replace('/[^0-9]/', '', $raw_nomor_wa);
    if (substr($clean_phone, 0, 1) === '0') {
        $nomor_wa = '62' . substr($clean_phone, 1);
    } else {
        $nomor_wa = $clean_phone;
    }

    $is_dummy_phone = false;
    if (strlen($nomor_wa) >= 10) {
        $suffix = substr($nomor_wa, 3);
        if (preg_match('/^(\d)\1+$/', $suffix)) {
            $is_dummy_phone = true;
        }
    }

    if (empty($clean_phone) || !preg_match('/^628[1-9][0-9]{7,11}$/', $nomor_wa) || $is_dummy_phone) {
        die("Nomor WhatsApp tidak valid. Gunakan awalan 08 atau 628 yang aktif (10-14 digit).");
    }

    // Ambil Data Produk
    $produk = fetchRow("SELECT * FROM produk WHERE id = ?", [$produk_id]);
    if (!$produk) die("Produk tidak ditemukan.");

    // 1. Cek & Insert Pelanggan
    $existing_customer = fetchRow("SELECT * FROM pelanggan WHERE nomor_wa = ?", [$nomor_wa]);
    if ($existing_customer) {
        execute("UPDATE pelanggan SET nama = ? WHERE id = ?", [$nama, $existing_customer['id']]);
        $customer_id = $existing_customer['id'];
    } else {
        execute("INSERT INTO pelanggan (nama, nomor_wa) VALUES (?, ?)", [$nama, $nomor_wa]);
        $customer_id = db()->insert_id;
    }

    // 2. Insert Transaksi (Generate UUID)
    $uuid = 'INV-' . strtoupper(substr(md5(uniqid(mt_rand(), true)), 0, 8));
    $total_harga = $produk['harga'];
    
    // Ambil fbclid jika ada di POST atau cookie
    $raw_fbclid = trim(post('fbclid') ?: ($_COOKIE['_fbc'] ?? ''));
    $fbc = (!empty($raw_fbclid) && strlen($raw_fbclid) >= 20) ? $raw_fbclid : null;
    $fbp = $_COOKIE['_fbp'] ?? null;

    execute("INSERT INTO transaksi (uuid, pelanggan_id, total_harga, status, ip_pelanggan, user_agent_pelanggan, fbc, fbp) 
             VALUES (?, ?, ?, 'pending', ?, ?, ?, ?)", 
            [$uuid, $customer_id, $total_harga, $_SERVER['REMOTE_ADDR'] ?? '', $_SERVER['HTTP_USER_AGENT'] ?? '', $fbc, $fbp]);
    $transaksi_id = db()->insert_id;

    // 3. Insert Detail Transaksi
    $modal_utama = $produk['harga'] - $produk['profit'];
    execute("INSERT INTO detail_transaksi (transaksi_id, produk_id, harga, profit) VALUES (?, ?, ?, ?)", 
            [$transaksi_id, $produk_id, $produk['harga'], $produk['profit']]);

    // 4. Trigger Webhook (Jika ada http_post di tabel produk)
    if (!empty($produk['http_post'])) {
        $post_data = ['name' => $nama, 'phone' => $nomor_wa];
        $ch = curl_init($produk['http_post']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post_data));
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_exec($ch);
        curl_close($ch);
    }

    // 5. Trigger Follow Up Antrean
    try {
        generateFollowupForNewTransactionTrueSequential($transaksi_id);
    } catch (Exception $e) {}

    // (Opsional) Sisipkan fungsi sendMetaCAPIEvent() Anda di sini jika ingin CAPI jalan

    // 6. Redirect ke Halaman Invoice
    redirect("invoice.php?uuid=$uuid");
    exit;
} else {
    redirect("index.php"); // Tendang jika bukan POST
}
<?php
$page_title = "Analytics";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/functions.php';

$bulan = isset($_GET['bulan']) ? (int)$_GET['bulan'] : date('n');
$tahun = isset($_GET['tahun']) ? (int)$_GET['tahun'] : date('Y');

if ($bulan < 1 || $bulan > 12) $bulan = date('n');
if ($tahun < 2020 || $tahun > date('Y') + 1) $tahun = date('Y');

$laporan = new LaporanManager();

try {
    $overview = $laporan->getOverviewBulanan($bulan, $tahun);
    $penjualan_harian = $laporan->getPenjualanHarian($bulan, $tahun);
    $all_performa_produk = $laporan->getPerformaProduk($bulan, $tahun, 1000);
    $performa_produk = array_slice($all_performa_produk, 0, 5);
    $top_customers = $laporan->getTopCustomers($bulan, $tahun, 5);
    $trend_pendapatan = $laporan->getTrendPendapatan($bulan, $tahun);
    $waktu_penyelesaian = $laporan->getWaktuPenyelesaian($bulan, $tahun);
} catch (Exception $e) {
    setMessage('Error loading analytics: ' . $e->getMessage(), 'error');
    $overview = ['total_transaksi' => 0, 'total_pelanggan' => 0, 'total_pendapatan' => 0,
                'transaksi_selesai' => 0, 'transaksi_pending' => 0, 'rata_rata_transaksi' => 0];
    $penjualan_harian = [];
    $all_performa_produk = [];
    $performa_produk = [];
    $top_customers = [];
    $trend_pendapatan = [];
    $waktu_penyelesaian = ['total_transaksi' => 0, 'rata_rata_hari' => 0, 'rata_rata_jam' => 0, 'rata_rata_menit' => 0, 'tercepat_hari' => 0, 'tercepat_jam' => 0, 'tercepat_menit' => 0];
}

$bulan_nama = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];
?>

<div class="main-content dashboard-wrapper flex-grow-1">
    
    <div class="dash-header flex-column flex-lg-row align-items-start align-items-lg-center justify-content-between gap-3 mb-4">
        <div>
            <h1 class="dash-title d-flex align-items-center gap-2">
                <i class="fas fa-chart-line text-primary"></i> Analitik Bisnis
            </h1>
            <div class="text-muted mt-1" style="font-weight: 500; font-size: 0.95rem;">Pantau omzet, performa produk, dan perilaku pelanggan.</div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a href="analitik_jam.php" class="btn btn-light text-dark fw-bold border rounded-pill px-3" style="box-shadow: 0 2px 4px rgba(0,0,0,0.02);">
                <i class="fas fa-clock text-info me-1"></i> Jam Sibuk
            </a>
            <a href="detail.php" class="btn btn-dark fw-bold rounded-pill px-4" style="box-shadow: 0 4px 12px rgba(17, 24, 39, 0.15);">
                <i class="fas fa-table me-1"></i> Detail Laporan
            </a>
        </div>
    </div>

    <div class="panel-editorial p-3 mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3" style="background: var(--bg-surface);">
        <form method="GET" class="d-flex flex-wrap align-items-center gap-2 w-100 m-0">
            <div class="d-flex align-items-center bg-light rounded-pill px-3 py-1 border border-light flex-grow-1 flex-md-grow-0" style="min-width: 200px;">
                <i class="fas fa-calendar-alt text-muted me-2" style="font-size: 0.85rem;"></i>
                <select name="bulan" class="form-select border-0 bg-transparent p-0 text-dark fw-bold pe-3" style="font-size: 0.9rem; cursor: pointer; box-shadow: none; outline: none; flex: 1;">
                    <?php foreach ($bulan_nama as $no => $nama): ?>
                        <option value="<?= $no ?>" <?= $no == $bulan ? 'selected' : '' ?>><?= $nama ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="text-muted mx-2">/</span>
                <select name="tahun" class="form-select border-0 bg-transparent p-0 text-dark fw-bold" style="font-size: 0.9rem; cursor: pointer; box-shadow: none; outline: none; width: auto;">
                    <?php for ($y = date('Y'); $y >= 2020; $y--): ?>
                        <option value="<?= $y ?>" <?= $y == $tahun ? 'selected' : '' ?>><?= $y ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-dark btn-sm rounded-pill px-4 fw-bold flex-grow-1 flex-md-grow-0 py-2">Terapkan</button>
        </form>

        <div class="badge-clean flex-shrink-0" style="background: #EFF6FF; color: #2563EB; font-size: 0.85rem; padding: 0.5rem 1rem; border: 1px solid #BFDBFE;">
            <i class="fas fa-filter me-1"></i> <?= $bulan_nama[$bulan] . ' ' . $tahun ?> 
            <?php if ($bulan == date('n') && $tahun == date('Y')): ?>
                <span class="fw-bold ms-1">(Bulan Ini)</span>
            <?php endif; ?>
        </div>
    </div>

    <?php
    $margin = $overview['total_pendapatan'] > 0
        ? (($overview['total_profit'] ?? 0) / $overview['total_pendapatan']) * 100
        : 0;
    $kpi_cards = [
        ['label' => 'Total Omzet', 'value' => formatCurrency($overview['total_pendapatan']), 'icon' => 'fa-money-bill-wave', 'bg' => '#F1F5F9', 'col' => '#475569', 'val_class' => 'text-dark', 'size' => 'clamp(0.95rem, 3.6vw, 1.35rem)'],
        ['label' => 'Profit Bersih', 'value' => formatCurrency($overview['total_profit'] ?? 0), 'icon' => 'fa-hand-holding-usd', 'bg' => '#ECFDF5', 'col' => '#059669', 'val_class' => 'text-success', 'size' => 'clamp(0.95rem, 3.6vw, 1.35rem)'],
        ['label' => 'Trx Berhasil', 'value' => formatNumber($overview['transaksi_selesai']), 'icon' => 'fa-check-circle', 'bg' => '#EFF6FF', 'col' => '#2563EB', 'val_class' => 'text-primary', 'size' => '1.5rem'],
        ['label' => 'Margin Profit', 'value' => round($margin, 1) . '%', 'icon' => 'fa-percent', 'bg' => '#FEF3C7', 'col' => '#D97706', 'val_class' => 'text-warning', 'size' => '1.5rem'],
    ];
    $medalColors = ['#F59E0B', '#94A3B8', '#B45309'];
    ?>
    <div class="row g-3 mb-4">
        <?php foreach ($kpi_cards as $kpi): ?>
        <div class="col-6 col-xl-3">
            <div class="stat-card" style="padding: 1.25rem;">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <div class="stat-icon m-0" style="background: <?= $kpi['bg'] ?>; color: <?= $kpi['col'] ?>; width: 36px; height: 36px; font-size: 1rem;"><i class="fas <?= $kpi['icon'] ?>"></i></div>
                </div>
                <div>
                    <div class="stat-value <?= $kpi['val_class'] ?>" style="font-size: <?= $kpi['size'] ?>;"><?= $kpi['value'] ?></div>
                    <div class="stat-label mt-1" style="font-size: 0.75rem;"><?= $kpi['label'] ?></div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    
    <div class="row g-4 mb-4">
        <div class="col-lg-7">
            <div class="panel-editorial h-100 p-0 overflow-hidden d-flex flex-column">
                <div class="p-4 border-bottom bg-white d-flex justify-content-between align-items-center">
                    <h3 class="panel-title m-0" style="font-size: 1rem;"><i class="fas fa-chart-area text-primary me-2"></i> Trend Penjualan (6 Bulan)</h3>
                </div>
                <div class="p-3 bg-light flex-grow-1" style="min-height: 250px; position: relative;">
                    <?php if (empty($trend_pendapatan)): ?>
                        <div class="d-flex align-items-center justify-content-center h-100 text-muted small">Belum ada data trend</div>
                    <?php else: ?>
                        <div style="position: absolute; top: 1rem; left: 1rem; right: 1rem; bottom: 1rem;">
                            <canvas id="trendChart"></canvas>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <div class="col-lg-5">
            <div class="panel-editorial h-100 p-0 overflow-hidden d-flex flex-column">
                <div class="p-4 border-bottom bg-white d-flex justify-content-between align-items-center">
                    <h3 class="panel-title m-0" style="font-size: 1rem;"><i class="fas fa-chart-bar text-success me-2"></i> Harian (Bulan Ini)</h3>
                </div>
                <div class="p-3 bg-light flex-grow-1" style="min-height: 250px; position: relative;">
                    <?php if (empty($penjualan_harian)): ?>
                        <div class="d-flex align-items-center justify-content-center h-100 text-muted small">Belum ada data harian</div>
                    <?php else: ?>
                        <div style="position: absolute; top: 1rem; left: 1rem; right: 1rem; bottom: 1rem;">
                            <canvas id="harianChart"></canvas>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="panel-editorial p-0 overflow-hidden h-100">
                <div class="p-4 border-bottom bg-white">
                    <h3 class="panel-title m-0" style="font-size: 1rem;"><i class="fas fa-crown text-warning me-2"></i> Top 5 Pelanggan Sultan</h3>
                </div>
                <div class="p-0 bg-light">
                    <?php if (empty($top_customers)): ?>
                        <div class="text-center py-5">
                            <i class="fas fa-users-slash text-muted opacity-25 fs-1 mb-2"></i>
                            <div class="fw-bold text-dark">Belum ada pelanggan</div>
                        </div>
                    <?php else: ?>
                        <div class="d-flex flex-column border-top">
                            <?php foreach ($top_customers as $index => $customer): 
                                $medalColor = $medalColors[$index] ?? '#9CA3AF';
                            ?>
                            <div class="d-flex align-items-center justify-content-between p-3 border-bottom bg-white">
                                <div class="d-flex align-items-center gap-3 flex-grow-1" style="min-width: 0;">
                                    <div class="fw-bold d-flex align-items-center justify-content-center flex-shrink-0" style="width: 28px; height: 28px; background: white; border-radius: 8px; border: 2px solid <?= $medalColor ?>; color: <?= $medalColor ?>; font-size: 0.8rem;">
                                        <?= $index + 1 ?>
                                    </div>
                                    <div style="min-width: 0;">
                                        <div class="fw-bold text-dark text-truncate" style="font-size: 0.95rem;"><?= safeHtml($customer['nama']) ?></div>
                                        <div class="text-muted text-truncate" style="font-size: 0.75rem;"><i class="fas fa-shopping-basket me-1"></i><?= formatNumber($customer['total_transaksi']) ?> trx</div>
                                    </div>
                                </div>
                                
                                <div class="d-flex align-items-center gap-2 flex-shrink-0 ms-2">
                                    <div class="fw-bold text-success text-end" style="font-size: 0.95rem;"><?= formatCurrency($customer['total_belanja']) ?></div>
                                    <a href="<?= whatsappLink($customer['nomor_wa']) ?>" target="_blank" class="d-flex align-items-center justify-content-center text-decoration-none" style="min-width: 44px; height: 44px; background: #ECFDF5; color: #10B981; border: 1px solid #A7F3D0; border-radius: 10px;" title="Chat Pelanggan" aria-label="Chat Pelanggan">
                                        <i class="fab fa-whatsapp"></i>
                                    </a>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="panel-editorial p-0 overflow-hidden h-100">
                <div class="p-4 border-bottom bg-white">
                    <h3 class="panel-title m-0" style="font-size: 1rem;"><i class="fas fa-fire text-danger me-2"></i> Produk Terlaris</h3>
                </div>
                <div class="p-0 bg-light">
                    <?php if (empty($performa_produk)): ?>
                        <div class="text-center py-5">
                            <i class="fas fa-box-open text-muted opacity-25 fs-1 mb-2"></i>
                            <div class="fw-bold text-dark">Belum ada penjualan</div>
                        </div>
                    <?php else: ?>
                        <div class="d-flex flex-column border-top">
                            <?php foreach ($performa_produk as $index => $produk): 
                                $medalColor = $medalColors[$index] ?? '#9CA3AF';
                            ?>
                            <div class="d-flex align-items-center justify-content-between p-3 border-bottom bg-white">
                                <div class="d-flex align-items-center gap-3 flex-grow-1" style="min-width: 0;">
                                    <div class="fw-bold d-flex align-items-center justify-content-center flex-shrink-0" style="width: 28px; height: 28px; background: white; border-radius: 8px; border: 2px solid <?= $medalColor ?>; color: <?= $medalColor ?>; font-size: 0.8rem;">
                                        <?= $index + 1 ?>
                                    </div>
                                    <div style="min-width: 0;">
                                        <div class="fw-bold text-dark text-truncate" style="font-size: 0.95rem;"><?= safeHtml($produk['nama']) ?></div>
                                        <div class="text-muted text-truncate" style="font-size: 0.75rem;"><i class="fas fa-tag me-1"></i><?= formatNumber($produk['jumlah_terjual']) ?> terjual</div>
                                    </div>
                                </div>
                                
                                <div class="fw-bold text-primary flex-shrink-0 ms-2 text-end" style="font-size: 0.95rem;">
                                    <?= formatCurrency($produk['total_pendapatan']) ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <div class="row g-4 mb-5">
        <div class="col-lg-6">
            <div class="panel-editorial p-0 overflow-hidden h-100">
                <div class="p-3 border-bottom bg-white d-flex justify-content-between align-items-center">
                    <h3 class="panel-title m-0" style="font-size: 1rem;"><i class="fas fa-stopwatch text-info me-2"></i> Kinerja Pelayanan</h3>
                </div>
                <div class="p-4 bg-light h-100 d-flex flex-column justify-content-center">
                    <?php
                    $durasi_cards = [
                        ['label' => 'Rata-rata Waktu', 'prefix' => 'rata_rata', 'label_class' => 'text-muted', 'val_class' => 'text-dark', 'border' => ''],
                        ['label' => 'Rekor Tercepat', 'prefix' => 'tercepat', 'label_class' => 'text-success', 'val_class' => 'text-success', 'border' => 'border-color: #A7F3D0 !important;'],
                    ];
                    ?>
                    <div class="row g-3">
                        <?php foreach ($durasi_cards as $dc): ?>
                        <div class="col-12 col-sm-6">
                            <div class="bg-white border rounded-4 p-3 text-center h-100 shadow-sm" style="<?= $dc['border'] ?>">
                                <div class="<?= $dc['label_class'] ?> fw-bold mb-2" style="font-size: 0.75rem; text-transform: uppercase;"><?= $dc['label'] ?></div>
                                <?php if (($waktu_penyelesaian['total_transaksi'] ?? 0) > 0): ?>
                                    <div class="fw-bold <?= $dc['val_class'] ?> d-flex align-items-baseline justify-content-center gap-1">
                                        <span style="font-size: 1.5rem; line-height: 1;"><?= $waktu_penyelesaian[$dc['prefix'] . '_hari'] ?></span><span class="text-muted small">h</span>
                                        <span style="font-size: 1.5rem; line-height: 1;"><?= $waktu_penyelesaian[$dc['prefix'] . '_jam'] ?></span><span class="text-muted small">j</span>
                                        <span style="font-size: 1.5rem; line-height: 1;"><?= $waktu_penyelesaian[$dc['prefix'] . '_menit'] ?></span><span class="text-muted small">m</span>
                                    </div>
                                <?php else: ?>
                                    <div class="text-muted fs-4">-</div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="text-center mt-3 text-muted" style="font-size: 0.75rem;">
                        *Berdasarkan durasi dari Checkout ke Selesai pada <?= formatNumber($waktu_penyelesaian['total_transaksi'] ?? 0) ?> transaksi.
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="panel-editorial p-4 h-100 d-flex flex-column justify-content-center bg-dark text-white text-center rounded-4" style="background: linear-gradient(135deg, #111827 0%, #1E3A8A 100%); border: none;">
                <div class="row g-4">
                    <div class="col-6">
                        <div class="text-uppercase mb-1 opacity-75" style="font-size: 0.7rem; font-weight: 700; letter-spacing: 1px;">Total Leads</div>
                        <div class="fw-bold text-white" style="font-size: 1.75rem; line-height: 1;"><?= formatNumber($overview['total_transaksi']) ?></div>
                    </div>
                    <div class="col-6">
                        <div class="text-uppercase mb-1 opacity-75" style="font-size: 0.7rem; font-weight: 700; letter-spacing: 1px;">Pelanggan Unik</div>
                        <div class="fw-bold text-white" style="font-size: 1.75rem; line-height: 1;"><?= formatNumber($overview['total_pelanggan']) ?></div>
                    </div>
                    <div class="col-6 border-top pt-4" style="border-color: rgba(255,255,255,0.1) !important;">
                        <div class="text-uppercase mb-1 opacity-75" style="font-size: 0.7rem; font-weight: 700; letter-spacing: 1px;">Varian Terjual</div>
                        <div class="fw-bold text-white" style="font-size: 1.75rem; line-height: 1;"><?= formatNumber(count($all_performa_produk)) ?></div>
                    </div>
                    <div class="col-6 border-top pt-4" style="border-color: rgba(255,255,255,0.1) !important;">
                        <div class="text-uppercase mb-1 opacity-75" style="font-size: 0.7rem; font-weight: 700; letter-spacing: 1px;">Order Bulan Ini</div>
                        <div class="fw-bold text-warning" style="font-size: 1.75rem; line-height: 1;"><?= formatNumber(array_sum(array_column($penjualan_harian, 'total_transaksi'))) ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/3.9.1/chart.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    Chart.defaults.font.family = "'Plus Jakarta Sans', sans-serif";
    Chart.defaults.color = '#6B7280';

    const commonOptions = {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } }
    };

    const trendEl = document.getElementById('trendChart');
    const trendData = <?= json_encode($trend_pendapatan) ?>;
    if (trendEl && trendData.length > 0) {
        const trendCtx = trendEl.getContext('2d');
        const gradientLine = trendCtx.createLinearGradient(0, 0, 0, 250);
        gradientLine.addColorStop(0, 'rgba(59, 130, 246, 0.4)');
        gradientLine.addColorStop(1, 'rgba(59, 130, 246, 0)');

        new Chart(trendCtx, {
            type: 'line',
            data: {
                labels: trendData.map(item => item.nama.substring(0, 3)),
                datasets: [{
                    label: 'Omzet (Rp)',
                    data: trendData.map(item => item.pendapatan),
                    borderColor: '#3B82F6',
                    backgroundColor: gradientLine,
                    borderWidth: 3,
                    pointBackgroundColor: '#FFFFFF',
                    pointBorderColor: '#3B82F6',
                    pointBorderWidth: 2,
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                ...commonOptions,
                plugins: {
                    ...commonOptions.plugins,
                    tooltip: {
                        backgroundColor: '#111827',
                        padding: 12,
                        titleFont: { size: 12 },
                        bodyFont: { size: 14, weight: 'bold' },
                        displayColors: false,
                        callbacks: {
                            title: ctx => trendData[ctx[0].dataIndex].nama,
                            label: ctx => 'Rp ' + ctx.parsed.y.toLocaleString('id-ID')
                        }
                    }
                },
                scales: {
                    x: { grid: { display: false }, border: { display: false } },
                    y: {
                        grid: { color: '#E5E7EB', drawBorder: false, borderDash: [5, 5] },
                        border: { display: false },
                        beginAtZero: true,
                        ticks: {
                            maxTicksLimit: 5,
                            callback: v => v >= 1000000 ? (v / 1000000) + 'M' : (v >= 1000 ? (v / 1000) + 'K' : v)
                        }
                    }
                }
            }
        });
    }

    const harianEl = document.getElementById('harianChart');
    const harianData = <?= json_encode($penjualan_harian) ?>;
    if (harianEl && harianData.length > 0) {
        new Chart(harianEl.getContext('2d'), {
            type: 'bar',
            data: {
                labels: harianData.map(item => item.hari),
                datasets: [{
                    label: 'Omzet',
                    data: harianData.map(item => item.pendapatan),
                    backgroundColor: '#10B981',
                    borderRadius: 4,
                    borderSkipped: false
                }]
            },
            options: {
                ...commonOptions,
                plugins: {
                    ...commonOptions.plugins,
                    tooltip: {
                        backgroundColor: '#111827',
                        padding: 12,
                        titleFont: { size: 12 },
                        bodyFont: { size: 13, weight: 'bold' },
                        displayColors: false,
                        callbacks: {
                            title: ctx => 'Tgl ' + ctx[0].label,
                            label: ctx => [
                                'Rp ' + ctx.parsed.y.toLocaleString('id-ID'),
                                harianData[ctx.dataIndex].total_transaksi + ' Transaksi'
                            ]
                        }
                    }
                },
                scales: {
                    x: { grid: { display: false }, border: { display: false }, ticks: { maxTicksLimit: 15 } },
                    y: { display: false }
                }
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
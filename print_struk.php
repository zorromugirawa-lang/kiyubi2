<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}
require_once 'config.php';

if (!isset($_GET['id'])) { header("Location: order.php"); exit; }
$id = (int)$_GET['id'];

$stmt = $pdo->prepare("SELECT p.*, k.nama_lengkap as nama_kasir FROM pesanan p LEFT JOIN karyawan k ON p.karyawan_id = k.id WHERE p.id = ?");
$stmt->execute([$id]);
$pesanan = $stmt->fetch();
if (!$pesanan) { header("Location: order.php"); exit; }

$stmt_det = $pdo->prepare("SELECT d.*, COALESCE(pr.nama, d.nama_custom, 'Item Custom') as nama_produk_db, pr.satuan FROM detail_pesanan d LEFT JOIN produk pr ON d.produk_id = pr.id WHERE d.pesanan_id = ? ORDER BY d.id ASC");
$stmt_det->execute([$id]);
$details = $stmt_det->fetchAll();

$is_pending   = $pesanan['status'] === 'Pending';
$sisa_tagihan = $pesanan['total'] - $pesanan['bayar'];
$nama_pelanggan = $pesanan['nama_pelanggan'] ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <title>Kiyubi Digiprint - Struk <?php echo htmlspecialchars($pesanan['no_inv']); ?></title>
    <?php include 'includes/head.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        /* ====== STRUK THERMAL ====== */
        .struk-paper {
            font-family: 'Inter', sans-serif;
            width: 219px; /* ~58mm */
            background: white;
            padding: 14px 8px;
            font-size: 12px;
            line-height: 1.4;
            color: #000;
            border-radius: 4px;
            box-shadow: 0 8px 40px rgba(0,0,0,0.15), 0 2px 8px rgba(0,0,0,0.08);
            position: relative;
        }
        /* Efek kertas berlubang di atas dan bawah */
        .struk-paper::before,
        .struk-paper::after {
            content: '';
            display: block;
            height: 10px;
            background: repeating-linear-gradient(
                90deg,
                #f0f4ff 0px, #f0f4ff 6px,
                transparent 6px, transparent 11px
            );
            border-radius: 2px;
        }
        .struk-paper::before { margin-bottom: 12px; }
        .struk-paper::after  { margin-top: 12px; }
        
        .struk-header { text-align: center; margin-bottom: 10px; }
        .struk-shop-name { font-size: 15px; font-weight: 900; letter-spacing: -0.2px; text-transform: uppercase; }
        .struk-tagline   { font-size: 10px; font-weight: 600; color: #000; margin-top: 1px; }
        .struk-address   { font-size: 10px; font-weight: 500; color: #000; margin-top: 1px; line-height: 1.2; }
        
        .struk-divider-solid  { border: none; border-top: 1.5px solid #000; margin: 8px 0; }
        .struk-divider-dashed { border: none; border-top: 1px dashed #000; margin: 8px 0; }
        
        .struk-row { display: flex; justify-content: space-between; font-size: 10.5px; margin-bottom: 1px; }
        .struk-row-label  { color: #000; font-weight: 500; }
        .struk-row-value  { font-weight: 700; text-align: right; }
        
        .struk-item-name  { font-size: 11px; font-weight: 800; text-transform: uppercase; margin-top: 4px; }
        .struk-item-detail { display: flex; justify-content: space-between; font-size: 10.5px; color: #000; font-weight: 600; margin-bottom: 4px; }
        
        .struk-total-row { display: flex; justify-content: space-between; font-size: 12px; font-weight: 700; }
        .struk-grand     { display: flex; justify-content: space-between; font-size: 14px; font-weight: 900; margin-top: 4px; border-top: 1px solid #000; padding-top: 4px; }
        .struk-kembalian { display: flex; justify-content: space-between; font-size: 11px; font-weight: 600; }
        .struk-sisa      { display: flex; justify-content: space-between; font-size: 12px; font-weight: 900; background: #000; color: #fff; padding: 2px 4px; margin-top: 4px; }
        
        .struk-footer { text-align: center; font-size: 10px; color: #000; font-weight: 500; margin-top: 10px; }
        .struk-badge-pending { font-size: 11px; font-weight: 900; text-align: center; border: 2px solid #000; padding: 4px; margin: 8px 0; text-transform: uppercase; }
        .struk-badge-lunas   { font-size: 11px; font-weight: 900; text-align: center; padding: 4px; margin: 8px 0; text-transform: uppercase; }
        
        /* ====== PRINT STYLES ====== */
        @media print {
            .no-print { display: none !important; }
            body { margin: 0; padding: 0; background: white !important; }
            
            /* Sembunyikan sidebar dan layout lain */
            .sidebar-wrapper, .main-header { display: none !important; }
            .print-content-wrapper { display: block !important; padding: 0 !important; }
            .struk-container-screen { display: block !important; }
            .struk-paper {
                box-shadow: none !important;
                width: 58mm !important;
                margin: 0 !important;
                padding: 2mm 1mm !important;
                font-size: 10pt !important;
            }
            .struk-paper::before, .struk-paper::after { display: none !important; }
            @page {
                size: 58mm auto;
                margin: 0;
            }
        }
    </style>
</head>
<body class="bg-gray-50 dark:bg-slate-900 flex h-screen overflow-hidden transition-colors duration-200">

    <!-- Sidebar -->
    <div class="sidebar-wrapper">
        <?php include 'includes/sidebar.php'; ?>
    </div>

    <!-- Main Content -->
    <main class="flex-1 flex flex-col overflow-hidden">
        <!-- Header -->
        <header class="main-header no-print bg-white dark:bg-slate-800 border-b border-gray-200 dark:border-slate-700 px-6 py-4 flex items-center justify-between shrink-0">
            <div class="flex items-center gap-4">
                <a href="order.php" class="w-9 h-9 flex items-center justify-center rounded-xl bg-gray-100 dark:bg-slate-700 text-gray-600 dark:text-gray-300 hover:bg-blue-100 hover:text-blue-600 transition">
                    <i class="fas fa-arrow-left"></i>
                </a>
                <div>
                    <h1 class="text-lg font-black text-gray-800 dark:text-gray-100">Preview Struk Thermal</h1>
                    <p class="text-xs text-gray-400 dark:text-gray-500">Invoice <?php echo htmlspecialchars($pesanan['no_inv']); ?></p>
                </div>
            </div>
            <div class="flex gap-3">
                <!-- Badge Status -->
                <?php if ($is_pending): ?>
                <span class="flex items-center gap-2 px-4 py-2 bg-amber-100 text-amber-700 rounded-xl font-bold text-sm">
                    <i class="fas fa-clock"></i> PENDING
                </span>
                <?php else: ?>
                <span class="flex items-center gap-2 px-4 py-2 bg-emerald-100 text-emerald-700 rounded-xl font-bold text-sm">
                    <i class="fas fa-check-circle"></i> LUNAS
                </span>
                <?php endif; ?>
                <button onclick="window.print()" class="flex items-center gap-2 px-5 py-2.5 bg-blue-700 text-white rounded-xl font-bold hover:bg-blue-800 shadow-lg shadow-blue-200 dark:shadow-none transition">
                    <i class="fas fa-print"></i> Cetak Struk
                </button>
            </div>
        </header>

        <!-- Preview Area -->
        <div class="print-content-wrapper flex-1 overflow-y-auto p-8 flex items-start justify-center custom-scrollbar">
            <div class="struk-container-screen flex flex-col gap-6 items-center">

                <!-- Petunjuk ukuran (tidak tercetak) -->
                <div class="no-print flex items-center gap-2 text-xs text-gray-400 dark:text-gray-500 bg-white dark:bg-slate-800 px-4 py-2 rounded-full border border-gray-100 dark:border-slate-700">
                    <i class="fas fa-ruler-horizontal"></i>
                    Preview ukuran struk thermal 58mm
                </div>

                <!-- STRUK THERMAL -->
                <div class="struk-paper">

                    <!-- Header Toko -->
                    <div class="struk-header">
                        <div class="struk-shop-name">KIYUBI DIGIPRINT</div>
                        <div class="struk-tagline">Digital Printing & Desain Grafis</div>
                        <div class="struk-address">Alun-alun Moga Kec. Moga</div>
                        <div class="struk-address">No Telp. 0852-2623-1191</div>
                    </div>

                    <hr class="struk-divider-solid">

                    <!-- Info Transaksi -->
                    <div class="struk-row"><span class="struk-row-label">No Inv</span><span class="struk-row-value"><?php echo htmlspecialchars($pesanan['no_inv']); ?></span></div>
                    <div class="struk-row"><span class="struk-row-label">Tanggal</span><span class="struk-row-value" id="current-date">-</span></div>
                    <div class="struk-row"><span class="struk-row-label">Kasir</span><span class="struk-row-value"><?php echo htmlspecialchars(substr($pesanan['nama_kasir'] ?: 'Admin', 0, 14)); ?></span></div>
                    <?php if ($nama_pelanggan): ?>
                    <div class="struk-row"><span class="struk-row-label">Pelanggan</span><span class="struk-row-value"><?php echo htmlspecialchars(substr($nama_pelanggan, 0, 14)); ?></span></div>
                    <?php endif; ?>

                    <?php if ($is_pending): ?>
                    <div class="struk-badge-pending">⏳ PENDING / BELUM LUNAS</div>
                    <?php else: ?>
                    <div class="struk-badge-lunas">✅ LUNAS</div>
                    <?php endif; ?>

                    <hr class="struk-divider-dashed">

                    <!-- Detail Item -->
                    <?php foreach ($details as $d): ?>
                    <div class="struk-item-name"><?php echo htmlspecialchars($d['nama_produk_db']); ?></div>
                    <div class="struk-item-detail">
                        <span><?php echo $d['qty']; ?> x <?php echo number_format($d['harga_satuan'], 0, ',', '.'); ?></span>
                        <span><?php echo number_format($d['subtotal'], 0, ',', '.'); ?></span>
                    </div>
                    <?php endforeach; ?>

                    <hr class="struk-divider-dashed">

                    <!-- Total -->
                    <div class="struk-total-row">
                        <span>TOTAL</span>
                        <span>Rp <?php echo number_format($pesanan['total'], 0, ',', '.'); ?></span>
                    </div>
                    <div class="struk-total-row" style="font-weight:400;font-size:11px;">
                        <span>Bayar/DP</span>
                        <span>Rp <?php echo number_format($pesanan['bayar'], 0, ',', '.'); ?></span>
                    </div>

                    <?php if ($is_pending && $sisa_tagihan > 0): ?>
                    <hr class="struk-divider-dashed">
                    <div class="struk-sisa">
                        <span>SISA TAGIHAN</span>
                        <span>Rp <?php echo number_format($sisa_tagihan, 0, ',', '.'); ?></span>
                    </div>
                    <?php elseif ($pesanan['kembalian'] > 0): ?>
                    <div class="struk-kembalian" style="font-weight:400;font-size:11px;">
                        <span>Kembali</span>
                        <span>Rp <?php echo number_format($pesanan['kembalian'], 0, ',', '.'); ?></span>
                    </div>
                    <?php endif; ?>

                    <hr class="struk-divider-solid">

                    <!-- Footer -->
                    <div class="struk-footer">
                        <?php if ($is_pending): ?>
                        <p style="font-weight:700;text-transform:uppercase;">-- Simpan struk ini --</p>
                        <p style="font-weight:700;text-transform:uppercase;">-- Tunjukkan saat pelunasan --</p>
                        <br>
                        <?php endif; ?>
                        <p>Terima kasih atas kunjungan Anda!</p>
                        <p style="margin-top:3px;">Barang yg sudah dibeli</p>
                        <p>tidak dapat dikembalikan.</p>
                        <br>
                        <p style="letter-spacing:1px;">* * * * * * * * * * * *</p>
                    </div>

                </div><!-- /struk-paper -->

                <!-- Info tambahan (tidak dicetak) -->
                <div class="no-print text-center text-xs text-gray-400 dark:text-gray-500 pb-8">
                    <p>Klik <strong class="text-blue-600">"Cetak Struk"</strong> untuk mencetak struk fisik</p>
                    <p class="mt-1">Pastikan printer thermal 80mm sudah terhubung</p>
                </div>

            </div>
        </div>
    <script>
        // Fungsi untuk mengupdate tanggal struk otomatis dari komputer
        function updateReceiptDate() {
            const dateEl = document.getElementById('current-date');
            if (!dateEl) return;

            const now = new Date();
            const days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
            const dayName = days[now.getDay()];
            
            // Format: DD/MM/YYYY
            const dateStr = now.toLocaleDateString('id-ID', {
                day: '2-digit',
                month: '2-digit',
                year: 'numeric'
            });

            // Format: HH:mm
            const timeStr = now.toLocaleTimeString('id-ID', {
                hour: '2-digit',
                minute: '2-digit',
                hour12: false
            });

            dateEl.innerText = `${dayName}, ${dateStr} ${timeStr}`;
        }

        // Jalankan saat halaman dimuat
        updateReceiptDate();
    </script>
</body>
</html>

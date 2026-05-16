<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}
require_once 'config.php';

// Quick stats
$total_produk = $pdo->query("SELECT COUNT(*) FROM produk")->fetchColumn();
$order_hari_ini = $pdo->query("SELECT COUNT(*) FROM pesanan WHERE DATE(tanggal) = CURDATE()")->fetchColumn();
$pendapatan_hari_ini = $pdo->query("SELECT SUM(total) FROM pesanan WHERE DATE(tanggal) = CURDATE() AND status = 'Selesai'")->fetchColumn();

// Fetch Pending Orders
$pending_orders = $pdo->query("SELECT p.*, k.nama_lengkap as nama_kasir FROM pesanan p LEFT JOIN karyawan k ON p.karyawan_id = k.id WHERE p.status = 'Pending' ORDER BY p.tanggal DESC")->fetchAll();

// Fetch Low Stock
$low_stock_items = $pdo->query("SELECT * FROM produk WHERE kategori = 'Produk' AND stok < 5 ORDER BY stok ASC")->fetchAll();

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <title>Kiyubi Digiprint - Dashboard</title>
    <?php include 'includes/head.php'; ?>
</head>
<body class="bg-gray-50 dark:bg-slate-900 flex h-screen overflow-hidden transition-colors duration-200">

    <?php include 'includes/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="flex-1 p-10 overflow-auto">
        <h1 class="text-4xl font-bold text-gray-800 dark:text-gray-100">Selamat Datang, <?php echo htmlspecialchars($_SESSION['nama']); ?> 👋</h1>
        <p class="text-gray-600 dark:text-gray-400 mt-2">Sistem Manajemen Penjualan Alat Kantor & Printing</p>

        <div class="mt-12 grid grid-cols-1 md:grid-cols-3 gap-6">
            <div class="bg-white dark:bg-slate-800 rounded-3xl p-8 shadow hover:shadow-lg transition cursor-pointer border border-transparent dark:border-slate-700 hover:border-orange-500">
                <div class="flex justify-between items-start">
                    <div>
                        <h3 class="text-gray-500 dark:text-gray-400 text-sm font-bold uppercase tracking-wider">Total Menu & Jasa</h3>
                        <p class="text-5xl font-black text-[#c2410c] mt-4" id="stat-total-produk"><?php echo $total_produk; ?></p>
                    </div>
                    <div class="w-12 h-12 bg-orange-50 text-orange-500 rounded-full flex items-center justify-center text-xl">
                        <i class="fas fa-boxes"></i>
                    </div>
                </div>
            </div>

            <div class="bg-white dark:bg-slate-800 rounded-3xl p-8 shadow hover:shadow-lg transition cursor-pointer border border-transparent dark:border-slate-700 hover:border-emerald-500">
                <div class="flex justify-between items-start">
                    <div>
                        <h3 class="text-gray-500 dark:text-gray-400 text-sm font-bold uppercase tracking-wider">Order Hari Ini</h3>
                        <p class="text-5xl font-black text-emerald-600 dark:text-emerald-400 mt-4" id="stat-order-hari-ini"><?php echo $order_hari_ini; ?></p>
                    </div>
                    <div class="w-12 h-12 bg-emerald-50 text-emerald-500 rounded-full flex items-center justify-center text-xl">
                        <i class="fas fa-shopping-cart"></i>
                    </div>
                </div>
            </div>

            <div class="bg-white dark:bg-slate-800 rounded-3xl p-8 shadow hover:shadow-lg transition cursor-pointer border border-transparent dark:border-slate-700 hover:border-amber-500">
                <div class="flex justify-between items-start">
                    <div>
                        <h3 class="text-gray-500 dark:text-gray-400 text-sm font-bold uppercase tracking-wider">Pendapatan Hari Ini</h3>
                        <p class="text-3xl font-black text-amber-500 dark:text-amber-400 mt-4 text-nowrap" id="stat-pendapatan-hari-ini">Rp <?php echo number_format($pendapatan_hari_ini ?: 0, 0, ',', '.'); ?></p>
                    </div>
                    <div class="w-12 h-12 bg-amber-50 text-amber-500 rounded-full flex items-center justify-center text-xl">
                        <i class="fas fa-wallet"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-10 grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- Left Side / Info Box & Low Stock -->
            <div class="flex flex-col gap-6">
                <!-- Info Box -->
                <div class="bg-white dark:bg-slate-800 rounded-3xl p-8 shadow flex flex-col border dark:border-slate-700">
                    <div class="flex items-start gap-4 mb-4">
                        <div class="w-14 h-14 bg-orange-50 dark:bg-orange-900/30 rounded-2xl flex items-center justify-center text-orange-600 dark:text-orange-400 shrink-0 text-2xl">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <div>
                            <h2 class="text-xl font-bold mb-1 dark:text-gray-100">Sistem Siap!</h2>
                            <p class="text-gray-500 dark:text-gray-400 text-sm">Fitur Kasir dan Stok Barang sudah terhubung database.</p>
                        </div>
                    </div>
                    <div class="flex flex-col gap-3 mt-4">
                        <a href="kasir.php" class="text-center text-white px-6 py-3 rounded-xl font-bold shadow-lg dark:shadow-none hover:opacity-90 transition" style="background: linear-gradient(135deg, #c2410c, #ea580c)">Buka Kasir</a>
                        <a href="produk.php" class="text-center bg-gray-100 dark:bg-slate-700 text-gray-700 dark:text-gray-200 px-6 py-3 rounded-xl font-bold hover:bg-gray-200 dark:hover:bg-slate-600 transition border border-gray-200 dark:border-slate-600">Kelola Stok</a>
                    </div>
                </div>

                <!-- Low Stock Alert Box -->
                <div class="bg-white dark:bg-slate-800 rounded-3xl shadow flex flex-col overflow-hidden border dark:border-slate-700 flex-1">
                    <div class="p-5 border-b border-gray-100 dark:border-slate-700 flex justify-between items-center bg-red-50/50 dark:bg-red-900/10">
                        <div class="flex items-center gap-3">
                            <h2 class="text-sm font-bold text-gray-800 dark:text-gray-100 flex items-center gap-2">
                                <i class="fas fa-exclamation-triangle text-red-500"></i> Stok Menipis (< 5)
                            </h2>
                            <span class="bg-red-100 dark:bg-red-900/40 text-red-800 dark:text-red-400 text-xs font-bold px-3 py-1 rounded-full" id="low-stock-badge"><?php echo count($low_stock_items); ?></span>
                        </div>
                        <a href="export_low_stock.php" title="Download CSV" class="w-8 h-8 flex items-center justify-center rounded-full bg-white dark:bg-slate-800 text-red-500 hover:bg-red-500 hover:text-white transition shadow-sm border border-red-100 dark:border-slate-700">
                            <i class="fas fa-download text-xs"></i>
                        </a>
                    </div>
                    <div class="flex-1 overflow-y-auto max-h-[300px] p-2 custom-scrollbar" id="low-stock-container">
                        <?php if (count($low_stock_items) == 0): ?>
                            <div class="text-center py-6 text-gray-400 dark:text-gray-500">
                                <i class="fas fa-check-circle text-3xl mb-2 opacity-20"></i>
                                <p class="text-sm">Stok aman.</p>
                            </div>
                        <?php else: ?>
                            <div class="divide-y divide-gray-100 dark:divide-slate-700">
                                <?php foreach($low_stock_items as $item): ?>
                                <div class="p-3 hover:bg-red-50/30 dark:hover:bg-slate-700/50 transition flex justify-between items-center group">
                                    <div class="overflow-hidden">
                                        <div class="font-bold text-gray-800 dark:text-gray-100 text-sm truncate"><?php echo htmlspecialchars($item['nama']); ?></div>
                                    </div>
                                    <div class="text-right shrink-0 ml-2">
                                        <div class="font-black text-red-600 dark:text-red-400 text-lg"><?php echo $item['stok']; ?></div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Right Side / Pending Orders Cart -->
            <div class="col-span-1 lg:col-span-2 bg-white dark:bg-slate-800 rounded-3xl shadow flex flex-col overflow-hidden max-h-96 border dark:border-slate-700">
                <div class="p-6 border-b border-gray-100 dark:border-slate-700 flex justify-between items-center bg-amber-50/50 dark:bg-amber-900/10">
                    <h2 class="text-lg font-bold text-gray-800 dark:text-gray-100 flex items-center gap-2">
                        <i class="fas fa-shopping-basket text-amber-500"></i> Keranjang Order Pending
                    </h2>
                    <span class="bg-amber-100 dark:bg-amber-900/40 text-amber-800 dark:text-amber-400 text-xs font-bold px-3 py-1 rounded-full" id="pending-count-badge"><?php echo count($pending_orders); ?> Order</span>
                </div>
                <div class="flex-1 overflow-y-auto p-2 custom-scrollbar" id="pending-orders-container">
                    <?php if (count($pending_orders) == 0): ?>
                        <div class="text-center py-10 text-gray-400 dark:text-gray-500">
                            <i class="fas fa-check text-4xl mb-3 opacity-20"></i>
                            <p>Tidak ada orderan pending saat ini.</p>
                        </div>
                    <?php else: ?>
                        <div class="divide-y divide-gray-100 dark:divide-slate-700">
                            <?php foreach($pending_orders as $po): ?>
                            <div class="p-4 hover:bg-amber-50/30 dark:hover:bg-slate-700/50 transition flex justify-between items-center group">
                                <div>
                                    <div class="font-bold text-gray-800 dark:text-gray-100 mb-1 group-hover:text-orange-600 dark:group-hover:text-orange-400 transition"><?php echo $po['no_inv']; ?></div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400 flex gap-3">
                                        <span><i class="fas fa-clock mr-1"></i> <?php echo date('d M H:i', strtotime($po['tanggal'])); ?></span>
                                        <span><i class="fas fa-user mr-1"></i> <?php echo $po['nama_kasir'] ?: 'Admin'; ?></span>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="font-bold text-amber-600 dark:text-amber-400">Rp <?php echo number_format($po['total'], 0, ',', '.'); ?></div>
                                    <a href="order.php?filter=pending" class="inline-block mt-2 text-xs text-orange-500 dark:text-orange-400 hover:text-orange-700 dark:hover:text-orange-300 font-bold underline">Lihat Detail</a>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <script>
        async function fetchDashboardData() {
            try {
                const response = await fetch('ajax_get_dashboard_data.php');
                const data = await response.json();
                
                if (data.status === 'success') {
                    // Update Stats
                    document.getElementById('stat-total-produk').innerText = data.stats.total_produk;
                    document.getElementById('stat-order-hari-ini').innerText = data.stats.order_hari_ini;
                    document.getElementById('stat-pendapatan-hari-ini').innerText = data.stats.formatted_pendapatan;
                    document.getElementById('pending-count-badge').innerText = data.pending_count + ' Order';
                    
                    // Update Pending Orders List
                    const container = document.getElementById('pending-orders-container');
                    if (data.pending_count === 0) {
                        container.innerHTML = `
                            <div class="text-center py-10 text-gray-400 dark:text-gray-500">
                                <i class="fas fa-check text-4xl mb-3 opacity-20"></i>
                                <p>Tidak ada orderan pending saat ini.</p>
                            </div>
                        `;
                    } else {
                        let html = '<div class="divide-y divide-gray-100 dark:divide-slate-700">';
                        data.pending_orders.forEach(po => {
                            html += `
                                <div class="p-4 hover:bg-amber-50/30 dark:hover:bg-slate-700/50 transition flex justify-between items-center group">
                                    <div>
                                        <div class="font-bold text-gray-800 dark:text-gray-100 mb-1 group-hover:text-orange-600 dark:group-hover:text-orange-400 transition">${po.no_inv}</div>
                                        <div class="text-xs text-gray-500 dark:text-gray-400 flex gap-3">
                                            <span><i class="fas fa-clock mr-1"></i> ${po.formatted_date}</span>
                                            <span><i class="fas fa-user mr-1"></i> ${po.nama_kasir}</span>
                                        </div>
                                    </div>
                                    <div class="text-right">
                                        <div class="font-bold text-amber-600 dark:text-amber-400">${po.formatted_total}</div>
                                        <a href="order.php?filter=pending" class="inline-block mt-2 text-xs text-orange-500 dark:text-orange-400 hover:text-orange-700 dark:hover:text-orange-300 font-bold underline">Lihat Detail</a>
                                    </div>
                                </div>
                            `;
                        });
                        html += '</div>';
                        container.innerHTML = html;
                    }

                    // Update Low Stock
                    document.getElementById('low-stock-badge').innerText = data.low_stock_count;
                    const lowStockContainer = document.getElementById('low-stock-container');
                    if (data.low_stock_count === 0) {
                        lowStockContainer.innerHTML = `
                            <div class="text-center py-6 text-gray-400 dark:text-gray-500">
                                <i class="fas fa-check-circle text-3xl mb-2 opacity-20"></i>
                                <p class="text-sm">Stok aman.</p>
                            </div>
                        `;
                    } else {
                        let lowStockHtml = '<div class="divide-y divide-gray-100 dark:divide-slate-700">';
                        data.low_stock_items.forEach(item => {
                            lowStockHtml += `
                                <div class="p-3 hover:bg-red-50/30 dark:hover:bg-slate-700/50 transition flex justify-between items-center group">
                                    <div class="overflow-hidden">
                                        <div class="font-bold text-gray-800 dark:text-gray-100 text-sm truncate">${item.nama}</div>
                                    </div>
                                    <div class="text-right shrink-0 ml-2">
                                        <div class="font-black text-red-600 dark:text-red-400 text-lg">${item.stok}</div>
                                    </div>
                                </div>
                            `;
                        });
                        lowStockHtml += '</div>';
                        lowStockContainer.innerHTML = lowStockHtml;
                    }
                }
            } catch (error) {
                console.error('Error fetching dashboard data:', error);
            }
        }

        // Start polling every 5 seconds
        setInterval(fetchDashboardData, 5000);
    </script>
</body>
</html>
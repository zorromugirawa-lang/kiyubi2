<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}
require_once 'config.php';
require_once 'sync_sheets.php';

$message = '';
$error   = '';

// Handle Delete Order
if (isset($_GET['delete_order'])) {
    $del_id = (int)$_GET['delete_order'];
    try {
        $pdo->beginTransaction();
        // Kembalikan stok jika order sudah selesai
        $details = $pdo->prepare("SELECT d.produk_id, d.qty, p.kategori FROM detail_pesanan d JOIN produk p ON d.produk_id = p.id WHERE d.pesanan_id = ?");
        $details->execute([$del_id]);
        $order_status = $pdo->prepare("SELECT status FROM pesanan WHERE id = ?");
        $order_status->execute([$del_id]);
        $status_val = $order_status->fetchColumn();
        if ($status_val === 'Selesai') {
            foreach ($details->fetchAll() as $d) {
                if ($d['kategori'] === 'Produk') {
                    $pdo->prepare("UPDATE produk SET stok = stok + ? WHERE id = ?")->execute([$d['qty'], $d['produk_id']]);
                }
            }
        }
        $pdo->prepare("DELETE FROM detail_pesanan WHERE pesanan_id = ?")->execute([$del_id]);
        $pdo->prepare("DELETE FROM pesanan WHERE id = ?")->execute([$del_id]);
        $pdo->commit();
        $message = "Order berhasil dihapus.";
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Gagal menghapus: " . $e->getMessage();
    }
}

// Fetch Data
$filter_status = isset($_GET['filter']) ? $_GET['filter'] : '';
$filter_waktu  = isset($_GET['waktu']) ? $_GET['waktu'] : 'hari_ini';
$search = isset($_GET['search']) ? $_GET['search'] : '';

$query = "SELECT p.*, k.nama_lengkap as nama_kasir 
          FROM pesanan p 
          LEFT JOIN karyawan k ON p.karyawan_id = k.id 
          WHERE p.no_inv LIKE :search";
$params = [':search' => "%$search%"];

if ($filter_status == 'pending') {
    $query .= " AND p.status = 'Pending'";
} elseif ($filter_status == 'selesai') {
    $query .= " AND p.status = 'Selesai'";
}

if ($filter_waktu == 'hari_ini') {
    $query .= " AND DATE(p.tanggal) = CURDATE()";
} elseif ($filter_waktu == 'bulan_ini') {
    $query .= " AND MONTH(p.tanggal) = MONTH(CURDATE()) AND YEAR(p.tanggal) = YEAR(CURDATE())";
}

$query .= " ORDER BY p.tanggal DESC, p.id DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$orders = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <title>Kiyubi Digiprint - Daftar Order</title>
    <?php include 'includes/head.php'; ?>
</head>
<body class="bg-gray-50 dark:bg-slate-900 flex h-screen overflow-hidden transition-colors duration-200">
    <?php include 'includes/sidebar.php'; ?>

    <main class="flex-1 flex flex-col">
        <!-- Header -->
        <header class="bg-white dark:bg-slate-800 border-b border-gray-200 dark:border-slate-700 px-8 py-4 flex justify-between items-center">
            <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100">Daftar Order / Transaksi</h1>
            <div class="flex gap-3">
                <button id="btn-sync-pending" onclick="syncPendingData()" class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-2.5 rounded-xl font-bold shadow-lg shadow-blue-200 transition flex items-center gap-2">
                    <i class="fas fa-cloud-upload-alt"></i> Sync Pending
                </button>
                <a href="pesan.php" class="bg-emerald-600 hover:bg-emerald-700 text-white px-6 py-2.5 rounded-xl font-bold shadow-lg shadow-emerald-200 transition flex items-center gap-2">
                    <i class="fas fa-clipboard-list"></i> Buat Pesanan
                </a>
                <a href="kasir.php" class="text-white px-6 py-2.5 rounded-xl font-bold shadow-lg shadow-orange-200 transition flex items-center gap-2" style="background: linear-gradient(135deg, #c2410c, #ea580c)">
                    <i class="fas fa-cash-register"></i> Kasir
                </a>
            </div>
        </header>

        <div class="flex-1 p-8 overflow-y-auto custom-scrollbar">
            <?php if (isset($_GET['success_order'])): ?>
                <div id="toast-order" class="bg-emerald-50 border border-emerald-200 text-emerald-700 px-6 py-4 rounded-2xl mb-6 flex items-center gap-3 font-medium">
                    <i class="fas fa-check-circle text-xl"></i>
                    Pesanan <strong><?php echo htmlspecialchars($_GET['success_order']); ?></strong> berhasil disimpan!
                    <button onclick="this.parentElement.remove()" class="ml-auto text-emerald-400 hover:text-emerald-600"><i class="fas fa-times"></i></button>
                </div>
            <?php endif; ?>
            <?php if ($message): ?>
                <div class="bg-emerald-50 border border-emerald-200 text-emerald-600 px-6 py-4 rounded-2xl mb-6 flex items-center gap-3 font-medium">
                    <i class="fas fa-check-circle text-xl"></i> <?php echo $message; ?>
                </div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="bg-red-50 border border-red-200 text-red-600 px-6 py-4 rounded-2xl mb-6 flex items-center gap-3 font-medium">
                    <i class="fas fa-exclamation-circle text-xl"></i> <?php echo $error; ?>
                </div>
            <?php endif; ?>

            <!-- Filter Navigation -->
            <div class="bg-white dark:bg-slate-800 rounded-3xl p-6 shadow-sm mb-6 flex flex-col gap-6">
                <div class="flex flex-wrap gap-4 items-center justify-between">
                    <div class="flex gap-2">
                        <a href="?waktu=hari_ini&filter=<?php echo $filter_status; ?>" class="px-5 py-2.5 rounded-xl font-bold text-sm <?php echo $filter_waktu == 'hari_ini' ? 'bg-orange-600 text-white shadow-md' : 'bg-gray-100 dark:bg-slate-700 text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-slate-600'; ?> transition">Hari Ini</a>
                        <a href="?waktu=bulan_ini&filter=<?php echo $filter_status; ?>" class="px-5 py-2.5 rounded-xl font-bold text-sm <?php echo $filter_waktu == 'bulan_ini' ? 'bg-orange-600 text-white shadow-md' : 'bg-gray-100 dark:bg-slate-700 text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-slate-600'; ?> transition">Bulan Ini</a>
                        <a href="?waktu=semua&filter=<?php echo $filter_status; ?>" class="px-5 py-2.5 rounded-xl font-bold text-sm <?php echo $filter_waktu == 'semua' ? 'bg-orange-600 text-white shadow-md' : 'bg-gray-100 dark:bg-slate-700 text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-slate-600'; ?> transition">Semua Waktu</a>
                    </div>

                    <form action="" method="GET" class="flex max-w-sm w-full">
                        <input type="hidden" name="waktu" value="<?php echo htmlspecialchars($filter_waktu); ?>">
                        <input type="hidden" name="filter" value="<?php echo htmlspecialchars($filter_status); ?>">
                        <div class="relative flex-1">
                            <i class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-gray-400"></i>
                            <input type="text" name="search" placeholder="Cari No Invoice..." value="<?php echo htmlspecialchars($search); ?>"
                                   class="w-full pl-12 pr-4 py-2.5 bg-gray-50 dark:bg-slate-700 border border-gray-200 dark:border-slate-600 rounded-xl focus:outline-none focus:border-orange-500 dark:text-gray-200 transition text-sm">
                        </div>
                    </form>
                </div>

                <div class="flex gap-2 border-t border-gray-100 dark:border-slate-700 pt-6">
                    <a href="?filter=&waktu=<?php echo $filter_waktu; ?>" class="px-5 py-2.5 rounded-xl font-bold text-sm <?php echo $filter_status == '' ? 'bg-gray-800 text-white shadow-md' : 'bg-gray-100 dark:bg-slate-700 text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-slate-600'; ?> transition">Semua Status</a>
                    <a href="?filter=pending&waktu=<?php echo $filter_waktu; ?>" class="px-5 py-2.5 rounded-xl font-bold text-sm <?php echo $filter_status == 'pending' ? 'bg-amber-500 text-white shadow-md' : 'bg-gray-100 dark:bg-slate-700 text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-slate-600'; ?> transition flex items-center gap-2">
                        <i class="fas fa-clock"></i> Pending
                    </a>
                    <a href="?filter=selesai&waktu=<?php echo $filter_waktu; ?>" class="px-5 py-2.5 rounded-xl font-bold text-sm <?php echo $filter_status == 'selesai' ? 'bg-emerald-500 text-white shadow-md' : 'bg-gray-100 dark:bg-slate-700 text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-slate-600'; ?> transition flex items-center gap-2">
                        <i class="fas fa-check-circle"></i> Selesai
                    </a>
                </div>
            </div>

            <!-- Table -->
            <div class="bg-white dark:bg-slate-800 rounded-3xl shadow-sm overflow-hidden border border-gray-100 dark:border-slate-700">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-50/50 dark:bg-slate-700/50 text-gray-500 dark:text-gray-400 text-sm border-b border-gray-100 dark:border-slate-700">
                            <th class="py-4 px-6 font-semibold">No Invoice</th>
                            <th class="py-4 px-6 font-semibold">Pelanggan</th>
                            <th class="py-4 px-6 font-semibold">Tanggal</th>
                            <th class="py-4 px-6 font-semibold">Total Tagihan</th>
                            <th class="py-4 px-6 font-semibold">Kasir</th>
                            <th class="py-4 px-6 font-semibold">Status</th>
                            <th class="py-4 px-6 font-semibold text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-slate-700">
                        <?php if (count($orders) == 0): ?>
                        <tr><td colspan="7" class="px-6 py-10 text-center text-gray-400 dark:text-gray-500">Belum ada pesanan masuk.</td></tr>
                        <?php endif; ?>
                        
                        <?php foreach($orders as $row): ?>
                        <tr class="hover:bg-orange-50/30 dark:hover:bg-slate-700/50 transition">
                            <td class="py-4 px-6 font-bold text-orange-700 dark:text-orange-400"><?php echo htmlspecialchars($row['no_inv']); ?></td>
                            <td class="py-4 px-6">
                                <span class="font-bold text-gray-700 dark:text-gray-200"><?php echo htmlspecialchars($row['nama_pelanggan'] ?: '—'); ?></span>
                            </td>
                            <td class="py-4 px-6 text-sm text-gray-500 dark:text-gray-400"><?php echo date('d M Y, H:i', strtotime($row['tanggal'])); ?></td>
                            <td class="py-4 px-6 font-bold text-gray-800 dark:text-gray-100">Rp <?php echo number_format($row['total'], 0, ',', '.'); ?></td>
                            <td class="py-4 px-6 text-sm text-gray-600 dark:text-gray-400"><?php echo htmlspecialchars($row['nama_kasir'] ?: 'Sistem'); ?></td>
                            <td class="py-4 px-6">
                                <?php if ($row['status'] == 'Pending'): ?>
                                    <span class="px-3 py-1 bg-amber-100 text-amber-700 rounded-lg text-xs font-bold w-inline-block">⏳ Pending</span>
                                <?php else: ?>
                                    <span class="px-3 py-1 bg-emerald-100 text-emerald-700 rounded-lg text-xs font-bold w-inline-block">✅ Selesai</span>
                                <?php endif; ?>
                                
                                <?php if ($row['is_synced']): ?>
                                    <span class="text-blue-500 ml-1" title="Sudah Sinkron ke Sheets"><i class="fas fa-cloud"></i></span>
                                <?php else: ?>
                                    <span class="text-gray-300 ml-1" title="Belum Sinkron ke Sheets"><i class="fas fa-cloud"></i></span>
                                <?php endif; ?>
                            </td>
                            <td class="py-4 px-6 text-right space-x-2">
                                <?php if ($row['status'] == 'Pending'): ?>
                                    <a href="kasir.php?resume=<?php echo $row['id']; ?>" class="inline-flex w-8 h-8 rounded-lg bg-amber-50 text-amber-600 hover:bg-amber-500 hover:text-white transition items-center justify-center font-bold" title="Lunasi di Kasir">
                                        <i class="fas fa-cash-register text-sm"></i>
                                    </a>
                                <?php endif; ?>
                                <a href="print_struk.php?id=<?php echo $row['id']; ?>"
                                   class="inline-flex w-8 h-8 rounded-lg bg-orange-50 text-orange-600 hover:bg-orange-600 hover:text-white transition items-center justify-center" title="Preview & Cetak Struk">
                                    <i class="fas fa-print text-sm"></i>
                                </a>
                                <button onclick="confirmDeleteOrder(<?php echo $row['id']; ?>, '<?php echo htmlspecialchars($row['no_inv'], ENT_QUOTES); ?>')" type="button"
                                        class="inline-flex w-8 h-8 rounded-lg bg-red-50 text-red-500 hover:bg-red-500 hover:text-white transition items-center justify-center" title="Hapus Order">
                                    <i class="fas fa-trash text-sm"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <!-- Modal Hapus Order -->
    <div id="delete-order-modal" class="fixed inset-0 bg-gray-900/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
        <div class="bg-white dark:bg-slate-800 rounded-3xl w-full max-w-sm shadow-2xl p-8 text-center">
            <div class="w-20 h-20 bg-red-50 dark:bg-red-900/30 text-red-500 dark:text-red-400 rounded-full flex items-center justify-center mx-auto mb-5 text-4xl">
                <i class="fas fa-file-invoice"></i>
            </div>
            <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100 mb-1">Hapus Order?</h2>
            <p id="delete-order-label" class="text-gray-400 dark:text-gray-400 text-sm mb-2"></p>
            <p class="text-gray-500 dark:text-gray-400 text-sm mb-8 px-2">Tindakan ini <strong>tidak dapat dibatalkan</strong>. Data transaksi akan dihapus permanen.</p>
            <div class="flex gap-3">
                <button onclick="closeDeleteOrderModal()" class="flex-1 px-6 py-3 bg-gray-100 dark:bg-slate-700 text-gray-700 dark:text-gray-200 rounded-xl font-bold hover:bg-gray-200 dark:hover:bg-slate-600 transition">Batal</button>
                <a id="delete-order-link" href="#" class="flex-1 px-6 py-3 bg-red-600 text-white rounded-xl font-bold hover:bg-red-700 transition text-center">Ya, Hapus</a>
            </div>
        </div>
    </div>

    <script>
    let deleteOrderId = null;

    function confirmDeleteOrder(id, inv) {
        deleteOrderId = id;
        document.getElementById('delete-order-label').textContent = 'Invoice: ' + inv;
        document.getElementById('delete-order-link').href = '?delete_order=' + id;
        document.getElementById('delete-order-modal').classList.remove('hidden');
    }

    function closeDeleteOrderModal() {
        document.getElementById('delete-order-modal').classList.add('hidden');
        deleteOrderId = null;
    }

    async function syncPendingData() {
        const btn = document.getElementById('btn-sync-pending');
        const originalContent = btn.innerHTML;
        
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memproses...';
        
        try {
            const response = await fetch('sync_sheets.php?action=sync_pending');
            const result = await response.json();
            
            if (result.status === 'success') {
                alert('Berhasil! ' + result.message);
                window.location.reload();
            } else {
                alert('Gagal: ' + result.message);
            }
        } catch (error) {
            alert('Terjadi kesalahan koneksi.');
            console.error(error);
        } finally {
            btn.disabled = false;
            btn.innerHTML = originalContent;
        }
    }
    </script>
</body>
</html>

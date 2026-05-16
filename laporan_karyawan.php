<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}
require_once 'config.php';

// Pastikan tabel ada (Lazy Migration)
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS bon_karyawan (
        id INT AUTO_INCREMENT PRIMARY KEY,
        karyawan_id INT NOT NULL,
        nominal DECIMAL(15,2) NOT NULL,
        tanggal DATETIME DEFAULT CURRENT_TIMESTAMP,
        keterangan TEXT,
        FOREIGN KEY (karyawan_id) REFERENCES karyawan(id) ON DELETE CASCADE
    )");
} catch(PDOException $e) {}

// Menentukan Filter Waktu
$filter = isset($_GET['waktu']) ? $_GET['waktu'] : 'hari_ini';
$where_clause = "";

if ($filter == 'hari_ini') {
    $where_clause = "AND DATE(p.tanggal) = CURDATE()";
    $title_waktu = "Hari Ini";
} elseif ($filter == 'bulan_ini') {
    $where_clause = "AND MONTH(p.tanggal) = MONTH(CURDATE()) AND YEAR(p.tanggal) = YEAR(CURDATE())";
    $title_waktu = "Bulan Ini";
} else {
    $where_clause = ""; // Semua Waktu
    $title_waktu = "Semua Waktu";
}

// Query untuk merekap kinerja
$query = "
    SELECT 
        k.id,
        k.nama_lengkap, 
        k.username, 
        k.role,
        COUNT(DISTINCT p.id) as total_transaksi, 
        SUM(DISTINCT CASE WHEN p.status = 'Selesai' THEN p.total ELSE 0 END) as total_pendapatan,
        SUM(DISTINCT CASE WHEN p.status = 'Pending' THEN p.total - p.bayar ELSE 0 END) as total_piutang,
        (SELECT SUM(nominal) FROM bon_karyawan WHERE karyawan_id = k.id) as total_bon
    FROM karyawan k 
    LEFT JOIN pesanan p ON k.id = p.karyawan_id $where_clause
    GROUP BY k.id, k.nama_lengkap, k.username, k.role
    ORDER BY total_transaksi DESC
";

$stmt = $pdo->query($query);
$kinerja = $stmt->fetchAll();

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <title>Kiyubi Digiprint - Kinerja Kasir</title>
    <?php include 'includes/head.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body class="bg-gray-50 dark:bg-slate-900 flex h-screen overflow-hidden transition-colors duration-200">
    <?php include 'includes/sidebar.php'; ?>

    <main class="flex-1 flex flex-col">
        <!-- Header -->
        <header class="bg-white dark:bg-slate-800 border-b border-gray-200 dark:border-slate-700 px-8 py-4 flex justify-between items-center">
            <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100">Laporan Kinerja Tim</h1>
            <div class="text-sm text-gray-500 dark:text-gray-400 font-bold bg-gray-100 dark:bg-slate-700 px-4 py-2 rounded-xl">
                Menampilkan Data: <span class="text-orange-600 dark:text-orange-400"><?php echo $title_waktu; ?></span>
            </div>
        </header>

        <div class="flex-1 p-8 overflow-y-auto custom-scrollbar">
            
            <!-- Filter Cards -->
            <div class="flex gap-4 mb-8">
                <a href="?waktu=hari_ini" class="flex-1 p-6 rounded-3xl font-bold transition <?php echo $filter == 'hari_ini' ? 'text-white shadow-xl shadow-orange-200 dark:shadow-none" style="background: linear-gradient(135deg, #c2410c, #ea580c)"' : 'bg-white dark:bg-slate-800 text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-slate-700 border border-gray-200 dark:border-slate-700"'; ?>>
                    <div class="flex items-center gap-3 mb-2">
                        <i class="fas fa-calendar-day text-2xl <?php echo $filter == 'hari_ini' ? 'text-orange-200' : 'text-orange-500'; ?>"></i>
                    </div>
                    Hari Ini
                </a>
                <a href="?waktu=bulan_ini" class="flex-1 p-6 rounded-3xl font-bold transition <?php echo $filter == 'bulan_ini' ? 'text-white shadow-xl shadow-orange-200 dark:shadow-none" style="background: linear-gradient(135deg, #c2410c, #ea580c)"' : 'bg-white dark:bg-slate-800 text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-slate-700 border border-gray-200 dark:border-slate-700"'; ?>>
                    <div class="flex items-center gap-3 mb-2">
                        <i class="fas fa-calendar-alt text-2xl <?php echo $filter == 'bulan_ini' ? 'text-orange-200' : 'text-orange-500'; ?>"></i>
                    </div>
                    Bulan Ini
                </a>
                <a href="?waktu=semua" class="flex-1 p-6 rounded-3xl font-bold transition <?php echo $filter == 'semua' ? 'text-white shadow-xl shadow-orange-200 dark:shadow-none" style="background: linear-gradient(135deg, #c2410c, #ea580c)"' : 'bg-white dark:bg-slate-800 text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-slate-700 border border-gray-200 dark:border-slate-700"'; ?>>
                    <div class="flex items-center gap-3 mb-2">
                        <i class="fas fa-history text-2xl <?php echo $filter == 'semua' ? 'text-orange-200' : 'text-orange-500'; ?>"></i>
                    </div>
                    Semua Waktu
                </a>
            </div>

            <!-- Tabel Kinerja -->
            <div class="bg-white dark:bg-slate-800 rounded-3xl shadow-sm border border-gray-100 dark:border-slate-700 overflow-hidden">
                <div class="p-6 border-b border-gray-100 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-700/50">
                    <h2 class="text-xl font-bold text-gray-800 dark:text-gray-100">Rekap Transaksi per Admin / Kasir</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-gray-50/80 dark:bg-slate-700/80 text-gray-500 dark:text-gray-400 text-sm border-b border-gray-100 dark:border-slate-700">
                                <th class="py-4 px-6 font-semibold">Nama Staff</th>
                                <th class="py-4 px-6 font-semibold text-center">Jumlah Transaksi (Struk)</th>
                                <th class="py-4 px-6 font-semibold text-right">Pendapatan Bersih Lunas</th>
                                <th class="py-4 px-6 font-semibold text-right">Piutang (Pending)</th>
                                <th class="py-4 px-6 font-semibold text-right">Sisa Bon / Pinjaman</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-slate-700">
                            <?php if (count($kinerja) == 0): ?>
                            <tr><td colspan="4" class="px-6 py-10 text-center text-gray-400 dark:text-gray-500 font-bold">Belum ada data tersedia.</td></tr>
                            <?php endif; ?>
                            
                            <?php foreach($kinerja as $k): ?>
                            <tr class="hover:bg-blue-50/30 dark:hover:bg-slate-700/30 transition group">
                                <td class="py-4 px-6">
                                    <div class="font-bold text-gray-800 dark:text-gray-100 text-lg group-hover:text-orange-600 dark:group-hover:text-orange-400 tracking-tight flex items-center gap-3">
                                        <div class="w-10 h-10 bg-indigo-100 dark:bg-indigo-900/40 text-indigo-600 dark:text-indigo-400 rounded-full flex items-center justify-center text-sm">
                                            <?php echo strtoupper(substr($k['nama_lengkap'], 0, 1) ?: 'K'); ?>
                                        </div>
                                        <div>
                                            <?php echo htmlspecialchars($k['nama_lengkap'] ?: $k['username']); ?>
                                            <span class="block text-xs font-normal text-gray-400 dark:text-gray-500 mt-0.5">@<?php echo htmlspecialchars($k['username']); ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-4 px-6 text-center">
                                    <span class="inline-flex items-center justify-center bg-orange-100 dark:bg-orange-900/40 text-orange-700 dark:text-orange-400 px-4 py-1.5 rounded-xl font-black text-lg">
                                        <?php echo number_format($k['total_transaksi'], 0, ',', '.'); ?>
                                    </span>
                                </td>
                                <td class="py-4 px-6 text-right font-black text-emerald-600 dark:text-emerald-400 text-lg">
                                    Rp <?php echo number_format($k['total_pendapatan'], 0, ',', '.'); ?>
                                </td>
                                <td class="py-4 px-6 text-right font-bold text-amber-500 dark:text-amber-400">
                                    Rp <?php echo number_format($k['total_piutang'] ?: 0, 0, ',', '.'); ?>
                                </td>
                                <td class="py-4 px-6 text-right font-black text-rose-600 dark:text-rose-400">
                                    Rp <?php echo number_format($k['total_bon'] ?: 0, 0, ',', '.'); ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </main>
</body>
</html>

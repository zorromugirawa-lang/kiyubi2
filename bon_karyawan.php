<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}
require_once 'config.php';
require_once 'sync_sheets.php';

$message = '';
$error = '';

// Auto-create table if not exists (Lazy migration)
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

// Handle Delete
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    try {
        $stmt = $pdo->prepare("DELETE FROM bon_karyawan WHERE id = ?");
        $stmt->execute([$id]);
        $message = "Catatan bon berhasil dihapus!";
    } catch(PDOException $e) {
        $error = "Gagal menghapus data: " . $e->getMessage();
    }
}

// Handle Add Bon
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_bon'])) {
    $karyawan_id = $_POST['karyawan_id'];
    $nominal = $_POST['nominal'];
    $keterangan = $_POST['keterangan'];

    try {
        $stmt = $pdo->prepare("INSERT INTO bon_karyawan (karyawan_id, nominal, keterangan) VALUES (?, ?, ?)");
        $stmt->execute([$karyawan_id, $nominal, $keterangan]);
        $bon_id = $pdo->lastInsertId();
        
        // --- KIRIM KE GOOGLE SHEETS ---
        $k_stmt = $pdo->prepare("SELECT nama_lengkap FROM karyawan WHERE id = ?");
        $k_stmt->execute([$karyawan_id]);
        $k_nama = $k_stmt->fetchColumn();
        
        $sheets_data = [
            "sheetName" => "Pinjaman / bon",
            "no_inv" => "BON-" . date('YmdHi'),
            "total" => $nominal,
            "bayar" => 0,
            "status" => "Bon",
            "karyawan" => $k_nama,
            "detail" => $keterangan
        ];
        if (send_to_google_sheets($sheets_data, $google_script_url)) {
            $pdo->prepare("UPDATE bon_karyawan SET is_synced = 1 WHERE id = ?")->execute([$bon_id]);
        }
        // ------------------------------

        $message = "Catatan bon baru berhasil disimpan!";
    } catch(PDOException $e) {
        $error = "Gagal menyimpan data: " . $e->getMessage();
    }
}

// Fetch Karyawan for dropdown
$karyawan_list = $pdo->query("SELECT id, nama_lengkap, username FROM karyawan ORDER BY nama_lengkap ASC")->fetchAll();

// Fetch Data Bon
$query = "
    SELECT b.*, k.nama_lengkap, k.username 
    FROM bon_karyawan b 
    JOIN karyawan k ON b.karyawan_id = k.id 
    ORDER BY b.tanggal DESC
";
$stmt = $pdo->query($query);
$bon_data = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <title>Kiyubi Digiprint - Pinjaman / Bon</title>
    <?php include 'includes/head.php'; ?>
</head>
<body class="bg-gray-100 dark:bg-slate-900 flex h-screen overflow-hidden transition-colors duration-200">
    <?php include 'includes/sidebar.php'; ?>

    <main class="flex-1 flex flex-col">
        <!-- Header -->
        <header class="bg-white dark:bg-slate-800 border-b border-gray-200 dark:border-slate-700 px-8 py-4 flex justify-between items-center transition-colors">
            <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100">Pinjaman / Bon Karyawan</h1>
            <button onclick="document.getElementById('bon-modal').classList.remove('hidden')" class="text-white px-6 py-2.5 rounded-xl font-bold shadow-lg shadow-orange-200 dark:shadow-none transition flex items-center gap-2" style="background: linear-gradient(135deg, #c2410c, #ea580c)">
                <i class="fas fa-hand-holding-usd"></i> Input Bon Baru
            </button>
        </header>

        <div class="flex-1 p-8 overflow-y-auto custom-scrollbar">
            <?php if ($message): ?>
                <div class="bg-emerald-50 dark:bg-emerald-900/30 border border-emerald-200 dark:border-emerald-800 text-emerald-600 dark:text-emerald-400 px-6 py-4 rounded-2xl mb-6 flex items-center gap-3 font-medium">
                    <i class="fas fa-check-circle text-xl"></i> <?php echo $message; ?>
                </div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800 text-red-600 dark:text-red-400 px-6 py-4 rounded-2xl mb-6 flex items-center gap-3 font-medium">
                    <i class="fas fa-exclamation-circle text-xl"></i> <?php echo $error; ?>
                </div>
            <?php endif; ?>

            <div class="bg-white dark:bg-slate-800 rounded-3xl shadow-sm border border-gray-100 dark:border-slate-700 overflow-hidden transition-colors">
                <div class="p-6 border-b border-gray-100 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-700/50">
                    <h2 class="text-xl font-bold text-gray-800 dark:text-gray-100">Riwayat Bon / Pinjaman</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-gray-50/80 dark:bg-slate-700/30 text-gray-500 dark:text-gray-400 text-sm border-b border-gray-100 dark:border-slate-700">
                                <th class="py-4 px-6 font-semibold">Tanggal</th>
                                <th class="py-4 px-6 font-semibold">Nama Karyawan</th>
                                <th class="py-4 px-6 font-semibold">Nominal Bon</th>
                                <th class="py-4 px-6 font-semibold">Keterangan</th>
                                <th class="py-4 px-6 font-semibold text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-slate-700">
                            <?php if (count($bon_data) == 0): ?>
                            <tr><td colspan="5" class="px-6 py-10 text-center text-gray-400 dark:text-gray-500 font-bold italic">Belum ada catatan bon.</td></tr>
                            <?php endif; ?>
                            
                            <?php foreach($bon_data as $b): ?>
                            <tr class="hover:bg-orange-50/30 dark:hover:bg-slate-700/50 transition group">
                                <td class="py-4 px-6 text-gray-500 dark:text-gray-400 font-mono text-xs">
                                    <?php echo date('d/m/Y H:i', strtotime($b['tanggal'])); ?>
                                </td>
                                <td class="py-4 px-6">
                                    <div class="font-bold text-gray-800 dark:text-gray-100 group-hover:text-orange-600 dark:group-hover:text-orange-400 transition">
                                        <?php echo htmlspecialchars($b['nama_lengkap']); ?>
                                    </div>
                                    <div class="text-xs text-gray-400 italic">@<?php echo htmlspecialchars($b['username']); ?></div>
                                </td>
                                <td class="py-4 px-6 font-black text-red-500 dark:text-red-400 text-lg">
                                    Rp <?php echo number_format($b['nominal'], 0, ',', '.'); ?>
                                </td>
                                <td class="py-4 px-6 text-sm text-gray-600 dark:text-gray-400 italic">
                                    "<?php echo htmlspecialchars($b['keterangan'] ?: '-'); ?>"
                                </td>
                                <td class="py-4 px-6 text-right">
                                    <a href="?delete=<?php echo $b['id']; ?>" onclick="return confirm('Hapus catatan bon ini?')" class="inline-flex w-8 h-8 rounded-lg bg-red-50 dark:bg-red-900/30 text-red-600 dark:text-red-400 hover:bg-red-500 hover:text-white transition items-center justify-center">
                                        <i class="fas fa-trash text-sm"></i>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <!-- Modal Input Bon -->
    <div id="bon-modal" class="fixed inset-0 bg-gray-900/50 backdrop-blur-sm z-50 hidden flex items-center justify-center">
        <div class="bg-white dark:bg-slate-800 rounded-3xl w-full max-w-md shadow-2xl overflow-hidden transform transition-all p-8 border dark:border-slate-700">
            <div class="flex justify-between items-center mb-6">
                <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100">Input Bon Baru</h2>
                <button onclick="document.getElementById('bon-modal').classList.add('hidden')" class="text-gray-400 hover:text-red-500 transition text-xl"><i class="fas fa-times"></i></button>
            </div>
            
            <form action="" method="POST">
                <input type="hidden" name="save_bon" value="1">
                
                <div class="space-y-5">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 dark:text-gray-400 uppercase mb-2">Pilih Karyawan</label>
                        <select name="karyawan_id" required class="w-full px-4 py-3 bg-gray-50 dark:bg-slate-700 border border-gray-200 dark:border-slate-600 rounded-xl focus:outline-none focus:border-orange-500 focus:bg-white dark:focus:bg-slate-600 transition font-medium dark:text-white">
                            <option value="">-- Pilih Nama --</option>
                            <?php foreach($karyawan_list as $k): ?>
                            <option value="<?php echo $k['id']; ?>"><?php echo htmlspecialchars($k['nama_lengkap']); ?> (@<?php echo $k['username']; ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-500 dark:text-gray-400 uppercase mb-2">Nominal Pinjaman (Rp)</label>
                        <input type="number" name="nominal" required placeholder="0" class="w-full px-4 py-3 bg-gray-50 dark:bg-slate-700 border border-gray-200 dark:border-slate-600 rounded-xl focus:outline-none focus:border-orange-500 focus:bg-white dark:focus:bg-slate-600 transition font-black text-red-600 dark:text-red-400 text-xl">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-500 dark:text-gray-400 uppercase mb-2">Alasan / Keterangan</label>
                        <textarea name="keterangan" rows="3" placeholder="Misal: Keperluan mendadak, bayar kos, dll..." class="w-full px-4 py-3 bg-gray-50 dark:bg-slate-700 border border-gray-200 dark:border-slate-600 rounded-xl focus:outline-none focus:border-orange-500 focus:bg-white dark:focus:bg-slate-600 transition text-sm dark:text-white dark:placeholder-gray-500"></textarea>
                    </div>
                </div>

                <div class="mt-8 flex gap-4">
                    <button type="button" onclick="document.getElementById('bon-modal').classList.add('hidden')" class="flex-1 px-6 py-3 bg-gray-100 dark:bg-slate-700 text-gray-700 dark:text-gray-200 rounded-xl font-bold hover:bg-gray-200 dark:hover:bg-slate-600 transition">Batal</button>
                    <button type="submit" class="flex-1 px-6 py-3 text-white rounded-xl font-bold hover:opacity-90 shadow-lg shadow-orange-200 transition" style="background: linear-gradient(135deg, #c2410c, #ea580c)">Simpan Bon</button>
                </div>
            </form>
        </div>
    </div>
</body>
</html>

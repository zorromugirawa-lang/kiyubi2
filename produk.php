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

// Handle Delete
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    try {
        $stmt = $pdo->prepare("DELETE FROM produk WHERE id = ?");
        $stmt->execute([$id]);
        $message = "Item berhasil dihapus!";
    } catch(PDOException $e) {
        $error = "Gagal menghapus item: " . $e->getMessage();
    }
}

// Handle Bulk Delete
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['bulk_action'])) {
    if ($_POST['bulk_action'] == 'delete_selected' && !empty($_POST['selected_ids'])) {
        $ids = json_decode($_POST['selected_ids'], true);
        if (is_array($ids) && count($ids) > 0) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            try {
                $stmt = $pdo->prepare("DELETE FROM produk WHERE id IN ($placeholders)");
                $stmt->execute($ids);
                $message = count($ids) . " item berhasil dihapus!";
            } catch(PDOException $e) {
                $error = "Gagal menghapus item: " . $e->getMessage();
            }
        }
    } elseif ($_POST['bulk_action'] == 'delete_all') {
        try {
            $pdo->exec("DELETE FROM produk");
            $message = "Semua item berhasil dihapus!";
        } catch(PDOException $e) {
            $error = "Gagal menghapus semua item: " . $e->getMessage();
        }
    }
}

// Handle Upload CSV/TXT
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['upload_file'])) {
    if (isset($_FILES['file_stok']) && $_FILES['file_stok']['error'] == 0) {
        $file_tmp = $_FILES['file_stok']['tmp_name'];
        $handle = fopen($file_tmp, "r");
        
        if ($handle !== FALSE) {
            $success_count = 0;
            $row_index = 0;
            
            $stmt = $pdo->prepare("INSERT INTO produk (kategori, barcode, nama, satuan, harga_jual, stok) VALUES (?, ?, ?, ?, ?, ?)");
            
            while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                if (count($data) == 1 && strpos($data[0], ';') !== false) {
                    $data = explode(';', $data[0]);
                }
                
                $row_index++;
                
                if ($row_index == 1 && (strtolower(trim($data[0])) == 'kategori' || strtolower(trim($data[2])) == 'nama')) {
                    continue;
                }
                
                if (count($data) >= 5) {
                    $kategori = trim($data[0]);
                    if ($kategori != 'Produk' && $kategori != 'Jasa') $kategori = 'Produk';
                    
                    $barcode = trim($data[1]);
                    $nama = trim($data[2]);
                    $satuan = trim($data[3]);
                    $harga_jual = floatval(preg_replace('/[^0-9]/', '', $data[4]));
                    $stok = isset($data[5]) ? intval(trim($data[5])) : 0;
                    if ($kategori == 'Jasa') $stok = 0;
                    
                    try {
                        // Order in prepare: kategori, barcode, nama, satuan, harga_jual, stok
                        $stmt->execute([$kategori, $barcode, $nama, $satuan, $harga_jual, $stok]);
                        $success_count++;
                    } catch(Exception $e) {}
                }
            }
            fclose($handle);
            $message = "$success_count Data produk berhasil diimpor dari file.";
        } else {
            $error = "Gagal membaca file.";
        }
    } else {
        $error = "Terjadi kesalahan saat mengunggah file.";
    }
}

// Handle Add/Edit
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_produk'])) {
    $id = $_POST['id'];
    $barcode = !empty($_POST['barcode']) ? $_POST['barcode'] : null;
    $nama = $_POST['nama'];
    $kategori = $_POST['kategori'];
    $satuan = $_POST['satuan'];
    $harga_jual = $_POST['harga_jual'];
    $stok = ($kategori == 'Jasa') ? 0 : $_POST['stok']; // Jasa tidak punya stok fisik yang valid

    try {
        if ($id) {
            // Update
            $stmt = $pdo->prepare("UPDATE produk SET barcode=?, nama=?, kategori=?, satuan=?, harga_jual=?, stok=?, is_synced=0 WHERE id=?");
            $stmt->execute([$barcode, $nama, $kategori, $satuan, $harga_jual, $stok, $id]);
            $message = "Item berhasil diupdate!";
        } else {
            // Insert
            $stmt = $pdo->prepare("INSERT INTO produk (barcode, nama, kategori, satuan, harga_jual, stok, is_synced) VALUES (?, ?, ?, ?, ?, ?, 0)");
            $stmt->execute([$barcode, $nama, $kategori, $satuan, $harga_jual, $stok]);
            $id = $pdo->lastInsertId();
            $message = "Item baru berhasil ditambahkan!";
        }

        // --- AUTO SYNC KE SHEETS ---
        $sheets_data = [
            "sheetName" => "Stok & Jasa",
            "no_inv" => $barcode ?: "PRD-" . $id,
            "total" => $harga_jual,
            "bayar" => $stok,
            "status" => $kategori,
            "karyawan" => $_SESSION['nama'] ?? 'Admin',
            "detail" => $nama . " | " . $satuan
        ];
        if (send_to_google_sheets($sheets_data, $google_script_url)) {
            $pdo->prepare("UPDATE produk SET is_synced = 1 WHERE id = ?")->execute([$id]);
        }
        // ---------------------------
    } catch(PDOException $e) {
        $error = "Terjadi kesalahan: " . $e->getMessage();
    }
}

// Fetch Data
$search = isset($_GET['search']) ? $_GET['search'] : '';
$kategori_filter = isset($_GET['kategori']) ? $_GET['kategori'] : '';

$query = "SELECT * FROM produk WHERE (nama LIKE :search OR barcode LIKE :search)";
$params = [':search' => "%$search%"];

if ($kategori_filter) {
    $query .= " AND kategori = :kategori";
    $params[':kategori'] = $kategori_filter;
}

$query .= " ORDER BY id DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$items = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <title>Kiyubi Digiprint - Stok & Jasa</title>
    <?php include 'includes/head.php'; ?>
    <script>
        function openModal(mode, data = null) {
            document.getElementById('modal-title').innerText = mode === 'add' ? 'Tambah Item Baru' : 'Edit Item';
            document.getElementById('form-id').value = data ? data.id : '';
            document.getElementById('form-barcode').value = data ? (data.barcode || '') : '';
            document.getElementById('form-nama').value = data ? data.nama : '';
            document.getElementById('form-kategori').value = data ? data.kategori : 'Produk';
            document.getElementById('form-satuan').value = data ? data.satuan : '';
            document.getElementById('form-harga').value = data ? data.harga_jual : '';
            
            const stokInput = document.getElementById('form-stok');
            stokInput.value = data ? data.stok : '0';
            
            toggleStokInput();
            document.getElementById('item-modal').classList.remove('hidden');
        }

        function closeModal() {
            document.getElementById('item-modal').classList.add('hidden');
        }

        function toggleStokInput() {
            const kat = document.getElementById('form-kategori').value;
            const stokDiv = document.getElementById('stok-container');
            if (kat === 'Jasa') {
                stokDiv.classList.add('opacity-50', 'pointer-events-none');
                document.getElementById('form-stok').value = '0';
            } else {
                stokDiv.classList.remove('opacity-50', 'pointer-events-none');
            }
        }

        let deleteId = null;

        function confirmDelete(id) {
            deleteId = id;
            document.getElementById('delete-modal').classList.remove('hidden');
        }

        function closeDeleteModal() {
            document.getElementById('delete-modal').classList.add('hidden');
            deleteId = null;
        }

        function executeDelete() {
            if (deleteId) {
                window.location.href = '?delete=' + deleteId;
            }
        }

        function toggleSelectAll() {
            const selectAllCheckbox = document.getElementById('select-all');
            const checkboxes = document.querySelectorAll('.item-checkbox');
            checkboxes.forEach(cb => {
                cb.checked = selectAllCheckbox.checked;
            });
            updateBulkDeleteButton();
        }

        function updateBulkDeleteButton() {
            const selectedCount = document.querySelectorAll('.item-checkbox:checked').length;
            const btn = document.getElementById('btn-bulk-delete');
            if (selectedCount > 0) {
                btn.classList.remove('hidden');
                btn.querySelector('span').innerText = `Hapus Terpilih (${selectedCount})`;
            } else {
                btn.classList.add('hidden');
            }
        }

        function confirmBulkDelete() {
            const checkboxes = document.querySelectorAll('.item-checkbox:checked');
            if (checkboxes.length === 0) return;
            
            let ids = [];
            checkboxes.forEach(cb => ids.push(cb.value));
            
            document.getElementById('form-bulk-action').value = 'delete_selected';
            document.getElementById('form-selected-ids').value = JSON.stringify(ids);
            
            document.getElementById('delete-all-modal').classList.remove('hidden');
            document.getElementById('delete-all-title').innerText = 'Hapus Item Terpilih?';
            document.getElementById('delete-all-desc').innerText = `Anda akan menghapus ${ids.length} item. Tindakan ini tidak dapat dibatalkan.`;
        }

        function confirmDeleteAll() {
            document.getElementById('form-bulk-action').value = 'delete_all';
            document.getElementById('delete-all-modal').classList.remove('hidden');
            document.getElementById('delete-all-title').innerText = 'Hapus Semua Item?';
            document.getElementById('delete-all-desc').innerText = 'Anda akan menghapus SEMUA data stok dan jasa. Tindakan ini tidak dapat dibatalkan.';
        }

        function closeDeleteAllModal() {
            document.getElementById('delete-all-modal').classList.add('hidden');
        }

        function executeBulkAction() {
            document.getElementById('bulk-form').submit();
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

        async function syncGoogleSheets() {
            const btn = document.getElementById('btn-sync-sheets');
            const originalContent = btn.innerHTML;
            
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memproses...';
            
            try {
                const response = await fetch('sync_sheets.php?action=sync_produk');
                const result = await response.json();
                
                if (result.status === 'success') {
                    alert('Berhasil! ' + result.message);
                    window.location.reload();
                } else {
                    alert('Gagal: ' + result.message);
                }
            } catch (error) {
                alert('Terjadi kesalahan koneksi atau link belum diatur.');
                console.error(error);
            } finally {
                btn.disabled = false;
                btn.innerHTML = originalContent;
            }
        }
    </script>
</head>
<body class="bg-gray-50 dark:bg-slate-900 flex h-screen overflow-hidden transition-colors duration-200">
    <?php include 'includes/sidebar.php'; ?>

    <main class="flex-1 flex flex-col">
        <!-- Header -->
        <header class="bg-white dark:bg-slate-800 border-b border-gray-200 dark:border-slate-700 px-8 py-4 flex justify-between items-center">
            <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100">Manajemen Stok & Jasa</h1>
            <div class="flex flex-wrap gap-3 justify-end">
                <button id="btn-bulk-delete" onclick="confirmBulkDelete()" class="hidden bg-red-100 hover:bg-red-200 text-red-700 px-5 py-2.5 rounded-xl font-bold transition flex items-center gap-2 border border-red-200">
                    <i class="fas fa-trash"></i> <span>Hapus Terpilih</span>
                </button>
                <button onclick="confirmDeleteAll()" class="bg-red-600 hover:bg-red-700 text-white px-5 py-2.5 rounded-xl font-bold transition flex items-center gap-2 shadow-lg shadow-red-200">
                    <i class="fas fa-trash-alt"></i> Hapus Semua
                </button>
                <button onclick="document.getElementById('upload-modal').classList.remove('hidden')" class="bg-amber-100 hover:bg-amber-200 text-amber-700 px-5 py-2.5 rounded-xl font-bold transition flex items-center gap-2 border border-amber-200">
                    <i class="fas fa-file-upload"></i> Import (.csv/.txt)
                </button>
                <button id="btn-sync-pending" onclick="syncPendingData()" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2.5 rounded-xl font-bold transition flex items-center gap-2 shadow-lg shadow-blue-200">
                    <i class="fas fa-cloud-upload-alt"></i> Sync Pending
                </button>
                <button id="btn-sync-sheets" onclick="syncGoogleSheets()" class="bg-amber-600 hover:bg-amber-700 text-white px-5 py-2.5 rounded-xl font-bold transition flex items-center gap-2 shadow-lg shadow-amber-200">
                    <i class="fas fa-sync-alt"></i> Tarik Data Sheets
                </button>
                <button onclick="openModal('add')" class="text-white px-6 py-2.5 rounded-xl font-bold shadow-lg shadow-orange-200 transition flex items-center gap-2" style="background: linear-gradient(135deg, #c2410c, #ea580c)">
                    <i class="fas fa-plus"></i> Tambah Item
                </button>
            </div>
        </header>

        <div class="flex-1 p-8 overflow-y-auto custom-scrollbar">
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

            <!-- Filter Bar -->
            <div class="bg-white dark:bg-slate-800 rounded-3xl p-6 shadow-sm mb-6 flex flex-wrap gap-4 items-center justify-between border-transparent dark:border-slate-700 border">
                <form action="" method="GET" class="flex gap-4 flex-1">
                    <div class="relative flex-1 max-w-md">
                        <i class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-gray-400"></i>
                        <input type="text" name="search" placeholder="Cari nama atau barcode..." value="<?php echo htmlspecialchars($search); ?>"
                               class="w-full pl-12 pr-4 py-3 bg-gray-50 dark:bg-slate-700 border border-gray-200 dark:border-slate-600 rounded-xl focus:outline-none focus:border-orange-500 dark:text-gray-100 transition">
                    </div>
                    <select name="kategori" onchange="this.form.submit()" class="px-4 py-3 bg-gray-50 dark:bg-slate-700 border border-gray-200 dark:border-slate-600 rounded-xl focus:outline-none focus:border-orange-500 font-medium text-gray-700 dark:text-gray-200">
                        <option value="">Semua Kategori</option>
                        <option value="Produk" <?php if($kategori_filter=='Produk') echo 'selected'; ?>>📦 Hanya Produk</option>
                        <option value="Jasa" <?php if($kategori_filter=='Jasa') echo 'selected'; ?>>✂️ Hanya Jasa</option>
                    </select>
                </form>
            </div>

            <!-- Table -->
            <div class="bg-white dark:bg-slate-800 rounded-3xl shadow-sm overflow-hidden border border-gray-100 dark:border-slate-700">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-50/50 dark:bg-slate-700/50 text-gray-500 dark:text-gray-400 text-sm border-b border-gray-100 dark:border-slate-700">
                            <th class="py-4 px-6 font-semibold w-12 text-center">
                                <input type="checkbox" id="select-all" onclick="toggleSelectAll()" class="w-4 h-4 text-orange-600 bg-gray-100 border-gray-300 rounded focus:ring-orange-500 cursor-pointer">
                            </th>
                            <th class="py-4 px-6 font-semibold">Barcode</th>
                            <th class="py-4 px-6 font-semibold">Nama Item</th>
                            <th class="py-4 px-6 font-semibold">Kategori</th>
                            <th class="py-4 px-6 font-semibold">Harga Jual</th>
                            <th class="py-4 px-6 font-semibold">Stok & Satuan</th>
                            <th class="py-4 px-6 font-semibold text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-slate-700">
                        <?php if (count($items) == 0): ?>
                        <tr><td colspan="7" class="px-6 py-10 text-center text-gray-400 dark:text-gray-500">Tidak ada data ditemukan.</td></tr>
                        <?php endif; ?>
                        
                        <?php foreach($items as $row): ?>
                        <tr class="hover:bg-orange-50/30 dark:hover:bg-slate-700/50 transition group">
                            <td class="py-4 px-6 text-center">
                                <input type="checkbox" value="<?php echo $row['id']; ?>" class="item-checkbox w-4 h-4 text-orange-600 bg-gray-100 border-gray-300 rounded focus:ring-orange-500 cursor-pointer" onclick="updateBulkDeleteButton()">
                            </td>
                            <td class="py-4 px-6 text-gray-500 dark:text-gray-400 font-mono text-sm"><?php echo htmlspecialchars($row['barcode'] ?: '-'); ?></td>
                            <td class="py-4 px-6 font-bold text-gray-800 dark:text-gray-100 group-hover:text-orange-600 dark:group-hover:text-orange-400">
                                <?php echo htmlspecialchars($row['nama']); ?>
                                <?php if ($row['is_synced']): ?>
                                    <span class="text-blue-500 ml-1" title="Sudah Sinkron ke Sheets"><i class="fas fa-cloud text-xs"></i></span>
                                <?php else: ?>
                                    <span class="text-gray-300 ml-1" title="Belum Sinkron ke Sheets"><i class="fas fa-cloud text-xs"></i></span>
                                <?php endif; ?>
                            </td>
                            <td class="py-4 px-6">
                                <span class="px-3 py-1 rounded-full text-xs font-bold uppercase <?php echo $row['kategori'] == 'Produk' ? 'bg-orange-100 dark:bg-orange-900/30 text-orange-700 dark:text-orange-400' : 'bg-purple-100 dark:bg-purple-900/30 text-purple-700 dark:text-purple-400'; ?>">
                                    <?php echo htmlspecialchars($row['kategori']); ?>
                                </span>
                            </td>
                            <td class="py-4 px-6 font-bold text-gray-700 dark:text-gray-200">Rp <?php echo number_format($row['harga_jual'], 0, ',', '.'); ?></td>
                            <td class="py-4 px-6">
                                <?php if ($row['kategori'] == 'Produk'): ?>
                                    <span class="font-bold <?php echo $row['stok'] <= 5 ? 'text-red-500' : 'text-gray-700 dark:text-gray-300'; ?>">
                                        <?php echo $row['stok']; ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-gray-400 dark:text-gray-500 text-xs italic">Unlimited</span>
                                <?php endif; ?>
                                <span class="text-xs text-gray-500 dark:text-gray-400 ml-1"><?php echo htmlspecialchars($row['satuan']); ?></span>
                            </td>
                            <td class="py-4 px-6 text-right space-x-2">
                                <button onclick='openModal("edit", <?php echo htmlspecialchars(json_encode($row), ENT_QUOTES, "UTF-8"); ?>)' type="button" class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 hover:bg-emerald-500 hover:text-white transition shadow-sm" title="Edit Item">
                                    <i class="fas fa-pen text-sm"></i>
                                </button>
                                <button onclick="confirmDelete(<?php echo $row['id']; ?>)" type="button" class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-red-50 text-red-600 hover:bg-red-500 hover:text-white transition shadow-sm" title="Hapus Item">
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

    <!-- Modal Form -->
    <div id="item-modal" class="fixed inset-0 bg-gray-900/50 backdrop-blur-sm z-50 hidden flex items-center justify-center">
        <div class="bg-white dark:bg-slate-800 rounded-3xl w-full max-w-lg shadow-2xl overflow-hidden transform transition-all p-8">
            <div class="flex justify-between items-center mb-6">
                <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100" id="modal-title">Tambah Item Baru</h2>
                <button onclick="closeModal()" class="text-gray-400 hover:text-red-500 transition text-xl"><i class="fas fa-times"></i></button>
            </div>
            
            <form action="" method="POST">
                <input type="hidden" name="save_produk" value="1">
                <input type="hidden" name="id" id="form-id">
                
                <div class="space-y-5">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-2">Kategori</label>
                        <select name="kategori" id="form-kategori" onchange="toggleStokInput()" required class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:outline-none focus:border-orange-500 focus:bg-white transition font-medium">
                            <option value="Produk">📦 Barang / Produk Fisik</option>
                            <option value="Jasa">✂️ Layanan / Jasa (Mengetik, Design, dll)</option>
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase mb-2">Barcode (Opsional)</label>
                            <input type="text" name="barcode" id="form-barcode" class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:outline-none focus:border-orange-500 focus:bg-white transition">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase mb-2">Satuan (Pcs, Lembar, Rim)</label>
                            <input type="text" name="satuan" id="form-satuan" required class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:outline-none focus:border-orange-500 focus:bg-white transition">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-2">Nama Item</label>
                        <input type="text" name="nama" id="form-nama" required class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:outline-none focus:border-orange-500 focus:bg-white transition">
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase mb-2">Harga Jual (Rp)</label>
                            <input type="number" name="harga_jual" id="form-harga" required class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:outline-none focus:border-orange-500 focus:bg-white transition font-bold text-blue-600">
                        </div>
                        <div id="stok-container">
                            <label class="block text-xs font-bold text-gray-500 uppercase mb-2">Jumlah Stok</label>
                            <input type="number" name="stok" id="form-stok" required class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:outline-none focus:border-orange-500 focus:bg-white transition font-bold">
                        </div>
                    </div>
                </div>

                <div class="mt-8 flex gap-4">
                    <button type="button" onclick="closeModal()" class="flex-1 px-6 py-3 bg-gray-100 text-gray-700 rounded-xl font-bold hover:bg-gray-200 transition">Batal</button>
                    <button type="submit" class="flex-1 px-6 py-3 text-white rounded-xl font-bold hover:opacity-90 shadow-lg shadow-orange-200 transition" style="background: linear-gradient(135deg, #c2410c, #ea580c)">Simpan Data</button>
                </div>
            </form>
        </div>
    </div>
    <!-- Modal File Upload -->
    <div id="upload-modal" class="fixed inset-0 bg-gray-900/50 backdrop-blur-sm z-50 hidden flex items-center justify-center">
        <div class="bg-white rounded-3xl w-full max-w-md shadow-2xl p-8">
            <div class="flex justify-between items-center mb-6">
                <h2 class="text-2xl font-bold text-gray-800">Import Data Item</h2>
                <button onclick="document.getElementById('upload-modal').classList.add('hidden')" class="text-gray-400 hover:text-red-500 transition text-xl"><i class="fas fa-times"></i></button>
            </div>
            
            <form action="" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="upload_file" value="1">
                
                <div class="bg-orange-50 text-orange-800 p-4 rounded-xl text-sm mb-6 border border-orange-100">
                    <p class="font-bold mb-2">Format File Wajib (.csv atau .txt):</p>
                    <p class="mb-2">Dipisah oleh koma (,). Kolom harus tersusun berurutan seperti ini:</p>
                    <code class="block bg-white p-2 text-[10px] sm:text-xs rounded border border-orange-200 whitespace-pre overflow-x-auto">kategori,barcode,nama,satuan,harga,stok
Produk,12345,Kertas HVS A4,Rim,55000,10
Jasa,,Print Warna,Lembar,1000,0</code>
                </div>

                <div class="border-2 border-dashed border-gray-300 rounded-2xl p-8 text-center mb-6 hover:border-orange-500 hover:bg-orange-50 transition cursor-pointer" onclick="document.getElementById('file_stok').click()">
                    <i class="fas fa-cloud-upload-alt text-4xl text-orange-500 mb-3"></i>
                    <p class="text-gray-500 font-bold">Pilih file .csv atau .txt</p>
                    <input type="file" name="file_stok" id="file_stok" accept=".csv,.txt" required class="hidden" onchange="document.getElementById('file-name').innerText = this.files[0].name">
                    <p id="file-name" class="mt-2 text-sm text-gray-800 font-medium"></p>
                </div>

                <div class="flex gap-4">
                    <button type="button" onclick="document.getElementById('upload-modal').classList.add('hidden')" class="flex-1 px-6 py-3 bg-gray-100 text-gray-700 rounded-xl font-bold hover:bg-gray-200 transition">Batal</button>
                    <button type="submit" class="flex-1 px-6 py-3 bg-emerald-600 text-white rounded-xl font-bold hover:bg-emerald-700 shadow-lg shadow-emerald-200 transition">Mulai Import</button>
                </div>
            </form>
        </div>
    </div>
        </div>
    </div>

    <!-- Modal Delete Confirmation -->
    <div id="delete-modal" class="fixed inset-0 bg-gray-900/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
        <div class="bg-white dark:bg-slate-800 rounded-3xl w-full max-w-sm shadow-2xl p-8 transform transition-all text-center">
            <div class="w-20 h-20 bg-red-50 dark:bg-red-900/30 text-red-500 rounded-full flex items-center justify-center mx-auto mb-6 text-4xl">
                <i class="fas fa-trash-alt"></i>
            </div>
            <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100 mb-2">Hapus Item?</h2>
            <p class="text-gray-500 dark:text-gray-400 mb-8 px-4">Tindakan ini tidak dapat dibatalkan. Item ini akan dihapus secara permanen dari database.</p>
            
            <div class="flex gap-3">
                <button onclick="closeDeleteModal()" class="flex-1 px-6 py-3 bg-gray-100 dark:bg-slate-700 text-gray-700 dark:text-gray-200 rounded-xl font-bold hover:bg-gray-200 dark:hover:bg-slate-600 transition">Batal</button>
                <button onclick="executeDelete()" class="flex-1 px-6 py-3 bg-red-600 text-white rounded-xl font-bold hover:bg-red-700 shadow-lg shadow-red-200 transition">Ya, Hapus</button>
            </div>
        </div>
    </div>

    <!-- Form for Bulk Action -->
    <form id="bulk-form" method="POST" action="">
        <input type="hidden" name="bulk_action" id="form-bulk-action" value="">
        <input type="hidden" name="selected_ids" id="form-selected-ids" value="">
    </form>

    <!-- Modal Delete All / Bulk -->
    <div id="delete-all-modal" class="fixed inset-0 bg-gray-900/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
        <div class="bg-white dark:bg-slate-800 rounded-3xl w-full max-w-sm shadow-2xl p-8 transform transition-all text-center">
            <div class="w-20 h-20 bg-red-50 dark:bg-red-900/30 text-red-500 rounded-full flex items-center justify-center mx-auto mb-6 text-4xl">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100 mb-2" id="delete-all-title">Hapus Semua Item?</h2>
            <p class="text-gray-500 dark:text-gray-400 mb-8 px-4" id="delete-all-desc">Tindakan ini tidak dapat dibatalkan. Semua item akan dihapus secara permanen dari database.</p>
            
            <div class="flex gap-3">
                <button type="button" onclick="closeDeleteAllModal()" class="flex-1 px-6 py-3 bg-gray-100 dark:bg-slate-700 text-gray-700 dark:text-gray-200 rounded-xl font-bold hover:bg-gray-200 dark:hover:bg-slate-600 transition">Batal</button>
                <button type="button" onclick="executeBulkAction()" class="flex-1 px-6 py-3 bg-red-600 text-white rounded-xl font-bold hover:bg-red-700 shadow-lg shadow-red-200 transition">Ya, Hapus</button>
            </div>
        </div>
    </div>
</body>
</html>

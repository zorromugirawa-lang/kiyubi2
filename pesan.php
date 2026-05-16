<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}
require_once 'config.php';
require_once 'sync_sheets.php';

// Auto-migration: tambah kolom nama_pelanggan jika belum ada
try {
    $cols = array_column($pdo->query('SHOW COLUMNS FROM pesanan')->fetchAll(), 'Field');
    if (!in_array('nama_pelanggan', $cols)) {
        $pdo->exec('ALTER TABLE pesanan ADD COLUMN nama_pelanggan VARCHAR(100) DEFAULT NULL AFTER no_inv');
    }
} catch(Exception $e) {}

$message = '';
$error   = '';

// Handle Order Submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_order'])) {
    $cart            = json_decode($_POST['cart_data'], true);
    $total           = (float)$_POST['total'];
    $nama_pelanggan  = trim($_POST['nama_pelanggan']) ?: 'Tamu';
    $catatan         = trim($_POST['catatan'] ?? '');
    $action          = $_POST['action_btn'] ?? 'pending';
    $status          = ($action == 'selesai') ? 'Selesai' : 'Pending';
    $bayar           = ($action == 'selesai') ? $total : 0;
    $kembalian       = 0;

    if (empty($cart)) {
        $error = "Tambahkan minimal satu item ke pesanan!";
    } else {
        try {
            $pdo->beginTransaction();

            $no_inv = "INV-" . date('Ymd') . "-" . str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT);

            $stmt = $pdo->prepare("INSERT INTO pesanan (no_inv, nama_pelanggan, total, bayar, kembalian, status, karyawan_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$no_inv, $nama_pelanggan, $total, $bayar, $kembalian, $status, $_SESSION['user_id']]);
            $pesanan_id = $pdo->lastInsertId();

            foreach ($cart as $item) {
                $produk_id = (!empty($item['id']) && is_numeric($item['id'])) ? (int)$item['id'] : null;
                $nama_custom = ($produk_id === null) ? $item['name'] : null;
                $stmt2 = $pdo->prepare("INSERT INTO detail_pesanan (pesanan_id, produk_id, nama_custom, qty, harga_satuan, subtotal) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt2->execute([$pesanan_id, $produk_id, $nama_custom, $item['qty'], $item['price'], $item['qty'] * $item['price']]);

                // Kurangi stok jika produk fisik
                if ($produk_id) {
                    $prod = $pdo->prepare("SELECT kategori FROM produk WHERE id = ?");
                    $prod->execute([$produk_id]);
                    $kat = $prod->fetchColumn();
                    if ($kat == 'Produk') {
                        $pdo->prepare("UPDATE produk SET stok = stok - ? WHERE id = ?")->execute([$item['qty'], $produk_id]);
                    }
                }
            }

            $pdo->commit();
            
            // --- KIRIM KE GOOGLE SHEETS ---
            $detail_txt = "";
            foreach($cart as $item) { $detail_txt .= $item['qty'] . "x " . $item['name'] . ", "; }
            
            $sheets_data = [
                "sheetName" => "Daftar Order",
                "no_inv" => $no_inv,
                "total" => $total,
                "bayar" => $bayar,
                "status" => $status,
                "karyawan" => $_SESSION['nama'] ?? 'Admin',
                "detail" => "P: " . $nama_pelanggan . " | " . rtrim($detail_txt, ", ")
            ];
            if (send_to_google_sheets($sheets_data, $google_script_url)) {
                $pdo->prepare("UPDATE pesanan SET is_synced = 1 WHERE id = ?")->execute([$pesanan_id]);
            }
            // ------------------------------

            header("Location: order.php?success_order=" . urlencode($no_inv));
            exit;

        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Terjadi kesalahan: " . $e->getMessage();
        }
    }
}

// Ambil semua produk untuk katalog
$all_produk = $pdo->query("SELECT * FROM produk ORDER BY nama ASC")->fetchAll();
$produk_json = json_encode($all_produk);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <title>Kiyubi Digiprint - Buat Pesanan</title>
    <?php include 'includes/head.php'; ?>
    <style>
        .item-card { transition: all 0.2s ease; }
        .item-card:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(194,65,12,0.12); }
        @keyframes slideIn {
            from { opacity: 0; transform: translateX(10px); }
            to   { opacity: 1; transform: translateX(0); }
        }
        .order-item-row { animation: slideIn 0.25s ease; }
    </style>
</head>
<body class="bg-gray-50 dark:bg-slate-900 flex h-screen overflow-hidden transition-colors duration-200">
    <?php include 'includes/sidebar.php'; ?>

    <main class="flex-1 flex overflow-hidden">

        <!-- === PANEL KIRI: Katalog Produk === -->
        <div class="flex-1 flex flex-col border-r border-gray-200 dark:border-slate-700 overflow-hidden">

            <header class="bg-white dark:bg-slate-800 border-b border-gray-200 dark:border-slate-700 px-6 py-4">
                <div class="flex items-center justify-between mb-3">
                    <div>
                        <h1 class="text-xl font-black text-gray-800 dark:text-gray-100">✍️ Buat Pesanan Baru</h1>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">Pilih produk dari katalog atau tambah item custom</p>
                    </div>
                    <button onclick="openCustomModal()" class="flex items-center gap-2 bg-purple-600 hover:bg-purple-700 text-white px-4 py-2.5 rounded-xl font-bold text-sm shadow-lg shadow-purple-200 transition" type="button">
                        <i class="fas fa-magic"></i> Item Custom
                    </button>
                </div>
                <!-- Search -->
                <div class="relative">
                    <i class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-gray-400"></i>
                    <input type="text" id="search-produk" placeholder="Cari nama produk atau ketik barcode..."
                           oninput="filterProducts(this.value)"
                           class="w-full pl-11 pr-4 py-3 bg-gray-50 dark:bg-slate-700 border border-gray-200 dark:border-slate-600 rounded-xl text-sm focus:outline-none focus:border-orange-500 dark:text-gray-200 transition">
                </div>
            </header>

            <!-- Katalog produk -->
            <div class="flex-1 overflow-y-auto p-5 custom-scrollbar">
                <div id="product-grid" class="grid grid-cols-2 xl:grid-cols-3 gap-3">
                    <!-- Dirender oleh JS -->
                </div>
                <div id="no-product-msg" class="hidden text-center py-16 text-gray-400 dark:text-gray-500">
                    <i class="fas fa-box-open text-4xl mb-3 opacity-20"></i>
                    <p>Produk tidak ditemukan.</p>
                </div>
            </div>
        </div>

        <!-- === PANEL KANAN: Detail Pesanan === -->
        <div class="w-96 bg-white dark:bg-slate-800 flex flex-col shrink-0">

            <!-- Info pesanan -->
            <div class="p-5 border-b border-gray-100 dark:border-slate-700">
                <h2 class="font-black text-gray-800 dark:text-gray-100 text-base mb-3 flex items-center gap-2">
                    <i class="fas fa-clipboard-list text-orange-500"></i> Detail Pesanan
                </h2>

                <?php if ($error): ?>
                <div class="bg-red-50 dark:bg-red-900/30 text-red-600 dark:text-red-400 text-xs p-3 rounded-xl mb-3 flex items-center gap-2">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                </div>
                <?php endif; ?>

                <!-- Nama pelanggan -->
                <div class="mb-3">
                    <label class="block text-xs font-bold text-gray-400 uppercase mb-1.5 tracking-wide">Nama Pelanggan</label>
                    <input type="text" id="input-nama-pelanggan" placeholder="Contoh: Budi, PT. Maju, dll."
                           class="w-full px-4 py-3 bg-gray-50 dark:bg-slate-700 border-2 border-gray-100 dark:border-slate-600 rounded-xl text-sm font-bold focus:outline-none focus:border-orange-400 dark:text-gray-200 transition">
                </div>
                <!-- Catatan -->
                <div>
                    <label class="block text-xs font-bold text-gray-400 uppercase mb-1.5 tracking-wide">Catatan (Opsional)</label>
                    <input type="text" id="input-catatan" placeholder="Catatan khusus untuk pesanan ini..."
                           class="w-full px-4 py-3 bg-gray-50 dark:bg-slate-700 border-2 border-gray-100 dark:border-slate-600 rounded-xl text-sm focus:outline-none focus:border-orange-400 dark:text-gray-200 transition">
                </div>
            </div>

            <!-- Daftar Item Pesanan -->
            <div class="flex-1 overflow-y-auto custom-scrollbar">
                <div id="order-items" class="divide-y divide-gray-50 dark:divide-slate-700">
                    <!-- Item rows di-inject JS -->
                </div>
                <div id="empty-order-msg" class="text-center py-16 text-gray-300 dark:text-gray-600">
                    <i class="fas fa-shopping-bag text-5xl mb-3 opacity-30"></i>
                    <p class="text-sm">Belum ada item ditambahkan</p>
                </div>
            </div>

            <!-- Total & Tombol Simpan -->
            <div class="p-5 border-t border-gray-100 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-800/50">
                <div class="flex justify-between items-center mb-4">
                    <span class="text-gray-500 dark:text-gray-400 font-bold">TOTAL</span>
                    <span id="order-total" class="text-2xl font-black text-gray-800 dark:text-gray-100">Rp 0</span>
                </div>
                <div id="order-item-count" class="text-xs text-center text-gray-400 dark:text-gray-500 mb-4">0 item dalam pesanan</div>

                <form method="POST" id="order-form">
                    <input type="hidden" name="save_order" value="1">
                    <input type="hidden" name="cart_data" id="order-cart-data">
                    <input type="hidden" name="total" id="order-hidden-total">
                    <input type="hidden" name="nama_pelanggan" id="order-nama-pelanggan">
                    <input type="hidden" name="catatan" id="order-catatan">

                    <div class="flex gap-3">
                        <button type="submit" name="action_btn" value="pending" id="btn-save-pending"
                                class="flex-1 bg-amber-500 text-white py-3.5 rounded-2xl font-black text-sm shadow-lg shadow-amber-200 hover:bg-amber-600 transition disabled:opacity-40 disabled:cursor-not-allowed" disabled>
                            <i class="fas fa-clock block text-lg mb-0.5"></i>Simpan Pending
                        </button>
                        <button type="submit" name="action_btn" value="selesai" id="btn-save-selesai"
                                class="flex-1 text-white py-3.5 rounded-2xl font-black text-sm shadow-lg shadow-orange-200 hover:opacity-90 transition disabled:opacity-40 disabled:cursor-not-allowed" style="background: linear-gradient(135deg, #c2410c, #ea580c)" disabled>
                            <i class="fas fa-check-circle block text-lg mb-0.5"></i>Selesai Langsung
                        </button>
                    </div>
                    <button type="button" onclick="clearOrder()" class="w-full mt-2 py-2 text-xs text-red-400 hover:text-red-600 transition font-bold">
                        <i class="fas fa-trash mr-1"></i>Kosongkan Pesanan
                    </button>
                </form>
            </div>
        </div>
    </main>

    <!-- Modal Item Custom -->
    <div id="custom-modal" class="fixed inset-0 bg-gray-900/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
        <div class="bg-white dark:bg-slate-800 rounded-3xl w-full max-w-sm shadow-2xl p-7">
            <h2 class="text-xl font-black text-gray-800 dark:text-gray-100 mb-5 flex items-center gap-2">
                <i class="fas fa-magic text-purple-500"></i> Tambah Item Custom
            </h2>
            <div class="space-y-4">
                <div>
                    <label class="block text-xs font-bold text-gray-400 uppercase mb-1.5">Nama Item / Layanan</label>
                    <input type="text" id="custom-nama" placeholder="Contoh: Print A3+, Laminating, dll."
                           class="w-full px-4 py-3 bg-gray-50 dark:bg-slate-700 border border-gray-200 dark:border-slate-600 rounded-xl text-sm focus:outline-none focus:border-purple-500 dark:text-gray-200">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-gray-400 uppercase mb-1.5">Harga Satuan (Rp)</label>
                        <input type="number" id="custom-harga" placeholder="0"
                               class="w-full px-4 py-3 bg-gray-50 dark:bg-slate-700 border border-gray-200 dark:border-slate-600 rounded-xl text-sm font-bold text-purple-600 focus:outline-none focus:border-purple-500 dark:text-gray-200">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-400 uppercase mb-1.5">Jumlah (Qty)</label>
                        <input type="number" id="custom-qty" placeholder="1" value="1" min="1"
                               class="w-full px-4 py-3 bg-gray-50 dark:bg-slate-700 border border-gray-200 dark:border-slate-600 rounded-xl text-sm font-bold focus:outline-none focus:border-purple-500 dark:text-gray-200">
                    </div>
                </div>
            </div>
            <div class="flex gap-3 mt-6">
                <button type="button" onclick="closeCustomModal()" class="flex-1 py-3 bg-gray-100 dark:bg-slate-700 text-gray-700 dark:text-gray-200 rounded-xl font-bold text-sm hover:bg-gray-200 transition">Batal</button>
                <button type="button" onclick="addCustomItem()" class="flex-1 py-3 bg-purple-600 text-white rounded-xl font-bold text-sm hover:bg-purple-700 transition">Tambahkan</button>
            </div>
        </div>
    </div>

    <script>
    const ALL_PRODUCTS = <?php echo $produk_json; ?>;
    let orderCart = [];

    // === RENDER PRODUCT GRID ===
    function renderProductGrid(products) {
        const grid = document.getElementById('product-grid');
        const noMsg = document.getElementById('no-product-msg');

        if (products.length === 0) {
            grid.innerHTML = '';
            noMsg.classList.remove('hidden');
            return;
        }
        noMsg.classList.add('hidden');

        grid.innerHTML = products.map(p => {
            const stokInfo = p.kategori === 'Produk'
                ? `<span class="${p.stok <= 5 ? 'text-red-500' : 'text-emerald-500'} font-bold">${p.stok} ${p.satuan}</span>`
                : `<span class="text-purple-500 font-bold">∞ ${p.satuan}</span>`;
            const badge = p.kategori === 'Produk'
                ? `<span class="bg-orange-100 text-orange-700 text-[10px] font-bold px-2 py-0.5 rounded-full">Produk</span>`
                : `<span class="bg-purple-100 text-purple-700 text-[10px] font-bold px-2 py-0.5 rounded-full">Jasa</span>`;
            const disabled = p.kategori === 'Produk' && p.stok <= 0;
            return `
                <div class="item-card bg-white dark:bg-slate-700 rounded-2xl p-4 border border-gray-100 dark:border-slate-600 cursor-pointer ${disabled ? 'opacity-50 pointer-events-none' : 'hover:border-orange-400'}"
                     onclick='addToOrder(${JSON.stringify(p)})'>
                    <div class="flex justify-between items-start mb-2">${badge}
                        ${disabled ? '<span class="text-[10px] text-red-500 font-bold">Habis</span>' : ''}
                    </div>
                    <p class="font-bold text-gray-800 dark:text-gray-100 text-sm leading-tight mb-1">${p.nama}</p>
                    <p class="text-orange-600 dark:text-orange-400 font-black text-sm mb-2">Rp ${parseInt(p.harga_jual).toLocaleString('id-ID')}</p>
                    <div class="text-xs text-gray-400">${stokInfo}</div>
                </div>
            `;
        }).join('');
    }

    function filterProducts(q) {
        const filtered = ALL_PRODUCTS.filter(p =>
            p.nama.toLowerCase().includes(q.toLowerCase()) ||
            (p.barcode && p.barcode.includes(q))
        );
        renderProductGrid(filtered);
    }

    // === ORDER CART ===
    function addToOrder(prod) {
        const existing = orderCart.find(i => i.id == prod.id);
        if (existing) {
            existing.qty++;
        } else {
            orderCart.push({ id: prod.id, name: prod.nama, price: parseFloat(prod.harga_jual), qty: 1 });
        }
        renderOrderItems();
        // Flash animation on panel
        const panel = document.getElementById('order-items');
        panel.style.transform = 'scale(1.01)';
        setTimeout(() => panel.style.transform = '', 120);
    }

    function removeFromOrder(idx) {
        orderCart.splice(idx, 1);
        renderOrderItems();
    }

    function changeQty(idx, delta) {
        orderCart[idx].qty = Math.max(1, orderCart[idx].qty + delta);
        renderOrderItems();
    }

    function clearOrder() {
        if (orderCart.length === 0) return;
        if (confirm('Kosongkan semua item pesanan?')) {
            orderCart = [];
            renderOrderItems();
        }
    }

    function renderOrderItems() {
        const container = document.getElementById('order-items');
        const emptyMsg  = document.getElementById('empty-order-msg');
        const totalEl   = document.getElementById('order-total');
        const countEl   = document.getElementById('order-item-count');
        const btnP      = document.getElementById('btn-save-pending');
        const btnS      = document.getElementById('btn-save-selesai');

        if (orderCart.length === 0) {
            container.innerHTML = '';
            emptyMsg.classList.remove('hidden');
            totalEl.textContent = 'Rp 0';
            countEl.textContent = '0 item dalam pesanan';
            btnP.disabled = true;
            btnS.disabled = true;
            return;
        }

        emptyMsg.classList.add('hidden');
        btnP.disabled = false;
        btnS.disabled = false;

        let total = 0;
        container.innerHTML = orderCart.map((item, idx) => {
            const sub = item.qty * item.price;
            total += sub;
            return `
            <div class="order-item-row px-5 py-3 flex items-center gap-3 hover:bg-gray-50 dark:hover:bg-slate-700/50 transition">
                <div class="flex-1 min-w-0">
                    <p class="font-bold text-gray-800 dark:text-gray-100 text-sm truncate">${item.name}</p>
                    <p class="text-xs text-orange-500 font-bold">Rp ${parseInt(item.price).toLocaleString('id-ID')}</p>
                </div>
                <div class="flex items-center gap-1 shrink-0">
                    <button onclick="changeQty(${idx}, -1)" class="w-7 h-7 rounded-lg bg-gray-100 dark:bg-slate-600 text-gray-600 dark:text-gray-300 hover:bg-orange-100 font-bold text-sm transition" type="button">−</button>
                    <span class="w-7 text-center font-black text-gray-800 dark:text-gray-100 text-sm">${item.qty}</span>
                    <button onclick="changeQty(${idx}, 1)" class="w-7 h-7 rounded-lg bg-gray-100 dark:bg-slate-600 text-gray-600 dark:text-gray-300 hover:bg-orange-100 font-bold text-sm transition" type="button">+</button>
                </div>
                <div class="text-right shrink-0 min-w-[64px]">
                    <p class="font-black text-gray-700 dark:text-gray-200 text-sm">Rp ${sub.toLocaleString('id-ID')}</p>
                </div>
                <button onclick="removeFromOrder(${idx})" class="text-red-300 hover:text-red-500 transition" type="button">
                    <i class="fas fa-times text-sm"></i>
                </button>
            </div>`;
        }).join('');

        totalEl.textContent = 'Rp ' + total.toLocaleString('id-ID');
        countEl.textContent = orderCart.length + ' item dalam pesanan';
    }

    // === ITEM CUSTOM ===
    function openCustomModal() {
        document.getElementById('custom-modal').classList.remove('hidden');
        document.getElementById('custom-nama').focus();
    }
    function closeCustomModal() {
        document.getElementById('custom-modal').classList.add('hidden');
        document.getElementById('custom-nama').value = '';
        document.getElementById('custom-harga').value = '';
        document.getElementById('custom-qty').value = '1';
    }
    function addCustomItem() {
        const nama  = document.getElementById('custom-nama').value.trim();
        const harga = parseFloat(document.getElementById('custom-harga').value);
        const qty   = parseInt(document.getElementById('custom-qty').value) || 1;
        if (!nama || !harga || harga <= 0) {
            alert('Nama dan harga item wajib diisi!');
            return;
        }
        orderCart.push({ id: null, name: nama, price: harga, qty: qty });
        renderOrderItems();
        closeCustomModal();
    }

    // === FORM SUBMIT ===
    document.getElementById('order-form').addEventListener('submit', function(e) {
        document.getElementById('order-cart-data').value   = JSON.stringify(orderCart);
        document.getElementById('order-hidden-total').value = orderCart.reduce((s, i) => s + i.price * i.qty, 0);
        document.getElementById('order-nama-pelanggan').value = document.getElementById('input-nama-pelanggan').value.trim() || 'Tamu';
        document.getElementById('order-catatan').value = document.getElementById('input-catatan').value.trim();
    });

    // Init
    renderProductGrid(ALL_PRODUCTS);
    renderOrderItems();
    </script>
</body>
</html>

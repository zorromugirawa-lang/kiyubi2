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

// Handle Checkout
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['checkout'])) {
    $cart = json_decode($_POST['cart_data'], true);
    $bayar = $_POST['bayar'] === '' ? 0 : $_POST['bayar'];
    $total = $_POST['total'];
    $kembalian = $bayar - $total;
    $active_tab = isset($_POST['active_tab']) ? $_POST['active_tab'] : 'Pelanggan 1';
    
    $action = isset($_POST['action_btn']) ? $_POST['action_btn'] : 'selesai';
    $status = ($action == 'pending') ? 'Pending' : 'Selesai';
    
    if ($bayar >= $total && $total > 0) {
        $status = 'Selesai';
    }
    
    if (empty($cart)) {
        $error = "Keranjang masih kosong!";
    } elseif ($action == 'selesai' && $bayar < $total) {
        $error = "Pembayaran kurang untuk Bayar Lunas!";
    } else {
        try {
            $pdo->beginTransaction();
            
            $resume_id_post = isset($_POST['resume_id']) ? $_POST['resume_id'] : '';
            
            if ($resume_id_post) {
                $pesanan_id = $resume_id_post;
                $no_inv = $_POST['resume_inv'];
                
                // Revert stock
                $old_details = $pdo->prepare("SELECT d.produk_id, d.qty, p.kategori FROM detail_pesanan d JOIN produk p ON d.produk_id = p.id WHERE d.pesanan_id = ?");
                $old_details->execute([$pesanan_id]);
                foreach($old_details->fetchAll() as $od) {
                    if ($od['kategori'] == 'Produk') {
                        $pdo->prepare("UPDATE produk SET stok = stok + ? WHERE id = ?")->execute([$od['qty'], $od['produk_id']]);
                    }
                }
                
                // Delete old details to replace them cleanly
                $pdo->prepare("DELETE FROM detail_pesanan WHERE pesanan_id = ?")->execute([$pesanan_id]);
                
                // Update pesanan header
                $stmt = $pdo->prepare("UPDATE pesanan SET total=?, bayar=?, kembalian=?, status=?, karyawan_id=? WHERE id=?");
                $stmt->execute([$total, $bayar, $kembalian, $status, $_SESSION['user_id'], $pesanan_id]);
                
            } else {
                // Generate Invoice Number
                $no_inv = "INV-" . date('Ymd') . "-" . str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT);
                
                // Insert New Pesanan
                $stmt = $pdo->prepare("INSERT INTO pesanan (no_inv, total, bayar, kembalian, status, karyawan_id) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$no_inv, $total, $bayar, $kembalian, $status, $_SESSION['user_id']]);
                $pesanan_id = $pdo->lastInsertId();
            }
            
            foreach ($cart as $item) {
                // Insert Detail Pesanan
                $stmt = $pdo->prepare("INSERT INTO detail_pesanan (pesanan_id, produk_id, qty, harga_satuan, subtotal) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$pesanan_id, $item['id'], $item['qty'], $item['price'], $item['qty'] * $item['price']]);
                
                // Update Stock if it's a 'Produk'
                $prod = $pdo->prepare("SELECT kategori FROM produk WHERE id = ?");
                $prod->execute([$item['id']]);
                $kategori = $prod->fetchColumn();
                
                if ($kategori == 'Produk') {
                    $upd = $pdo->prepare("UPDATE produk SET stok = stok - ? WHERE id = ?");
                    $upd->execute([$item['qty'], $item['id']]);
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
                "detail" => rtrim($detail_txt, ", ")
            ];
            if (send_to_google_sheets($sheets_data, $google_script_url)) {
                $pdo->prepare("UPDATE pesanan SET is_synced = 1 WHERE id = ?")->execute([$pesanan_id]);
            }
            // ------------------------------

            $message = "Transaksi Berhasil! No Invoice: $no_inv";
            // Bersihkan keranjang dari localStorage, lalu arahkan ke preview struk
            echo "<script>
                let saved = JSON.parse(localStorage.getItem('kasir_carts')) || {'Pelanggan 1':[], 'Pelanggan 2':[]};
                saved['$active_tab'] = [];
                localStorage.setItem('kasir_carts', JSON.stringify(saved));
                window.location.href = 'print_struk.php?id=$pesanan_id';
            </script>";
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Terjadi kesalahan: " . $e->getMessage();
        }
    }
}

// Fetch all products for selection
$all_produk = $pdo->query("SELECT * FROM produk ORDER BY nama ASC")->fetchAll();

// Handle Resume Order
$resume_items_json = 'null';
$resume_id = '';
$resume_inv = '';
$resume_bayar = 0;

if (isset($_GET['resume'])) {
    $res_id = $_GET['resume'];
    $pes = $pdo->prepare("SELECT * FROM pesanan WHERE id = ? AND status = 'Pending'");
    $pes->execute([$res_id]);
    $pesanan = $pes->fetch();
    
    if ($pesanan) {
        $resume_id = $pesanan['id'];
        $resume_inv = $pesanan['no_inv'];
        $resume_bayar = $pesanan['bayar'];
        
        $det = $pdo->prepare("SELECT d.*, p.nama, p.kategori, p.satuan FROM detail_pesanan d JOIN produk p ON d.produk_id = p.id WHERE d.pesanan_id = ?");
        $det->execute([$res_id]);
        
        $resume_arr = [];
        foreach($det->fetchAll() as $d) {
            $resume_arr[] = [
                'id' => $d['produk_id'],
                'name' => $d['nama'],
                'price' => floatval($d['harga_satuan']),
                'qty' => intval($d['qty']),
                'satuan' => $d['satuan']
            ];
        }
        $resume_items_json = json_encode($resume_arr);
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <title>Kiyubi Digiprint - Kasir</title>
    <?php include 'includes/head.php'; ?>
</head>
<body class="bg-gray-100 dark:bg-slate-900 flex h-screen overflow-hidden transition-colors duration-200">
    <?php include 'includes/sidebar.php'; ?>

    <main class="flex-1 flex flex-col">
        <!-- Header -->
        <header class="bg-white dark:bg-slate-800 border-b border-gray-200 dark:border-slate-700 px-8 py-4 flex justify-between items-center transition-colors">
            <div class="flex items-center gap-3">
                <h1 class="text-2xl font-bold text-gray-800 dark:text-gray-100">Kasir / POS</h1>
                <div class="flex items-center gap-2 bg-emerald-50 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400 px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wider animate-pulse border border-emerald-200 dark:border-emerald-800">
                    <span class="w-1.5 h-1.5 bg-emerald-500 rounded-full"></span>
                    Live Sync Active
                </div>
                <?php if($resume_inv): ?>
                    <span class="bg-amber-100 text-amber-700 px-3 py-1 rounded-full text-xs font-bold ring-2 ring-amber-300">
                        Editing: <?php echo $resume_inv; ?>
                    </span>
                <?php endif; ?>
            </div>
            <div class="flex items-center gap-4">
                <div class="text-right">
                    <p class="text-sm font-semibold text-gray-700 dark:text-gray-300"><?php echo date('d F Y'); ?></p>
                    <p class="text-xs text-gray-500 dark:text-gray-400" id="live-clock">00:00:00</p>
                </div>
                <div class="w-10 h-10 bg-orange-100 text-orange-600 rounded-full flex items-center justify-center">
                    <i class="fas fa-cash-register"></i>
                </div>
            </div>
        </header>

        <div class="flex-1 flex overflow-hidden">
            <!-- Left Side: Product Selection -->
            <div class="w-2/3 p-6 overflow-y-auto custom-scrollbar">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
                    <div class="relative">
                        <i class="fas fa-barcode absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 dark:text-gray-500"></i>
                        <input type="text" id="barcode-scan" placeholder="Scan Barcode (Mode Fokus)..." 
                               class="w-full pl-12 pr-4 py-4 bg-white dark:bg-slate-800 border-2 border-orange-100 dark:border-orange-900/50 rounded-2xl focus:outline-none focus:border-orange-500 dark:focus:border-orange-500 shadow-sm transition font-mono font-bold text-orange-600 dark:text-orange-400 dark:placeholder-gray-500">
                    </div>
                    <div class="relative">
                        <i class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 dark:text-gray-500"></i>
                        <input type="text" id="product-search" placeholder="Cari nama produk/jasa..." 
                               class="w-full pl-12 pr-4 py-4 bg-white dark:bg-slate-800 border border-gray-200 dark:border-slate-700 rounded-2xl focus:outline-none focus:border-orange-500 shadow-sm transition dark:text-white dark:placeholder-gray-500">
                    </div>
                    <button onclick="document.getElementById('custom-order-modal').classList.remove('hidden')" class="bg-amber-500 hover:bg-amber-600 text-white font-bold py-4 rounded-2xl shadow-lg shadow-amber-200 transition flex items-center justify-center gap-2">
                        <i class="fas fa-plus-circle"></i> Input Item Khusus
                    </button>
                </div>

                <div class="grid grid-cols-2 lg:grid-cols-3 gap-4" id="product-grid">
                    <!-- Products will be rendered by JavaScript -->
                    <div class="col-span-full py-20 text-center text-gray-400">
                        <i class="fas fa-spinner fa-spin text-3xl mb-3"></i>
                        <p>Memuat produk...</p>
                    </div>
                </div>
            </div>

            <!-- Right Side: Cart -->
            <div class="w-1/3 bg-white dark:bg-slate-800 border-l border-gray-200 dark:border-slate-700 flex flex-col transition-colors">
                <div class="p-4 border-b border-gray-100 dark:border-slate-700 flex justify-between items-center bg-white dark:bg-slate-800 transition-colors">
                    <h2 class="text-lg font-bold text-gray-800 dark:text-gray-100 flex items-center gap-2">
                        <i class="fas fa-shopping-basket text-orange-600 dark:text-orange-400"></i> Keranjang
                    </h2>
                    <div class="flex items-center gap-3">
                        <button onclick="clearCart()" class="text-red-400 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-900/30 w-10 h-10 rounded-xl flex items-center justify-center transition-all hover:scale-110" title="Batalkan Transaksi" type="button">
                            <i class="fas fa-trash-alt text-lg"></i>
                        </button>
                        <div class="flex bg-gray-100 dark:bg-slate-700 p-1 rounded-xl">
                            <button id="tab-1" class="px-3 py-1.5 text-sm font-bold rounded-lg shadow-sm bg-white dark:bg-slate-600 text-orange-600 dark:text-orange-400 transition" onclick="switchTab('Pelanggan 1')" type="button">Pelanggan 1</button>
                            <button id="tab-2" class="px-3 py-1.5 text-sm font-bold rounded-lg text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200 transition" onclick="switchTab('Pelanggan 2')" type="button">Pelanggan 2</button>
                        </div>
                    </div>
                </div>

                <!-- Cart Items -->
                <div class="flex-1 overflow-y-auto p-6 custom-scrollbar space-y-4" id="cart-items">
                    <!-- Dynamic Cart items here -->
                </div>

                <!-- Empty Cart Message (Now outside of cart-items to prevent accidental deletion) -->
                <div class="text-center py-20 text-gray-400 dark:text-gray-500 hidden" id="empty-cart-msg">
                    <i class="fas fa-shopping-cart text-5xl mb-4 opacity-20"></i>
                    <p>Keranjang Kosong</p>
                </div>

                <!-- Summary -->
                <div class="p-6 bg-gray-50 dark:bg-slate-700/30 border-t border-gray-200 dark:border-slate-700 transition-colors">
                    <?php if ($error): ?>
                        <div class="bg-red-50 dark:bg-red-900/30 text-red-600 dark:text-red-400 p-3 rounded-xl mb-4 text-xs">
                            <i class="fas fa-exclamation-circle mr-1"></i> <?php echo $error; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($message): ?>
                        <div class="bg-emerald-50 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400 p-3 rounded-xl mb-4 text-xs">
                            <i class="fas fa-check-circle mr-1"></i> <?php echo $message; ?>
                        </div>
                    <?php endif; ?>

                    <div class="space-y-2 mb-6">
                        <div class="flex justify-between text-gray-500 dark:text-gray-400">
                            <span>Subtotal</span>
                            <span id="subtotal" class="dark:text-gray-300">Rp 0</span>
                        </div>
                        <div class="flex justify-between text-2xl font-black text-gray-800 dark:text-gray-100 pt-2 border-t border-gray-200 dark:border-slate-700">
                            <span>TOTAL</span>
                            <span id="grand-total">Rp 0</span>
                        </div>
                    </div>

                    <form action="" method="POST" id="checkout-form">
                        <input type="hidden" name="checkout" value="1">
                        <input type="hidden" name="active_tab" id="active_tab" value="Pelanggan 1">
                        <input type="hidden" name="cart_data" id="cart_data">
                        <input type="hidden" name="total" id="hidden_total">
                        <input type="hidden" name="resume_id" value="<?php echo htmlspecialchars($resume_id); ?>">
                        <input type="hidden" name="resume_inv" value="<?php echo htmlspecialchars($resume_inv); ?>">
                        
                        <div class="mb-4">
                            <label class="block text-xs font-bold text-gray-400 mb-2 uppercase">Nominal Bayar / DP</label>
                            <input type="number" name="bayar" id="input-bayar" placeholder="0"
                                   class="w-full px-4 py-4 bg-white border-2 border-orange-100 rounded-2xl text-2xl font-bold text-orange-600 focus:outline-none focus:border-orange-500 transition">
                        </div>

                        <div class="flex justify-between items-center mb-6 bg-orange-50 p-4 rounded-2xl">
                            <span class="text-orange-500 font-bold">Kembalian</span>
                            <span id="kembalian" class="text-xl font-black text-orange-700">Rp 0</span>
                        </div>

                        <div class="flex gap-4">
                            <button type="submit" name="action_btn" value="pending" class="flex-1 bg-amber-500 text-white py-4 rounded-3xl font-bold shadow-xl shadow-amber-200 hover:bg-amber-600 transition disabled:opacity-50 disabled:cursor-not-allowed" id="btn-pending" disabled>
                                <i class="fas fa-clock mb-1 text-xl"></i><br>MASUK PENDING
                            </button>
                            <button type="submit" name="action_btn" value="selesai" class="flex-1 text-white py-4 rounded-3xl font-black shadow-xl shadow-orange-200 hover:opacity-90 transition disabled:opacity-50 disabled:cursor-not-allowed" id="btn-checkout" style="background: linear-gradient(135deg, #c2410c, #ea580c)" disabled>
                                <i class="fas fa-check-circle mb-1 text-xl"></i><br>BAYAR LUNAS
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </main>

    <!-- Modal Custom Order -->
    <div id="custom-order-modal" class="fixed inset-0 bg-gray-900/50 backdrop-blur-sm z-50 hidden flex items-center justify-center">
        <div class="bg-white rounded-3xl w-full max-w-sm shadow-2xl p-6">
            <h2 class="text-xl font-bold text-gray-800 mb-4">Item Transaksi Khusus</h2>
            <div class="space-y-4">
                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase mb-2">Nama Barang / Jasa</label>
                    <input type="text" id="custom_nama" placeholder="Contoh: Print Ukuran A3+" class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:outline-none focus:border-orange-500">
                </div>
                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase mb-2">Harga Satuan (Rp)</label>
                    <input type="number" id="custom_harga" placeholder="0" class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-xl focus:outline-none focus:border-blue-500 font-bold text-blue-600">
                </div>
                <div class="flex gap-3 mt-6">
                    <button onclick="document.getElementById('custom-order-modal').classList.add('hidden')" class="flex-1 py-3 bg-gray-100 text-gray-700 rounded-xl font-bold transition">Batal</button>
                    <button onclick="processCustomItem()" class="flex-1 py-3 text-white rounded-xl font-bold hover:opacity-90 transition" style="background: linear-gradient(135deg, #c2410c, #ea580c)" id="btn_process_custom">Tambahkan</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        let carts = JSON.parse(localStorage.getItem('kasir_carts')) || {
            'Pelanggan 1': [],
            'Pelanggan 2': []
        };
        let activeCart = localStorage.getItem('kasir_active_cart') || 'Pelanggan 1';

        function saveCarts() {
            localStorage.setItem('kasir_carts', JSON.stringify(carts));
            localStorage.setItem('kasir_active_cart', activeCart);
        }

        function switchTab(tabName) {
            activeCart = tabName;
            document.getElementById('active_tab').value = tabName;
            saveCarts();
            
            const tab1 = document.getElementById('tab-1');
            const tab2 = document.getElementById('tab-2');
            
            if (tabName === 'Pelanggan 1') {
                tab1.className = 'px-3 py-1.5 text-sm font-bold rounded-lg shadow-sm bg-white text-orange-600 transition';
                tab2.className = 'px-3 py-1.5 text-sm font-bold rounded-lg text-gray-500 hover:text-gray-700 transition';
            } else {
                tab2.className = 'px-3 py-1.5 text-sm font-bold rounded-lg shadow-sm bg-white text-orange-600 transition';
                tab1.className = 'px-3 py-1.5 text-sm font-bold rounded-lg text-gray-500 hover:text-gray-700 transition';
            }
            
            renderCart();
            document.getElementById('barcode-scan').focus();
        }

        async function processCustomItem() {
            const nama = document.getElementById('custom_nama').value;
            const harga = document.getElementById('custom_harga').value;
            if (!nama || !harga) return alert('Isi nama dan harga!');
            
            const btn = document.getElementById('btn_process_custom');
            btn.innerHTML = 'Memproses...'; btn.disabled = true;
            
            try {
                const fd = new FormData();
                fd.append('nama', nama);
                fd.append('harga', harga);
                const res = await fetch('ajax_add_custom.php', { method: 'POST', body: fd});
                const data = await res.json();
                
                if(data.status === 'success') {
                    addToCart({id: data.id, nama: data.nama, harga_jual: data.harga, satuan: data.satuan});
                    document.getElementById('custom_nama').value = '';
                    document.getElementById('custom_harga').value = '';
                    document.getElementById('custom-order-modal').classList.add('hidden');
                } else {
                    alert(data.message);
                }
            } catch(e) { alert('Error: ' + e); }
            
            btn.innerHTML = 'Tambahkan'; btn.disabled = false;
        }

        document.addEventListener('DOMContentLoaded', () => {
            const resumeItems = <?php echo $resume_items_json; ?>;
            if (resumeItems) {
                carts['Pelanggan 1'] = resumeItems;
                switchTab('Pelanggan 1');
                
                const prevBayar = <?php echo $resume_bayar; ?>;
                if (prevBayar > 0) {
                    document.getElementById('input-bayar').value = prevBayar;
                }
            } else {
                switchTab(activeCart);
            }
        });

        function clearCart() {
            if (confirm('Yakin ingin membatalkan/menghapus seluruh barang di keranjang ini?')) {
                carts[activeCart] = [];
                saveCarts();
                renderCart();
            }
        }

        function addToCart(product) {
            const cart = carts[activeCart];
            const existing = cart.find(item => item.id == product.id);
            if (existing) {
                existing.qty++;
            } else {
                cart.push({
                    id: product.id,
                    name: product.nama || product.name,
                    price: parseFloat(product.harga_jual),
                    qty: 1,
                    satuan: product.satuan
                });
            }
            saveCarts();
            renderCart();
        }

        function removeFromCart(id) {
            carts[activeCart] = carts[activeCart].filter(item => item.id != id);
            saveCarts();
            renderCart();
        }

        function updateQty(id, change) {
            const item = carts[activeCart].find(item => item.id == id);
            if (item) {
                item.qty += change;
                if (item.qty <= 0) {
                    removeFromCart(id);
                    return;
                }
            }
            saveCarts();
            renderCart();
        }

        function setQty(id, value) {
            const qty = parseInt(value);
            if (isNaN(qty) || qty <= 0) {
                if (qty === 0) {
                    removeFromCart(id);
                    return;
                } else {
                    renderCart();
                    return;
                }
            }
            const item = carts[activeCart].find(item => item.id == id);
            if (item) {
                item.qty = qty;
            }
            saveCarts();
            renderCart();
        }

        function renderCart() {
            const cart = carts[activeCart];
            const container = document.getElementById('cart-items');
            const emptyMsg = document.getElementById('empty-cart-msg');
            
            if (cart.length === 0) {
                container.innerHTML = '';
                if (emptyMsg) emptyMsg.classList.remove('hidden');
                updateTotals(0);
                return;
            }

            if (emptyMsg) emptyMsg.classList.add('hidden');
            
            container.innerHTML = cart.map(item => `
                <div class="flex items-center gap-4 bg-gray-50 dark:bg-slate-700/50 p-4 rounded-2xl group border border-transparent hover:border-orange-100 dark:hover:border-orange-900/30 transition shadow-sm">
                    <div class="flex-1">
                        <h4 class="font-bold text-gray-800 dark:text-gray-100 text-sm">${item.name}</h4>
                        <p class="text-xs text-orange-600 dark:text-orange-400 font-semibold">Rp ${item.price.toLocaleString('id-ID')}</p>
                    </div>
                    <div class="flex items-center bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-gray-100 dark:border-slate-700">
                        <button onclick="updateQty(${item.id}, -1)" class="w-8 h-8 flex items-center justify-center text-gray-400 hover:text-red-500 transition font-bold" type="button">-</button>
                        <input type="number" onchange="setQty(${item.id}, this.value)" onkeydown="if(event.key==='Enter') this.blur()" class="w-12 text-center font-bold text-xs bg-transparent dark:text-gray-200 border-none focus:ring-0 p-0 m-0 [-moz-appearance:_textfield] [&::-webkit-outer-spin-button]:m-0 [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:m-0 [&::-webkit-inner-spin-button]:appearance-none" value="${item.qty}" min="1">
                        <button onclick="updateQty(${item.id}, 1)" class="w-8 h-8 flex items-center justify-center text-gray-400 hover:text-orange-500 transition font-bold" type="button">+</button>
                    </div>
                    <button onclick="removeFromCart(${item.id})" class="text-gray-300 hover:text-red-500 transition-all hover:scale-110 p-2" title="Hapus Item" type="button">
                        <i class="fas fa-trash-alt text-lg"></i>
                    </button>
                </div>
            `).join('');

            const total = cart.reduce((sum, item) => sum + (item.price * item.qty), 0);
            updateTotals(total);
        }

        function updateTotals(total) {
            const cart = carts[activeCart];
            document.getElementById('subtotal').innerText = 'Rp ' + total.toLocaleString('id-ID');
            document.getElementById('grand-total').innerText = 'Rp ' + total.toLocaleString('id-ID');
            document.getElementById('cart_data').value = JSON.stringify(cart);
            document.getElementById('hidden_total').value = total;
            
            calculateKembalian();
        }

        function calculateKembalian() {
            const total = parseFloat(document.getElementById('hidden_total').value) || 0;
            const bayar = parseFloat(document.getElementById('input-bayar').value) || 0;
            const kembalian = bayar - total;
            
            const kembalianEl = document.getElementById('kembalian');
            kembalianEl.innerText = 'Rp ' + (kembalian < 0 ? 0 : kembalian).toLocaleString('id-ID');
            
            const btnCheckout = document.getElementById('btn-checkout');
            const btnPending = document.getElementById('btn-pending');

            if (total > 0) {
                btnPending.disabled = false;
                btnPending.classList.remove('opacity-50');
                if (bayar < total) {
                    btnCheckout.disabled = true;
                    btnCheckout.classList.add('opacity-50');
                } else {
                    btnCheckout.disabled = false;
                    btnCheckout.classList.remove('opacity-50');
                }
            } else {
                btnPending.disabled = true;
                btnPending.classList.add('opacity-50');
                btnCheckout.disabled = true;
                btnCheckout.classList.add('opacity-50');
            }
        }

        document.getElementById('input-bayar').addEventListener('input', calculateKembalian);

        // Live Search
        document.getElementById('product-search').addEventListener('input', function(e) {
            renderProductGrid(allProductsData);
        });

        // Barcode Scanning
        let allProductsData = <?php echo json_encode($all_produk); ?>;

        function renderProductGrid(products) {
            const grid = document.getElementById('product-grid');
            const searchVal = document.getElementById('product-search').value.toLowerCase();
            
            if (products.length === 0) {
                grid.innerHTML = '<div class="col-span-full py-20 text-center text-gray-400"><p>Belum ada produk.</p></div>';
                return;
            }

            let html = '';
            products.forEach(p => {
                const isHidden = !p.nama.toLowerCase().includes(searchVal) && !(p.barcode || '').toLowerCase().includes(searchVal);
                const showStok = p.kategori === 'Produk';
                const stokClass = p.stok <= 5 ? 'text-red-500 font-bold' : 'text-gray-400 dark:text-gray-500';
                const katClass = p.kategori === 'Produk' ? 'bg-orange-50 dark:bg-orange-900/30 text-orange-600 dark:text-orange-400' : 'bg-purple-50 dark:bg-purple-900/30 text-purple-600 dark:text-purple-400';
                const formattedHarga = 'Rp ' + parseInt(p.harga_jual).toLocaleString('id-ID');

                html += `
                <button onclick='addToCart(${JSON.stringify(p)})'
                        data-nama="${p.nama.toLowerCase()}"
                        data-barcode="${(p.barcode || '').toLowerCase()}"
                        class="product-card bg-white dark:bg-slate-800 p-5 rounded-3xl border border-transparent dark:border-slate-700 hover:border-orange-500 dark:hover:border-orange-500 hover:shadow-xl hover:shadow-orange-100 dark:hover:shadow-orange-900/20 transition text-left group ${isHidden ? 'hidden' : ''}">
                    <div class="flex justify-between items-start mb-4">
                        <span class="px-2 py-1 rounded-lg text-[10px] font-bold uppercase ${katClass}">
                            ${p.kategori}
                        </span>
                        ${showStok ? `<span class="text-xs ${stokClass}">Stok: ${p.stok}</span>` : ''}
                    </div>
                    <h3 class="font-bold text-gray-800 dark:text-gray-100 group-hover:text-orange-600 dark:group-hover:text-orange-400 transition line-clamp-2">${p.nama}</h3>
                    <p class="text-orange-600 dark:text-orange-400 font-bold text-lg mt-2">${formattedHarga}</p>
                    <div class="mt-4 flex items-center gap-2 text-[10px] text-gray-400 dark:text-gray-500">
                        <i class="fas fa-tag"></i> <span>${p.satuan}</span>
                    </div>
                </button>`;
            });
            grid.innerHTML = html;
        }

        async function syncProducts() {
            try {
                const response = await fetch('ajax_get_products.php');
                const data = await response.json();
                if (data.status === 'success') {
                    allProductsData = data.products;
                    renderProductGrid(allProductsData);
                }
            } catch (err) {
                console.error("Sync error:", err);
            }
        }

        // Initial render
        renderProductGrid(allProductsData);
        // Sync every 10 seconds
        setInterval(syncProducts, 10000);

        const barcodeInput = document.getElementById('barcode-scan');

        barcodeInput.focus();

        barcodeInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                const code = this.value.trim();
                if (code) {
                    const product = allProductsData.find(p => p.barcode === code);
                    if (product) {
                        addToCart(product);
                        this.value = '';
                    } else {
                        // Optional: alert or indicator for not found
                        this.select();
                        console.log("Barcode tidak ditemukan: " + code);
                    }
                }
            }
        });

        // Refocus barcode input when any modal/window clicked (to ensure scanning is always ready)
        document.addEventListener('click', function(e) {
            if (e.target.tagName !== 'INPUT' && e.target.tagName !== 'SELECT' && e.target.tagName !== 'TEXTAREA') {
                barcodeInput.focus();
            }
        });

        // Clock
        setInterval(() => {
            const now = new Date();
            document.getElementById('live-clock').innerText = now.toLocaleTimeString('id-ID');
        }, 1000);
    </script>
</body>
</html>

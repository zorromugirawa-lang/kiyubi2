<?php
$current_page = basename($_SERVER['PHP_SELF']);
?>
<div class="w-72 text-white flex flex-col h-screen shrink-0 relative z-10 hidden md:flex" style="background: linear-gradient(180deg, #7c2d12 0%, #c2410c 40%, #ea580c 100%)">
    <div class="px-8 py-10 border-b border-white/20">
        <div class="flex items-center gap-3">
            <div class="w-12 h-12 bg-white rounded-2xl flex items-center justify-center text-3xl text-[#c2410c] shadow-lg shadow-orange-500/30">🖨️</div>
            <div>
                <h1 class="text-3xl font-bold tracking-tight">Kiyubi Digiprint</h1>
                <p class="text-xs text-orange-200 mt-1 uppercase tracking-wider font-semibold">Store Panel</p>
            </div>
        </div>
    </div>

    <div class="flex-1 p-6 space-y-3 overflow-y-auto custom-scrollbar">
        <a href="dashboard.php" class="block px-5 py-4 rounded-2xl flex items-center gap-4 transition-all <?php echo $current_page == 'dashboard.php' ? 'bg-white text-orange-700 shadow-md font-bold' : 'hover:bg-white/10 text-orange-100 hover:text-white font-medium'; ?>">
            <i class="fas fa-home text-xl w-6 text-center"></i>
            <span>Dashboard</span>
        </a>

        <a href="kasir.php" class="block px-5 py-4 rounded-2xl flex items-center gap-4 transition-all <?php echo $current_page == 'kasir.php' ? 'bg-white text-orange-700 shadow-md font-bold' : 'hover:bg-white/10 text-orange-100 hover:text-white font-medium'; ?>">
            <i class="fas fa-cash-register text-xl w-6 text-center"></i>
            <span>Kasir / POS</span>
        </a>

        <a href="pesan.php" class="block px-5 py-4 rounded-2xl flex items-center gap-4 transition-all <?php echo $current_page == 'pesan.php' ? 'bg-white text-orange-700 shadow-md font-bold' : 'hover:bg-white/10 text-orange-100 hover:text-white font-medium'; ?>">
            <i class="fas fa-clipboard-list text-xl w-6 text-center"></i>
            <span>Buat Pesanan</span>
        </a>

        <a href="order.php" class="block px-5 py-4 rounded-2xl flex items-center gap-4 transition-all <?php echo $current_page == 'order.php' ? 'bg-white text-orange-700 shadow-md font-bold' : 'hover:bg-white/10 text-orange-100 hover:text-white font-medium'; ?>">
            <i class="fas fa-list-alt text-xl w-6 text-center"></i>
            <span>Daftar Order</span>
        </a>

        <a href="produk.php" class="block px-5 py-4 rounded-2xl flex items-center gap-4 transition-all <?php echo $current_page == 'produk.php' ? 'bg-white text-orange-700 shadow-md font-bold' : 'hover:bg-white/10 text-orange-100 hover:text-white font-medium'; ?>">
            <i class="fas fa-boxes text-xl w-6 text-center"></i>
            <span>Stok & Jasa</span>
        </a>

        <a href="laporan_karyawan.php" class="block px-5 py-4 rounded-2xl flex items-center gap-4 transition-all <?php echo $current_page == 'laporan_karyawan.php' ? 'bg-white text-orange-700 shadow-md font-bold' : 'hover:bg-white/10 text-orange-100 hover:text-white font-medium'; ?>">
            <i class="fas fa-chart-line text-xl w-6 text-center"></i>
            <span>Kinerja Kasir</span>
        </a>

        <a href="bon_karyawan.php" class="block px-5 py-4 rounded-2xl flex items-center gap-4 transition-all <?php echo $current_page == 'bon_karyawan.php' ? 'bg-white text-orange-700 shadow-md font-bold' : 'hover:bg-white/10 text-orange-100 hover:text-white font-medium'; ?>">
            <i class="fas fa-hand-holding-usd text-xl w-6 text-center"></i>
            <span>Pinjaman / Bon</span>
        </a>
    </div>

    <div class="p-6 border-t border-white/20 bg-black/20">
        <div class="flex items-center justify-between gap-3">
            <a href="profile.php" class="flex items-center gap-3 group min-w-0 flex-1" title="Lihat Profil">
                <div class="w-9 h-9 rounded-xl bg-white/20 flex items-center justify-center font-black text-white group-hover:bg-white/30 transition shrink-0 text-sm">
                    <?php echo strtoupper(substr(isset($_SESSION['nama']) ? $_SESSION['nama'] : 'U', 0, 1)); ?>
                </div>
                <div class="min-w-0">
                    <div class="font-semibold truncate group-hover:text-orange-200 transition text-sm"><?php echo isset($_SESSION['nama']) ? htmlspecialchars($_SESSION['nama']) : 'User'; ?></div>
                    <div class="text-xs text-orange-200"><?php echo isset($_SESSION['kode']) ? htmlspecialchars($_SESSION['kode']) : '-'; ?> • <?php echo isset($_SESSION['role']) ? ucfirst($_SESSION['role']) : '-'; ?></div>
                </div>
            </a>
            <div class="flex gap-1.5 shrink-0">
                <button onclick="toggleTheme()" class="text-amber-300 hover:text-amber-400 bg-black/10 p-2.5 rounded-xl transition" title="Ganti Tema" type="button">
                    <i id="theme-icon" class="fas fa-moon"></i>
                </button>
                <button onclick="showLogoutModal()" class="text-red-300 hover:text-red-400 bg-red-400/10 p-2.5 rounded-xl transition" title="Keluar / Logout" type="button">
                    <i class="fas fa-sign-out-alt"></i>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
function toggleTheme() {
    if (localStorage.theme === 'dark') {
        localStorage.theme = 'light';
        document.documentElement.classList.remove('dark');
        document.getElementById('theme-icon').className = 'fas fa-moon';
    } else {
        localStorage.theme = 'dark';
        document.documentElement.classList.add('dark');
        document.getElementById('theme-icon').className = 'fas fa-sun';
    }
}
document.addEventListener('DOMContentLoaded', () => {
    if (document.documentElement.classList.contains('dark')) {
        document.getElementById('theme-icon').className = 'fas fa-sun';
    }
});

function showLogoutModal() {
    document.getElementById('logout-modal').classList.remove('hidden');
}

function closeLogoutModal() {
    document.getElementById('logout-modal').classList.add('hidden');
}

function processLogout() {
    window.location.href = 'logout.php';
}
</script>

<!-- Modal Logout Confirmation -->
<div id="logout-modal" class="fixed inset-0 bg-gray-900/50 backdrop-blur-sm z-[100] hidden flex items-center justify-center p-4">
    <div class="bg-white dark:bg-slate-800 rounded-3xl w-full max-w-sm shadow-2xl p-8 transform transition-all text-center border dark:border-slate-700">
        <div class="w-20 h-20 bg-red-50 dark:bg-red-900/30 text-red-500 rounded-full flex items-center justify-center mx-auto mb-6 text-4xl">
            <i class="fas fa-sign-out-alt"></i>
        </div>
        <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100 mb-2">Yakin Ingin Keluar?</h2>
        <p class="text-gray-500 dark:text-gray-400 mb-8 px-4 text-sm">Anda harus login kembali untuk mengakses data penjualan dan stok.</p>
        
        <div class="flex gap-3">
            <button onclick="closeLogoutModal()" class="flex-1 px-6 py-3 bg-gray-100 dark:bg-slate-700 text-gray-700 dark:text-gray-200 rounded-xl font-bold hover:bg-gray-200 dark:hover:bg-slate-600 transition">Batal</button>
            <button onclick="processLogout()" class="flex-1 px-6 py-3 bg-red-600 text-white rounded-xl font-bold hover:bg-red-700 shadow-lg shadow-red-200 transition">Ya, Keluar</button>
        </div>
    </div>
</div>

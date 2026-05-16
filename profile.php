<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}
require_once 'config.php';

$message = '';
$error   = '';

// Ambil data user saat ini
$stmt = $pdo->prepare("SELECT * FROM karyawan WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

// Handle Update Profil
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $nama    = trim($_POST['nama_lengkap']);
    $kode    = strtoupper(trim($_POST['kode_karyawan']));
    $username = trim($_POST['username']);

    if (empty($nama) || empty($kode) || empty($username)) {
        $error = "Semua kolom wajib diisi!";
    } else {
        try {
            $upd = $pdo->prepare("UPDATE karyawan SET nama_lengkap=?, kode_karyawan=?, username=? WHERE id=?");
            $upd->execute([$nama, $kode, $username, $_SESSION['user_id']]);
            $_SESSION['nama'] = $nama;
            $_SESSION['kode'] = $kode;
            $message = "Profil berhasil diperbarui!";
            // Refresh user data
            $stmt->execute([$_SESSION['user_id']]);
            $user = $stmt->fetch();
        } catch (PDOException $e) {
            $error = "Username atau Kode sudah digunakan!";
        }
    }
}

// Handle Ganti Password
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_password'])) {
    $old_pass  = $_POST['old_password'];
    $new_pass  = $_POST['new_password'];
    $conf_pass = $_POST['confirm_password'];

    if (!password_verify($old_pass, $user['password'])) {
        $error = "Password lama tidak sesuai!";
    } elseif (strlen($new_pass) < 6) {
        $error = "Password baru minimal 6 karakter!";
    } elseif ($new_pass !== $conf_pass) {
        $error = "Konfirmasi password tidak cocok!";
    } else {
        $hashed = password_hash($new_pass, PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE karyawan SET password=? WHERE id=?")->execute([$hashed, $_SESSION['user_id']]);
        $message = "Password berhasil diubah!";
    }
}

// Statistik ringkas user
$total_transaksi = $pdo->prepare("SELECT COUNT(*) FROM pesanan WHERE karyawan_id = ?");
$total_transaksi->execute([$_SESSION['user_id']]);
$count_transaksi = $total_transaksi->fetchColumn();

$total_pendapatan = $pdo->prepare("SELECT COALESCE(SUM(total),0) FROM pesanan WHERE karyawan_id = ? AND status = 'Selesai'");
$total_pendapatan->execute([$_SESSION['user_id']]);
$sum_pendapatan = $total_pendapatan->fetchColumn();

$bergabung = 'N/A';
try {
    $cols = array_column($pdo->query('SHOW COLUMNS FROM karyawan')->fetchAll(), 'Field');
    if (in_array('created_at', $cols)) {
        $bergabung = date('d M Y', strtotime($user['created_at'] ?? 'now'));
    }
} catch(Exception $e) {}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <title>Kiyubi Digiprint - Profil Saya</title>
    <?php include 'includes/head.php'; ?>
    <style>
        .avatar-ring {
            background: linear-gradient(135deg, #c2410c, #ea580c);
        }
        .tab-btn.active {
            background: linear-gradient(135deg, #c2410c, #ea580c);
            color: white;
            box-shadow: 0 4px 15px rgba(194,65,12,0.3);
        }
    </style>
</head>
<body class="bg-gray-50 dark:bg-slate-900 flex h-screen overflow-hidden transition-colors duration-200">
    <?php include 'includes/sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-white dark:bg-slate-800 border-b border-gray-200 dark:border-slate-700 px-8 py-4 flex items-center gap-4">
            <div class="avatar-ring w-12 h-12 rounded-2xl flex items-center justify-center text-white text-xl font-black shrink-0">
                <?php echo strtoupper(substr($user['nama_lengkap'], 0, 1)); ?>
            </div>
            <div>
                <h1 class="text-xl font-black text-gray-800 dark:text-gray-100"><?php echo htmlspecialchars($user['nama_lengkap']); ?></h1>
                <p class="text-xs text-gray-400 dark:text-gray-500">
                    <?php echo htmlspecialchars($user['kode_karyawan']); ?> •
                    <span class="<?php echo $user['role'] === 'admin' ? 'text-orange-600' : 'text-emerald-600'; ?> font-bold uppercase">
                        <?php echo htmlspecialchars($user['role']); ?>
                    </span>
                </p>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-8 custom-scrollbar">

            <!-- Notifikasi -->
            <?php if ($message): ?>
            <div class="bg-emerald-50 dark:bg-emerald-900/30 border border-emerald-200 dark:border-emerald-700 text-emerald-700 dark:text-emerald-400 px-6 py-4 rounded-2xl mb-6 flex items-center gap-3 font-medium">
                <i class="fas fa-check-circle text-xl"></i> <?php echo $message; ?>
            </div>
            <?php endif; ?>
            <?php if ($error): ?>
            <div class="bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-700 text-red-600 dark:text-red-400 px-6 py-4 rounded-2xl mb-6 flex items-center gap-3 font-medium">
                <i class="fas fa-exclamation-circle text-xl"></i> <?php echo $error; ?>
            </div>
            <?php endif; ?>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

                <!-- === KOLOM KIRI: Kartu Profil === -->
                <div class="lg:col-span-1 space-y-5">

                    <!-- Kartu avatar & stats -->
                    <div class="bg-white dark:bg-slate-800 rounded-3xl p-8 shadow-sm border border-gray-100 dark:border-slate-700 text-center">
                        <div class="avatar-ring w-24 h-24 rounded-3xl flex items-center justify-center text-white text-4xl font-black mx-auto mb-4 shadow-lg">
                            <?php echo strtoupper(substr($user['nama_lengkap'], 0, 1)); ?>
                        </div>
                        <h2 class="text-xl font-black text-gray-800 dark:text-gray-100 mb-1"><?php echo htmlspecialchars($user['nama_lengkap']); ?></h2>
                        <p class="text-sm text-gray-400 dark:text-gray-500 mb-1">@<?php echo htmlspecialchars($user['username']); ?></p>
                        <span class="inline-block px-4 py-1.5 rounded-full text-xs font-bold uppercase
                            <?php echo $user['role'] === 'admin' ? 'bg-orange-100 text-orange-700 dark:bg-orange-900/40 dark:text-orange-400' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-400'; ?>">
                            <?php echo $user['role'] === 'admin' ? '👑 Administrator' : '💼 Kasir'; ?>
                        </span>
                    </div>

                    <!-- Statistik ringkas -->
                    <div class="bg-white dark:bg-slate-800 rounded-3xl p-6 shadow-sm border border-gray-100 dark:border-slate-700 space-y-4">
                        <h3 class="font-black text-gray-700 dark:text-gray-200 text-sm uppercase tracking-wide">Ringkasan Aktivitas</h3>

                        <div class="flex items-center justify-between py-3 border-b border-gray-50 dark:border-slate-700">
                            <div class="flex items-center gap-3">
                                <div class="w-9 h-9 bg-orange-50 dark:bg-orange-900/30 text-orange-500 rounded-xl flex items-center justify-center">
                                    <i class="fas fa-receipt text-sm"></i>
                                </div>
                                <span class="text-sm text-gray-600 dark:text-gray-300 font-medium">Total Transaksi</span>
                            </div>
                            <span class="font-black text-gray-800 dark:text-gray-100 text-lg"><?php echo $count_transaksi; ?></span>
                        </div>

                        <div class="flex items-center justify-between py-3">
                            <div class="flex items-center gap-3">
                                <div class="w-9 h-9 bg-emerald-50 dark:bg-emerald-900/30 text-emerald-500 rounded-xl flex items-center justify-center">
                                    <i class="fas fa-wallet text-sm"></i>
                                </div>
                                <span class="text-sm text-gray-600 dark:text-gray-300 font-medium">Total Pendapatan</span>
                            </div>
                            <span class="font-black text-emerald-600 dark:text-emerald-400 text-sm">Rp <?php echo number_format($sum_pendapatan, 0, ',', '.'); ?></span>
                        </div>
                    </div>

                    <!-- Info akun -->
                    <div class="bg-white dark:bg-slate-800 rounded-3xl p-6 shadow-sm border border-gray-100 dark:border-slate-700">
                        <h3 class="font-black text-gray-700 dark:text-gray-200 text-sm uppercase tracking-wide mb-4">Info Akun</h3>
                        <div class="space-y-3 text-sm">
                            <div class="flex items-center gap-3 text-gray-500 dark:text-gray-400">
                                <i class="fas fa-id-badge w-4 text-center text-gray-400"></i>
                                <span>Kode: <strong class="text-gray-700 dark:text-gray-200"><?php echo htmlspecialchars($user['kode_karyawan']); ?></strong></span>
                            </div>
                            <div class="flex items-center gap-3 text-gray-500 dark:text-gray-400">
                                <i class="fas fa-user w-4 text-center text-gray-400"></i>
                                <span>Username: <strong class="text-gray-700 dark:text-gray-200"><?php echo htmlspecialchars($user['username']); ?></strong></span>
                            </div>
                            <div class="flex items-center gap-3 text-gray-500 dark:text-gray-400">
                                <i class="fas fa-calendar w-4 text-center text-gray-400"></i>
                                <span>Bergabung: <strong class="text-gray-700 dark:text-gray-200"><?php echo $bergabung; ?></strong></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- === KOLOM KANAN: Form Edit === -->
                <div class="lg:col-span-2 space-y-5">

                    <!-- Tab switcher -->
                    <div class="flex bg-gray-100 dark:bg-slate-700 p-1.5 rounded-2xl gap-1">
                        <button onclick="switchTab('info')" id="tab-info" class="tab-btn active flex-1 py-3 rounded-xl font-bold text-sm transition">
                            <i class="fas fa-user-edit mr-2"></i>Edit Profil
                        </button>
                        <button onclick="switchTab('password')" id="tab-password" class="tab-btn flex-1 py-3 rounded-xl font-bold text-sm text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200 transition">
                            <i class="fas fa-lock mr-2"></i>Ganti Password
                        </button>
                    </div>

                    <!-- Form Edit Profil -->
                    <div id="panel-info" class="bg-white dark:bg-slate-800 rounded-3xl p-8 shadow-sm border border-gray-100 dark:border-slate-700">
                        <h3 class="font-black text-gray-800 dark:text-gray-100 text-lg mb-6 flex items-center gap-2">
                            <i class="fas fa-user-circle text-orange-500"></i> Informasi Profil
                        </h3>
                        <form method="POST">
                            <input type="hidden" name="update_profile" value="1">
                            <div class="space-y-5">
                                <div>
                                    <label class="block text-xs font-bold text-gray-400 dark:text-gray-500 uppercase mb-2 tracking-wide">Nama Lengkap</label>
                                    <input type="text" name="nama_lengkap" value="<?php echo htmlspecialchars($user['nama_lengkap']); ?>" required
                                           class="w-full px-5 py-4 bg-gray-50 dark:bg-slate-700 border-2 border-gray-100 dark:border-slate-600 rounded-2xl font-bold text-gray-800 dark:text-gray-100 focus:outline-none focus:border-orange-400 transition">
                                </div>
                                <div class="grid grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-xs font-bold text-gray-400 dark:text-gray-500 uppercase mb-2 tracking-wide">Kode Karyawan</label>
                                        <input type="text" name="kode_karyawan" value="<?php echo htmlspecialchars($user['kode_karyawan']); ?>" required
                                               class="w-full px-5 py-4 bg-gray-50 dark:bg-slate-700 border-2 border-gray-100 dark:border-slate-600 rounded-2xl font-bold text-gray-800 dark:text-gray-100 focus:outline-none focus:border-blue-400 transition uppercase">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-gray-400 dark:text-gray-500 uppercase mb-2 tracking-wide">Username</label>
                                        <input type="text" name="username" value="<?php echo htmlspecialchars($user['username']); ?>" required
                                               class="w-full px-5 py-4 bg-gray-50 dark:bg-slate-700 border-2 border-gray-100 dark:border-slate-600 rounded-2xl font-bold text-gray-800 dark:text-gray-100 focus:outline-none focus:border-orange-400 transition">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-400 dark:text-gray-500 uppercase mb-2 tracking-wide">Role</label>
                                    <div class="w-full px-5 py-4 bg-gray-100 dark:bg-slate-600 border-2 border-gray-100 dark:border-slate-600 rounded-2xl font-bold text-gray-400 dark:text-gray-500 cursor-not-allowed">
                                        <?php echo $user['role'] === 'admin' ? '👑 Administrator' : '💼 Kasir'; ?>
                                        <span class="text-xs ml-2 font-normal">(tidak dapat diubah)</span>
                                    </div>
                                </div>
                            </div>
                            <button type="submit" class="mt-8 w-full py-4 text-white rounded-2xl font-black hover:opacity-90 shadow-lg shadow-orange-200 dark:shadow-none transition flex items-center justify-center gap-2" style="background: linear-gradient(135deg, #c2410c, #ea580c)">
                                <i class="fas fa-save"></i> Simpan Perubahan
                            </button>
                        </form>
                    </div>

                    <!-- Form Ganti Password -->
                    <div id="panel-password" class="hidden bg-white dark:bg-slate-800 rounded-3xl p-8 shadow-sm border border-gray-100 dark:border-slate-700">
                        <h3 class="font-black text-gray-800 dark:text-gray-100 text-lg mb-6 flex items-center gap-2">
                            <i class="fas fa-lock text-purple-500"></i> Ganti Password
                        </h3>
                        <form method="POST">
                            <input type="hidden" name="update_password" value="1">
                            <div class="space-y-5">
                                <div>
                                    <label class="block text-xs font-bold text-gray-400 dark:text-gray-500 uppercase mb-2 tracking-wide">Password Lama</label>
                                    <div class="relative">
                                        <input type="password" name="old_password" id="old_pass" required placeholder="••••••••"
                                               class="w-full px-5 py-4 pr-14 bg-gray-50 dark:bg-slate-700 border-2 border-gray-100 dark:border-slate-600 rounded-2xl font-bold text-gray-800 dark:text-gray-100 focus:outline-none focus:border-purple-400 transition">
                                        <button type="button" onclick="togglePass('old_pass', this)" class="absolute right-4 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 transition">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-400 dark:text-gray-500 uppercase mb-2 tracking-wide">Password Baru (min. 6 karakter)</label>
                                    <div class="relative">
                                        <input type="password" name="new_password" id="new_pass" required placeholder="••••••••"
                                               class="w-full px-5 py-4 pr-14 bg-gray-50 dark:bg-slate-700 border-2 border-gray-100 dark:border-slate-600 rounded-2xl font-bold text-gray-800 dark:text-gray-100 focus:outline-none focus:border-purple-400 transition">
                                        <button type="button" onclick="togglePass('new_pass', this)" class="absolute right-4 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 transition">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-400 dark:text-gray-500 uppercase mb-2 tracking-wide">Konfirmasi Password Baru</label>
                                    <div class="relative">
                                        <input type="password" name="confirm_password" id="conf_pass" required placeholder="••••••••"
                                               class="w-full px-5 py-4 pr-14 bg-gray-50 dark:bg-slate-700 border-2 border-gray-100 dark:border-slate-600 rounded-2xl font-bold text-gray-800 dark:text-gray-100 focus:outline-none focus:border-purple-400 transition">
                                        <button type="button" onclick="togglePass('conf_pass', this)" class="absolute right-4 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 transition">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <button type="submit" class="mt-8 w-full py-4 bg-purple-600 text-white rounded-2xl font-black hover:bg-purple-700 shadow-lg shadow-purple-200 dark:shadow-none transition flex items-center justify-center gap-2">
                                <i class="fas fa-key"></i> Ubah Password
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
    function switchTab(tab) {
        const panels = ['info', 'password'];
        panels.forEach(p => {
            document.getElementById('panel-' + p).classList.add('hidden');
            document.getElementById('tab-' + p).classList.remove('active');
            document.getElementById('tab-' + p).classList.add('text-gray-500', 'dark:text-gray-400');
        });
        document.getElementById('panel-' + tab).classList.remove('hidden');
        document.getElementById('tab-' + tab).classList.add('active');
        document.getElementById('tab-' + tab).classList.remove('text-gray-500', 'dark:text-gray-400');
    }

    function togglePass(inputId, btn) {
        const input = document.getElementById(inputId);
        const isPass = input.type === 'password';
        input.type = isPass ? 'text' : 'password';
        btn.innerHTML = isPass ? '<i class="fas fa-eye-slash"></i>' : '<i class="fas fa-eye"></i>';
    }

    // Auto-switch ke tab password jika ada error ganti password
    <?php if ($error && isset($_POST['update_password'])): ?>
    switchTab('password');
    <?php endif; ?>
    </script>
</body>
</html>

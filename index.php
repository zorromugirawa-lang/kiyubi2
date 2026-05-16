<?php
session_start();
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kiyubi Digiprint - Login</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        @keyframes slideInDown {
            from { opacity: 0; transform: translateY(-20px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        @keyframes fadeOut {
            from { opacity: 1; }
            to   { opacity: 0; }
        }
        .toast-enter { animation: slideInDown 0.4s ease forwards; }
        .toast-exit  { animation: fadeOut 0.4s ease forwards; }
    </style>
</head>
<body style="background: linear-gradient(135deg, #7c2d12 0%, #9a3412 25%, #c2410c 60%, #ea580c 85%, #fb923c 100%)" class="min-h-screen flex items-center justify-center">

<?php if (isset($_GET['registered']) && $_GET['registered'] == '1'): ?>
    <!-- Toast Notifikasi Berhasil -->
    <div id="toast-success" class="toast-enter fixed top-6 left-1/2 -translate-x-1/2 z-50 flex items-center gap-4 bg-white border border-emerald-200 text-emerald-700 rounded-2xl shadow-2xl px-6 py-4 max-w-sm w-full">
        <div class="w-10 h-10 bg-emerald-100 rounded-full flex items-center justify-center shrink-0">
            <i class="fas fa-check text-emerald-600 text-lg"></i>
        </div>
        <div>
            <p class="font-bold text-sm">Akun Berhasil Dibuat! 🎉</p>
            <p class="text-xs text-emerald-500 mt-0.5">Silakan login menggunakan akun baru Anda.</p>
        </div>
        <button onclick="dismissToast()" class="ml-auto text-gray-300 hover:text-gray-500 transition">
            <i class="fas fa-times"></i>
        </button>
    </div>
    <script>
        function dismissToast() {
            const t = document.getElementById('toast-success');
            t.classList.remove('toast-enter');
            t.classList.add('toast-exit');
            setTimeout(() => t.remove(), 400);
        }
        // Auto-dismiss setelah 5 detik
        setTimeout(dismissToast, 5000);
    </script>
<?php endif; ?>

    <div class="bg-white rounded-3xl shadow-2xl w-full max-w-md overflow-hidden">
        <div style="background: linear-gradient(135deg, #7c2d12, #c2410c, #ea580c)" class="text-white p-8 text-center">
            <div class="mx-auto w-20 h-20 bg-white text-[#c2410c] rounded-3xl flex items-center justify-center text-5xl mb-4">🖨️</div>
            <h1 class="text-3xl font-bold">Kiyubi Digiprint</h1>
            <p class="text-orange-200">Digital Printing & Desain Grafis</p>
        </div>

        <div class="flex">
            <button onclick="switchTab(0)" id="tab0" 
                    class="flex-1 py-5 font-semibold border-b-4 border-[#c2410c] text-[#c2410c]">Masuk</button>
            <button onclick="switchTab(1)" id="tab1" 
                    class="flex-1 py-5 font-semibold text-gray-500">Buat Akun Karyawan</button>
        </div>

        <!-- Form Login -->
        <div id="login-form" class="p-8">
            <form action="login.php" method="POST">
                <div class="space-y-6">
                    <div>
                        <label class="text-sm font-medium text-gray-600 mb-2 block">Username</label>
                        <input type="text" name="username" value="admin" required 
                               class="w-full px-6 py-4 border border-gray-300 rounded-2xl focus:outline-none focus:border-orange-500 text-lg">
                    </div>
                    <div>
                        <label class="text-sm font-medium text-gray-600 mb-2 block">Password</label>
                        <input type="password" name="password" required 
                               class="w-full px-6 py-4 border border-gray-300 rounded-2xl focus:outline-none focus:border-orange-500 text-lg">
                    </div>
                    <button type="submit" class="w-full text-white py-4 rounded-3xl font-semibold text-xl transition" style="background: linear-gradient(135deg, #c2410c, #ea580c); hover:opacity-90">
                        MASUK
                    </button>
                </div>
            </form>
        </div>

        <!-- Form Register -->
        <div id="register-form" class="p-8 hidden">
            <form action="register.php" method="POST">
                <div class="space-y-6">
                    <div>
                        <label class="text-sm font-medium text-gray-600 mb-2 block">Nama Lengkap</label>
                        <input type="text" name="nama_lengkap" required class="w-full px-6 py-4 border border-gray-300 rounded-2xl">
                    </div>
                    <div>
                        <label class="text-sm font-medium text-gray-600 mb-2 block">Kode Karyawan</label>
                        <input type="text" name="kode_karyawan" placeholder="KRY001" required 
                               class="w-full px-6 py-4 border border-gray-300 rounded-2xl">
                    </div>
                    <div>
                        <label class="text-sm font-medium text-gray-600 mb-2 block">Username</label>
                        <input type="text" name="username" required class="w-full px-6 py-4 border border-gray-300 rounded-2xl">
                    </div>
                    <div>
                        <label class="text-sm font-medium text-gray-600 mb-2 block">Password</label>
                        <input type="password" name="password" required class="w-full px-6 py-4 border border-gray-300 rounded-2xl">
                    </div>
                    <button type="submit" class="w-full bg-emerald-600 text-white py-4 rounded-3xl font-semibold text-xl hover:bg-emerald-700 transition">
                        BUAT AKUN BARU
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function switchTab(n) {
            document.getElementById('login-form').classList.toggle('hidden', n !== 0);
            document.getElementById('register-form').classList.toggle('hidden', n !== 1);
            document.getElementById('tab0').classList.toggle('border-b-4', n === 0);
            document.getElementById('tab0').classList.toggle('text-[#c2410c]', n === 0);
            document.getElementById('tab1').classList.toggle('border-b-4', n === 1);
            document.getElementById('tab1').classList.toggle('text-[#c2410c]', n === 1);
        }
    </script>
</body>
</html>
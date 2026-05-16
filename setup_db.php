<?php
$host = 'localhost';
$user = 'root';
$pass = '';

try {
    // 1. Konek ke server MySQL bawaan Laragon
    $pdo = new PDO("mysql:host=$host;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 2. Buat database printkantor jika belum ada
    $pdo->exec("CREATE DATABASE IF NOT EXISTS printkantor");
    echo "Database printkantor siap!\n";

    // 3. Gunakan database tsb
    $pdo->exec("USE printkantor");

    // 4. Buat tabel karyawan
    $sql_karyawan = "
    CREATE TABLE IF NOT EXISTS karyawan (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nama_lengkap VARCHAR(100) NOT NULL,
        kode_karyawan VARCHAR(20) NOT NULL,
        username VARCHAR(50) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        role VARCHAR(20) NOT NULL
    )";
    $pdo->exec($sql_karyawan);
    echo "Tabel karyawan siap!\n";

    // 5. Cek apakah user admin sudah ada, jika belum insert
    $stmt = $pdo->prepare("SELECT id FROM karyawan WHERE username = 'admin'");
    $stmt->execute();
    if ($stmt->rowCount() == 0) {
        $hashed_password = password_hash('admin', PASSWORD_DEFAULT);
        $insert = $pdo->prepare("INSERT INTO karyawan (nama_lengkap, kode_karyawan, username, password, role) VALUES (?, ?, ?, ?, ?)");
        $insert->execute(['Administrator', 'K-001', 'admin', $hashed_password, 'admin']);
        echo "Akun admin berhasil dibuat! (Username: admin | Password: admin)\n";
    } else {
        echo "Akun admin sudah ada!\n";
    }

} catch(PDOException $e) {
    die("Error: " . $e->getMessage() . "\n");
}
?>

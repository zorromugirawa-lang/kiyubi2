<?php
require 'config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama       = trim($_POST['nama_lengkap']);
    $kode       = strtoupper(trim($_POST['kode_karyawan']));
    $username   = trim($_POST['username']);
    $password   = $_POST['password'];
    $role       = 'kasir'; // Default role untuk akun baru

    if (empty($nama) || empty($kode) || empty($username) || empty($password)) {
        echo "<script>alert('Semua kolom wajib diisi!'); history.back();</script>";
        exit;
    }

    if (strlen($password) < 6) {
        echo "<script>alert('Password minimal 6 karakter!'); history.back();</script>";
        exit;
    }

    $hashed = password_hash($password, PASSWORD_DEFAULT);

    try {
        $stmt = $pdo->prepare("INSERT INTO karyawan (kode_karyawan, nama_lengkap, username, password, role) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$kode, $nama, $username, $hashed, $role]);
        
        echo "<script>window.location='index.php?registered=1';</script>";
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate') !== false) {
            echo "<script>alert('Kode Karyawan atau Username sudah digunakan! Silakan ganti.'); history.back();</script>";
        } else {
            echo "<script>alert('Gagal membuat akun. Error: " . addslashes($e->getMessage()) . "'); history.back();</script>";
        }
    }
}
?>
<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    exit;
}
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nama = trim($_POST['nama']);
    $harga = floatval($_POST['harga']);
    
    if (empty($nama) || $harga <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Data tidak valid']);
        exit;
    }
    
    try {
        $stmt = $pdo->prepare("INSERT INTO produk (nama, kategori, satuan, harga_jual, stok) VALUES (?, 'Jasa', 'Custom', ?, 0)");
        $stmt->execute([$nama, $harga]);
        $id = $pdo->lastInsertId();
        
        echo json_encode(['status' => 'success', 'id' => $id, 'nama' => $nama, 'harga' => $harga, 'satuan' => 'Custom']);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
}
?>

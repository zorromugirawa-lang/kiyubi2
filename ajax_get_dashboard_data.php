<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}
require_once 'config.php';

try {
    // Quick stats
    $total_produk = $pdo->query("SELECT COUNT(*) FROM produk")->fetchColumn();
    $order_hari_ini = $pdo->query("SELECT COUNT(*) FROM pesanan WHERE DATE(tanggal) = CURDATE()")->fetchColumn();
    $pendapatan_hari_ini = $pdo->query("SELECT SUM(total) FROM pesanan WHERE DATE(tanggal) = CURDATE() AND status = 'Selesai'")->fetchColumn();

    // Fetch Pending Orders
    $pending_orders = $pdo->query("SELECT p.*, k.nama_lengkap as nama_kasir FROM pesanan p LEFT JOIN karyawan k ON p.karyawan_id = k.id WHERE p.status = 'Pending' ORDER BY p.tanggal DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);

    // Format dates and currency for JS
    foreach($pending_orders as &$po) {
        $po['formatted_date'] = date('d M H:i', strtotime($po['tanggal']));
        $po['formatted_total'] = 'Rp ' . number_format($po['total'], 0, ',', '.');
        $po['nama_kasir'] = $po['nama_kasir'] ?: 'Admin';
    }

    // Fetch Low Stock Items
    $low_stock_items = $pdo->query("SELECT * FROM produk WHERE kategori = 'Produk' AND stok < 5 ORDER BY stok ASC")->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'status' => 'success',
        'stats' => [
            'total_produk' => $total_produk,
            'order_hari_ini' => $order_hari_ini,
            'pendapatan_hari_ini' => $pendapatan_hari_ini ?: 0,
            'formatted_pendapatan' => 'Rp ' . number_format($pendapatan_hari_ini ?: 0, 0, ',', '.')
        ],
        'pending_orders' => $pending_orders,
        'pending_count' => count($pending_orders),
        'low_stock_items' => $low_stock_items,
        'low_stock_count' => count($low_stock_items)
    ]);
} catch (Exception $e) {
    header('Content-Type: application/json');
    echo json_encode(['error' => $e->getMessage()]);
}

<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}
require_once 'config.php';

$low_stock_items = $pdo->query("SELECT barcode, nama, kategori, satuan, harga_jual, stok FROM produk WHERE kategori = 'Produk' AND stok < 5 ORDER BY stok ASC")->fetchAll(PDO::FETCH_ASSOC);

$filename = "stok_menipis_" . date('Ymd_Hi') . ".csv";

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$output = fopen('php://output', 'w');

// Add BOM for Excel UTF-8 compatibility
fputs($output, $bom =(chr(0xEF) . chr(0xBB) . chr(0xBF)));

fputcsv($output, array('Barcode', 'Nama Item', 'Kategori', 'Satuan', 'Harga Jual', 'Stok'));

foreach ($low_stock_items as $row) {
    fputcsv($output, $row);
}
fclose($output);
exit;
?>

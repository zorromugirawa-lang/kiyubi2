<?php
require_once 'config.php';

/**
 * Google Sheets Sync Engine
 * Fungsi untuk mengambil data dari Google Sheets dan menyimpannya ke MySQL
 */

// GANTI LINK INI dengan link 'Publish to Web' format CSV Anda
$google_sheets_url = "https://docs.google.com/spreadsheets/d/e/2PACX-1vTXfuf8yhOqEmUxxrC1r0sgNLkT2PJgyTOltVRMDbx0klFEULPs9syaKJUu_rOltCHreS9wk10AYBLP/pub?gid=0&single=true&output=csv";

// LINK WEB APP GOOGLE APPS SCRIPT (Untuk Export Data)
$google_script_url = "https://script.google.com/macros/s/AKfycbyiM0ccaTXg1IXVJaBuPJE8rIMi9zuiPfM5o5tSeRUk63rMbX619ZzoszmyXRBhyFGM-w/exec";
$sync_token = "KIYUBI_SYNC_2024"; // GANTI dengan kunci rahasia Anda sendiri

function send_to_google_sheets($data, $url) {
    global $sync_token;
    if (empty($url)) return false;
    
    // Tambahkan token keamanan
    $data['token'] = $sync_token;
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode == 200) {
        $resObj = json_decode($response, true);
        return (isset($resObj['status']) && $resObj['status'] == 'success');
    }
    return false;
}

function sync_pending_orders($pdo, $google_script_url) {
    $stmt = $pdo->prepare("SELECT * FROM pesanan WHERE is_synced = 0 AND status != 'Draft'");
    $stmt->execute();
    $orders = $stmt->fetchAll();
    $count = 0;

    foreach ($orders as $order) {
        // Ambil detail untuk ringkasan
        $d_stmt = $pdo->prepare("SELECT d.qty, p.nama FROM detail_pesanan d JOIN produk p ON d.produk_id = p.id WHERE d.pesanan_id = ?");
        $d_stmt->execute([$order['id']]);
        $details = $d_stmt->fetchAll();
        
        $detail_txt = "P: " . ($order['nama_pelanggan'] ?: 'Tamu') . " | ";
        foreach($details as $d) { $detail_txt .= $d['qty'] . "x " . $d['nama'] . ", "; }
        
        $sheets_data = [
            "sheetName" => "Daftar Order",
            "no_inv" => $order['no_inv'],
            "total" => $order['total'],
            "bayar" => $order['bayar'],
            "status" => $order['status'],
            "karyawan" => "Sync Manual",
            "detail" => rtrim($detail_txt, ", ")
        ];

        if (send_to_google_sheets($sheets_data, $google_script_url)) {
            $pdo->prepare("UPDATE pesanan SET is_synced = 1 WHERE id = ?")->execute([$order['id']]);
            $count++;
        }
    }
    return $count;
}

function sync_pending_bon($pdo, $google_script_url) {
    $stmt = $pdo->prepare("SELECT b.*, k.nama_lengkap FROM bon_karyawan b JOIN karyawan k ON b.karyawan_id = k.id WHERE b.is_synced = 0");
    $stmt->execute();
    $bons = $stmt->fetchAll();
    $count = 0;

    foreach ($bons as $bon) {
        $sheets_data = [
            "sheetName" => "Pinjaman / bon",
            "no_inv" => "BON-" . date('YmdHi', strtotime($bon['tanggal'])),
            "total" => $bon['nominal'],
            "bayar" => 0,
            "status" => "Bon",
            "karyawan" => $bon['nama_lengkap'],
            "detail" => $bon['keterangan']
        ];

        if (send_to_google_sheets($sheets_data, $google_script_url)) {
            $pdo->prepare("UPDATE bon_karyawan SET is_synced = 1 WHERE id = ?")->execute([$bon['id']]);
            $count++;
        }
    }
    return $count;
}

function sync_pending_products($pdo, $google_script_url) {
    $stmt = $pdo->prepare("SELECT * FROM produk WHERE is_synced = 0");
    $stmt->execute();
    $products = $stmt->fetchAll();
    $count = 0;

    foreach ($products as $p) {
        $sheets_data = [
            "sheetName" => "Stok & Jasa",
            "no_inv" => $p['barcode'] ?: "PRD-" . $p['id'],
            "total" => $p['harga_jual'],
            "bayar" => $p['stok'],
            "status" => $p['kategori'],
            "karyawan" => "Sync Manual",
            "detail" => $p['nama'] . " | " . $p['satuan']
        ];

        if (send_to_google_sheets($sheets_data, $google_script_url)) {
            $pdo->prepare("UPDATE produk SET is_synced = 1 WHERE id = ?")->execute([$p['id']]);
            $count++;
        }
    }
    return $count;
}

function sync_produk_from_sheets($url, $pdo) {
    if (empty($url) || strpos($url, "YOUR_GOOGLE_SHEETS") !== false) {
        return ["status" => "error", "message" => "Link Google Sheets belum diatur."];
    }

    $handle = fopen($url, "r");
    if ($handle === FALSE) {
        return ["status" => "error", "message" => "Gagal membuka data dari Google Sheets. Pastikan link sudah benar."];
    }

    $success_count = 0;
    $row_index = 0;
    
    // Matikan check foreign key sementara jika perlu
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");

    while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
        $row_index++;
        
        // Lewati baris header jika ada (Asumsi baris 1 adalah header: kategori, barcode, nama, satuan, harga, stok)
        if ($row_index == 1) continue;

        if (count($data) >= 5) {
            $kategori = trim($data[0]);
            $barcode = trim($data[1]);
            $nama = trim($data[2]);
            $satuan = trim($data[3]);
            $harga_jual = floatval(preg_replace('/[^0-9.]/', '', $data[4]));
            $stok = isset($data[5]) ? intval(trim($data[5])) : 0;

            // Validasi Kategori
            if (strtolower($kategori) == 'jasa') {
                $kategori = 'Jasa';
                $stok = 0;
            } else {
                $kategori = 'Produk';
            }

            try {
                // Gunakan UPSERT (Update if exists, else Insert) jika barcode ada
                if (!empty($barcode)) {
                    $stmt = $pdo->prepare("INSERT INTO produk (kategori, barcode, nama, satuan, harga_jual, stok) 
                                         VALUES (?, ?, ?, ?, ?, ?) 
                                         ON DUPLICATE KEY UPDATE 
                                         kategori=VALUES(kategori), nama=VALUES(nama), satuan=VALUES(satuan), 
                                         harga_jual=VALUES(harga_jual), stok=VALUES(stok)");
                    $stmt->execute([$kategori, $barcode, $nama, $satuan, $harga_jual, $stok]);
                } else {
                    // Jika tidak ada barcode, cari berdasarkan nama
                    $stmt = $pdo->prepare("SELECT id FROM produk WHERE nama = ?");
                    $stmt->execute([$nama]);
                    $existing = $stmt->fetch();

                    if ($existing) {
                        $stmt = $pdo->prepare("UPDATE produk SET kategori=?, barcode=?, satuan=?, harga_jual=?, stok=? WHERE id=?");
                        $stmt->execute([$kategori, $barcode, $satuan, $harga_jual, $stok, $existing['id']]);
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO produk (kategori, barcode, nama, satuan, harga_jual, stok) VALUES (?, ?, ?, ?, ?, ?)");
                        $stmt->execute([$kategori, $barcode, $nama, $satuan, $harga_jual, $stok]);
                    }
                }
                $success_count++;
            } catch (Exception $e) {
                // Log error jika perlu
            }
        }
    }
    
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    fclose($handle);

    return ["status" => "success", "message" => "$success_count data produk berhasil disinkronkan dari Google Sheets."];
}

// Handler jika dipanggil via AJAX/URL langsung
if (isset($_GET['action'])) {
    header('Content-Type: application/json');
    
    if ($_GET['action'] == 'sync_produk') {
        echo json_encode(sync_produk_from_sheets($google_sheets_url, $pdo));
    } elseif ($_GET['action'] == 'sync_pending') {
        $order_count = sync_pending_orders($pdo, $google_script_url);
        $bon_count = sync_pending_bon($pdo, $google_script_url);
        $prod_count = sync_pending_products($pdo, $google_script_url);
        echo json_encode([
            "status" => "success", 
            "message" => "$order_count order, $bon_count bon, dan $prod_count produk berhasil disinkronkan ke Google Sheets."
        ]);
    }
    exit;
}
?>

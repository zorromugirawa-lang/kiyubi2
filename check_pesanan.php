<?php
require 'config.php';
try {
    $stmt = $pdo->query("DESCRIBE pesanan");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo $row['Field'] . "\n";
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}

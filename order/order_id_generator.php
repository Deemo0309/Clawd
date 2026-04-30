<?php

function generateCustomOrderID($conn) {
    $prefix = "ORD";
    $dateStr = date('ymd'); // Generates YYMMDD (e.g., 260419)
    $searchPattern = $prefix . $dateStr . "%"; // Looks for ORD260419...

    // Look for the last order created TODAY
    $stmt = $conn->prepare("SELECT id FROM orders WHERE id LIKE ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$searchPattern]);
    $lastOrder = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($lastOrder) {
        // If an order exists today, grab the last 4 characters and add 1
        $lastSequence = (int) substr($lastOrder['id'], -4);
        $newSequence = $lastSequence + 1;
    } else {
        // If this is the FIRST order of the day, start at 1
        $newSequence = 1;
    }

    // Combine Prefix + Date + 4-digit Sequence (padded with zeros)
    // ORD + 260419 + 0001
    return $prefix . $dateStr . str_pad($newSequence, 4, '0', STR_PAD_LEFT);
}
?>
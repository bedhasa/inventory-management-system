<?php
// Outputs ONLY JSON
require_once 'database.php';

// Clear any accidental buffered output
if (function_exists('ob_get_level')) { while (ob_get_level() > 0) { ob_end_clean(); } }

// Monthly Sales (invoices), Expenses (transactions: purchase), Profit
$sql = "
    SELECT 
        DATE_FORMAT(i.invoice_date, '%Y-%m') AS period,
        IFNULL(SUM(i.total_amount), 0) AS total_sales,
        IFNULL((
            SELECT SUM(t.amount) 
            FROM transactions t 
            WHERE t.type = 'purchase'
              AND DATE_FORMAT(t.transaction_date, '%Y-%m') = DATE_FORMAT(i.invoice_date, '%Y-%m')
        ), 0) AS total_expenses,
        (SUM(i.total_amount) - IFNULL((
            SELECT SUM(t.amount) 
            FROM transactions t 
            WHERE t.type = 'purchase'
              AND DATE_FORMAT(t.transaction_date, '%Y-%m') = DATE_FORMAT(i.invoice_date, '%Y-%m')
        ), 0)) AS profit
    FROM invoices i
    GROUP BY DATE_FORMAT(i.invoice_date, '%Y-%m')
    ORDER BY period
";

$res = $conn->query($sql);
$data = [];
if ($res && $res->num_rows > 0) {
    while ($row = $res->fetch_assoc()) {
        $row['total_sales']    = (float)$row['total_sales'];
        $row['total_expenses'] = (float)$row['total_expenses'];
        $row['profit']         = (float)$row['profit'];
        $data[] = $row;
    }
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode($data);
exit;

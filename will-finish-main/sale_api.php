<?php
header('Content-Type: application/json');
require_once 'db/connection.php';

$response = ['success' => false, 'error' => ''];

// Read the JSON data from the request body
$json_data = file_get_contents('php://input');
$data = json_decode($json_data, true);

if ($data === null) {
    $response['error'] = 'Invalid JSON input.';
    echo json_encode($response);
    exit();
}

// Start a transaction to ensure all related operations succeed or fail together
$conn->begin_transaction();

try {
    $action = $data['action'] ?? '';

    switch ($action) {
        case 'add':
            // Get data for a new sale
            $date = $data['date'] ?? '';
            $c_id = $data['c_id'] ?? null;
            $p_id = $data['p_id'] ?? null;
            $qty = $data['qty'] ?? 0;
            $unit_price = $data['unit_price'] ?? 0;
            $total_price = $data['total_price'] ?? 0;

            if (empty($date) || empty($c_id) || empty($p_id) || $qty <= 0 || $unit_price < 0 || $total_price < 0) {
                throw new Exception('Invalid input data for adding a sale.');
            }

            // Insert into Sell table
            $stmt = $conn->prepare("INSERT INTO Sell (date, c_id) VALUES (?, ?)");
            $stmt->bind_param('si', $date, $c_id);
            if (!$stmt->execute()) {
                throw new Exception('Error inserting into Sell: ' . $stmt->error);
            }
            $s_id = $stmt->insert_id;
            $stmt->close();

            // Insert into SellDetail table
            $stmt = $conn->prepare("INSERT INTO SellDetail (s_id, p_id, qty, price, total_price) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param('iiddi', $s_id, $p_id, $qty, $unit_price, $total_price);
            if (!$stmt->execute()) {
                throw new Exception('Error inserting into SellDetail: ' . $stmt->error);
            }
            $stmt->close();

            // Update product stock
            $stmt = $conn->prepare("UPDATE Product SET qty = qty - ? WHERE p_id = ?");
            $stmt->bind_param('ii', $qty, $p_id);
            if (!$stmt->execute()) {
                throw new Exception('Error updating product stock: ' . $stmt->error);
            }
            $stmt->close();

            break;

        case 'edit':
            // Get data for editing an existing sale
            $s_id = $data['s_id'] ?? null;
            $date = $data['date'] ?? '';
            $c_id = $data['c_id'] ?? null;
            $p_id = $data['p_id'] ?? null;
            $qty = $data['qty'] ?? 0;
            $unit_price = $data['unit_price'] ?? 0;
            $total_price = $data['total_price'] ?? 0;

            if (empty($s_id) || empty($date) || empty($c_id) || empty($p_id) || $qty <= 0 || $unit_price < 0 || $total_price < 0) {
                throw new Exception('Invalid input data for editing a sale.');
            }

            // Get old sales data to restore stock
            $stmt = $conn->prepare("SELECT p_id, qty FROM SellDetail WHERE s_id = ?");
            $stmt->bind_param('i', $s_id);
            $stmt->execute();
            $old_sale = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            
            if ($old_sale) {
                // Restore old product stock
                $stmt = $conn->prepare("UPDATE Product SET qty = qty + ? WHERE p_id = ?");
                $stmt->bind_param('ii', $old_sale['qty'], $old_sale['p_id']);
                if (!$stmt->execute()) {
                    throw new Exception('Error restoring old product stock: ' . $stmt->error);
                }
                $stmt->close();
            }

            // Update Sell table
            $stmt = $conn->prepare("UPDATE Sell SET date = ?, c_id = ? WHERE s_id = ?");
            $stmt->bind_param('sii', $date, $c_id, $s_id);
            if (!$stmt->execute()) {
                throw new Exception('Error updating Sell table: ' . $stmt->error);
            }
            $stmt->close();

            // Update SellDetail table
            $stmt = $conn->prepare("UPDATE SellDetail SET p_id = ?, qty = ?, price = ?, total_price = ? WHERE s_id = ?");
            $stmt->bind_param('iiddi', $p_id, $qty, $unit_price, $total_price, $s_id);
            if (!$stmt->execute()) {
                throw new Exception('Error updating SellDetail table: ' . $stmt->error);
            }
            $stmt->close();
            
            // Update new product stock
            $stmt = $conn->prepare("UPDATE Product SET qty = qty - ? WHERE p_id = ?");
            $stmt->bind_param('ii', $qty, $p_id);
            if (!$stmt->execute()) {
                throw new Exception('Error updating new product stock: ' . $stmt->error);
            }
            $stmt->close();

            break;

        case 'delete':
            // Get data for deleting a sale
            $s_id = $data['id'] ?? null;

            if (empty($s_id)) {
                throw new Exception('Sale ID is required for deletion.');
            }

            // Get the sold product quantity to restore stock
            $stmt = $conn->prepare("SELECT p_id, qty FROM SellDetail WHERE s_id = ?");
            $stmt->bind_param('i', $s_id);
            $stmt->execute();
            $sale_detail = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($sale_detail) {
                // Restore product stock
                $stmt = $conn->prepare("UPDATE Product SET qty = qty + ? WHERE p_id = ?");
                $stmt->bind_param('ii', $sale_detail['qty'], $sale_detail['p_id']);
                if (!$stmt->execute()) {
                    throw new Exception('Error restoring product stock: ' . $stmt->error);
                }
                $stmt->close();
            }

            // Delete from SellDetail
            $stmt = $conn->prepare("DELETE FROM SellDetail WHERE s_id = ?");
            $stmt->bind_param('i', $s_id);
            if (!$stmt->execute()) {
                throw new Exception('Error deleting from SellDetail: ' . $stmt->error);
            }
            $stmt->close();

            // Delete from Sell
            $stmt = $conn->prepare("DELETE FROM Sell WHERE s_id = ?");
            $stmt->bind_param('i', $s_id);
            if (!$stmt->execute()) {
                throw new Exception('Error deleting from Sell: ' . $stmt->error);
            }
            $stmt->close();

            break;

        default:
            throw new Exception('Invalid action specified.');
    }

    // If all database operations succeed, commit the transaction
    $conn->commit();
    $response['success'] = true;

} catch (Exception $e) {
    // Rollback the transaction on error
    $conn->rollback();
    $response['error'] = $e->getMessage();
}

// Re-fetch all sales to send the updated data to the frontend
$query = "SELECT
    s.s_id,
    s.date,
    c.c_name,
    p.p_id,
    p.p_name,
    pt.pt_name AS type,
    pu.punit_name AS unit,
    sd.qty,
    sd.price AS unit_price,
    sd.total_price
FROM Sell s
JOIN SellDetail sd ON s.s_id = sd.s_id
JOIN Product p ON sd.p_id = p.p_id
JOIN ProductType pt ON p.pt_id = pt.pt_id
JOIN ProductUnit pu ON p.punit_id = pu.punit_id
LEFT JOIN Customer c ON c.c_id = s.c_id 
ORDER BY s.s_id DESC LIMIT 100";

$stmt = $conn->prepare($query);
$stmt->execute();
$sales = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$response['sales'] = $sales;

echo json_encode($response, JSON_UNESCAPED_UNICODE);

$conn->close();
?>

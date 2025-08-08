<?php
require_once 'includes/auth.php';
require_once 'db/connection.php';

// Simplified initial data fetch
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$like_search = "%$search%";

// Fetch dropdown data
$query = "SELECT
    s.s_id,
    s.date,
    c.c_name,
    c.c_id,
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
WHERE c.c_name LIKE ? OR p.p_name LIKE ? OR s.s_id LIKE ?
ORDER BY s.s_id DESC LIMIT 100";

$stmt = $conn->prepare($query);
$stmt->bind_param('sss', $like_search, $like_search, $like_search);
$stmt->execute();
$sales = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$customers = $conn->query("SELECT c_id, c_name FROM Customer ORDER BY c_name ASC")->fetch_all(MYSQLI_ASSOC);

// Fetch products for the add/edit modal
$products_query = "SELECT p.p_id, p.p_name, p.price, p.qty, pt.pt_name AS type_name, pu.punit_name AS unit_name FROM Product p
                     JOIN ProductType pt ON p.pt_id = pt.pt_id
                     JOIN ProductUnit pu ON p.punit_id = pu.punit_id
                     ORDER BY p.p_name ASC";
$products_stmt = $conn->prepare($products_query);
$products_stmt->execute();
$products = $products_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$products_stmt->close();
$stmt->close();

?>
<!DOCTYPE html>
<html lang="lo">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ຈັດການຂາຍສິນຄ້າ</title>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Lao:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .dashboard-add-btn {
            background-color: #4CAF50;
        }
        .dashboard-edit-btn {
            background-color: #2196F3;
        }
        .dashboard-delete-btn {
            background-color: #f44336;
        }
    </style>
</head>
<body>
<?php include 'includes/navbar.php'; ?>

<div class="container">
    <div class="dashboard-container">
        <h2 class="dashboard-title">ຈັດການການຂາຍ</h2>
        <form method="get" style="display:flex;gap:12px;margin-bottom:18px;">
            <input type="text" name="search" placeholder="ຄົ້ນຫາ (ບິນ, ລູກຄ້າ, ສິນຄ້າ)" value="<?php echo htmlspecialchars($search); ?>" style="flex:1;padding:10px;border-radius:6px;border:1px solid #ccc;">
            <button type="submit" class="dashboard-add-btn">ຄົ້ນຫາ</button>
        </form>
        <div style="display:flex; gap:12px; margin-bottom: 18px;">
            <button type="button" class="dashboard-add-btn" onclick="openAddModal()">ເພີ່ມການຂາຍໃໝ່</button>
            <button type="button" class="dashboard-add-btn" id="printInvoiceBtn" disabled onclick="printInvoice()">ພິມໃບບິນ</button>
        </div>

        <table class="dashboard-table">
            <thead>
                <tr>
                    <th></th> <!-- For radio button -->
                    <th>ເລກທີຂາຍ</th>
                    <th>ວັນທີ</th>
                    <th>ຊື່ລູກຄ້າ</th>
                    <th>ຊື່ສິນຄ້າ</th>
                    <th>ປະເພດ</th>
                    <th>ຫນ່ວຍ</th>
                    <th>ຈຳນວນ</th>
                    <th>ລາຄາຕໍ່ຫນ່ວຍ</th>
                    <th>ລາຄາລວມ</th>
                    <th>ຈັດການ</th>
                </tr>
            </thead>
            <tbody id="saleTableBody"></tbody>
        </table>
    </div>
</div>

<!-- Add/Edit Sale Modal -->
<div id="saleModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeModal()">&times;</span>
        <h3 class="modal-title" id="modalTitle"></h3>
        <form id="saleForm">
            <input type="hidden" name="s_id" id="s_id">
            <label for="date">ວັນທີ:</label>
            <input type="date" id="date" name="date" class="gpg-input" required>
            <label for="customer">ຊື່ລູກຄ້າ:</label>
            <select id="customer" name="customer_id" class="gpg-input" required>
                <?php foreach($customers as $c){echo "<option value='{$c['c_id']}'>{$c['c_name']}</option>";} ?>
            </select>
            
            <label for="p_name">ຊື່ສິນຄ້າ (ເລືອກຈາກລາຍການ):</label>
            <select id="p_id" name="p_id" class="gpg-input" required onchange="updateUnitPrice()">
                <option value="">-- ເລືອກສິນຄ້າ --</option>
                <?php foreach($products as $p){echo "<option value='{$p['p_id']}' data-price='{$p['price']}' data-stock='{$p['qty']}'>{$p['p_name']} (Stock: {$p['qty']}) - {$p['price']} ກີບ</option>";} ?>
            </select>
            
            <label for="qty">ຈຳນວນ:</label>
            <input type="number" id="qty" name="qty" class="gpg-input" min="1" required onchange="calculateTotal()">
            
            <label for="unit_price">ລາຄາຕໍ່ຫນຶ່ງ:</label>
            <input type="number" id="unit_price" name="unit_price" class="gpg-input" min="0" step="0.01" required onchange="calculateTotal()">
            
            <label for="total_price">ລາຄາລວມ:</label>
            <input type="number" id="total_price" name="total_price" class="gpg-input" readonly>
            
            <div style="text-align:center;margin-top:20px;">
                <button type="submit" class="dashboard-add-btn">ບັນທຶກ</button>
            </div>
        </form>
    </div>
</div>

<script>
    let sales = <?php echo json_encode($sales, JSON_UNESCAPED_UNICODE); ?>;
    let products = <?php echo json_encode($products, JSON_UNESCAPED_UNICODE); ?>;
    let selectedSaleId = null;

    function calculateTotal() {
        const qty = parseFloat(document.getElementById('qty').value) || 0;
        const unitPrice = parseFloat(document.getElementById('unit_price').value) || 0;
        const totalPrice = qty * unitPrice;
        document.getElementById('total_price').value = totalPrice.toFixed(2);
    }
    
    function updateUnitPrice() {
        const productSelect = document.getElementById('p_id');
        const selectedProductId = productSelect.value;
        const selectedProduct = products.find(p => p.p_id == selectedProductId);
        if (selectedProduct) {
            document.getElementById('unit_price').value = selectedProduct.price;
            calculateTotal();
        }
    }

    function renderTable() {
        const tbody = document.getElementById('saleTableBody');
        tbody.innerHTML = '';
        if (!sales || sales.length === 0) {
            tbody.innerHTML = '<tr><td colspan="11" style="text-align:center;">ບໍ່ພົບຂໍ້ມູນ</td></tr>';
            return;
        }
        sales.forEach(s => {
            const tr = tbody.insertRow();
            tr.innerHTML = `
                <td><input type="radio" name="selectSale" value="${s.s_id}" onchange="selectSale(${s.s_id})"></td>
                <td>${s.s_id}</td>
                <td>${new Date(s.date).toLocaleDateString('en-GB')}</td>
                <td>${s.c_name}</td>
                <td>${s.p_name}</td>
                <td>${s.type}</td>
                <td>${s.unit}</td>
                <td>${s.qty}</td>
                <td>${parseFloat(s.unit_price).toLocaleString()} ກີບ</td>
                <td>${parseFloat(s.total_price).toLocaleString()} ກີບ</td>
                <td>
                    <button class="dashboard-edit-btn" onclick='openEditModal(${JSON.stringify(s)})'>ແກ້ໄຂ</button>
                    <button class="dashboard-delete-btn" onclick="deleteSale(${s.s_id})">ລົບ</button>
                </td>
            `;
        });
    }
    
    function selectSale(s_id) {
        selectedSaleId = s_id;
        document.getElementById('printInvoiceBtn').disabled = false;
    }

    function printInvoice() {
        if (selectedSaleId) {
            window.open(`invoice.php?id=${selectedSaleId}`, '_blank');
        }
    }

    function closeModal() {
        document.getElementById('saleModal').style.display = 'none';
    }

    function openAddModal() {
        document.getElementById('modalTitle').textContent = 'ເພີ່ມການຂາຍໃໝ່';
        document.getElementById('saleForm').reset();
        document.getElementById('s_id').value = '';
        document.getElementById('date').valueAsDate = new Date(); 
        document.getElementById('saleModal').style.display = 'block';
    }

    function openEditModal(sale) {
        document.getElementById('modalTitle').textContent = 'ແກ້ໄຂການຂາຍ';
        document.getElementById('saleForm').reset(); 
        document.getElementById('s_id').value = sale.s_id;
        document.getElementById('date').value = sale.date.split(' ')[0]; // Format date for input
        document.getElementById('customer').value = sale.c_id;
        document.getElementById('p_id').value = sale.p_id;
        document.getElementById('qty').value = sale.qty;
        document.getElementById('unit_price').value = sale.unit_price;
        document.getElementById('total_price').value = sale.total_price;
        document.getElementById('saleModal').style.display = 'block';
    }

    function deleteSale(s_id) {
        if (!confirm('ທ່ານແນ່ໃຈບໍ່ວ່າຈະລົບລາຍການຂາຍນີ້? This will restore stock.')) return;
        fetch('sale_api.php', {
            method: 'POST', 
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'delete', id: s_id })
        }).then(r => r.json()).then(res => {
            if (res.success) {
                sales = res.sales;
                renderTable();
            } else {
                alert(res.error || 'Error deleting sale.');
            }
        });
    }
    
    document.getElementById('saleForm').addEventListener('submit', function(e) {
        e.preventDefault();
        
        const formData = {
            s_id: document.getElementById('s_id').value || null,
            date: document.getElementById('date').value,
            c_id: document.getElementById('customer').value,
            p_id: document.getElementById('p_id').value,
            qty: document.getElementById('qty').value,
            unit_price: document.getElementById('unit_price').value,
            total_price: document.getElementById('total_price').value,
            action: document.getElementById('s_id').value ? 'edit' : 'add'
        };

        fetch('sale_api.php', {
            method: 'POST', 
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(formData)
        })
        .then(response => {
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            return response.json();
        })
        .then(res => {
            if (res.success) {
                sales = res.sales || [];
                renderTable();
                closeModal();
            } else {
                alert(res.error || 'An error occurred while saving the sale.');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Error: ' + error.message);
        });
    });

    window.onclick = e => {
        if (e.target === document.getElementById('saleModal')) closeModal();
    };
    
    document.addEventListener('DOMContentLoaded', () => {
        renderTable();
    });
</script>
</body>
</html>

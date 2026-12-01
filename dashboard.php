<?php
session_start();
require_once "config.php";

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$userId = (int)$_SESSION['user_id'];
$userName = $_SESSION['full_name'] ?? "User";
$userRole = $_SESSION['role'] ?? "Customer";

$allowedRoles = ["Admin", "Pharmacist", "Customer", "Supplier"];

if (!in_array($userRole, $allowedRoles, true)) {
    header("Location: index.php");
    exit();
}

// SAFE DATABASE QUERY
function getCount($conn, $sql) {
    $result = $conn->query($sql);
    if (!$result) return 0;

    $row = $result->fetch_assoc();
    return (int)($row['total'] ?? 0);
}

function getAmount($conn, $sql) {
    $result = $conn->query($sql);
    if (!$result) return 0;

    $row = $result->fetch_assoc();
    return (float)($row['total'] ?? 0);
}

function getRows($conn, $sql) {
    $result = $conn->query($sql);
    if (!$result) return [];

    return $result->fetch_all(MYSQLI_ASSOC);
}

function money($amount) {
    return "₱" . number_format((float)$amount, 2);
}

// DATE
$today = date("Y-m-d");
$thirtyDaysAgo = date("Y-m-d", strtotime("-30 days"));

// GENERAL COUNTS
$totalMedicines = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM medicines"
);

$totalStock = getCount(
    $conn,
    "SELECT COALESCE(SUM(stock_quantity),0) AS total FROM medicines"
);

$lowStock = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM medicines
     WHERE stock_quantity <= reorder_level"
);

$expiredMedicines = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM medicines
     WHERE expiry_date < CURDATE()"
);

$todaySales = getAmount(
    $conn,
    "SELECT COALESCE(SUM(total_amount),0) AS total
     FROM sales WHERE DATE(sale_date) = CURDATE()"
);

$totalSales = getAmount(
    $conn,
    "SELECT COALESCE(SUM(total_amount),0) AS total FROM sales"
);

$totalUsers = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM users"
);

$totalPharmacists = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM users WHERE role='Pharmacist'"
);

$totalSuppliers = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM users WHERE role='Supplier'"
);

$totalCustomers = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM users WHERE role='Customer'"
);

$totalOrders = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM supplier_orders"
);

$pendingOrders = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM supplier_orders
     WHERE status='Pending'"
);

// MEDICINE LIST
$medicines = getRows(
    $conn,
    "SELECT * FROM medicines ORDER BY medicine_name ASC LIMIT 8"
);

// LOW STOCK
$lowStockMedicines = getRows(
    $conn,
    "SELECT * FROM medicines
     WHERE stock_quantity <= reorder_level
     ORDER BY stock_quantity ASC LIMIT 8"
);

// EXPIRED MEDICINES
$expiredList = getRows(
    $conn,
    "SELECT * FROM medicines
     WHERE expiry_date < CURDATE()
     ORDER BY expiry_date ASC LIMIT 8"
);

// RECENT SALES
$recentSales = getRows(
    $conn,
    "SELECT s.*, m.medicine_name
     FROM sales s
     LEFT JOIN medicines m ON s.medicine_id=m.id
     ORDER BY s.sale_date DESC LIMIT 8"
);

// RECENT ORDERS
$orders = getRows(
    $conn,
    "SELECT so.*, m.medicine_name, u.full_name AS supplier_name
     FROM supplier_orders so
     LEFT JOIN medicines m ON so.medicine_id=m.id
     LEFT JOIN users u ON so.supplier_id=u.id
     ORDER BY so.order_date DESC LIMIT 8"
);

// CUSTOMER MEDICINES
$availableMedicines = getRows(
    $conn,
    "SELECT medicine_name, category, description,
            price, stock_quantity
     FROM medicines
     WHERE stock_quantity > 0
     ORDER BY medicine_name ASC LIMIT 10"
);

// RECENT ACTIVITIES
$activities = getRows(
    $conn,
    "SELECT a.*, u.full_name
     FROM system_activities a
     LEFT JOIN users u ON a.user_id=u.id
     ORDER BY a.activity_date DESC LIMIT 8"
);

// FORECASTING: BASED ON LAST 30 DAYS OF SALES
$forecast = getRows(
    $conn,
    "SELECT
        m.id,
        m.medicine_name,
        m.stock_quantity,
        m.reorder_level,
        COALESCE(SUM(
            CASE
                WHEN s.sale_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                THEN s.quantity
                ELSE 0
            END
        ),0) AS sold_30_days
     FROM medicines m
     LEFT JOIN sales s ON m.id=s.medicine_id
     GROUP BY m.id
     ORDER BY sold_30_days DESC"
);

// SIDEBAR LINKS
$navigation = [];

if ($userRole === "Admin") {
    $navigation = [
        ["Overview", "dashboard.php", "layout-dashboard"],
        ["User Management", "#users", "users"],
        ["Medicine List", "#medicines", "pill"],
        ["Inventory", "#inventory", "package"],
        ["Sales & Reports", "#reports", "chart-column"],
        ["Forecasting", "#forecast", "trending-up"],
        ["Activities", "#activities", "activity"]
    ];
} elseif ($userRole === "Pharmacist") {
    $navigation = [
        ["Overview", "dashboard.php", "layout-dashboard"],
        ["Medicine List", "#medicines", "pill"],
        ["Inventory", "#inventory", "package"],
        ["Record Sales", "#sales", "shopping-cart"],
        ["Expired Medicines", "#expired", "calendar-x"],
        ["Restocking", "#forecast", "trending-up"],
        ["Supplier Orders", "#orders", "truck"]
    ];
} elseif ($userRole === "Customer") {
    $navigation = [
        ["Overview", "dashboard.php", "layout-dashboard"],
        ["Available Medicines", "#medicines", "pill"],
        ["Medicine Information", "#medicines", "info"],
        ["AI Chatbot", "#chatbot", "message-circle"]
    ];
} elseif ($userRole === "Supplier") {
    $navigation = [
        ["Overview", "dashboard.php", "layout-dashboard"],
        ["New Orders", "#orders", "package"],
        ["Order History", "#history", "history"],
        ["Delivery Status", "#orders", "truck"]
    ];
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>PharmaForecast Dashboard</title>

<link rel="stylesheet" href="dashboard.css">

<link rel="preconnect" href="https://fonts.googleapis.com">

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

<script src="https://unpkg.com/lucide@latest"></script>

</head>

<body>

<div class="dashboard-container">

<!-- SIDEBAR -->
<aside class="sidebar">

    <div class="brand">
        <div class="brand-logo">✚</div>
        <div>
            <h2>PharmaForecast</h2>
            <small><?= htmlspecialchars($userRole) ?> Portal</small>
        </div>
    </div>

    <div class="profile">
        <div class="profile-icon">
            <?= strtoupper(substr($userName, 0, 1)) ?>
        </div>

        <div>
            <h3><?= htmlspecialchars($userName) ?></h3>
            <p><?= htmlspecialchars($userRole) ?></p>
        </div>
    </div>

    <p class="menu-label">MAIN MENU</p>

    <nav class="navigation">

        <?php foreach ($navigation as $index => $nav): ?>

            <a href="<?= htmlspecialchars($nav[1]) ?>"
               class="<?= $index === 0 ? 'active' : '' ?>">

                <i data-lucide="<?= htmlspecialchars($nav[2]) ?>"></i>

                <span><?= htmlspecialchars($nav[0]) ?></span>

            </a>

        <?php endforeach; ?>

    </nav>

    <div class="sidebar-bottom">

        <a href="logout.php" class="logout">
            <i data-lucide="log-out"></i>
            <span>Logout</span>
        </a>

    </div>

</aside>


<!-- MAIN CONTENT -->
<main class="main-content">

    <!-- TOP BAR -->
    <header class="topbar">

        <div>
            <h2>
                <?= htmlspecialchars($userRole) ?> Dashboard
            </h2>

            <p>Pharmacy Inventory and Medicine Demand Forecasting System</p>
        </div>

        <div class="topbar-right">

            <div class="date-display">
                <i data-lucide="calendar"></i>
                <?= date("F d, Y") ?>
            </div>

            <div class="top-avatar">
                <?= strtoupper(substr($userName, 0, 1)) ?>
            </div>

        </div>

    </header>


    <!-- WELCOME -->
    <section class="welcome-section">

        <div>
            <h1>Welcome back, <?= htmlspecialchars($userName) ?>!</h1>

            <p>
                Here's what's happening in PharmaForecast today.
            </p>
        </div>

        <span class="status-badge">
            <i data-lucide="circle-check"></i>
            System Active
        </span>

    </section>


    <!-- ADMIN DASHBOARD -->
    <?php if ($userRole === "Admin"): ?>

    <section class="stats-grid">

        <div class="stat-card blue">
            <div class="stat-icon"><i data-lucide="users"></i></div>
            <p>Total Users</p>
            <h2><?= $totalUsers ?></h2>
            <small>Registered accounts</small>
        </div>

        <div class="stat-card green">
            <div class="stat-icon"><i data-lucide="pill"></i></div>
            <p>Total Medicines</p>
            <h2><?= $totalMedicines ?></h2>
            <small>Registered medicine types</small>
        </div>

        <div class="stat-card orange">
            <div class="stat-icon"><i data-lucide="package"></i></div>
            <p>Available Stocks</p>
            <h2><?= number_format($totalStock) ?></h2>
            <small>Total medicine units</small>
        </div>

        <div class="stat-card purple">
            <div class="stat-icon"><i data-lucide="wallet"></i></div>
            <p>Total Sales</p>
            <h2><?= money($totalSales) ?></h2>
            <small>All recorded sales</small>
        </div>

    </section>

    <section class="stats-grid small-stats">

        <div class="mini-card">
            <p>Pharmacists</p>
            <h2><?= $totalPharmacists ?></h2>
        </div>

        <div class="mini-card">
            <p>Suppliers</p>
            <h2><?= $totalSuppliers ?></h2>
        </div>

        <div class="mini-card">
            <p>Customers</p>
            <h2><?= $totalCustomers ?></h2>
        </div>

        <div class="mini-card warning-card">
            <p>Low Stock Alerts</p>
            <h2><?= $lowStock ?></h2>
        </div>

    </section>


    <!-- PHARMACIST DASHBOARD -->
    <?php elseif ($userRole === "Pharmacist"): ?>

    <section class="stats-grid">

        <div class="stat-card blue">
            <div class="stat-icon"><i data-lucide="pill"></i></div>
            <p>Total Medicines</p>
            <h2><?= $totalMedicines ?></h2>
            <small>Medicine records</small>
        </div>

        <div class="stat-card green">
            <div class="stat-icon"><i data-lucide="package"></i></div>
            <p>Available Stocks</p>
            <h2><?= number_format($totalStock) ?></h2>
            <small>Total units available</small>
        </div>

        <div class="stat-card orange">
            <div class="stat-icon"><i data-lucide="alert-triangle"></i></div>
            <p>Low Stock</p>
            <h2><?= $lowStock ?></h2>
            <small>Need restocking</small>
        </div>

        <div class="stat-card red">
            <div class="stat-icon"><i data-lucide="calendar-x"></i></div>
            <p>Expired Medicines</p>
            <h2><?= $expiredMedicines ?></h2>
            <small>Expired records</small>
        </div>

    </section>

    <section class="stats-grid small-stats">

        <div class="mini-card">
            <p>Today's Sales</p>
            <h2><?= money($todaySales) ?></h2>
        </div>

        <div class="mini-card">
            <p>Total Sales</p>
            <h2><?= money($totalSales) ?></h2>
        </div>

        <div class="mini-card">
            <p>Pending Orders</p>
            <h2><?= $pendingOrders ?></h2>
        </div>

        <div class="mini-card">
            <p>Total Orders</p>
            <h2><?= $totalOrders ?></h2>
        </div>

    </section>


    <!-- CUSTOMER DASHBOARD -->
    <?php elseif ($userRole === "Customer"): ?>

    <section class="stats-grid">

        <div class="stat-card blue">
            <div class="stat-icon"><i data-lucide="pill"></i></div>
            <p>Registered Medicines</p>
            <h2><?= $totalMedicines ?></h2>
            <small>Medicines in pharmacy</small>
        </div>

        <div class="stat-card green">
            <div class="stat-icon"><i data-lucide="check-circle"></i></div>
            <p>Available Medicines</p>
            <h2><?= count($availableMedicines) ?></h2>
            <small>Available medicine listings</small>
        </div>

    </section>

    <div class="customer-banner">

        <div>
            <h2>Need information about a medicine?</h2>

            <p>
                Use the PharmaForecast Medicine Chatbot to ask
                about medicine uses, prices, availability,
                proper use, and possible side effects.
            </p>

            <p class="safety-note">
                For medical advice or choosing medicine for an illness,
                please consult a pharmacist or doctor.
            </p>

            <a href="#chatbot" class="primary-button">
                <i data-lucide="message-circle"></i>
                Open Medicine Chatbot
            </a>
        </div>

        <div class="banner-icon">
            <i data-lucide="heart-pulse"></i>
        </div>

    </div>


    <!-- SUPPLIER DASHBOARD -->
    <?php elseif ($userRole === "Supplier"): ?>

    <?php
    $supplierStmt = $conn->prepare(
        "SELECT COUNT(*) AS total FROM supplier_orders WHERE supplier_id=?"
    );
    $supplierStmt->bind_param("i", $userId);
    $supplierStmt->execute();
    $supplierTotal = (int)$supplierStmt->get_result()->fetch_assoc()['total'];
    $supplierStmt->close();

    $supplierStmt = $conn->prepare(
        "SELECT COUNT(*) AS total FROM supplier_orders
         WHERE supplier_id=? AND status='Pending'"
    );
    $supplierStmt->bind_param("i", $userId);
    $supplierStmt->execute();
    $supplierPending = (int)$supplierStmt->get_result()->fetch_assoc()['total'];
    $supplierStmt->close();

    $supplierStmt = $conn->prepare(
        "SELECT COUNT(*) AS total FROM supplier_orders
         WHERE supplier_id=? AND status='Delivered'"
    );
    $supplierStmt->bind_param("i", $userId);
    $supplierStmt->execute();
    $supplierDelivered = (int)$supplierStmt->get_result()->fetch_assoc()['total'];
    $supplierStmt->close();

    $supplierStmt = $conn->prepare(
        "SELECT so.*, m.medicine_name
         FROM supplier_orders so
         LEFT JOIN medicines m ON so.medicine_id=m.id
         WHERE so.supplier_id=?
         ORDER BY so.order_date DESC LIMIT 10"
    );
    $supplierStmt->bind_param("i", $userId);
    $supplierStmt->execute();
    $supplierOrders = $supplierStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $supplierStmt->close();
    ?>

    <section class="stats-grid">

        <div class="stat-card blue">
            <div class="stat-icon"><i data-lucide="shopping-bag"></i></div>
            <p>Total Orders</p>
            <h2><?= $supplierTotal ?></h2>
            <small>Orders received</small>
        </div>

        <div class="stat-card orange">
            <div class="stat-icon"><i data-lucide="clock"></i></div>
            <p>Pending Orders</p>
            <h2><?= $supplierPending ?></h2>
            <small>Awaiting response</small>
        </div>

        <div class="stat-card green">
            <div class="stat-icon"><i data-lucide="check-circle"></i></div>
            <p>Delivered Orders</p>
            <h2><?= $supplierDelivered ?></h2>
            <small>Completed deliveries</small>
        </div>

    </section>

    <?php endif; ?>


    <!-- MEDICINE TABLE -->
    <?php if ($userRole === "Admin" || $userRole === "Pharmacist" || $userRole === "Customer"): ?>

    <section class="content-card" id="medicines">

        <div class="section-heading">

            <div>
                <h2><?= $userRole === "Customer" ? "Available Medicines" : "Medicine Inventory" ?></h2>
                <p>
                    <?= $userRole === "Customer"
                        ? "Check medicine names, prices, and availability."
                        : "Overview of registered medicines." ?>
                </p>
            </div>

            <span class="table-count"><?= $totalMedicines ?> Medicines</span>

        </div>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Medicine Name</th>
                        <th>Category</th>
                        <th>Price</th>
                        <th>Stock</th>
                        <?php if ($userRole !== "Customer"): ?>
                            <th>Expiry Date</th>
                        <?php endif; ?>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($medicines)): ?>

                    <tr>
                        <td colspan="6" class="empty-state">
                            No medicines have been added yet.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($medicines as $medicine): ?>

                    <tr>

                        <td>
                            <strong>
                                <?= htmlspecialchars($medicine['medicine_name']) ?>
                            </strong>
                        </td>

                        <td><?= htmlspecialchars($medicine['category'] ?? 'N/A') ?></td>

                        <td><?= money($medicine['price']) ?></td>

                        <td><?= (int)$medicine['stock_quantity'] ?></td>

                        <?php if ($userRole !== "Customer"): ?>
                            <td>
                                <?= htmlspecialchars($medicine['expiry_date'] ?? 'N/A') ?>
                            </td>
                        <?php endif; ?>

                        <td>

                            <?php if ($medicine['stock_quantity'] <= 0): ?>

                                <span class="badge danger">Out of Stock</span>

                            <?php elseif ($medicine['stock_quantity'] <= $medicine['reorder_level']): ?>

                                <span class="badge warning">Low Stock</span>

                            <?php else: ?>

                                <span class="badge success">Available</span>

                            <?php endif; ?>

                        </td>

                    </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

    <?php endif; ?>


    <!-- INVENTORY ALERTS -->
    <?php if ($userRole === "Admin" || $userRole === "Pharmacist"): ?>

    <section class="two-column">

        <div class="content-card" id="inventory">

            <div class="section-heading">
                <div>
                    <h2>Low Stock Medicines</h2>
                    <p>Medicines that need restocking.</p>
                </div>

                <span class="badge warning"><?= $lowStock ?> Alerts</span>
            </div>

            <?php if (empty($lowStockMedicines)): ?>

                <p class="empty-state">No low-stock medicines.</p>

            <?php else: ?>

                <?php foreach ($lowStockMedicines as $medicine): ?>

                    <div class="alert-row">

                        <div>
                            <strong><?= htmlspecialchars($medicine['medicine_name']) ?></strong>
                            <small>Reorder level: <?= $medicine['reorder_level'] ?></small>
                        </div>

                        <span class="stock-number">
                            <?= $medicine['stock_quantity'] ?> left
                        </span>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>


        <div class="content-card" id="expired">

            <div class="section-heading">
                <div>
                    <h2>Expired Medicines</h2>
                    <p>Medicines past their expiry date.</p>
                </div>

                <span class="badge danger"><?= $expiredMedicines ?> Expired</span>
            </div>

            <?php if (empty($expiredList)): ?>

                <p class="empty-state">No expired medicines.</p>

            <?php else: ?>

                <?php foreach ($expiredList as $medicine): ?>

                    <div class="alert-row">

                        <div>
                            <strong><?= htmlspecialchars($medicine['medicine_name']) ?></strong>
                            <small>Expired: <?= htmlspecialchars($medicine['expiry_date']) ?></small>
                        </div>

                        <span class="badge danger">Expired</span>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>

    </section>

    <?php endif; ?>


    <!-- FORECASTING -->
    <?php if ($userRole === "Admin" || $userRole === "Pharmacist"): ?>

    <section class="content-card" id="forecast">

        <div class="section-heading">

            <div>
                <h2>Medicine Demand Forecasting</h2>
                <p>Estimated future medicine requirements based on the last 30 days of sales.</p>
            </div>

            <span class="badge info">30-Day Sales Data</span>

        </div>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Medicine</th>
                        <th>Sold (30 Days)</th>
                        <th>Current Stock</th>
                        <th>Estimated Demand (Next 30 Days)</th>
                        <th>Suggested Order</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($forecast)): ?>

                    <tr>
                        <td colspan="5" class="empty-state">
                            No medicine records available for forecasting.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($forecast as $item):

                        $sold = (int)$item['sold_30_days'];
                        $stock = (int)$item['stock_quantity'];

                        // Simple estimate using previous 30-day sales
                        $estimatedDemand = $sold;

                        $suggestedOrder = max(0, $estimatedDemand - $stock);

                    ?>

                    <tr>

                        <td>
                            <strong><?= htmlspecialchars($item['medicine_name']) ?></strong>
                        </td>

                        <td><?= $sold ?></td>

                        <td><?= $stock ?></td>

                        <td><?= $estimatedDemand ?></td>

                        <td>

                            <?php if ($suggestedOrder > 0): ?>

                                <span class="badge warning">
                                    Order <?= $suggestedOrder ?>
                                </span>

                            <?php else: ?>

                                <span class="badge success">
                                    Stock Sufficient
                                </span>

                            <?php endif; ?>

                        </td>

                    </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <p class="forecast-note">
            Note: This is a basic estimate based on the previous 30 days of recorded sales.
            It is not a trained AI prediction model.
        </p>

    </section>

    <?php endif; ?>


    <!-- SALES -->
    <?php if ($userRole === "Admin" || $userRole === "Pharmacist"): ?>

    <section class="content-card" id="reports">

        <div class="section-heading">
            <div>
                <h2>Recent Sales</h2>
                <p>Latest recorded medicine sales.</p>
            </div>

            <h3><?= money($todaySales) ?> <small>Today's Sales</small></h3>
        </div>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Medicine</th>
                        <th>Quantity</th>
                        <th>Total Amount</th>
                        <th>Date</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($recentSales)): ?>

                    <tr>
                        <td colspan="4" class="empty-state">
                            No sales recorded yet.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($recentSales as $sale): ?>

                    <tr>

                        <td><?= htmlspecialchars($sale['medicine_name'] ?? 'Deleted Medicine') ?></td>

                        <td><?= (int)$sale['quantity'] ?></td>

                        <td><?= money($sale['total_amount']) ?></td>

                        <td><?= date("M d, Y h:i A", strtotime($sale['sale_date'])) ?></td>

                    </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

    <?php endif; ?>


    <!-- CUSTOMER CHATBOT -->
    <?php if ($userRole === "Customer"): ?>

    <section class="content-card chatbot-card" id="chatbot">

        <div class="section-heading">
            <div>
                <h2>PharmaForecast Medicine Chatbot</h2>
                <p>Ask general questions about medicines.</p>
            </div>

            <span class="badge info">Medicine Assistant</span>
        </div>

        <div class="chat-messages" id="chatMessages">

            <div class="bot-message">
                Hello! I can help you find general medicine information,
                prices, and availability. What would you like to know?
            </div>

        </div>

        <form id="chatForm" class="chat-form">

            <input
                type="text"
                id="chatInput"
                placeholder="Ask about a medicine..."
                required
            >

            <button type="submit">
                <i data-lucide="send"></i>
                Send
            </button>

        </form>

        <p class="safety-note">
            This chatbot provides basic information only. It does not diagnose
            illnesses or prescribe medicines. Consult a pharmacist or doctor
            for medical advice.
        </p>

    </section>

    <?php endif; ?>


    <!-- SUPPLIER ORDERS -->
    <?php if ($userRole === "Admin" || $userRole === "Pharmacist" || $userRole === "Supplier"): ?>

    <section class="content-card" id="orders">

        <div class="section-heading">
            <div>
                <h2><?= $userRole === "Supplier" ? "My Medicine Orders" : "Supplier Orders" ?></h2>
                <p>Monitor requested medicines and delivery progress.</p>
            </div>

            <span class="badge warning"><?= $pendingOrders ?> Pending</span>
        </div>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Medicine</th>
                        <th>Supplier</th>
                        <th>Quantity</th>
                        <th>Status</th>
                        <th>Order Date</th>
                    </tr>
                </thead>

                <tbody>

                <?php
                $displayOrders = $userRole === "Supplier"
                    ? $supplierOrders
                    : $orders;
                ?>

                <?php if (empty($displayOrders)): ?>

                    <tr>
                        <td colspan="6" class="empty-state">
                            No orders available.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($displayOrders as $order): ?>

                    <tr>

                        <td>#<?= (int)$order['id'] ?></td>

                        <td><?= htmlspecialchars($order['medicine_name'] ?? 'N/A') ?></td>

                        <td><?= htmlspecialchars($order['supplier_name'] ?? $userName) ?></td>

                        <td><?= (int)$order['quantity'] ?></td>

                        <td>
                            <span class="badge info">
                                <?= htmlspecialchars($order['status']) ?>
                            </span>
                        </td>

                        <td><?= date("M d, Y", strtotime($order['order_date'])) ?></td>

                    </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

    <?php endif; ?>


    <!-- SYSTEM ACTIVITIES -->
    <?php if ($userRole === "Admin"): ?>

    <section class="content-card" id="activities">

        <div class="section-heading">
            <div>
                <h2>System Activities</h2>
                <p>Recent activities recorded in the system.</p>
            </div>
        </div>

        <?php if (empty($activities)): ?>

            <p class="empty-state">No activities recorded yet.</p>

        <?php else: ?>

            <?php foreach ($activities as $activity): ?>

                <div class="activity-row">

                    <div class="activity-icon">
                        <i data-lucide="activity"></i>
                    </div>

                    <div>
                        <strong><?= htmlspecialchars($activity['activity']) ?></strong>
                        <small>
                            <?= htmlspecialchars($activity['full_name'] ?? 'System') ?>
                            •
                            <?= date("M d, Y h:i A", strtotime($activity['activity_date'])) ?>
                        </small>
                    </div>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>

    <?php endif; ?>


    <!-- SUPPLIER ORDER HISTORY -->
    <?php if ($userRole === "Supplier"): ?>

    <section class="content-card" id="history">

        <div class="section-heading">
            <div>
                <h2>Order History</h2>
                <p>Previous and completed medicine orders.</p>
            </div>
        </div>

        <p>
            Your order records are displayed in the My Medicine Orders table above.
            Delivered orders are marked with their delivery status.
        </p>

    </section>

    <?php endif; ?>


    <footer class="footer">
        © 2026 PharmaForecast. All Rights Reserved.
    </footer>

</main>

</div>


<script>
lucide.createIcons();

// BASIC DATABASE-LOOKUP CHATBOT
const chatForm = document.getElementById("chatForm");

if (chatForm) {

    chatForm.addEventListener("submit", async function(e) {

        e.preventDefault();

        const input = document.getElementById("chatInput");
        const messages = document.getElementById("chatMessages");

        const question = input.value.trim();

        if (!question) return;

        const userMessage = document.createElement("div");
        userMessage.className = "user-message";
        userMessage.textContent = question;

        messages.appendChild(userMessage);

        input.value = "";

        const botMessage = document.createElement("div");
        botMessage.className = "bot-message";
        botMessage.textContent = "Checking the pharmacy medicine list...";

        messages.appendChild(botMessage);

        messages.scrollTop = messages.scrollHeight;

        try {

            const response = await fetch("chatbot.php", {
                method: "POST",
                headers: {
                    "Content-Type": "application/x-www-form-urlencoded"
                },
                body: "question=" + encodeURIComponent(question)
            });

            const data = await response.json();

            botMessage.textContent = data.reply || "Sorry, I could not process your question.";

        } catch (error) {

            botMessage.textContent = "Unable to connect to the medicine assistant.";

        }

        messages.scrollTop = messages.scrollHeight;

    });

}
</script>

</body>
</html>

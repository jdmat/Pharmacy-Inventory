<?php
session_start();
require_once "config.php";


if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$userId = (int) $_SESSION['user_id'];
$userName = $_SESSION['full_name'] ?? "Administrator";
$userRole = strtolower(trim($_SESSION['role'] ?? ''));


if (!in_array($userRole, ['admin', 'administrator'], true)) {
    header("Location: index.php");
    exit();
}


function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function getCount($conn, $sql) {
    try {
        $result = $conn->query($sql);
        $row = $result->fetch_assoc();
        return (int)($row['total'] ?? 0);
    } catch (Throwable $error) {
        return 0;
    }
}

function getAmount($conn, $sql) {
    try {
        $result = $conn->query($sql);
        $row = $result->fetch_assoc();
        return (float)($row['total'] ?? 0);
    } catch (Throwable $error) {
        return 0;
    }
}

function getRows($conn, $sql) {
    try {
        $result = $conn->query($sql);
        return $result->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable $error) {
        return [];
    }
}

function peso($amount) {
    return "₱" . number_format((float)$amount, 2);
}


$totalUsers = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM users"
);

$totalPharmacists = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM users
     WHERE LOWER(role) = 'pharmacist'"
);

$totalSuppliers = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM users
     WHERE LOWER(role) = 'supplier'"
);

$totalCustomers = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM users
     WHERE LOWER(role) = 'customer'"
);

$totalMedicines = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM medicines"
);

$totalStocks = getCount(
    $conn,
    "SELECT COALESCE(SUM(stock_quantity), 0) AS total
     FROM medicines"
);

$lowStocks = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM medicines
     WHERE stock_quantity <= reorder_level
     AND stock_quantity > 0
     AND (expiry_date IS NULL OR expiry_date >= CURDATE())"
);

$outOfStock = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM medicines
     WHERE stock_quantity <= 0"
);

$expiredMedicines = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM medicines
     WHERE expiry_date < CURDATE()"
);

$totalSales = getAmount(
    $conn,
    "SELECT COALESCE(SUM(total_amount), 0) AS total
     FROM sales"
);

$todaySales = getAmount(
    $conn,
    "SELECT COALESCE(SUM(total_amount), 0) AS total
     FROM sales
     WHERE DATE(sale_date) = CURDATE()"
);

$monthSales = getAmount(
    $conn,
    "SELECT COALESCE(SUM(total_amount), 0) AS total
     FROM sales
     WHERE MONTH(sale_date) = MONTH(CURDATE())
     AND YEAR(sale_date) = YEAR(CURDATE())"
);

$totalTransactions = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM sales"
);

$totalOrders = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM supplier_orders"
);

$pendingOrders = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM supplier_orders
     WHERE status = 'Pending'"
);



$users = getRows(
    $conn,
    "SELECT id, full_name, email, role, created_at
     FROM users
     ORDER BY created_at DESC
     LIMIT 10"
);



$medicines = getRows(
    $conn,
    "SELECT *
     FROM medicines
     ORDER BY medicine_name ASC
     LIMIT 10"
);


$lowStockMedicines = getRows(
    $conn,
    "SELECT *
     FROM medicines
     WHERE stock_quantity <= reorder_level
     AND stock_quantity > 0
     AND (expiry_date IS NULL OR expiry_date >= CURDATE())
     ORDER BY stock_quantity ASC
     LIMIT 8"
);


$expiredList = getRows(
    $conn,
    "SELECT *
     FROM medicines
     WHERE expiry_date < CURDATE()
     ORDER BY expiry_date ASC
     LIMIT 8"
);



$recentSales = getRows(
    $conn,
    "SELECT
        s.id,
        s.quantity,
        s.total_amount,
        s.sale_date,
        m.medicine_name
     FROM sales s
     LEFT JOIN medicines m ON s.medicine_id = m.id
     ORDER BY s.sale_date DESC
     LIMIT 8"
);


$orders = getRows(
    $conn,
    "SELECT
        so.id,
        so.quantity,
        so.status,
        so.order_date,
        m.medicine_name,
        u.full_name AS supplier_name
     FROM supplier_orders so
     LEFT JOIN medicines m ON so.medicine_id = m.id
     LEFT JOIN users u ON so.supplier_id = u.id
     ORDER BY so.order_date DESC
     LIMIT 8"
);


$activities = getRows(
    $conn,
    "SELECT
        a.activity,
        a.activity_date,
        u.full_name
     FROM system_activities a
     LEFT JOIN users u ON a.user_id = u.id
     ORDER BY a.activity_date DESC
     LIMIT 10"
);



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
                AND s.sale_date < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
                THEN s.quantity
                ELSE 0
            END
        ), 0) AS sold_30_days
     FROM medicines m
     LEFT JOIN sales s ON m.id = s.medicine_id
     GROUP BY
        m.id,
        m.medicine_name,
        m.stock_quantity,
        m.reorder_level
     ORDER BY sold_30_days DESC
     LIMIT 10"
);



$monthlySales = getRows(
    $conn,
    "SELECT
        MONTH(sale_date) AS month_number,
        COALESCE(SUM(total_amount), 0) AS total
     FROM sales
     WHERE YEAR(sale_date) = YEAR(CURDATE())
     GROUP BY MONTH(sale_date)
     ORDER BY MONTH(sale_date)"
);

$monthNames = [
    1 => 'Jan', 2 => 'Feb', 3 => 'Mar',
    4 => 'Apr', 5 => 'May', 6 => 'Jun',
    7 => 'Jul', 8 => 'Aug', 9 => 'Sep',
    10 => 'Oct', 11 => 'Nov', 12 => 'Dec'
];

$monthlyData = array_fill(1, 12, 0);

foreach ($monthlySales as $sale) {
    $monthlyData[(int)$sale['month_number']] =
        (float)$sale['total'];
}

$chartMax = max(1, ...$monthlyData);


$notificationCount =
    $lowStocks +
    $outOfStock +
    $expiredMedicines +
    $pendingOrders;

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Admin Dashboard | PharmaForecast</title>

<link rel="preconnect" href="https://fonts.googleapis.com">

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

<script src="https://unpkg.com/lucide@latest"></script>

<style>



* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: 'Poppins', sans-serif;
}

html {
    scroll-behavior: smooth;
}

body {
    background: #f1f5f9;
    color: #29455e;
}

.dashboard {
    min-height: 100vh;
}

/* SIDEBAR */

.sidebar {
    width: 255px;
    background: linear-gradient(160deg, #07508c, #087fbd);
    color: white;
    position: fixed;
    top: 0;
    bottom: 0;
    left: 0;
    padding: 25px 17px;
    display: flex;
    flex-direction: column;
    z-index: 100;
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 5px 7px 25px;
    border-bottom: 1px solid rgba(255,255,255,.2);
}

.brand-logo {
    width: 43px;
    height: 43px;
    background: white;
    color: #087fbd;
    border-radius: 11px;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 29px;
    font-weight: bold;
}

.brand h2 {
    font-size: 17px;
}

.brand small {
    font-size: 11px;
    color: #d7eaff;
}

.profile {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 23px 8px;
}

.avatar {
    width: 43px;
    height: 43px;
    border-radius: 50%;
    background: white;
    color: #087fbd;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    font-weight: 700;
}

.profile h3 {
    font-size: 12px;
    font-weight: 600;
}

.profile p {
    font-size: 10px;
    color: #d7eaff;
    margin-top: 3px;
}

.menu-label {
    font-size: 10px;
    letter-spacing: 1.5px;
    color: #c5e3f8;
    margin: 8px 10px 13px;
}

.navigation {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.navigation a,
.logout {
    display: flex;
    align-items: center;
    gap: 13px;
    color: #e0efff;
    text-decoration: none;
    padding: 12px;
    border-radius: 8px;
    font-size: 11px;
    transition: .3s;
}

.navigation a i,
.logout i {
    width: 17px;
    height: 17px;
}

.navigation a:hover,
.navigation a.active {
    background: white;
    color: #07508c;
}

.sidebar-bottom {
    margin-top: auto;
    border-top: 1px solid rgba(255,255,255,.2);
    padding-top: 15px;
}

.logout:hover {
    background: rgba(255,255,255,.15);
}

/* MAIN */

.main-content {
    margin-left: 255px;
    padding: 28px 35px;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-bottom: 22px;
    border-bottom: 1px solid #e1e8ef;
}

.topbar h2 {
    color: #173b5c;
    font-size: 21px;
}

.topbar p {
    color: #8293a3;
    font-size: 11px;
    margin-top: 5px;
}

.topbar-right {
    display: flex;
    align-items: center;
    gap: 15px;
}

.date {
    font-size: 11px;
    color: #65798b;
    display: flex;
    align-items: center;
    gap: 7px;
}

.date i {
    width: 15px;
}

.notification {
    width: 39px;
    height: 39px;
    background: white;
    border: 1px solid #e5ebf0;
    border-radius: 9px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #087fbd;
    text-decoration: none;
    position: relative;
}

.notification i {
    width: 18px;
}

.notification span {
    position: absolute;
    top: -5px;
    right: -5px;
    background: #e74c3c;
    color: white;
    font-size: 8px;
    min-width: 16px;
    height: 16px;
    border-radius: 50%;
    display: flex;
    justify-content: center;
    align-items: center;
}

/* WELCOME */

.welcome {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin: 28px 0;
}

.welcome h1 {
    color: #173b5c;
    font-size: 23px;
    margin-bottom: 6px;
}

.welcome p {
    color: #8293a3;
    font-size: 12px;
}

.system-status {
    background: #e3f8ed;
    color: #168b54;
    padding: 9px 14px;
    border-radius: 20px;
    font-size: 10px;
}

/* SUMMARY CARDS */

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 17px;
    margin-bottom: 20px;
}

.stat-card {
    background: white;
    border: 1px solid #edf1f5;
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 4px 15px rgba(30,70,100,.04);
}

.stat-icon {
    width: 41px;
    height: 41px;
    display: flex;
    justify-content: center;
    align-items: center;
    border-radius: 10px;
    margin-bottom: 14px;
}

.stat-icon i {
    width: 20px;
}

.stat-card p {
    color: #8293a3;
    font-size: 11px;
}

.stat-card h2 {
    color: #173b5c;
    font-size: 25px;
    margin: 7px 0;
    overflow-wrap: anywhere;
}

.stat-card small {
    color: #9aa8b5;
    font-size: 10px;
}

.blue .stat-icon {
    background: #e1f2ff;
    color: #0785c7;
}

.green .stat-icon {
    background: #e3f8ed;
    color: #16a065;
}

.orange .stat-icon {
    background: #fff1df;
    color: #e99527;
}

.purple .stat-icon {
    background: #f0e9ff;
    color: #8555c7;
}

.red .stat-icon {
    background: #ffe7e7;
    color: #d94343;
}

/* SECTION */

.section-card {
    background: white;
    border: 1px solid #edf1f5;
    border-radius: 12px;
    padding: 22px;
    margin-bottom: 22px;
    box-shadow: 0 4px 15px rgba(30,70,100,.04);
    scroll-margin-top: 20px;
}

.section-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 20px;
}

.section-heading h2 {
    color: #173b5c;
    font-size: 16px;
    margin-bottom: 5px;
}

.section-heading p {
    color: #9aa8b5;
    font-size: 10px;
}

.view-all {
    color: #0785c7;
    text-decoration: none;
    font-size: 10px;
    font-weight: 600;
}

/* TABLE */

.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 570px;
}

thead {
    background: #f5f8fb;
}

th {
    padding: 13px;
    text-align: left;
    font-size: 10px;
    color: #71879a;
    white-space: nowrap;
}

td {
    padding: 14px 13px;
    border-bottom: 1px solid #edf1f5;
    color: #65798b;
    font-size: 10px;
}

td strong {
    color: #29455e;
}

tbody tr:hover {
    background: #f9fcff;
}

.empty {
    text-align: center;
    color: #9aa8b5;
    padding: 25px;
}

/* BADGES */

.badge {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 600;
    white-space: nowrap;
}

.success {
    background: #e3f8ed;
    color: #168b54;
}

.warning {
    background: #fff1df;
    color: #d8891e;
}

.danger {
    background: #ffe7e7;
    color: #d94343;
}

.info {
    background: #e1f2ff;
    color: #0785c7;
}

/* TWO COLUMNS */

.two-columns {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
}

/* ALERT ROWS */

.alert-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    padding: 13px 0;
    border-bottom: 1px solid #edf1f5;
}

.alert-row strong {
    display: block;
    font-size: 11px;
    color: #29455e;
}

.alert-row small {
    display: block;
    font-size: 9px;
    color: #9aa8b5;
    margin-top: 4px;
}

/* REPORT CHART */

.chart {
    display: flex;
    flex-direction: column;
    gap: 13px;
}

.chart-row {
    display: grid;
    grid-template-columns: 38px 1fr 105px;
    align-items: center;
    gap: 12px;
}

.chart-row label {
    color: #71879a;
    font-size: 10px;
}

.bar-bg {
    height: 11px;
    background: #edf3f8;
    border-radius: 20px;
    overflow: hidden;
}

.bar {
    height: 100%;
    background: linear-gradient(90deg, #087fbd, #42b5e8);
    border-radius: 20px;
}

.chart-row strong {
    text-align: right;
    color: #29455e;
    font-size: 9px;
}

/* FORECAST */

.forecast-note {
    background: #f0f8fd;
    color: #65869c;
    font-size: 10px;
    line-height: 1.7;
    padding: 12px;
    border-radius: 7px;
    margin-top: 15px;
}

/* ACTIVITY */

.activity-row {
    display: flex;
    gap: 13px;
    align-items: center;
    padding: 13px 0;
    border-bottom: 1px solid #edf1f5;
}

.activity-icon {
    width: 36px;
    height: 36px;
    border-radius: 9px;
    background: #e8f5fd;
    color: #0785c7;
    display: flex;
    align-items: center;
    justify-content: center;
}

.activity-icon i {
    width: 17px;
}

.activity-row strong {
    font-size: 10px;
    color: #29455e;
}

.activity-row small {
    display: block;
    color: #9aa8b5;
    font-size: 9px;
    margin-top: 4px;
}

/* FOOTER */

.footer {
    text-align: center;
    padding: 25px 10px;
    color: #9aa8b5;
    font-size: 10px;
}

/* RESPONSIVE */

@media(max-width:1100px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

    .main-content {
        padding: 25px 20px;
    }
}

@media(max-width:750px) {
    .sidebar {
        width: 70px;
        padding: 20px 9px;
    }

    .brand {
        justify-content: center;
        padding: 5px 0 25px;
    }

    .brand h2,
    .brand small,
    .profile h3,
    .profile p,
    .menu-label,
    .navigation span,
    .logout span {
        display: none;
    }

    .profile {
        justify-content: center;
        padding: 20px 0;
    }

    .navigation a,
    .logout {
        justify-content: center;
        padding: 13px 0;
    }

    .main-content {
        margin-left: 70px;
        padding: 20px 14px;
    }

    .two-columns {
        grid-template-columns: 1fr;
    }

    .date {
        display: none;
    }
}

@media(max-width:480px) {
    .stats {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .stat-card {
        padding: 14px;
    }

    .stat-card h2 {
        font-size: 20px;
    }

    .section-card {
        padding: 15px;
    }

    .welcome {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
    }

    .welcome h1 {
        font-size: 19px;
    }

    .topbar h2 {
        font-size: 17px;
    }
}

</style>

</head>

<body>

<div class="dashboard">

<!-- =================================
     SIDEBAR
================================= -->

<aside class="sidebar">

    <div class="brand">

        <div class="brand-logo">✚</div>

        <div>
            <h2>PharmaForecast</h2>
            <small>ADMINISTRATOR PORTAL</small>
        </div>

    </div>

    <div class="profile">

        <div class="avatar">
            <?= strtoupper(substr($userName, 0, 1)) ?>
        </div>

        <div>
            <h3><?= e($userName) ?></h3>
            <p>Administrator</p>
        </div>

    </div>

    <p class="menu-label">MAIN MENU</p>

    <nav class="navigation">

        <a href="#overview" class="active">
            <i data-lucide="layout-dashboard"></i>
            <span>Overview</span>
        </a>

        <a href="#users">
            <i data-lucide="users"></i>
            <span>User Management</span>
        </a>

        <a href="#pharmacists">
            <i data-lucide="user-round"></i>
            <span>Pharmacists</span>
        </a>

        <a href="#suppliers">
            <i data-lucide="truck"></i>
            <span>Suppliers</span>
        </a>

        <a href="#medicines">
            <i data-lucide="pill"></i>
            <span>Medicine List</span>
        </a>

        <a href="#inventory">
            <i data-lucide="package"></i>
            <span>Inventory Monitoring</span>
        </a>

        <a href="#reports">
            <i data-lucide="chart-column"></i>
            <span>Sales & Reports</span>
        </a>

        <a href="#forecast">
            <i data-lucide="trending-up"></i>
            <span>Demand Forecasting</span>
        </a>

        <a href="#activities">
            <i data-lucide="activity"></i>
            <span>System Activities</span>
        </a>

    </nav>

    <div class="sidebar-bottom">

        <a href="logout.php" class="logout">
            <i data-lucide="log-out"></i>
            <span>Logout</span>
        </a>

    </div>

</aside>


<!-- =================================
     MAIN CONTENT
================================= -->

<main class="main-content">

    <!-- TOP BAR -->

    <header class="topbar">

        <div>
            <h2>Admin Dashboard</h2>

            <p>
                Pharmacy Inventory and Medicine Demand Forecasting System
            </p>
        </div>

        <div class="topbar-right">

            <div class="date">
                <i data-lucide="calendar"></i>
                <?= date("F d, Y") ?>
            </div>

            <a href="#inventory" class="notification" title="View notifications">

                <i data-lucide="bell"></i>

                <?php if ($notificationCount > 0): ?>
                    <span>
                        <?= $notificationCount > 99 ? '99+' : $notificationCount ?>
                    </span>
                <?php endif; ?>

            </a>

            <div class="avatar">
                <?= strtoupper(substr($userName, 0, 1)) ?>
            </div>

        </div>

    </header>


    <!-- OVERVIEW -->

    <section id="overview">

        <div class="welcome">

            <div>
                <h1>Welcome back, <?= e($userName) ?>!</h1>

                <p>
                    Here's the overall status of your pharmacy system.
                </p>
            </div>

            <span class="system-status">
                ● System Active
            </span>

        </div>


        <!-- MAIN SUMMARY CARDS -->

        <div class="stats">

            <div class="stat-card blue">

                <div class="stat-icon">
                    <i data-lucide="users"></i>
                </div>

                <p>Total Registered Users</p>

                <h2><?= number_format($totalUsers) ?></h2>

                <small>All system accounts</small>

            </div>


            <div class="stat-card green">

                <div class="stat-icon">
                    <i data-lucide="pill"></i>
                </div>

                <p>Total Medicines</p>

                <h2><?= number_format($totalMedicines) ?></h2>

                <small>Registered medicine types</small>

            </div>


            <div class="stat-card orange">

                <div class="stat-icon">
                    <i data-lucide="package"></i>
                </div>

                <p>Available Stock Units</p>

                <h2><?= number_format($totalStocks) ?></h2>

                <small>Total units in inventory</small>

            </div>


            <div class="stat-card purple">

                <div class="stat-icon">
                    <i data-lucide="wallet"></i>
                </div>

                <p>Total Sales</p>

                <h2><?= peso($totalSales) ?></h2>

                <small>All recorded transactions</small>

            </div>

        </div>


        <!-- SECOND SUMMARY CARDS -->

        <div class="stats">

            <div class="stat-card blue">

                <div class="stat-icon">
                    <i data-lucide="user-round"></i>
                </div>

                <p>Pharmacists</p>

                <h2><?= $totalPharmacists ?></h2>

                <small>Registered pharmacists</small>

            </div>


            <div class="stat-card green">

                <div class="stat-icon">
                    <i data-lucide="truck"></i>
                </div>

                <p>Suppliers</p>

                <h2><?= $totalSuppliers ?></h2>

                <small>Registered suppliers</small>

            </div>


            <div class="stat-card orange">

                <div class="stat-icon">
                    <i data-lucide="alert-triangle"></i>
                </div>

                <p>Low Stock Alerts</p>

                <h2><?= $lowStocks ?></h2>

                <small>Medicines needing restocking</small>

            </div>


            <div class="stat-card red">

                <div class="stat-icon">
                    <i data-lucide="calendar-x"></i>
                </div>

                <p>Expired Medicines</p>

                <h2><?= $expiredMedicines ?></h2>

                <small>Medicines past expiry date</small>

            </div>

        </div>

    </section>


    <!-- USER MANAGEMENT -->

    <section class="section-card" id="users">

        <div class="section-heading">

            <div>
                <h2>User Management</h2>

                <p>
                    View all registered accounts in PharmaForecast.
                </p>
            </div>

            <span class="badge info">
                <?= $totalUsers ?> Users
            </span>

        </div>

        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>
                        <th>User ID</th>
                        <th>Full Name</th>
                        <th>Email Address</th>
                        <th>Account Role</th>
                        <th>Date Registered</th>
                    </tr>

                </thead>

                <tbody>

                <?php if (empty($users)): ?>

                    <tr>
                        <td colspan="5" class="empty">
                            No registered users found.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($users as $user): ?>

                    <tr>

                        <td>#<?= (int)$user['id'] ?></td>

                        <td>
                            <strong><?= e($user['full_name']) ?></strong>
                        </td>

                        <td><?= e($user['email']) ?></td>

                        <td>
                            <span class="badge info">
                                <?= e($user['role']) ?>
                            </span>
                        </td>

                        <td>
                            <?= !empty($user['created_at'])
                                ? date("M d, Y", strtotime($user['created_at']))
                                : 'N/A' ?>
                        </td>

                    </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>


    <!-- PHARMACISTS -->

    <section class="section-card" id="pharmacists">

        <div class="section-heading">

            <div>
                <h2>Pharmacist Management</h2>
                <p>View registered pharmacy personnel.</p>
            </div>

            <span class="badge info">
                <?= $totalPharmacists ?> Pharmacists
            </span>

        </div>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Pharmacist Name</th>
                        <th>Email Address</th>
                        <th>Account Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php
                $pharmacists = getRows(
                    $conn,
                    "SELECT id, full_name, email
                     FROM users
                     WHERE LOWER(role)='pharmacist'
                     ORDER BY full_name ASC
                     LIMIT 10"
                );
                ?>

                <?php if (empty($pharmacists)): ?>

                    <tr>
                        <td colspan="4" class="empty">
                            No pharmacists registered yet.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($pharmacists as $person): ?>

                    <tr>

                        <td>#<?= (int)$person['id'] ?></td>

                        <td><strong><?= e($person['full_name']) ?></strong></td>

                        <td><?= e($person['email']) ?></td>

                        <td>
                            <span class="badge success">Registered</span>
                        </td>

                    </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>


    <!-- SUPPLIERS -->

    <section class="section-card" id="suppliers">

        <div class="section-heading">

            <div>
                <h2>Supplier Management</h2>
                <p>View registered medicine suppliers.</p>
            </div>

            <span class="badge info">
                <?= $totalSuppliers ?> Suppliers
            </span>

        </div>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Supplier Name</th>
                        <th>Email Address</th>
                        <th>Account Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php
                $suppliers = getRows(
                    $conn,
                    "SELECT id, full_name, email
                     FROM users
                     WHERE LOWER(role)='supplier'
                     ORDER BY full_name ASC
                     LIMIT 10"
                );
                ?>

                <?php if (empty($suppliers)): ?>

                    <tr>
                        <td colspan="4" class="empty">
                            No suppliers registered yet.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($suppliers as $person): ?>

                    <tr>

                        <td>#<?= (int)$person['id'] ?></td>

                        <td><strong><?= e($person['full_name']) ?></strong></td>

                        <td><?= e($person['email']) ?></td>

                        <td>
                            <span class="badge success">Registered</span>
                        </td>

                    </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>


    <!-- MEDICINE LIST -->

    <section class="section-card" id="medicines">

        <div class="section-heading">

            <div>
                <h2>Medicine List</h2>
                <p>All medicines registered in the pharmacy.</p>
            </div>

            <span class="badge info">
                <?= $totalMedicines ?> Medicines
            </span>

        </div>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Medicine Name</th>
                        <th>Category</th>
                        <th>Price</th>
                        <th>Stock</th>
                        <th>Expiry Date</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($medicines)): ?>

                    <tr>
                        <td colspan="6" class="empty">
                            No medicines registered yet.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($medicines as $medicine): ?>

                    <?php
                    $stock = (int)$medicine['stock_quantity'];
                    $isExpired = !empty($medicine['expiry_date'])
                        && $medicine['expiry_date'] < date('Y-m-d');
                    ?>

                    <tr>

                        <td>
                            <strong><?= e($medicine['medicine_name']) ?></strong>
                        </td>

                        <td><?= e($medicine['category']) ?></td>

                        <td><?= peso($medicine['price']) ?></td>

                        <td><?= number_format($stock) ?></td>

                        <td><?= e($medicine['expiry_date'] ?: 'N/A') ?></td>

                        <td>

                            <?php if ($isExpired): ?>

                                <span class="badge danger">Expired</span>

                            <?php elseif ($stock <= 0): ?>

                                <span class="badge danger">Out of Stock</span>

                            <?php elseif ($stock <= (int)$medicine['reorder_level']): ?>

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


    <!-- INVENTORY MONITORING -->

    <section id="inventory">

        <div class="two-columns">

            <div class="section-card">

                <div class="section-heading">

                    <div>
                        <h2>Low Stock Monitoring</h2>
                        <p>Medicines that need restocking.</p>
                    </div>

                    <span class="badge warning">
                        <?= $lowStocks ?>
                    </span>

                </div>

                <?php if (empty($lowStockMedicines)): ?>

                    <p class="empty">No low-stock medicines.</p>

                <?php else: ?>

                    <?php foreach ($lowStockMedicines as $medicine): ?>

                    <div class="alert-row">

                        <div>
                            <strong><?= e($medicine['medicine_name']) ?></strong>

                            <small>
                                Reorder level:
                                <?= (int)$medicine['reorder_level'] ?>
                            </small>
                        </div>

                        <span class="badge warning">
                            <?= (int)$medicine['stock_quantity'] ?> left
                        </span>

                    </div>

                    <?php endforeach; ?>

                <?php endif; ?>

                <div class="alert-row">
                    <div>
                        <strong>Out of Stock Medicines</strong>
                        <small>Medicines with zero or negative stock</small>
                    </div>

                    <span class="badge danger">
                        <?= $outOfStock ?>
                    </span>
                </div>

            </div>


            <div class="section-card">

                <div class="section-heading">

                    <div>
                        <h2>Expired Medicines</h2>
                        <p>Medicines that have passed their expiry date.</p>
                    </div>

                    <span class="badge danger">
                        <?= $expiredMedicines ?>
                    </span>

                </div>

                <?php if (empty($expiredList)): ?>

                    <p class="empty">No expired medicines.</p>

                <?php else: ?>

                    <?php foreach ($expiredList as $medicine): ?>

                    <div class="alert-row">

                        <div>
                            <strong><?= e($medicine['medicine_name']) ?></strong>

                            <small>
                                Expiry date:
                                <?= e($medicine['expiry_date']) ?>
                            </small>
                        </div>

                        <span class="badge danger">Expired</span>

                    </div>

                    <?php endforeach; ?>

                <?php endif; ?>

            </div>

        </div>

    </section>


    <!-- SALES AND REPORTS -->

    <section class="section-card" id="reports">

        <div class="section-heading">

            <div>
                <h2>Sales and Reports</h2>
                <p>Monitor the pharmacy's sales performance.</p>
            </div>

            <span class="badge info">
                <?= number_format($totalTransactions) ?> Transactions
            </span>

        </div>

        <div class="stats">

            <div class="stat-card blue">
                <p>Today's Sales</p>
                <h2><?= peso($todaySales) ?></h2>
                <small>Sales recorded today</small>
            </div>

            <div class="stat-card green">
                <p>This Month's Sales</p>
                <h2><?= peso($monthSales) ?></h2>
                <small>Current month</small>
            </div>

            <div class="stat-card purple">
                <p>Total Sales</p>
                <h2><?= peso($totalSales) ?></h2>
                <small>All-time sales</small>
            </div>

            <div class="stat-card orange">
                <p>Total Transactions</p>
                <h2><?= number_format($totalTransactions) ?></h2>
                <small>Recorded sales</small>
            </div>

        </div>

        <h3 style="font-size:13px; color:#29455e; margin-bottom:18px;">
            Monthly Sales Report - <?= date("Y") ?>
        </h3>

        <div class="chart">

            <?php foreach ($monthNames as $number => $month): ?>

                <?php
                $amount = $monthlyData[$number];
                $percentage = ($amount / $chartMax) * 100;
                ?>

                <div class="chart-row">

                    <label><?= $month ?></label>

                    <div class="bar-bg">

                        <div class="bar"
                             style="width:<?= number_format($percentage, 2, '.', '') ?>%">
                        </div>

                    </div>

                    <strong><?= peso($amount) ?></strong>

                </div>

            <?php endforeach; ?>

        </div>

        <div style="height:25px;"></div>

        <div class="section-heading">

            <div>
                <h2>Recent Sales Transactions</h2>
                <p>Latest medicine sales recorded in the database.</p>
            </div>

        </div>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Transaction ID</th>
                        <th>Medicine</th>
                        <th>Quantity</th>
                        <th>Total Amount</th>
                        <th>Date</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($recentSales)): ?>

                    <tr>
                        <td colspan="5" class="empty">
                            No sales transactions yet.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($recentSales as $sale): ?>

                    <tr>

                        <td>#<?= (int)$sale['id'] ?></td>

                        <td>
                            <?= e($sale['medicine_name'] ?? 'Medicine unavailable') ?>
                        </td>

                        <td><?= (int)$sale['quantity'] ?></td>

                        <td><?= peso($sale['total_amount']) ?></td>

                        <td>
                            <?= date("M d, Y h:i A", strtotime($sale['sale_date'])) ?>
                        </td>

                    </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>


    <!-- DEMAND FORECASTING -->

    <section class="section-card" id="forecast">

        <div class="section-heading">

            <div>
                <h2>Medicine Demand Forecasting</h2>

                <p>
                    Estimate future medicine requirements using previous sales
                    and current inventory.
                </p>
            </div>

            <span class="badge info">30-Day Analysis</span>

        </div>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Medicine</th>
                        <th>Sold in 30 Days</th>
                        <th>Current Stock</th>
                        <th>Estimated Demand</th>
                        <th>Suggested Order</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($forecast)): ?>

                    <tr>
                        <td colspan="5" class="empty">
                            No medicine records for forecasting.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($forecast as $item): ?>

                    <?php

                    $sold = (int)$item['sold_30_days'];
                    $stock = (int)$item['stock_quantity'];

                    // Basic 30-day estimate
                    $estimatedDemand = $sold;

                    // Add the medicine's reorder level as a stock buffer
                    $targetStock = $estimatedDemand +
                        (int)$item['reorder_level'];

                    $suggestedOrder = max(0, $targetStock - $stock);

                    ?>

                    <tr>

                        <td>
                            <strong><?= e($item['medicine_name']) ?></strong>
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

        <div class="forecast-note">

            <strong>Forecasting Information:</strong>

            This is a basic demand estimate using the previous 30 days of
            recorded sales. The suggested order also considers the medicine's
            reorder level. A trained AI forecasting model is not yet connected.

        </div>

    </section>


    <!-- SUPPLIER ORDERS -->

    <section class="section-card" id="orders">

        <div class="section-heading">

            <div>
                <h2>Supplier Orders</h2>
                <p>Monitor medicine orders and delivery progress.</p>
            </div>

            <span class="badge warning">
                <?= $pendingOrders ?> Pending Orders
            </span>

        </div>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Supplier</th>
                        <th>Medicine</th>
                        <th>Quantity</th>
                        <th>Status</th>
                        <th>Order Date</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($orders)): ?>

                    <tr>
                        <td colspan="6" class="empty">
                            No supplier orders recorded yet.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($orders as $order): ?>

                    <tr>

                        <td>#<?= (int)$order['id'] ?></td>

                        <td><?= e($order['supplier_name'] ?? 'N/A') ?></td>

                        <td><?= e($order['medicine_name'] ?? 'N/A') ?></td>

                        <td><?= (int)$order['quantity'] ?></td>

                        <td>
                            <span class="badge info">
                                <?= e($order['status']) ?>
                            </span>
                        </td>

                        <td>
                            <?= date("M d, Y", strtotime($order['order_date'])) ?>
                        </td>

                    </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>


    <!-- SYSTEM ACTIVITIES -->

    <section class="section-card" id="activities">

        <div class="section-heading">

            <div>
                <h2>System Activities</h2>

                <p>
                    Monitor recent activities performed in the system.
                </p>
            </div>

            <span class="badge info">Activity Logs</span>

        </div>

        <?php if (empty($activities)): ?>

            <p class="empty">
                No system activities recorded yet.
            </p>

        <?php else: ?>

            <?php foreach ($activities as $activity): ?>

                <div class="activity-row">

                    <div class="activity-icon">
                        <i data-lucide="activity"></i>
                    </div>

                    <div>

                        <strong><?= e($activity['activity']) ?></strong>

                        <small>
                            <?= e($activity['full_name'] ?? 'System') ?>
                            &bull;
                            <?= date(
                                "M d, Y h:i A",
                                strtotime($activity['activity_date'])
                            ) ?>
                        </small>

                    </div>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>


    <!-- FOOTER -->

    <footer class="footer">

        © 2026 PharmaForecast. All Rights Reserved.

    </footer>

</main>

</div>

<script>

// LOAD ICONS
lucide.createIcons();

// SIDEBAR ACTIVE LINK
const navLinks = document.querySelectorAll(".navigation a");

navLinks.forEach(link => {

    link.addEventListener("click", function() {

        navLinks.forEach(item => {
            item.classList.remove("active");
        });

        this.classList.add("active");

    });

});

</script>

</body>
</html>

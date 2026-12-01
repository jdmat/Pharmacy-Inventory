<?php
session_start();
require_once __DIR__ . "/config.php";

/* =========================
   LOGIN AND ROLE CHECK
========================= */
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$role = strtolower(trim($_SESSION['role'] ?? ''));

if ($role !== "pharmacist") {
    if ($role === "admin" || $role === "administrator") {
        header("Location: admin.php");
    } else {
        header("Location: index.php");
    }
    exit();
}

$pharmacistId = (int) $_SESSION['user_id'];
$pharmacistName = $_SESSION['full_name'] ?? "Pharmacist";
$pharmacistEmail = $_SESSION['email'] ?? "";

/* =========================
   DATABASE SETTINGS
========================= */
$conn->set_charset("utf8mb4");

$message = "";
$messageType = "success";

function h($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function setMessage($text, $type = "success") {
    $_SESSION['flash_message'] = $text;
    $_SESSION['flash_type'] = $type;
}

function redirectPage() {
    header("Location: pharmacist.php");
    exit();
}

/* =========================
   CREATE SALES TABLE
   IF IT DOES NOT EXIST
========================= */
$conn->query("
    CREATE TABLE IF NOT EXISTS sales (
        id INT AUTO_INCREMENT PRIMARY KEY,
        medicine_id INT NOT NULL,
        quantity INT NOT NULL,
        total_amount DECIMAL(10,2) NOT NULL,
        sale_date DATETIME DEFAULT CURRENT_TIMESTAMP,
        pharmacist_id INT NULL
    )
");

/* =========================
   GET FLASH MESSAGE
========================= */
if (isset($_SESSION['flash_message'])) {
    $message = $_SESSION['flash_message'];
    $messageType = $_SESSION['flash_type'] ?? "success";

    unset($_SESSION['flash_message'], $_SESSION['flash_type']);
}

/* =========================
   ADD MEDICINE
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_medicine'])) {
    $medicineName = trim($_POST['medicine_name'] ?? "");
    $category = trim($_POST['category'] ?? "");
    $price = (float)($_POST['price'] ?? 0);
    $stock = (int)($_POST['stock_quantity'] ?? 0);
    $reorderLevel = (int)($_POST['reorder_level'] ?? 0);
    $expiryDate = $_POST['expiry_date'] ?? "";

    if (
        $medicineName === "" ||
        $category === "" ||
        $price < 0 ||
        $stock < 0 ||
        $reorderLevel < 0 ||
        $expiryDate === ""
    ) {
        setMessage("Please complete all medicine fields correctly.", "error");
        redirectPage();
    }

    $stmt = $conn->prepare("
        INSERT INTO medicines
        (medicine_name, category, price, stock_quantity, reorder_level, expiry_date)
        VALUES (?, ?, ?, ?, ?, ?)
    ");

    $stmt->bind_param(
        "ssdiis",
        $medicineName,
        $category,
        $price,
        $stock,
        $reorderLevel,
        $expiryDate
    );

    if ($stmt->execute()) {
        setMessage("Medicine successfully added.");
    } else {
        setMessage("Unable to add medicine. Please check your database.", "error");
    }

    $stmt->close();
    redirectPage();
}

/* =========================
   UPDATE MEDICINE
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_medicine'])) {
    $medicineId = (int)($_POST['medicine_id'] ?? 0);
    $medicineName = trim($_POST['medicine_name'] ?? "");
    $category = trim($_POST['category'] ?? "");
    $price = (float)($_POST['price'] ?? 0);
    $stock = (int)($_POST['stock_quantity'] ?? 0);
    $reorderLevel = (int)($_POST['reorder_level'] ?? 0);
    $expiryDate = $_POST['expiry_date'] ?? "";

    if (
        $medicineId <= 0 ||
        $medicineName === "" ||
        $category === "" ||
        $price < 0 ||
        $stock < 0 ||
        $reorderLevel < 0 ||
        $expiryDate === ""
    ) {
        setMessage("Please enter valid medicine information.", "error");
        redirectPage();
    }

    $stmt = $conn->prepare("
        UPDATE medicines
        SET medicine_name = ?,
            category = ?,
            price = ?,
            stock_quantity = ?,
            reorder_level = ?,
            expiry_date = ?
        WHERE id = ?
    ");

    $stmt->bind_param(
        "ssdiisi",
        $medicineName,
        $category,
        $price,
        $stock,
        $reorderLevel,
        $expiryDate,
        $medicineId
    );

    if ($stmt->execute()) {
        setMessage("Medicine information successfully updated.");
    } else {
        setMessage("Unable to update medicine.", "error");
    }

    $stmt->close();
    redirectPage();
}

/* =========================
   DELETE MEDICINE
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_medicine'])) {
    $medicineId = (int)($_POST['medicine_id'] ?? 0);

    if ($medicineId <= 0) {
        setMessage("Invalid medicine selected.", "error");
        redirectPage();
    }

    $stmt = $conn->prepare("DELETE FROM medicines WHERE id = ?");
    $stmt->bind_param("i", $medicineId);

    try {
        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                setMessage("Medicine successfully deleted.");
            } else {
                setMessage("Medicine was not found.", "error");
            }
        } else {
            setMessage("Unable to delete medicine.", "error");
        }
    } catch (mysqli_sql_exception $e) {
        setMessage("This medicine cannot be deleted because it may have existing sales records.", "error");
    }

    $stmt->close();
    redirectPage();
}

/* =========================
   RECORD MEDICINE SALE
   AND DEDUCT STOCK
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['record_sale'])) {
    $medicineId = (int)($_POST['sale_medicine_id'] ?? 0);
    $quantity = (int)($_POST['sale_quantity'] ?? 0);

    if ($medicineId <= 0 || $quantity <= 0) {
        setMessage("Please select a medicine and enter a valid quantity.", "error");
        redirectPage();
    }

    try {
        $conn->begin_transaction();

        $stmt = $conn->prepare("
            SELECT medicine_name, price, stock_quantity, expiry_date
            FROM medicines
            WHERE id = ?
            FOR UPDATE
        ");

        $stmt->bind_param("i", $medicineId);
        $stmt->execute();
        $medicine = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$medicine) {
            throw new Exception("Medicine not found.");
        }

        if ($medicine['expiry_date'] < date("Y-m-d")) {
            throw new Exception("This medicine is expired and cannot be sold.");
        }

        if ((int)$medicine['stock_quantity'] < $quantity) {
            throw new Exception("Not enough stock available.");
        }

        $totalAmount = (float)$medicine['price'] * $quantity;

        $stmt = $conn->prepare("
            INSERT INTO sales
            (medicine_id, quantity, total_amount, pharmacist_id)
            VALUES (?, ?, ?, ?)
        ");

        $stmt->bind_param(
            "iidi",
            $medicineId,
            $quantity,
            $totalAmount,
            $pharmacistId
        );

        if (!$stmt->execute()) {
            throw new Exception("Unable to record sale.");
        }

        $stmt->close();

        $stmt = $conn->prepare("
            UPDATE medicines
            SET stock_quantity = stock_quantity - ?
            WHERE id = ?
        ");

        $stmt->bind_param("ii", $quantity, $medicineId);

        if (!$stmt->execute()) {
            throw new Exception("Unable to update medicine stock.");
        }

        $stmt->close();

        $conn->commit();

        setMessage("Sale recorded successfully. Medicine stock has been updated.");

    } catch (Exception $e) {
        $conn->rollback();
        setMessage($e->getMessage(), "error");
    }

    redirectPage();
}

/* =========================
   DASHBOARD COUNTS
========================= */
$totalMedicines = 0;
$totalStock = 0;
$lowStock = 0;
$outOfStock = 0;
$expiredMedicines = 0;
$todaySales = 0;
$todayRevenue = 0;

$result = $conn->query("SELECT COUNT(*) AS total FROM medicines");
if ($result) {
    $totalMedicines = (int)$result->fetch_assoc()['total'];
}

$result = $conn->query("SELECT COALESCE(SUM(stock_quantity), 0) AS total FROM medicines");
if ($result) {
    $totalStock = (int)$result->fetch_assoc()['total'];
}

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM medicines
    WHERE stock_quantity > 0
      AND stock_quantity <= reorder_level
      AND expiry_date >= CURDATE()
");
if ($result) {
    $lowStock = (int)$result->fetch_assoc()['total'];
}

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM medicines
    WHERE stock_quantity <= 0
");
if ($result) {
    $outOfStock = (int)$result->fetch_assoc()['total'];
}

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM medicines
    WHERE expiry_date < CURDATE()
");
if ($result) {
    $expiredMedicines = (int)$result->fetch_assoc()['total'];
}

$stmt = $conn->prepare("
    SELECT COUNT(*) AS total_sales,
           COALESCE(SUM(total_amount), 0) AS revenue
    FROM sales
    WHERE DATE(sale_date) = CURDATE()
");
$stmt->execute();
$todayData = $stmt->get_result()->fetch_assoc();
$stmt->close();

$todaySales = (int)($todayData['total_sales'] ?? 0);
$todayRevenue = (float)($todayData['revenue'] ?? 0);

/* =========================
   SEARCH MEDICINES
========================= */
$search = trim($_GET['search'] ?? "");

if ($search !== "") {
    $searchTerm = "%" . $search . "%";

    $stmt = $conn->prepare("
        SELECT *
        FROM medicines
        WHERE medicine_name LIKE ?
           OR category LIKE ?
        ORDER BY medicine_name ASC
    ");

    $stmt->bind_param("ss", $searchTerm, $searchTerm);
    $stmt->execute();
    $medicines = $stmt->get_result();
} else {
    $medicines = $conn->query("
        SELECT *
        FROM medicines
        ORDER BY medicine_name ASC
    ");
}

/* =========================
   SELECT MEDICINE FOR EDIT
========================= */
$editMedicine = null;

if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];

    $stmt = $conn->prepare("SELECT * FROM medicines WHERE id = ?");
    $stmt->bind_param("i", $editId);
    $stmt->execute();

    $editMedicine = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

/* =========================
   INVENTORY ALERTS
========================= */
$alerts = $conn->query("
    SELECT *
    FROM medicines
    WHERE stock_quantity <= reorder_level
       OR expiry_date < CURDATE()
    ORDER BY expiry_date ASC
");

/* =========================
   RECENT SALES
========================= */
$recentSales = $conn->query("
    SELECT
        s.id,
        s.quantity,
        s.total_amount,
        s.sale_date,
        m.medicine_name
    FROM sales s
    LEFT JOIN medicines m ON s.medicine_id = m.id
    ORDER BY s.sale_date DESC
    LIMIT 10
");

/* =========================
   DEMAND FORECASTING
   BASIC 30-DAY ESTIMATE
========================= */
$forecast = $conn->query("
    SELECT
        m.id,
        m.medicine_name,
        m.stock_quantity,
        COALESCE(SUM(
            CASE
                WHEN s.sale_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                THEN s.quantity
                ELSE 0
            END
        ), 0) AS sold_last_30_days
    FROM medicines m
    LEFT JOIN sales s ON m.id = s.medicine_id
    GROUP BY m.id, m.medicine_name, m.stock_quantity
    ORDER BY sold_last_30_days DESC
");

/* =========================
   MEDICINE LIST FOR SALE FORM
========================= */
$saleMedicines = $conn->query("
    SELECT id, medicine_name, stock_quantity, price, expiry_date
    FROM medicines
    WHERE stock_quantity > 0
      AND expiry_date >= CURDATE()
    ORDER BY medicine_name ASC
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pharmacist Dashboard | PharmaForecast</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>
:root {
    --blue: #087fbd;
    --dark-blue: #07508c;
    --button-blue: #0785c7;
    --button-hover: #056ba1;
    --heading: #173b5c;
    --background: #eef3f8;
    --white: #ffffff;
    --text: #536477;
    --border: #e1e9f0;
    --green: #1c9b69;
    --red: #df4b4b;
    --orange: #e99a2d;
    --shadow: 0 5px 20px rgba(24, 65, 100, 0.07);
}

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
    background: var(--background);
    color: var(--text);
}

/* SIDEBAR */
.sidebar {
    width: 255px;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
    padding: 28px 18px;
    color: white;
    background: linear-gradient(160deg, #087fbd, #07508c);
    display: flex;
    flex-direction: column;
    z-index: 100;
    overflow-y: auto;
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 0 10px 28px;
    border-bottom: 1px solid rgba(255,255,255,.2);
}

.brand-icon {
    width: 43px;
    height: 43px;
    background: white;
    color: var(--blue);
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 21px;
}

.brand h2 {
    font-size: 19px;
    font-weight: 700;
    color: white;
}

.brand p {
    font-size: 10px;
    letter-spacing: 1.5px;
    color: rgba(255,255,255,.8);
}

.profile {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 25px 10px;
}

.profile-icon {
    width: 43px;
    height: 43px;
    border-radius: 50%;
    background: rgba(255,255,255,.2);
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 18px;
}

.profile-info h3 {
    font-size: 13px;
    color: white;
    font-weight: 600;
}

.profile-info p {
    font-size: 10px;
    color: rgba(255,255,255,.75);
}

.nav-label {
    padding: 8px 12px;
    color: rgba(255,255,255,.65);
    font-size: 10px;
    font-weight: 600;
    letter-spacing: 1.5px;
}

.nav-links {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.nav-links a {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 12px 14px;
    border-radius: 9px;
    color: rgba(255,255,255,.85);
    text-decoration: none;
    font-size: 12px;
    font-weight: 500;
    transition: .2s;
}

.nav-links a i {
    width: 18px;
    text-align: center;
    font-size: 14px;
}

.nav-links a:hover,
.nav-links a.active {
    background: white;
    color: var(--dark-blue);
}

.sidebar-bottom {
    margin-top: auto;
    padding-top: 25px;
}

.logout {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 14px;
    border-radius: 9px;
    color: white;
    text-decoration: none;
    font-size: 12px;
    transition: .2s;
}

.logout:hover {
    background: rgba(255,255,255,.17);
}

/* MAIN CONTENT */
.main {
    margin-left: 255px;
    padding: 30px 35px;
    min-height: 100vh;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 28px;
}

.page-title h1 {
    color: var(--heading);
    font-size: 23px;
    font-weight: 700;
}

.page-title p {
    font-size: 12px;
    margin-top: 4px;
    color: #8292a2;
}

.topbar-right {
    display: flex;
    align-items: center;
    gap: 12px;
}

.date-display {
    background: white;
    padding: 10px 15px;
    border-radius: 9px;
    font-size: 11px;
    color: var(--heading);
    box-shadow: var(--shadow);
}

.mobile-menu {
    display: none;
    border: none;
    background: var(--button-blue);
    color: white;
    width: 40px;
    height: 40px;
    border-radius: 8px;
    cursor: pointer;
}

/* WELCOME */
.welcome {
    background: linear-gradient(110deg, #087fbd, #07508c);
    padding: 25px 28px;
    border-radius: 15px;
    color: white;
    margin-bottom: 25px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    box-shadow: 0 8px 22px rgba(8,127,189,.17);
}

.welcome h2 {
    font-size: 19px;
    font-weight: 600;
    margin-bottom: 5px;
}

.welcome p {
    font-size: 11px;
    color: rgba(255,255,255,.83);
}

.welcome-icon {
    width: 62px;
    height: 62px;
    border-radius: 15px;
    background: rgba(255,255,255,.17);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 29px;
}

/* SECTION */
.section {
    margin-bottom: 30px;
    scroll-margin-top: 20px;
}

.section-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 17px;
}

.section-heading h2 {
    color: var(--heading);
    font-size: 16px;
    font-weight: 600;
}

.section-heading p {
    font-size: 10px;
    color: #8a9aaa;
    margin-top: 3px;
}

/* DASHBOARD CARDS */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 17px;
    margin-bottom: 28px;
}

.stat-card {
    background: white;
    padding: 20px;
    border-radius: 13px;
    box-shadow: var(--shadow);
    border: 1px solid rgba(225,233,240,.8);
    display: flex;
    align-items: center;
    gap: 15px;
}

.stat-icon {
    width: 48px;
    height: 48px;
    flex-shrink: 0;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 19px;
}

.icon-blue {
    background: #e6f4fc;
    color: #0785c7;
}

.icon-green {
    background: #e5f7ef;
    color: #1c9b69;
}

.icon-orange {
    background: #fff3e1;
    color: #e99a2d;
}

.icon-red {
    background: #ffebeb;
    color: #df4b4b;
}

.stat-info p {
    font-size: 10px;
    color: #8292a2;
    margin-bottom: 4px;
}

.stat-info h3 {
    color: var(--heading);
    font-size: 22px;
    font-weight: 700;
}

/* CONTENT CARDS */
.content-card {
    background: white;
    padding: 22px;
    border-radius: 13px;
    box-shadow: var(--shadow);
    border: 1px solid rgba(225,233,240,.8);
}

.two-columns {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
}

/* BUTTONS */
.btn {
    border: none;
    outline: none;
    border-radius: 8px;
    padding: 10px 15px;
    background: var(--button-blue);
    color: white;
    font-size: 11px;
    font-weight: 500;
    cursor: pointer;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    transition: .2s;
}

.btn:hover {
    background: var(--button-hover);
}

.btn-light {
    background: #eaf5fb;
    color: var(--dark-blue);
}

.btn-light:hover {
    background: #d7edf9;
}

.btn-danger {
    background: #df4b4b;
}

.btn-danger:hover {
    background: #c93636;
}

.btn-small {
    padding: 7px 10px;
    font-size: 10px;
}

/* FORMS */
.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 15px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.form-group.full {
    grid-column: 1 / -1;
}

.form-group label {
    font-size: 11px;
    font-weight: 500;
    color: var(--heading);
}

.form-group input,
.form-group select {
    width: 100%;
    padding: 11px 12px;
    border: 1px solid var(--border);
    border-radius: 8px;
    outline: none;
    font-size: 11px;
    color: var(--heading);
    background: white;
    transition: .2s;
}

.form-group input:focus,
.form-group select:focus {
    border-color: var(--button-blue);
    box-shadow: 0 0 0 3px rgba(8,127,189,.09);
}

.form-actions {
    display: flex;
    gap: 9px;
    margin-top: 17px;
    flex-wrap: wrap;
}

/* TABLES */
.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

thead {
    background: #f3f8fc;
}

th {
    text-align: left;
    padding: 13px 12px;
    color: #6e8295;
    font-size: 10px;
    font-weight: 600;
    white-space: nowrap;
}

td {
    padding: 13px 12px;
    border-bottom: 1px solid #edf1f5;
    color: #536477;
    font-size: 10px;
    vertical-align: middle;
}

tbody tr:hover {
    background: #f9fcfe;
}

.table-actions {
    display: flex;
    gap: 6px;
    align-items: center;
}

.inline-form {
    display: inline;
}

/* STATUS */
.status {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 600;
    white-space: nowrap;
}

.status-good {
    color: #168458;
    background: #e5f7ef;
}

.status-low {
    color: #b87916;
    background: #fff3df;
}

.status-out {
    color: #c93636;
    background: #ffebeb;
}

.status-expired {
    color: #c93636;
    background: #ffebeb;
}

/* SEARCH */
.search-form {
    display: flex;
    gap: 8px;
    max-width: 350px;
}

.search-form input {
    min-width: 0;
    flex: 1;
    padding: 9px 12px;
    border: 1px solid var(--border);
    border-radius: 8px;
    outline: none;
    font-size: 11px;
}

.search-form input:focus {
    border-color: var(--button-blue);
}

/* ALERTS */
.alert {
    padding: 12px 15px;
    border-radius: 9px;
    font-size: 11px;
    margin-bottom: 18px;
}

.alert-success {
    color: #176b4a;
    background: #e5f7ef;
    border: 1px solid #c9eddb;
}

.alert-error {
    color: #a52d2d;
    background: #ffebeb;
    border: 1px solid #f6cccc;
}

.empty-state {
    text-align: center;
    padding: 25px;
    color: #94a2af;
    font-size: 11px;
}

.empty-state i {
    display: block;
    font-size: 25px;
    margin-bottom: 9px;
}

/* FORECAST */
.forecast-note {
    background: #eaf5fb;
    color: #276184;
    border-radius: 8px;
    padding: 12px 14px;
    font-size: 10px;
    margin-bottom: 15px;
    line-height: 1.7;
}

/* RESPONSIVE */
@media (max-width: 1100px) {
    .stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 800px) {
    .sidebar {
        transform: translateX(-100%);
        transition: .25s;
    }

    .sidebar.show {
        transform: translateX(0);
    }

    .main {
        margin-left: 0;
        padding: 22px 18px;
    }

    .mobile-menu {
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .two-columns {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 550px) {
    .stats-grid {
        grid-template-columns: 1fr;
    }

    .topbar {
        align-items: flex-start;
    }

    .date-display {
        display: none;
    }

    .welcome {
        padding: 20px;
    }

    .welcome h2 {
        font-size: 16px;
    }

    .welcome-icon {
        width: 48px;
        height: 48px;
        font-size: 22px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: auto;
    }

    .content-card {
        padding: 16px;
    }

    .section-heading {
        align-items: flex-start;
        flex-direction: column;
    }
}


/* ==========================================
   PHARMAFORECAST SHARED ADMIN / PHARMACIST UI
   Keeps the same sidebar, cards, spacing and
   typography used by admin.php.
========================================== */
.sidebar {
    background: linear-gradient(160deg, #07508c, #087fbd);
    padding: 25px 17px;
    overflow-y: auto;
}
.brand {
    gap: 12px;
    padding: 5px 7px 25px;
}
.brand-icon {
    width: 43px;
    height: 43px;
    border-radius: 11px;
    font-size: 23px;
}
.brand h2 { font-size: 17px; }
.brand p {
    font-size: 11px;
    letter-spacing: .2px;
    color: #d7eaff;
}
.profile { padding: 23px 8px; }
.profile-icon {
    background: #fff;
    color: #087fbd;
    font-size: 17px;
}
.profile-info h3 { font-size: 12px; }
.profile-info p { color: #d7eaff; margin-top: 3px; }
.nav-label {
    color: #c5e3f8;
    margin: 8px 10px 13px;
    padding: 0;
}
.nav-links { gap: 6px; }
.nav-links a {
    color: #e0efff;
    padding: 12px;
    border-radius: 8px;
    font-size: 11px;
}
.nav-links a:hover,
.nav-links a.active {
    background: #fff;
    color: #07508c;
}
.sidebar-bottom {
    border-top: 1px solid rgba(255,255,255,.2);
    padding-top: 15px;
}
.logout {
    color: #e0efff;
    padding: 12px;
    font-size: 11px;
}
.main { padding: 28px 35px; }
.topbar {
    padding-bottom: 22px;
    border-bottom: 1px solid #e1e8ef;
    margin-bottom: 0;
}
.page-title h1 { font-size: 21px; }
.page-title p { font-size: 11px; }
.date-display {
    background: #fff;
    border: 1px solid #e5ebf0;
    box-shadow: none;
    color: #65798b;
}
.welcome {
    background: transparent;
    color: #173b5c;
    box-shadow: none;
    border-radius: 0;
    padding: 0;
    margin: 28px 0 20px;
}
.welcome h2 {
    color: #173b5c;
    font-size: 23px;
    margin-bottom: 6px;
}
.welcome p {
    color: #8293a3;
    font-size: 12px;
}
.welcome-icon { display: none; }
.section-heading { margin-bottom: 20px; }
.section-heading h2 { font-size: 16px; }
.section-heading p { color: #9aa8b5; font-size: 10px; }
.stats-grid {
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 17px;
    margin-bottom: 20px;
}
.stat-card {
    display: block;
    padding: 20px;
    border: 1px solid #edf1f5;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(30,70,100,.04);
}
.stat-icon {
    width: 41px;
    height: 41px;
    border-radius: 10px;
    margin-bottom: 14px;
    font-size: 17px;
}
.stat-info p { font-size: 11px; }
.stat-info h3 {
    font-size: 25px;
    margin: 7px 0;
    overflow-wrap: anywhere;
}
.content-card {
    border: 1px solid #edf1f5;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(30,70,100,.04);
    padding: 22px;
}
.section { margin-bottom: 22px; }
th { background: #f5f8fb; }
td { padding: 14px 13px; }
.alert {
    margin-top: 18px;
    padding: 12px 15px;
    border-radius: 8px;
    font-size: 11px;
}
@media(max-width:1100px) {
    .stats-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .main { padding: 25px 20px; }
}
@media(max-width:750px) {
    .sidebar {
        width: 70px;
        padding: 20px 9px;
        transform: translateX(0);
    }
    .brand { justify-content: center; padding: 5px 0 25px; }
    .brand > div:last-child,
    .profile-info,
    .nav-label,
    .nav-links a span,
    .logout span { display: none; }
    .profile { justify-content: center; padding: 20px 0; }
    .nav-links a, .logout { justify-content: center; padding: 13px 0; }
    .main { margin-left: 70px; padding: 20px 14px; }
    .two-columns { grid-template-columns: 1fr; }
    .date-display { display: none; }
}
@media(max-width:550px) {
    .stats-grid { grid-template-columns: 1fr 1fr; gap: 10px; }
    .stat-card { padding: 14px; }
    .stat-info h3 { font-size: 20px; }
    .content-card { padding: 15px; }
    .welcome { align-items: flex-start; }
    .welcome h2 { font-size: 19px; }
    .topbar { align-items: flex-start; }
    .page-title h1 { font-size: 17px; }
    .form-grid { grid-template-columns: 1fr; }
    .form-group.full { grid-column: auto; }
}

</style>
</head>

<body>

<!-- =========================
     SIDEBAR
========================= -->
<aside class="sidebar" id="sidebar">

    <div class="brand">
        <div class="brand-icon">
            <i class="fas fa-capsules"></i>
        </div>

        <div>
            <h2>PharmaForecast</h2>
            <p>PHARMACIST PORTAL</p>
        </div>
    </div>

    <div class="profile">
        <div class="profile-icon">
            <i class="fas fa-user-nurse"></i>
        </div>

        <div class="profile-info">
            <h3><?= h($pharmacistName) ?></h3>
            <p>Pharmacist Account</p>
        </div>
    </div>

    <div class="nav-label">MAIN MENU</div>

    <nav class="nav-links">
        <a href="#overview" class="active">
            <i class="fas fa-chart-pie"></i>
            Overview
        </a>

        <a href="#medicines">
            <i class="fas fa-pills"></i>
            Medicine List
        </a>

        <a href="#inventory">
            <i class="fas fa-boxes-stacked"></i>
            Inventory
        </a>

        <a href="#sales">
            <i class="fas fa-cash-register"></i>
            Sales
        </a>

        <a href="#forecasting">
            <i class="fas fa-chart-line"></i>
            Demand Forecasting
        </a>
    </nav>

    <div class="sidebar-bottom">
        <div class="nav-label">ACCOUNT</div>

        <a href="logout.php" class="logout"
           onclick="return confirm('Are you sure you want to logout?');">
            <i class="fas fa-right-from-bracket"></i>
            Logout
        </a>
    </div>

</aside>

<!-- =========================
     MAIN CONTENT
========================= -->
<main class="main">

    <header class="topbar">
        <div style="display:flex;align-items:center;gap:12px;">
            <button class="mobile-menu" id="menuButton" type="button">
                <i class="fas fa-bars"></i>
            </button>

            <div class="page-title">
                <h1>Pharmacist Dashboard</h1>
                <p>Manage medicines, inventory, sales, and demand.</p>
            </div>
        </div>

        <div class="topbar-right">
            <div class="date-display">
                <i class="far fa-calendar"></i>
                <?= date("F d, Y") ?>
            </div>
        </div>
    </header>

    <?php if ($message !== ""): ?>
        <div class="alert <?= $messageType === "error" ? "alert-error" : "alert-success" ?>">
            <i class="fas <?= $messageType === "error" ? "fa-circle-exclamation" : "fa-circle-check" ?>"></i>
            <?= h($message) ?>
        </div>
    <?php endif; ?>

    <!-- WELCOME -->
    <section class="welcome" id="overview">
        <div>
            <h2>Welcome back, <?= h($pharmacistName) ?>!</h2>
            <p>Here is an overview of your pharmacy's inventory and daily activities.</p>
        </div>

        <div class="welcome-icon">
            <i class="fas fa-prescription-bottle-medical"></i>
        </div>
    </section>

    <!-- DASHBOARD STATISTICS -->
    <section class="section">
        <div class="section-heading">
            <div>
                <h2>Dashboard Overview</h2>
                <p>Summary of your pharmacy records</p>
            </div>
        </div>

        <div class="stats-grid">

            <div class="stat-card">
                <div class="stat-icon icon-blue">
                    <i class="fas fa-pills"></i>
                </div>
                <div class="stat-info">
                    <p>Total Medicines</p>
                    <h3><?= number_format($totalMedicines) ?></h3>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon icon-green">
                    <i class="fas fa-boxes-stacked"></i>
                </div>
                <div class="stat-info">
                    <p>Total Stock Quantity</p>
                    <h3><?= number_format($totalStock) ?></h3>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon icon-orange">
                    <i class="fas fa-triangle-exclamation"></i>
                </div>
                <div class="stat-info">
                    <p>Low Stock Medicines</p>
                    <h3><?= number_format($lowStock) ?></h3>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon icon-red">
                    <i class="fas fa-circle-xmark"></i>
                </div>
                <div class="stat-info">
                    <p>Out of Stock</p>
                    <h3><?= number_format($outOfStock) ?></h3>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon icon-orange">
                    <i class="fas fa-calendar-times"></i>
                </div>
                <div class="stat-info">
                    <p>Expired Medicines</p>
                    <h3><?= number_format($expiredMedicines) ?></h3>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon icon-blue">
                    <i class="fas fa-peso-sign"></i>
                </div>
                <div class="stat-info">
                    <p>Today's Sales Revenue</p>
                    <h3>₱<?= number_format($todayRevenue, 2) ?></h3>
                </div>
            </div>

        </div>
    </section>

    <!-- MEDICINE LIST -->
    <section class="section" id="medicines">

        <div class="section-heading">
            <div>
                <h2>Medicine Management</h2>
                <p>Add, update, search, and delete medicine records.</p>
            </div>
        </div>

        <div class="two-columns">

            <!-- ADD / EDIT FORM -->
            <div class="content-card">
                <div class="section-heading">
                    <div>
                        <h2>
                            <?= $editMedicine ? "Edit Medicine" : "Add New Medicine" ?>
                        </h2>
                        <p>
                            <?= $editMedicine ? "Update the selected medicine information." : "Enter the medicine details below." ?>
                        </p>
                    </div>
                </div>

                <form method="POST" action="pharmacist.php">
                    <?php if ($editMedicine): ?>
                        <input type="hidden" name="medicine_id"
                               value="<?= (int)$editMedicine['id'] ?>">
                    <?php endif; ?>

                    <div class="form-grid">

                        <div class="form-group full">
                            <label>Medicine Name</label>
                            <input type="text" name="medicine_name"
                                   placeholder="Enter medicine name"
                                   value="<?= h($editMedicine['medicine_name'] ?? '') ?>"
                                   required>
                        </div>

                        <div class="form-group">
                            <label>Category</label>
                            <input type="text" name="category"
                                   placeholder="e.g. Pain Reliever"
                                   value="<?= h($editMedicine['category'] ?? '') ?>"
                                   required>
                        </div>

                        <div class="form-group">
                            <label>Price (₱)</label>
                            <input type="number" name="price"
                                   min="0" step="0.01"
                                   placeholder="0.00"
                                   value="<?= h($editMedicine['price'] ?? '') ?>"
                                   required>
                        </div>

                        <div class="form-group">
                            <label>Stock Quantity</label>
                            <input type="number" name="stock_quantity"
                                   min="0"
                                   placeholder="Enter stock"
                                   value="<?= h($editMedicine['stock_quantity'] ?? '') ?>"
                                   required>
                        </div>

                        <div class="form-group">
                            <label>Reorder Level</label>
                            <input type="number" name="reorder_level"
                                   min="0"
                                   placeholder="Minimum stock"
                                   value="<?= h($editMedicine['reorder_level'] ?? '') ?>"
                                   required>
                        </div>

                        <div class="form-group full">
                            <label>Expiry Date</label>
                            <input type="date" name="expiry_date"
                                   value="<?= h($editMedicine['expiry_date'] ?? '') ?>"
                                   required>
                        </div>

                    </div>

                    <div class="form-actions">
                        <?php if ($editMedicine): ?>
                            <button type="submit" name="update_medicine" class="btn">
                                <i class="fas fa-save"></i>
                                Save Changes
                            </button>

                            <a href="pharmacist.php#medicines" class="btn btn-light">
                                Cancel
                            </a>
                        <?php else: ?>
                            <button type="submit" name="add_medicine" class="btn">
                                <i class="fas fa-plus"></i>
                                Add Medicine
                            </button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- QUICK INFORMATION -->
            <div class="content-card">
                <div class="section-heading">
                    <div>
                        <h2>Medicine Information</h2>
                        <p>Important reminders when managing medicines.</p>
                    </div>
                </div>

                <div style="display:flex;flex-direction:column;gap:17px;">

                    <div style="display:flex;gap:12px;align-items:flex-start;">
                        <div class="stat-icon icon-blue">
                            <i class="fas fa-clipboard-check"></i>
                        </div>
                        <div>
                            <h3 style="font-size:12px;color:var(--heading);margin-bottom:4px;">
                                Complete Medicine Details
                            </h3>
                            <p style="font-size:10px;line-height:1.7;">
                                Make sure the medicine name, category, price, stock, and expiry date are correct.
                            </p>
                        </div>
                    </div>

                    <div style="display:flex;gap:12px;align-items:flex-start;">
                        <div class="stat-icon icon-orange">
                            <i class="fas fa-box-open"></i>
                        </div>
                        <div>
                            <h3 style="font-size:12px;color:var(--heading);margin-bottom:4px;">
                                Monitor Stock Levels
                            </h3>
                            <p style="font-size:10px;line-height:1.7;">
                                Check medicines that have reached or fallen below their reorder level.
                            </p>
                        </div>
                    </div>

                    <div style="display:flex;gap:12px;align-items:flex-start;">
                        <div class="stat-icon icon-red">
                            <i class="fas fa-calendar-xmark"></i>
                        </div>
                        <div>
                            <h3 style="font-size:12px;color:var(--heading);margin-bottom:4px;">
                                Check Expiration Dates
                            </h3>
                            <p style="font-size:10px;line-height:1.7;">
                                Review expired medicines regularly. Expired medicines cannot be recorded as sales in this system.
                            </p>
                        </div>
                    </div>

                </div>
            </div>

        </div>

        <!-- MEDICINE TABLE -->
        <div class="content-card" style="margin-top:18px;">

            <div class="section-heading">
                <div>
                    <h2>Medicine List</h2>
                    <p>All registered medicines in your pharmacy.</p>
                </div>

                <form method="GET" action="pharmacist.php" class="search-form">
                    <input type="text" name="search"
                           placeholder="Search medicine..."
                           value="<?= h($search) ?>">
                    <button type="submit" class="btn">
                        <i class="fas fa-search"></i>
                    </button>
                </form>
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
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php if ($medicines && $medicines->num_rows > 0): ?>

                        <?php while ($medicine = $medicines->fetch_assoc()): ?>
                            <?php
                                $isExpired = $medicine['expiry_date'] < date("Y-m-d");
                                $stock = (int)$medicine['stock_quantity'];
                                $reorder = (int)$medicine['reorder_level'];

                                if ($isExpired) {
                                    $status = "Expired";
                                    $statusClass = "status-expired";
                                } elseif ($stock <= 0) {
                                    $status = "Out of Stock";
                                    $statusClass = "status-out";
                                } elseif ($stock <= $reorder) {
                                    $status = "Low Stock";
                                    $statusClass = "status-low";
                                } else {
                                    $status = "Available";
                                    $statusClass = "status-good";
                                }
                            ?>

                            <tr>
                                <td><strong><?= h($medicine['medicine_name']) ?></strong></td>
                                <td><?= h($medicine['category']) ?></td>
                                <td>₱<?= number_format((float)$medicine['price'], 2) ?></td>
                                <td><?= number_format($stock) ?></td>
                                <td><?= h($medicine['expiry_date']) ?></td>
                                <td>
                                    <span class="status <?= $statusClass ?>">
                                        <?= h($status) ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="table-actions">

                                        <a class="btn btn-light btn-small"
                                           href="pharmacist.php?edit=<?= (int)$medicine['id'] ?>#medicines"
                                           title="Edit medicine">
                                            <i class="fas fa-pen"></i>
                                        </a>

                                        <form method="POST" class="inline-form"
                                              onsubmit="return confirm('Are you sure you want to delete this medicine?');">
                                            <input type="hidden" name="medicine_id"
                                                   value="<?= (int)$medicine['id'] ?>">

                                            <button type="submit" name="delete_medicine"
                                                    class="btn btn-danger btn-small"
                                                    title="Delete medicine">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>

                                    </div>
                                </td>
                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>
                        <tr>
                            <td colspan="7">
                                <div class="empty-state">
                                    <i class="fas fa-pills"></i>
                                    No medicine records found.
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <!-- INVENTORY -->
    <section class="section" id="inventory">

        <div class="section-heading">
            <div>
                <h2>Inventory Monitoring</h2>
                <p>Monitor available, low-stock, and expired medicines.</p>
            </div>
        </div>

        <div class="content-card">
            <div class="section-heading">
                <div>
                    <h2>Inventory Alerts</h2>
                    <p>Medicines that need attention.</p>
                </div>
            </div>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Medicine</th>
                            <th>Category</th>
                            <th>Available Stock</th>
                            <th>Reorder Level</th>
                            <th>Expiry Date</th>
                            <th>Alert</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php if ($alerts && $alerts->num_rows > 0): ?>

                        <?php while ($item = $alerts->fetch_assoc()): ?>
                            <?php
                                $expired = $item['expiry_date'] < date("Y-m-d");

                                if ($expired) {
                                    $alertText = "Expired";
                                    $alertClass = "status-expired";
                                } elseif ((int)$item['stock_quantity'] <= 0) {
                                    $alertText = "Out of Stock";
                                    $alertClass = "status-out";
                                } else {
                                    $alertText = "Restock Needed";
                                    $alertClass = "status-low";
                                }
                            ?>

                            <tr>
                                <td><strong><?= h($item['medicine_name']) ?></strong></td>
                                <td><?= h($item['category']) ?></td>
                                <td><?= number_format((int)$item['stock_quantity']) ?></td>
                                <td><?= number_format((int)$item['reorder_level']) ?></td>
                                <td><?= h($item['expiry_date']) ?></td>
                                <td>
                                    <span class="status <?= $alertClass ?>">
                                        <?= h($alertText) ?>
                                    </span>
                                </td>
                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>
                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    <i class="fas fa-circle-check"></i>
                                    No inventory alerts. Your stock is in good condition.
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <!-- SALES -->
    <section class="section" id="sales">

        <div class="section-heading">
            <div>
                <h2>Sales Management</h2>
                <p>Record medicine sales and monitor your recent transactions.</p>
            </div>
        </div>

        <div class="two-columns">

            <!-- RECORD SALE FORM -->
            <div class="content-card">
                <div class="section-heading">
                    <div>
                        <h2>Record New Sale</h2>
                        <p>Select a medicine and enter the quantity sold.</p>
                    </div>
                </div>

                <form method="POST" action="pharmacist.php">

                    <div class="form-grid">

                        <div class="form-group full">
                            <label>Select Medicine</label>

                            <select name="sale_medicine_id" required>
                                <option value="">Choose medicine</option>

                                <?php if ($saleMedicines): ?>
                                    <?php while ($saleMedicine = $saleMedicines->fetch_assoc()): ?>
                                        <option value="<?= (int)$saleMedicine['id'] ?>">
                                            <?= h($saleMedicine['medicine_name']) ?>
                                            — Stock: <?= (int)$saleMedicine['stock_quantity'] ?>
                                            — ₱<?= number_format((float)$saleMedicine['price'], 2) ?>
                                        </option>
                                    <?php endwhile; ?>
                                <?php endif; ?>

                            </select>
                        </div>

                        <div class="form-group full">
                            <label>Quantity Sold</label>
                            <input type="number" name="sale_quantity"
                                   min="1" placeholder="Enter quantity" required>
                        </div>

                    </div>

                    <div class="form-actions">
                        <button type="submit" name="record_sale" class="btn">
                            <i class="fas fa-cash-register"></i>
                            Record Sale
                        </button>
                    </div>

                    <p style="font-size:10px;color:#8292a2;margin-top:12px;line-height:1.7;">
                        The system will automatically calculate the total amount and deduct the sold quantity from the medicine stock.
                    </p>
                </form>
            </div>

            <!-- TODAY'S SALES -->
            <div class="content-card">
                <div class="section-heading">
                    <div>
                        <h2>Today's Sales Summary</h2>
                        <p>Your sales activity for today.</p>
                    </div>
                </div>

                <div style="display:flex;align-items:center;gap:14px;margin-bottom:20px;">
                    <div class="stat-icon icon-blue">
                        <i class="fas fa-receipt"></i>
                    </div>
                    <div>
                        <p style="font-size:10px;color:#8292a2;">Number of Transactions</p>
                        <h2 style="font-size:23px;color:var(--heading);">
                            <?= number_format($todaySales) ?>
                        </h2>
                    </div>
                </div>

                <div style="display:flex;align-items:center;gap:14px;">
                    <div class="stat-icon icon-green">
                        <i class="fas fa-peso-sign"></i>
                    </div>
                    <div>
                        <p style="font-size:10px;color:#8292a2;">Total Revenue Today</p>
                        <h2 style="font-size:23px;color:var(--heading);">
                            ₱<?= number_format($todayRevenue, 2) ?>
                        </h2>
                    </div>
                </div>
            </div>

        </div>

        <!-- RECENT SALES TABLE -->
        <div class="content-card" style="margin-top:18px;">

            <div class="section-heading">
                <div>
                    <h2>Recent Sales</h2>
                    <p>Latest recorded medicine transactions.</p>
                </div>
            </div>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Sale ID</th>
                            <th>Medicine</th>
                            <th>Quantity</th>
                            <th>Total Amount</th>
                            <th>Date and Time</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php if ($recentSales && $recentSales->num_rows > 0): ?>

                        <?php while ($sale = $recentSales->fetch_assoc()): ?>
                            <tr>
                                <td>#<?= (int)$sale['id'] ?></td>
                                <td><strong><?= h($sale['medicine_name'] ?? "Deleted Medicine") ?></strong></td>
                                <td><?= number_format((int)$sale['quantity']) ?></td>
                                <td>₱<?= number_format((float)$sale['total_amount'], 2) ?></td>
                                <td><?= h(date("M d, Y h:i A", strtotime($sale['sale_date']))) ?></td>
                            </tr>
                        <?php endwhile; ?>

                    <?php else: ?>
                        <tr>
                            <td colspan="5">
                                <div class="empty-state">
                                    <i class="fas fa-receipt"></i>
                                    No sales transactions recorded yet.
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <!-- DEMAND FORECASTING -->
    <section class="section" id="forecasting">

        <div class="section-heading">
            <div>
                <h2>Demand Forecasting</h2>
                <p>Review medicine sales trends and current stock levels.</p>
            </div>
        </div>

        <div class="content-card">

            <div class="forecast-note">
                <i class="fas fa-circle-info"></i>
                This page provides a basic estimate using sales from the last 30 days.
                It is not an AI prediction. Medicines with higher recent sales may need closer stock monitoring.
            </div>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Medicine</th>
                            <th>Current Stock</th>
                            <th>Units Sold (Last 30 Days)</th>
                            <th>Average Daily Sales</th>
                            <th>Estimated Stock Duration</th>
                            <th>Recommendation</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php if ($forecast && $forecast->num_rows > 0): ?>

                        <?php while ($item = $forecast->fetch_assoc()): ?>
                            <?php
                                $sold = (int)$item['sold_last_30_days'];
                                $currentStock = (int)$item['stock_quantity'];
                                $dailyAverage = $sold / 30;

                                if ($dailyAverage > 0) {
                                    $daysRemaining = (int)floor($currentStock / $dailyAverage);
                                    $durationText = $daysRemaining . " days";
                                } else {
                                    $daysRemaining = null;
                                    $durationText = "No recent sales";
                                }

                                if ($currentStock <= 0) {
                                    $recommendation = "Restock immediately";
                                    $recommendationClass = "status-out";
                                } elseif ($dailyAverage > 0 && $daysRemaining <= 7) {
                                    $recommendation = "Prepare restocking";
                                    $recommendationClass = "status-low";
                                } elseif ($sold > 0) {
                                    $recommendation = "Monitor demand";
                                    $recommendationClass = "status-good";
                                } else {
                                    $recommendation = "Monitor sales";
                                    $recommendationClass = "status-low";
                                }
                            ?>

                            <tr>
                                <td><strong><?= h($item['medicine_name']) ?></strong></td>
                                <td><?= number_format($currentStock) ?></td>
                                <td><?= number_format($sold) ?></td>
                                <td><?= number_format($dailyAverage, 2) ?></td>
                                <td><?= h($durationText) ?></td>
                                <td>
                                    <span class="status <?= $recommendationClass ?>">
                                        <?= h($recommendation) ?>
                                    </span>
                                </td>
                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>
                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    <i class="fas fa-chart-line"></i>
                                    No medicine records available for forecasting.
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

        </div>
    </section>

    <footer style="text-align:center;padding:15px 0 5px;color:#91a0ae;font-size:10px;">
        © <?= date("Y") ?> PharmaForecast. All Rights Reserved.
    </footer>

</main>

<script>
/* MOBILE SIDEBAR */
const sidebar = document.getElementById("sidebar");
const menuButton = document.getElementById("menuButton");

menuButton.addEventListener("click", function () {
    sidebar.classList.toggle("show");
});

/* CLOSE SIDEBAR AFTER CLICKING A LINK */
document.querySelectorAll(".nav-links a").forEach(function(link) {
    link.addEventListener("click", function() {
        sidebar.classList.remove("show");
    });
});

/* ACTIVE SIDEBAR LINK */
const navLinks = document.querySelectorAll(".nav-links a");

navLinks.forEach(function(link) {
    link.addEventListener("click", function() {
        navLinks.forEach(function(item) {
            item.classList.remove("active");
        });

        this.classList.add("active");
    });
});

/* UPDATE ACTIVE LINK WHEN SCROLLING */
const sections = document.querySelectorAll("main section[id]");

window.addEventListener("scroll", function() {
    let currentSection = "";

    sections.forEach(function(section) {
        const sectionTop = section.offsetTop - 120;

        if (window.scrollY >= sectionTop) {
            currentSection = section.getAttribute("id");
        }
    });

    navLinks.forEach(function(link) {
        link.classList.remove("active");

        if (link.getAttribute("href") === "#" + currentSection) {
            link.classList.add("active");
        }
    });
});
</script>

</body>
</html>

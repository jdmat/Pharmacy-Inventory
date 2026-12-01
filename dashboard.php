<?php
session_start();

require_once "config.php";

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$userName = $_SESSION['full_name'];
$userRole = $_SESSION['role'];
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>PharmaForecast Dashboard</title>

    <link rel="stylesheet" href="style.css">

    <style>
        body {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            background: #eef3f8;
            padding: 20px;
        }

        .dashboard-box {
            width: 100%;
            max-width: 750px;
            background: white;
            padding: 45px;
            border-radius: 18px;
            box-shadow: 0 15px 45px rgba(0,40,80,0.12);
        }

        .dashboard-box h1 {
            color: #07508c;
            margin-bottom: 12px;
        }

        .dashboard-box p {
            color: #65798b;
            margin-bottom: 15px;
        }

        .role {
            display: inline-block;
            background: #e0f2ff;
            color: #087fbd;
            padding: 8px 18px;
            border-radius: 20px;
            margin-bottom: 25px;
        }

        .logout-btn {
            display: inline-block;
            background: #0785c7;
            color: white;
            text-decoration: none;
            padding: 12px 25px;
            border-radius: 8px;
        }

        .logout-btn:hover {
            background: #056ba1;
        }
    </style>

</head>

<body>

    <div class="dashboard-box">

        <h1>Welcome to PharmaForecast!</h1>

        <p>
            Hello,
            <strong>
                <?= htmlspecialchars($userName) ?>
            </strong>
        </p>

        <div class="role">
            <?= htmlspecialchars($userRole) ?>
        </div>

        <?php if ($userRole === "Admin"): ?>

            <h2>Admin Dashboard</h2>
            <p>You can manage accounts, medicines, inventory, and reports.</p>

        <?php elseif ($userRole === "Pharmacist"): ?>

            <h2>Pharmacist Dashboard</h2>
            <p>You can manage medicines, stocks, sales, and expired medicines.</p>

        <?php elseif ($userRole === "Customer"): ?>

            <h2>Customer Dashboard</h2>
            <p>You can check medicine information and use the AI chatbot.</p>

        <?php elseif ($userRole === "Supplier"): ?>

            <h2>Supplier Dashboard</h2>
            <p>You can view pharmacy orders and update delivery status.</p>

        <?php endif; ?>

        <br>

        <a href="logout.php" class="logout-btn">Logout</a>

    </div>

</body>
</html>

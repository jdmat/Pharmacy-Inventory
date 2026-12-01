<?php
require_once "config.php";

$message = "";

$check = $conn->query(
    "SELECT id FROM users WHERE role = 'Admin' LIMIT 1"
);

if ($check->num_rows > 0) {

    die("An Admin account already exists. Delete setup_admin.php.");

}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    if (
        $name === "" ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($password) < 8
    ) {

        $message = "Enter valid information. Password must be at least 8 characters.";

    } else {

        $hashedPassword = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        $stmt = $conn->prepare(
            "INSERT INTO users
            (full_name, email, role, password)
            VALUES (?, ?, 'Admin', ?)"
        );

        $stmt->bind_param(
            "sss",
            $name,
            $email,
            $hashedPassword
        );

        if ($stmt->execute()) {

            $message = "Admin account created! Delete setup_admin.php now.";

        } else {

            $message = "Error: " . $stmt->error;

        }

        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Create Admin Account</title>
</head>

<body>

    <h2>Create First Admin Account</h2>

    <p><?= htmlspecialchars($message) ?></p>

    <form method="POST">

        <label>Full Name</label><br>
        <input type="text" name="full_name" required><br><br>

        <label>Email Address</label><br>
        <input type="email" name="email" required><br><br>

        <label>Password</label><br>
        <input type="password" name="password" minlength="8" required><br><br>

        <button type="submit">Create Admin</button>

    </form>

</body>
</html>


<?php
session_start();
require_once "config.php";

$message = "";
$messageType = "";

/*
|--------------------------------------------------------------------------
| REDIRECT LOGGED-IN USERS BASED ON ROLE
|--------------------------------------------------------------------------
*/
function redirectByRole($role) {
    $role = strtolower(trim($role));

    if ($role === "admin" || $role === "administrator") {
        header("Location: admin.php");
        exit();
    } elseif ($role === "pharmacist") {
        header("Location: pharmacist.php");
        exit();
    } else {
        header("Location: dashboard.php");
        exit();
    }
}

/*
|--------------------------------------------------------------------------
| IF ALREADY LOGGED IN
|--------------------------------------------------------------------------
*/
if (isset($_SESSION['user_id'])) {
    redirectByRole($_SESSION['role'] ?? '');
}

/*
|--------------------------------------------------------------------------
| LOGIN AND REGISTER
|--------------------------------------------------------------------------
*/
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    /*
    |--------------------------------------------------------------------------
    | LOGIN
    |--------------------------------------------------------------------------
    */
    if (isset($_POST['login'])) {

        $email = trim($_POST['loginEmail'] ?? '');
        $password = $_POST['loginPassword'] ?? '';

        $stmt = $conn->prepare(
            "SELECT id, full_name, email, role, password
             FROM users
             WHERE email = ?"
        );

        $stmt->bind_param("s", $email);
        $stmt->execute();

        $result = $stmt->get_result();

        if ($result->num_rows === 1) {

            $user = $result->fetch_assoc();

            if (password_verify($password, $user['password'])) {

                session_regenerate_id(true);

                $_SESSION['user_id'] = $user['id'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['role'] = $user['role'];

                // REDIRECT BASED ON USER ROLE
                redirectByRole($user['role']);

            } else {

                $message = "Incorrect email or password.";
                $messageType = "error";
            }

        } else {

            $message = "Incorrect email or password.";
            $messageType = "error";
        }

        $stmt->close();
    }

    /*
    |--------------------------------------------------------------------------
    | REGISTER
    |--------------------------------------------------------------------------
    */
    if (isset($_POST['register'])) {

        $fullName = trim($_POST['fullName'] ?? '');
        $email = trim($_POST['registerEmail'] ?? '');
        $role = $_POST['userRole'] ?? '';
        $password = $_POST['registerPassword'] ?? '';
        $confirmPassword = $_POST['confirmPassword'] ?? '';

        $allowedRoles = [
            "Pharmacist",
            "Customer",
            "Supplier"
        ];

        if (
            $fullName === "" ||
            $email === "" ||
            !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {

            $message = "Please enter valid information.";
            $messageType = "error";

        } elseif (!in_array($role, $allowedRoles, true)) {

            $message = "Please select a valid role.";
            $messageType = "error";

        } elseif (strlen($password) < 8) {

            $message = "Password must have at least 8 characters.";
            $messageType = "error";

        } elseif ($password !== $confirmPassword) {

            $message = "Passwords do not match.";
            $messageType = "error";

        } else {

            // CHECK EMAIL
            $check = $conn->prepare(
                "SELECT id FROM users WHERE email = ?"
            );

            $check->bind_param("s", $email);
            $check->execute();

            $existing = $check->get_result();

            if ($existing->num_rows > 0) {

                $message = "Email is already registered.";
                $messageType = "error";

            } else {

                // HASH PASSWORD
                $hashedPassword = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                // SAVE ACCOUNT
                $stmt = $conn->prepare(
                    "INSERT INTO users
                    (full_name, email, role, password)
                    VALUES (?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    "ssss",
                    $fullName,
                    $email,
                    $role,
                    $hashedPassword
                );

                if ($stmt->execute()) {

                    $message = "Account created successfully! You can now login.";
                    $messageType = "success";

                } else {

                    $message = "Registration failed. Please try again.";
                    $messageType = "error";
                }

                $stmt->close();
            }

            $check->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>PharmaForecast | Login</title>

    <link rel="stylesheet" href="style.css">

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
</head>

<body>

<div class="container">

    <!-- LEFT SIDE -->
    <div class="left-panel">

        <div class="brand">
            <div class="logo">✚</div>
            <h2>PharmaForecast</h2>
        </div>

        <div class="welcome-text">

            <h1>Smart Pharmacy<br>Inventory System</h1>

            <p>
                Manage your medicine inventory efficiently
                and predict future medicine demands with
                intelligent forecasting.
            </p>

        </div>

        <div class="features">

            <div class="feature">
                <span>✓</span>
                <div>
                    <h3>Inventory Management</h3>
                    <p>Monitor medicine stocks easily.</p>
                </div>
            </div>

            <div class="feature">
                <span>✓</span>
                <div>
                    <h3>Demand Forecasting</h3>
                    <p>Predict future medicine requirements.</p>
                </div>
            </div>

            <div class="feature">
                <span>✓</span>
                <div>
                    <h3>Stock Monitoring</h3>
                    <p>Keep track of available medicines.</p>
                </div>
            </div>

        </div>

        <div class="left-footer">
            © 2026 PharmaForecast. All Rights Reserved.
        </div>

    </div>


    <!-- RIGHT SIDE -->
    <div class="right-panel">

        <!-- LOGIN FORM -->
        <div class="form-box" id="loginForm">

            <div class="form-heading">
                <h1>Welcome Back!</h1>
                <p>Login to access your pharmacy system.</p>
            </div>

            <form method="POST" action="index.php" id="login">

                <div class="input-group">

                    <label>Email Address</label>

                    <input
                        type="email"
                        name="loginEmail"
                        id="loginEmail"
                        placeholder="Enter your email"
                        required
                    >

                </div>

                <div class="input-group">

                    <label>Password</label>

                    <div class="password-box">

                        <input
                            type="password"
                            name="loginPassword"
                            id="loginPassword"
                            placeholder="Enter your password"
                            required
                        >

                        <button
                            type="button"
                            class="toggle-password"
                            onclick="togglePassword('loginPassword', this)"
                        >
                            Show
                        </button>

                    </div>

                </div>

                <div class="form-options">

                    <label class="remember">
                        <input type="checkbox" id="rememberMe">
                        Remember me
                    </label>

                    <a href="#" id="forgotPassword">
                        Forgot Password?
                    </a>

                </div>

                <button
                    type="submit"
                    name="login"
                    class="submit-btn"
                >
                    Login
                </button>

                <p class="switch-form">
                    Don't have an account?
                    <a href="#" id="showRegister">Register Here</a>
                </p>

            </form>

        </div>


        <!-- REGISTER FORM -->
        <div class="form-box hidden" id="registerForm">

            <div class="form-heading">
                <h1>Create Account</h1>
                <p>Register to get started with PharmaForecast.</p>
            </div>

            <form method="POST" action="index.php" id="register">

                <div class="input-group">

                    <label>Full Name</label>

                    <input
                        type="text"
                        name="fullName"
                        id="fullName"
                        placeholder="Enter your full name"
                        required
                    >

                </div>

                <div class="input-group">

                    <label>Email Address</label>

                    <input
                        type="email"
                        name="registerEmail"
                        id="registerEmail"
                        placeholder="Enter your email"
                        required
                    >

                </div>

                <div class="input-group">

                    <label>Role</label>

                    <select name="userRole" id="userRole" required>

                        <option value="">Select your role</option>
                        <option value="Pharmacist">Pharmacist</option>
                        <option value="Customer">Customer</option>
                        <option value="Supplier">Supplier</option>

                    </select>

                </div>

                <div class="input-group">

                    <label>Password</label>

                    <div class="password-box">

                        <input
                            type="password"
                            name="registerPassword"
                            id="registerPassword"
                            placeholder="Create a password"
                            required
                            minlength="8"
                        >

                        <button
                            type="button"
                            class="toggle-password"
                            onclick="togglePassword('registerPassword', this)"
                        >
                            Show
                        </button>

                    </div>

                </div>

                <div class="input-group">

                    <label>Confirm Password</label>

                    <div class="password-box">

                        <input
                            type="password"
                            name="confirmPassword"
                            id="confirmPassword"
                            placeholder="Confirm your password"
                            required
                            minlength="8"
                        >

                        <button
                            type="button"
                            class="toggle-password"
                            onclick="togglePassword('confirmPassword', this)"
                        >
                            Show
                        </button>

                    </div>

                </div>

                <button
                    type="submit"
                    name="register"
                    class="submit-btn"
                >
                    Create Account
                </button>

                <p class="switch-form">
                    Already have an account?
                    <a href="#" id="showLogin">Login Here</a>
                </p>

            </form>

        </div>

    </div>

</div>


<!-- MESSAGE BOX -->
<div id="messageBox" class="message-box <?= htmlspecialchars($messageType) ?>">
    <?= htmlspecialchars($message) ?>
</div>


<script src="script.js"></script>

</body>
</html>

<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . "/includes/db_connect.php";

$action = $_GET['action'] ?? $_POST['action'] ?? 'login';
$error = $_GET['error'] ?? '';
$status = $_GET['status'] ?? '';

// ─────────────────────────────────────────────────────────────────────────────
// 1. LOGIC HANDLERS (POST)
// ─────────────────────────────────────────────────────────────────────────────
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    switch ($action) {
        case 'login':
            handleLogin($conn);
            break;
        case 'register':
            handleRegister($conn);
            break;
        case 'forgot_password':
            handleForgotPassword($conn);
            break;
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// 2. LOGIC HANDLERS (GET)
// ─────────────────────────────────────────────────────────────────────────────
if ($action === 'logout') {
    handleLogout();
}

// ─────────────────────────────────────────────────────────────────────────────
// 3. UI RENDERING (Based on Action)
// ─────────────────────────────────────────────────────────────────────────────
// If user is already logged in and tries to access login/register, redirect.
if (isset($_SESSION["idNumber"]) && in_array($action, ['login', 'register', 'forgot_password'])) {
    header("Location: " . (($_SESSION["role"] ?? "") === "admin" ? "admin_dashboard.php" : "dashboard.php"));
    exit;
}

// Map actions to page titles
$titles = [
    'login' => 'Login - CCS Sit-in',
    'register' => 'Register - CCS Sit-in',
    'forgot_password' => 'Reset Password - CCS Sit-in'
];
$pageTitle = $titles[$action] ?? 'CCS Sit-in';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?></title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body>

<header>
    <nav class="navbar">
        <a href="index.html" class="nav-brand">
            <div class="nav-brand-logos"><img src="images/ccslogo.png" alt="" class="nav-brand-logo"></div>
            <div class="nav-brand-text">CCS SIT-IN</div>
        </a>
        <ul class="nav-links">
            <li><a href="index.html">Home</a></li>
            <li><a href="auth_api.php?action=login" class="<?php echo $action === 'login' ? 'active' : ''; ?>">Login</a></li>
            <li><a href="auth_api.php?action=register" class="btn-nav">Register</a></li>
        </ul>
    </nav>
</header>

<main class="login-container">

    <?php if ($action === 'login'): ?>
    <!-- LOGIN UI -->
    <div class="form-box">
        <div class="login-logo"><img src="images/ccslogo.png" alt="CCS Logo"></div>
        <div class="login-form">
            <h2>Login</h2>
            <?php if($error === 'invalid'): ?><p class="login-feedback error">Invalid ID or Password</p><?php endif; ?>
            <?php if($status === 'registered'): ?><p class="login-feedback success">Account created! Please login.</p><?php endif; ?>
            <?php if($status === 'reset_success'): ?><p class="login-feedback success">Password updated! Please login.</p><?php endif; ?>
            
            <form method="POST" action="auth_api.php?action=login">
                <label for="idNumber">Email or ID Number</label>
                <input type="text" id="idNumber" name="idNumber" required>
                
                <label for="password">Password</label>
                <div class="password-wrap">
                    <input type="password" id="password" name="password" required>
                </div>

                <div class="options">
                    <label class="remember"><input type="checkbox" name="remember" value="1"> Remember me</label>
                    <a href="auth_api.php?action=forgot_password" class="forgot">Forgot Password?</a>
                </div>
                <button type="submit">Login</button>
                <p>Don't have an account? <a href="auth_api.php?action=register">Register</a></p>
            </form>
        </div>
    </div>

    <?php elseif ($action === 'register'): ?>
    <!-- REGISTER UI -->
    <div class="register-box">
        <div class="register-head"><h2>Create Account</h2></div>
        <?php if($error === 'duplicate'): ?><p class="error-msg">ID or Email already exists.</p><?php endif; ?>
        <form class="register-form-grid" action="auth_api.php?action=register" method="POST">
            <section class="form-section">
                <label>ID Number</label><input type="text" name="idNumber" required>
                <label>First Name</label><input type="text" name="firstName" required>
                <label>Last Name</label><input type="text" name="lastName" required>
                <label>Course</label>
                <select name="course" required>
                    <option value="BSIT">BSIT</option>
                    <option value="BSCS">BSCS</option>
                </select>
                <label>Email</label><input type="email" name="email" required>
                <label>Password</label><input type="password" name="password" required>
            </section>
            <div class="form-footer-register">
                <button type="submit" class="submit-btn-register">Create Account</button>
                <p>Already have an account? <a href="auth_api.php?action=login">Login</a></p>
            </div>
        </form>
    </div>

    <?php elseif ($action === 'forgot_password'): ?>
    <!-- FORGOT PASSWORD UI -->
    <section class="reset-wrapper">
        <div class="reset-head"><h2>Reset Password</h2></div>
        <?php if($error === 'not_found'): ?><p class="error-msg">Account not found.</p><?php endif; ?>
        <form class="reset-form" method="POST" action="auth_api.php?action=forgot_password">
            <label>Email or ID Number</label><input type="text" name="loginInput" required>
            <label>New Password</label><input type="password" name="newPassword" required>
            <button type="submit" class="btn-inline primary">Update Password</button>
            <a href="auth_api.php?action=login">Back to Login</a>
        </form>
    </section>
    <?php endif; ?>

</main>
<script src="script.js"></script>
</body>
</html>

<?php
// ─────────────────────────────────────────────────────────────────────────────
// FUNCTIONS
// ─────────────────────────────────────────────────────────────────────────────

function handleLogin($conn) {
    $loginInput = trim($_POST["idNumber"] ?? "");
    $password = $_POST["password"] ?? "";
    $adminUser = "admin";
    $adminPass = "admin123";

    if (strcasecmp($loginInput, $adminUser) === 0 && hash_equals($adminPass, $password)) {
        $_SESSION["idNumber"] = "admin";
        $_SESSION["role"] = "admin";
        header("Location: admin_dashboard.php");
        exit;
    }

    $stmt = $conn->prepare("SELECT idNumber, firstName, lastName, email, password, role FROM users WHERE idNumber = ? OR email = ? LIMIT 1");
    $stmt->bind_param("ss", $loginInput, $loginInput);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    
    if ($user && (password_verify($password, $user["password"]) || hash_equals((string)$user["password"], $password))) {
        $_SESSION["idNumber"] = $user["idNumber"];
        $_SESSION["firstName"] = $user["firstName"];
        $_SESSION["role"] = $user["role"] ?? 'student';
        header("Location: user_dashboard.php");
        exit;
    }
    header("Location: auth_api.php?action=login&error=invalid");
    exit;
}

function handleRegister($conn) {
    $idNumber = $_POST["idNumber"];
    $firstName = $_POST["firstName"];
    $lastName = $_POST["lastName"];
    $course = $_POST["course"];
    $email = $_POST["email"];
    $hashed = password_hash($_POST["password"], PASSWORD_DEFAULT);

    $stmt = $conn->prepare("INSERT INTO users (idNumber, firstName, lastName, course, email, password) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("ssssss", $idNumber, $firstName, $lastName, $course, $email, $hashed);
    
    if ($stmt->execute()) {
        header("Location: auth_api.php?action=login&status=registered");
    } else {
        header("Location: auth_api.php?action=register&error=duplicate");
    }
    exit;
}

function handleForgotPassword($conn) {
    $input = $_POST["loginInput"];
    $hashed = password_hash($_POST["newPassword"], PASSWORD_DEFAULT);
    $stmt = $conn->prepare("UPDATE users SET password = ? WHERE idNumber = ? OR email = ?");
    $stmt->bind_param("sss", $hashed, $input, $input);
    $stmt->execute();
    if ($stmt->affected_rows > 0) {
        header("Location: auth_api.php?action=login&status=reset_success");
    } else {
        header("Location: auth_api.php?action=forgot_password&error=not_found");
    }
    exit;
}

function handleLogout() {
    session_destroy();
    header("Location: index.html");
    exit;
}
?>

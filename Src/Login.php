<?php
require_once "db.php";

if (!empty($_SESSION["user_id"])) {
    header("Location: " . (is_admin_portal() ? "admin_dashboard.php" : "student_dashboard.php"));
    exit;
}

$portal = $_GET["portal"] ?? ($_POST["portal"] ?? "student");
$portal = ($portal === "admin") ? "admin" : "student";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($username === "" || $password === "") {
        $error = "Please enter both username and password.";
    } else {
        $stmt = $conn->prepare("
            SELECT user_id, username, password_hash, role, student_id, is_active
            FROM USER_ACCOUNT
            WHERE username = ?
            LIMIT 1
        ");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user || (int)$user["is_active"] !== 1) {
            $error = "Account not found or inactive.";
        } elseif (!verify_user_password($password, $user["password_hash"])) {
            $error = "Incorrect password.";
        } else {
            $role = $user["role"];
            if ($portal === "admin" && !in_array($role, ["ADMIN", "OFFICER"], true)) {
                $error = "This account is not an Admin/Officer account. Please switch to Login as Student.";
            } elseif ($portal === "student" && $role !== "STUDENT") {
                $error = "This account is not a Student account. Please switch to Login as Admin.";
            } else {
                session_regenerate_id(true);
                $_SESSION["user_id"]    = (int)$user["user_id"];
                $_SESSION["username"]   = $user["username"];
                $_SESSION["role"]       = $role;
                $_SESSION["student_id"] = $user["student_id"] !== null ? (int)$user["student_id"] : null;

                if (in_array($role, ["ADMIN", "OFFICER"], true)) {
                    header("Location: admin_dashboard.php");
                } else {
                    header("Location: student_dashboard.php");
                }
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Login - EWU Scholarship System</title>
    <style>
        body { font-family: Arial, sans-serif; background: #eef2f7; margin: 0; padding: 20px; display: flex; justify-content: center; align-items: center; min-height: 100vh; color: #1e293b; }
        .box { background: #fff; width: 100%; max-width: 440px; padding: 28px; border-radius: 12px; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.1); }
        .brand { background: #1e3a8a; color: #fff; padding: 16px; border-radius: 8px; text-align: center; margin-bottom: 20px; }
        .brand h1 { margin: 0; font-size: 20px; }
        .brand p { margin: 5px 0 0; font-size: 13px; opacity: 0.9; }
        .switch-row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 20px; }
        .switch-btn { text-align: center; padding: 11px; border-radius: 8px; text-decoration: none; font-weight: bold; font-size: 14px; border: 2px solid #cbd5e1; color: #334155; background: #f8fafc; }
        .switch-btn.active.student { background: #15803d; border-color: #15803d; color: #fff; }
        .switch-btn.active.admin { background: #1e3a8a; border-color: #1e3a8a; color: #fff; }
        label { display: block; font-weight: bold; margin-bottom: 6px; font-size: 14px; }
        input { width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 6px; margin-bottom: 14px; box-sizing: border-box; font-size: 14px; }
        button { width: 100%; padding: 11px; border: none; border-radius: 6px; font-size: 15px; font-weight: bold; cursor: pointer; color: #fff; background: <?= $portal === "admin" ? "#1e3a8a" : "#15803d" ?>; }
        button:hover { opacity: 0.93; }
        .error { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; padding: 10px 12px; border-radius: 6px; margin-bottom: 14px; font-size: 13px; }
        .register-box { margin-top: 18px; padding-top: 16px; border-top: 1px solid #e2e8f0; text-align: center; font-size: 14px; }
        .register-box a { display: inline-block; margin-top: 8px; background: #0f766e; color: #fff; text-decoration: none; padding: 9px 16px; border-radius: 6px; font-weight: bold; }
        .demo { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 11px; margin-top: 16px; font-size: 12px; line-height: 1.6; color: #475569; }
    </style>
</head>
<body>
<div class="box">
    <div class="brand">
        <h1>EWU Scholarship & Waiver System</h1>
        <p>Select how you want to sign in</p>
    </div>

    <div class="switch-row">
        <a href="login.php?portal=student" class="switch-btn student <?= $portal === "student" ? "active" : "" ?>">Login as Student</a>
        <a href="login.php?portal=admin" class="switch-btn admin <?= $portal === "admin" ? "active" : "" ?>">Login as Admin</a>
    </div>

    <?php if ($error): ?>
        <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST">
        <input type="hidden" name="portal" value="<?= htmlspecialchars($portal) ?>">

        <label><?= $portal === "admin" ? "Admin / Officer Username" : "Student Username" ?></label>
        <input type="text" name="username" required autofocus placeholder="Enter username">

        <label>Password</label>
        <input type="password" name="password" required placeholder="Enter password">

        <button type="submit"><?= $portal === "admin" ? "Sign In to Admin Panel" : "Sign In to Student Portal" ?></button>
    </form>

    <?php if ($portal === "student"): ?>
        <div class="register-box">
            New student without an account?
            <br>
            <a href="register_apply.php">Create Account, Set Password & Apply &rarr;</a>
        </div>
    <?php endif; ?>

    <div class="demo">
        <strong>Sample Accounts:</strong><br>
        Admin: <code>admin</code> / <code>Admin@123</code><br>
        Student: <code>tanvir</code> / <code>Student@123</code>
    </div>
</div>
</body>
</html>
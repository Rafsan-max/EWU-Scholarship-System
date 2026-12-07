<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$host = "localhost";
$user = "root";
$pass = "";
$dbname = "ewu_scholarship_db";

$conn = new mysqli($host, $user, $pass, $dbname);

if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");

function require_login(): void {
    if (empty($_SESSION["user_id"])) {
        header("Location: login.php");
        exit;
    }
}

function is_admin_portal(): bool {
    $role = $_SESSION["role"] ?? "";
    return in_array($role, ["ADMIN", "OFFICER"], true);
}

function verify_user_password(string $plain_password, string $stored_hash): bool {
    if (preg_match('/^[a-f0-9]{64}$/i', $stored_hash)) {
        return hash_equals(strtolower($stored_hash), hash("sha256", $plain_password));
    }
    return password_verify($plain_password, $stored_hash);
}
?>
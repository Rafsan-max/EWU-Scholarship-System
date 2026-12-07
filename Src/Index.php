<?php
require_once "db.php";

if (empty($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

header("Location: " . (is_admin_portal() ? "admin_dashboard.php" : "student_dashboard.php"));
exit;
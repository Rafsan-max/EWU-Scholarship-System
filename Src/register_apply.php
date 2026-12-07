<?php
require_once "db.php";

$error = "";

$schemes = $conn->query("
    SELECT scheme_id, scheme_name, min_cgpa, min_credits, waiver_percentage, is_active
    FROM SCHOLARSHIP_SCHEME
    ORDER BY scheme_id
");

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["register_and_apply"])) {
    $student_code      = trim($_POST["student_code"] ?? "");
    $full_name         = trim($_POST["full_name"] ?? "");
    $department        = trim($_POST["department"] ?? "");
    $batch             = trim($_POST["batch"] ?? "");
    $email             = trim($_POST["email"] ?? "");
    $username          = trim($_POST["username"] ?? "");
    $password          = $_POST["password"] ?? "";
    $confirm_password  = $_POST["confirm_password"] ?? "";
    $semester_code     = trim($_POST["semester_code"] ?? "");
    $cgpa              = (float)($_POST["cgpa"] ?? 0);
    $completed_credits = (float)($_POST["completed_credits"] ?? 0);
    $academic_status   = trim($_POST["academic_status"] ?? "REGULAR");
    $scheme_id         = (int)($_POST["scheme_id"] ?? 0);
    $apply_date        = $_POST["apply_date"] ?? date("Y-m-d");
    $remarks           = trim($_POST["remarks"] ?? "");

    if ($password !== $confirm_password) {
        $error = "Password and Confirm Password do not match.";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters long.";
    } elseif (!preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) {
        $error = "Username must be 3-50 characters (letters, numbers, _, ., -).";
    } else {
        try {
            $conn->begin_transaction();

            $stmt_find = $conn->prepare("
                SELECT student_id FROM STUDENT
                WHERE student_code = ? OR email = ?
                LIMIT 1
            ");
            $stmt_find->bind_param("ss", $student_code, $email);
            $stmt_find->execute();
            $existing_st = $stmt_find->get_result()->fetch_assoc();
            $stmt_find->close();

            if ($existing_st) {
                $student_id = (int)$existing_st["student_id"];
                $stmt_upd = $conn->prepare("
                    UPDATE STUDENT
                    SET full_name = ?, department = ?, batch = ?
                    WHERE student_id = ?
                ");
                $stmt_upd->bind_param("sssi", $full_name, $department, $batch, $student_id);
                $stmt_upd->execute();
                $stmt_upd->close();
            } else {
                $stmt_st = $conn->prepare("
                    INSERT INTO STUDENT (student_code, full_name, department, batch, email)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt_st->bind_param("sssss", $student_code, $full_name, $department, $batch, $email);
                $stmt_st->execute();
                $student_id = (int)$stmt_st->insert_id;
                $stmt_st->close();
            }

            $stmt_acc_chk = $conn->prepare("
                SELECT user_id FROM USER_ACCOUNT WHERE student_id = ? LIMIT 1
            ");
            $stmt_acc_chk->bind_param("i", $student_id);
            $stmt_acc_chk->execute();
            $existing_acc = $stmt_acc_chk->get_result()->fetch_assoc();
            $stmt_acc_chk->close();

            if ($existing_acc) {
                throw new Exception("A user account already exists for this student. Please log in as Student.");
            }

            $password_hash = hash("sha256", $password);
            $stmt_acc = $conn->prepare("
                INSERT INTO USER_ACCOUNT (username, password_hash, role, student_id, is_active)
                VALUES (?, ?, 'STUDENT', ?, 1)
            ");
            $stmt_acc->bind_param("ssi", $username, $password_hash, $student_id);
            $stmt_acc->execute();
            $new_user_id = (int)$stmt_acc->insert_id;
            $stmt_acc->close();

            $stmt_sr = $conn->prepare("
                INSERT INTO SEMESTER_RECORD (student_id, semester_code, cgpa, completed_credits, academic_status)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    cgpa = VALUES(cgpa),
                    completed_credits = VALUES(completed_credits),
                    academic_status = VALUES(academic_status)
            ");
            $stmt_sr->bind_param("isdds", $student_id, $semester_code, $cgpa, $completed_credits, $academic_status);
            $stmt_sr->execute();
            $stmt_sr->close();

            $stmt_rec = $conn->prepare("
                SELECT record_id FROM SEMESTER_RECORD
                WHERE student_id = ? AND semester_code = ?
                LIMIT 1
            ");
            $stmt_rec->bind_param("is", $student_id, $semester_code);
            $stmt_rec->execute();
            $rec_row = $stmt_rec->get_result()->fetch_assoc();
            $stmt_rec->close();
            $record_id = (int)$rec_row["record_id"];

            $stmt_app = $conn->prepare("
                INSERT INTO APPLICATION (student_id, scheme_id, record_id, apply_date, status, remarks)
                VALUES (?, ?, ?, ?, 'PENDING', ?)
            ");
            $stmt_app->bind_param("iiiss", $student_id, $scheme_id, $record_id, $apply_date, $remarks);
            $stmt_app->execute();
            $app_id = (int)$stmt_app->insert_id;
            $stmt_app->close();

            $conn->commit();

            session_regenerate_id(true);
            $_SESSION["user_id"]    = $new_user_id;
            $_SESSION["username"]   = $username;
            $_SESSION["role"]       = "STUDENT";
            $_SESSION["student_id"] = $student_id;

            header("Location: student_dashboard.php?registered=1&app_id=" . $app_id);
            exit;
        } catch (Throwable $e) {
            $conn->rollback();
            $error = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>New Student Account & Scholarship Application</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f4f6f9; margin: 0; padding: 20px; color: #1e293b; }
        .container { max-width: 920px; margin: auto; }
        .header { background: #0f766e; color: #fff; padding: 18px 24px; border-radius: 8px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
        .header a { color: #fff; background: rgba(255,255,255,0.18); padding: 8px 14px; border-radius: 6px; text-decoration: none; font-weight: bold; font-size: 14px; }
        .card { background: #fff; padding: 22px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); margin-bottom: 20px; }
        h2 { margin-top: 0; color: #0f766e; font-size: 18px; border-bottom: 1px solid #e2e8f0; padding-bottom: 8px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 14px; }
        label { display: block; font-weight: bold; margin-bottom: 5px; font-size: 14px; }
        input, select { width: 100%; padding: 9px; border: 1px solid #cbd5e1; border-radius: 6px; box-sizing: border-box; font-size: 14px; }
        button { background: #0f766e; color: #fff; border: none; padding: 12px 22px; border-radius: 6px; font-size: 15px; font-weight: bold; cursor: pointer; margin-top: 16px; }
        button:hover { background: #115e59; }
        .error { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; padding: 12px; border-radius: 6px; margin-bottom: 16px; }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <div>
            <h1 style="margin:0; font-size:21px;">New Student Registration & Scholarship Application</h1>
            <small>Create your login account, set your password, and apply for waiver</small>
        </div>
        <a href="login.php?portal=student">&larr; Back to Login</a>
    </div>

    <?php if ($error): ?>
        <div class="error"><strong>Could not complete:</strong> <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="card">
            <h2>1. Student & Academic Information</h2>
            <div class="grid">
                <div>
                    <label>Student Code / ID</label>
                    <input type="text" name="student_code" required placeholder="e.g., 2024-1-60-105">
                </div>
                <div>
                    <label>Full Name</label>
                    <input type="text" name="full_name" required placeholder="e.g., Sadia Islam">
                </div>
                <div>
                    <label>Department</label>
                    <input type="text" name="department" required placeholder="e.g., CSE">
                </div>
                <div>
                    <label>Batch</label>
                    <input type="text" name="batch" required placeholder="e.g., 2024-1">
                </div>
                <div>
                    <label>Email</label>
                    <input type="email" name="email" required placeholder="e.g., sadia.cse@ewubd.edu">
                </div>
                <div>
                    <label>Semester Code</label>
                    <input type="text" name="semester_code" value="Fall2026" required>
                </div>
                <div>
                    <label>CGPA (0.00 - 4.00)</label>
                    <input type="number" step="0.01" min="0.00" max="4.00" name="cgpa" required placeholder="e.g., 3.85">
                </div>
                <div>
                    <label>Completed Credits</label>
                    <input type="number" step="0.5" min="0.0" name="completed_credits" required placeholder="e.g., 45.0">
                </div>
                <div>
                    <label>Academic Status</label>
                    <select name="academic_status" required>
                        <option value="REGULAR">REGULAR</option>
                        <option value="PROBATION">PROBATION</option>
                        <option value="SUSPENDED">SUSPENDED</option>
                    </select>
                </div>
            </div>
        </div>

        <div class="card">
            <h2>2. Set Your Account Username & Password</h2>
            <div class="grid">
                <div>
                    <label>Choose Username</label>
                    <input type="text" name="username" required placeholder="e.g., sadia2024">
                </div>
                <div>
                    <label>Set Password (min 6 chars)</label>
                    <input type="password" name="password" required minlength="6" placeholder="Create password">
                </div>
                <div>
                    <label>Confirm Password</label>
                    <input type="password" name="confirm_password" required minlength="6" placeholder="Re-enter password">
                </div>
            </div>
        </div>

        <div class="card">
            <h2>3. Scholarship / Waiver Application Details</h2>
            <div class="grid">
                <div>
                    <label>Select Scholarship / Waiver Scheme</label>
                    <select name="scheme_id" required>
                        <option value="">-- Select Scheme --</option>
                        <?php while ($sc = $schemes->fetch_assoc()): ?>
                            <option value="<?= $sc['scheme_id'] ?>">
                                <?= htmlspecialchars($sc['scheme_name'] . " (" . $sc['waiver_percentage'] . "%, Min CGPA " . $sc['min_cgpa'] . ", Active: " . ($sc['is_active'] ? "Yes" : "No") . ")") ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div>
                    <label>Apply Date</label>
                    <input type="date" name="apply_date" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div>
                    <label>Remarks (Optional)</label>
                    <input type="text" name="remarks" placeholder="e.g., Applying for merit waiver">
                </div>
            </div>

            <button type="submit" name="register_and_apply">Create Account & Submit Application</button>
        </div>
    </form>
</div>
</body>
</html>
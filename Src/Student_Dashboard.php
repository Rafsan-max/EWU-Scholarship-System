<?php
require_once "db.php";
require_login();

if (is_admin_portal()) {
    header("Location: admin_dashboard.php");
    exit;
}

$student_id = (int)($_SESSION["student_id"] ?? 0);
$message = "";
$error = "";

if (isset($_GET["registered"]) && $_GET["registered"] === "1") {
    $app_num = isset($_GET["app_id"]) ? (int)$_GET["app_id"] : 0;
    $message = "Account created and application #" . $app_num . " submitted! You can track your status below or apply for another eligible scheme.";
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["apply_waiver"])) {
    $record_id  = (int)($_POST["record_id"] ?? 0);
    $scheme_id  = (int)($_POST["scheme_id"] ?? 0);
    $apply_date = $_POST["apply_date"] ?? date("Y-m-d");
    $remarks    = trim($_POST["remarks"] ?? "");

    try {
        $stmt = $conn->prepare("
            INSERT INTO APPLICATION (student_id, scheme_id, record_id, apply_date, status, remarks)
            VALUES (?, ?, ?, ?, 'PENDING', ?)
        ");
        $stmt->bind_param("iiiss", $student_id, $scheme_id, $record_id, $apply_date, $remarks);
        $stmt->execute();
        $message = "New waiver/scholarship application submitted successfully! (Application ID: " . $stmt->insert_id . ")";
        $stmt->close();
    } catch (mysqli_sql_exception $e) {
        $error = $e->getMessage();
    }
}

$stmt_info = $conn->prepare("SELECT student_code, full_name, department, batch, email FROM STUDENT WHERE student_id = ? LIMIT 1");
$stmt_info->bind_param("i", $student_id);
$stmt_info->execute();
$student_info = $stmt_info->get_result()->fetch_assoc();
$stmt_info->close();

$stmt_recs = $conn->prepare("
    SELECT record_id, semester_code, cgpa, completed_credits, academic_status
    FROM SEMESTER_RECORD
    WHERE student_id = ?
    ORDER BY record_id DESC
");
$stmt_recs->bind_param("i", $student_id);
$stmt_recs->execute();
$records = $stmt_recs->get_result();
$stmt_recs->close();

$schemes = $conn->query("
    SELECT scheme_id, scheme_name, min_cgpa, min_credits, waiver_percentage, is_active
    FROM SCHOLARSHIP_SCHEME
    ORDER BY scheme_id
");

$stmt_my = $conn->prepare("
    SELECT a.application_id, sr.semester_code, sr.cgpa, sr.completed_credits,
           sc.scheme_name, sc.waiver_percentage,
           a.apply_date, a.status, a.remarks,
           wg.grant_status, wg.tuition_fee, wg.waiver_amount, wg.net_payable, wg.granted_date
    FROM APPLICATION a
    JOIN SEMESTER_RECORD sr ON a.record_id = sr.record_id
    JOIN SCHOLARSHIP_SCHEME sc ON a.scheme_id = sc.scheme_id
    LEFT JOIN WAIVER_GRANT wg ON a.application_id = wg.application_id
    WHERE a.student_id = ?
    ORDER BY a.application_id DESC
");
$stmt_my->bind_param("i", $student_id);
$stmt_my->execute();
$my_apps = $stmt_my->get_result();
$stmt_my->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Student Dashboard - EWU Scholarship System</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f4f6f9; margin: 0; padding: 20px; color: #1e293b; }
        .container { max-width: 1160px; margin: auto; }
        .header { background: #15803d; color: #fff; padding: 18px 24px; border-radius: 8px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
        .btn-logout { background: #dc2626; color: #fff; padding: 9px 14px; border-radius: 6px; text-decoration: none; font-weight: bold; font-size: 14px; }
        .card { background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.08); margin-bottom: 20px; }
        h2 { margin-top: 0; color: #15803d; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
        label { display: block; font-weight: bold; margin-bottom: 5px; font-size: 14px; }
        select, input { width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 5px; box-sizing: border-box; }
        button { background: #15803d; color: #fff; border: none; padding: 10px 18px; border-radius: 5px; cursor: pointer; font-weight: bold; margin-top: 12px; }
        button:hover { background: #166534; }
        .msg-ok { background: #dcfce7; color: #166534; padding: 12px; border-radius: 6px; margin-bottom: 15px; border: 1px solid #86efac; }
        .msg-err { background: #fee2e2; color: #991b1b; padding: 12px; border-radius: 6px; margin-bottom: 15px; border: 1px solid #fca5a5; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 14px; }
        th, td { border: 1px solid #e2e8f0; padding: 10px; text-align: left; }
        th { background: #f1f5f9; }
        .badge { padding: 4px 8px; border-radius: 4px; font-size: 12px; font-weight: bold; }
        .PENDING { background: #fef3c7; color: #92400e; }
        .APPROVED, .GRANTED { background: #dcfce7; color: #166534; }
        .REJECTED, .CANCELLED { background: #fee2e2; color: #991b1b; }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <div>
            <h1 style="margin:0; font-size:21px;">Student Scholarship & Waiver Portal</h1>
            <small>
                User: <strong><?= htmlspecialchars($_SESSION["username"]) ?></strong>
                <?php if ($student_info): ?>
                    • <?= htmlspecialchars($student_info["student_code"] . " — " . $student_info["full_name"] . " (" . $student_info["department"] . ")") ?>
                <?php endif; ?>
            </small>
        </div>
        <a href="logout.php" class="btn-logout">Logout</a>
    </div>

    <?php if ($message): ?>
        <div class="msg-ok"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="msg-err"><strong>Blocked / Error:</strong> <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="card">
        <h2>Apply for a New Waiver / Scholarship</h2>
        <form method="POST">
            <div class="grid">
                <div>
                    <label>Semester Record</label>
                    <select name="record_id" required>
                        <?php while ($r = $records->fetch_assoc()): ?>
                            <option value="<?= $r['record_id'] ?>">
                                <?= htmlspecialchars($r['semester_code'] . " (CGPA: " . $r['cgpa'] . ", Credits: " . $r['completed_credits'] . ", " . $r['academic_status'] . ")") ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div>
                    <label>Waiver / Scholarship Scheme</label>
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
                    <label>Remarks</label>
                    <input type="text" name="remarks" placeholder="e.g., Applying for another waiver">
                </div>
            </div>
            <button type="submit" name="apply_waiver">Submit New Application</button>
        </form>
    </div>

    <div class="card">
        <h2>My Applications & Grant Status</h2>
        <table>
            <thead>
                <tr>
                    <th>App ID</th>
                    <th>Waiver / Scheme</th>
                    <th>Semester (CGPA / Cr)</th>
                    <th>Apply Date</th>
                    <th>Application Status</th>
                    <th>Grant Status</th>
                    <th>Waiver Amt</th>
                    <th>Net Payable</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($row = $my_apps->fetch_assoc()): ?>
                    <tr>
                        <td>#<?= $row['application_id'] ?></td>
                        <td><?= htmlspecialchars($row['scheme_name'] . " (" . $row['waiver_percentage'] . "%)") ?></td>
                        <td><?= htmlspecialchars($row['semester_code'] . " (" . $row['cgpa'] . " / " . $row['completed_credits'] . ")") ?></td>
                        <td><?= htmlspecialchars($row['apply_date']) ?></td>
                        <td><span class="badge <?= htmlspecialchars($row['status']) ?>"><?= htmlspecialchars($row['status']) ?></span></td>
                        <td>
                            <?php if ($row['grant_status']): ?>
                                <span class="badge <?= htmlspecialchars($row['grant_status']) ?>"><?= htmlspecialchars($row['grant_status']) ?></span>
                            <?php else: ?>
                                <span class="badge PENDING">NOT GRANTED</span>
                            <?php endif; ?>
                        </td>
                        <td><?= $row['waiver_amount'] !== null ? number_format((float)$row['waiver_amount'], 2) . " BDT" : "-" ?></td>
                        <td><?= $row['net_payable'] !== null ? "<strong>" . number_format((float)$row['net_payable'], 2) . " BDT</strong>" : "-" ?></td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>
</body>
</html>
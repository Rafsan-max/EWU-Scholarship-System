<?php
require_once "db.php";
require_login();

if (!is_admin_portal()) {
    header("Location: student_dashboard.php");
    exit;
}

$message = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["grant_waiver"])) {
    $application_id = (int)($_POST["application_id"] ?? 0);
    $tuition_fee    = (float)($_POST["tuition_fee"] ?? 0);
    $granted_date   = $_POST["granted_date"] ?? date("Y-m-d");

    try {
        $stmt = $conn->prepare("CALL sp_process_waiver_grant(?, ?, ?)");
        $stmt->bind_param("ids", $application_id, $tuition_fee, $granted_date);
        $stmt->execute();
        $message = "Application #" . $application_id . " approved and waiver grant processed (GRANTED)!";
        $stmt->close();

        while ($conn->more_results() && $conn->next_result()) {
            $extra = $conn->use_result();
            if ($extra instanceof mysqli_result) {
                $extra->free();
            }
        }
    } catch (mysqli_sql_exception $e) {
        $error = $e->getMessage();
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["reject_application"])) {
    $application_id = (int)($_POST["application_id"] ?? 0);

    try {
        $stmt = $conn->prepare("UPDATE APPLICATION SET status = 'REJECTED', remarks = 'Rejected by Admin' WHERE application_id = ?");
        $stmt->bind_param("i", $application_id);
        $stmt->execute();
        $message = "Application #" . $application_id . " marked as REJECTED.";
        $stmt->close();
    } catch (mysqli_sql_exception $e) {
        $error = $e->getMessage();
    }
}

$stats = $conn->query("
    SELECT
        (SELECT COUNT(*) FROM APPLICATION) AS total_apps,
        (SELECT COUNT(*) FROM APPLICATION WHERE status = 'PENDING') AS pending_apps,
        (SELECT COUNT(*) FROM APPLICATION WHERE status = 'APPROVED') AS approved_apps,
        (SELECT COUNT(*) FROM WAIVER_GRANT WHERE grant_status = 'GRANTED') AS granted_count
")->fetch_assoc();

$all_apps = $conn->query("
    SELECT a.application_id, s.student_code, s.full_name, s.department,
           sr.semester_code, sr.cgpa, sr.completed_credits,
           sc.scheme_name, sc.waiver_percentage,
           a.apply_date, a.status, a.remarks,
           wg.grant_status, wg.waiver_amount, wg.net_payable
    FROM APPLICATION a
    JOIN STUDENT s ON a.student_id = s.student_id
    JOIN SEMESTER_RECORD sr ON a.record_id = sr.record_id
    JOIN SCHOLARSHIP_SCHEME sc ON a.scheme_id = sc.scheme_id
    LEFT JOIN WAIVER_GRANT wg ON a.application_id = wg.application_id
    ORDER BY (a.status = 'PENDING') DESC, a.application_id DESC
");

$app_dropdown = $conn->query("
    SELECT a.application_id, s.student_code, s.full_name, sc.scheme_name, sc.waiver_percentage, a.status
    FROM APPLICATION a
    JOIN STUDENT s ON a.student_id = s.student_id
    JOIN SCHOLARSHIP_SCHEME sc ON a.scheme_id = sc.scheme_id
    ORDER BY (a.status = 'PENDING') DESC, a.application_id DESC
");

$grants = $conn->query("
    SELECT wg.grant_id, wg.application_id, s.student_code, s.full_name,
           sc.scheme_name, sc.waiver_percentage,
           wg.tuition_fee, wg.waiver_amount, wg.net_payable,
           wg.grant_status, wg.granted_date
    FROM WAIVER_GRANT wg
    JOIN APPLICATION a ON wg.application_id = a.application_id
    JOIN STUDENT s ON a.student_id = s.student_id
    JOIN SCHOLARSHIP_SCHEME sc ON a.scheme_id = sc.scheme_id
    ORDER BY wg.grant_id DESC
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Dashboard - EWU Scholarship System</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f4f6f9; margin: 0; padding: 20px; color: #1e293b; }
        .container { max-width: 1200px; margin: auto; }
        .header { background: #1e3a8a; color: #fff; padding: 18px 24px; border-radius: 8px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
        .btn-logout { background: #dc2626; color: #fff; padding: 9px 14px; border-radius: 6px; text-decoration: none; font-weight: bold; font-size: 14px; }
        .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 20px; }
        .stat { background: #fff; padding: 16px; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.06); border-left: 4px solid #1e3a8a; }
        .stat-num { font-size: 22px; font-weight: bold; margin-top: 4px; }
        .card { background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.08); margin-bottom: 20px; }
        h2 { margin-top: 0; color: #1e3a8a; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
        label { display: block; font-weight: bold; margin-bottom: 5px; font-size: 14px; }
        select, input { width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 5px; box-sizing: border-box; }
        button { background: #15803d; color: #fff; border: none; padding: 10px 18px; border-radius: 5px; cursor: pointer; font-weight: bold; margin-top: 12px; margin-right: 8px; }
        button:hover { background: #166534; }
        .btn-reject { background: #b91c1c; }
        .btn-reject:hover { background: #991b1b; }
        .msg-ok { background: #dcfce7; color: #166534; padding: 12px; border-radius: 6px; margin-bottom: 15px; border: 1px solid #86efac; }
        .msg-err { background: #fee2e2; color: #991b1b; padding: 12px; border-radius: 6px; margin-bottom: 15px; border: 1px solid #fca5a5; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 14px; }
        th, td { border: 1px solid #e2e8f0; padding: 10px; text-align: left; }
        th { background: #f1f5f9; }
        .new-row { background: #fffbeb; }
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
            <h1 style="margin:0; font-size:21px;">Admin Control Center — Applications & Waiver Grants</h1>
            <small>Logged in as <strong><?= htmlspecialchars($_SESSION["username"]) ?></strong> (<?= htmlspecialchars($_SESSION["role"]) ?>)</small>
        </div>
        <a href="logout.php" class="btn-logout">Logout</a>
    </div>

    <div class="stats">
        <div class="stat">
            <div>Total Applications</div>
            <div class="stat-num"><?= (int)$stats["total_apps"] ?></div>
        </div>
        <div class="stat">
            <div>New / Pending Review</div>
            <div class="stat-num"><?= (int)$stats["pending_apps"] ?></div>
        </div>
        <div class="stat">
            <div>Approved Applications</div>
            <div class="stat-num"><?= (int)$stats["approved_apps"] ?></div>
        </div>
        <div class="stat">
            <div>Granted Waivers</div>
            <div class="stat-num"><?= (int)$stats["granted_count"] ?></div>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="msg-ok"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="msg-err"><strong>Error:</strong> <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="card">
        <h2>Approve Application & Process Waiver Grant</h2>
        <form method="POST">
            <div class="grid">
                <div>
                    <label>Select Application (Pending shown first)</label>
                    <select name="application_id" required>
                        <option value="">-- Select Application --</option>
                        <?php while ($d = $app_dropdown->fetch_assoc()): ?>
                            <option value="<?= $d['application_id'] ?>">
                                <?= htmlspecialchars("#" . $d['application_id'] . " | " . $d['student_code'] . " - " . $d['full_name'] . " | " . $d['scheme_name'] . " (" . $d['waiver_percentage'] . "%) [" . $d['status'] . "]") ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div>
                    <label>Tuition Fee (BDT)</label>
                    <input type="number" step="0.01" min="1" name="tuition_fee" value="50000.00" required>
                </div>
                <div>
                    <label>Granted Date</label>
                    <input type="date" name="granted_date" value="<?= date('Y-m-d') ?>" required>
                </div>
            </div>
            <button type="submit" name="grant_waiver">Approve & Grant Waiver</button>
            <button type="submit" name="reject_application" class="btn-reject" formnovalidate>Reject Application</button>
        </form>
    </div>

    <div class="card">
        <h2>All Applications (Newly Arrived PENDING Highlighted)</h2>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Student</th>
                    <th>Semester (CGPA / Cr)</th>
                    <th>Scheme (Waiver)</th>
                    <th>Date</th>
                    <th>Status</th>
                    <th>Grant Status</th>
                    <th>Net Payable</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($row = $all_apps->fetch_assoc()): ?>
                    <tr class="<?= $row['status'] === 'PENDING' ? 'new-row' : '' ?>">
                        <td>#<?= $row['application_id'] ?></td>
                        <td><?= htmlspecialchars($row['student_code'] . " - " . $row['full_name'] . " (" . $row['department'] . ")") ?></td>
                        <td><?= htmlspecialchars($row['semester_code'] . " (" . $row['cgpa'] . " / " . $row['completed_credits'] . ")") ?></td>
                        <td><?= htmlspecialchars($row['scheme_name'] . " (" . $row['waiver_percentage'] . "%)") ?></td>
                        <td><?= htmlspecialchars($row['apply_date']) ?></td>
                        <td><span class="badge <?= htmlspecialchars($row['status']) ?>"><?= htmlspecialchars($row['status']) ?></span></td>
                        <td>
                            <?php if ($row['grant_status']): ?>
                                <span class="badge <?= htmlspecialchars($row['grant_status']) ?>"><?= htmlspecialchars($row['grant_status']) ?></span>
                            <?php else: ?>
                                <span class="badge PENDING">NOT GRANTED</span>
                            <?php endif; ?>
                        </td>
                        <td><?= $row['net_payable'] !== null ? number_format((float)$row['net_payable'], 2) . " BDT" : "-" ?></td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>

    <div class="card">
        <h2>Processed Waiver Grants (<code>WAIVER_GRANT</code>)</h2>
        <table>
            <thead>
                <tr>
                    <th>Grant ID</th>
                    <th>App ID</th>
                    <th>Student</th>
                    <th>Scheme</th>
                    <th>Tuition Fee</th>
                    <th>Waiver Amt</th>
                    <th>Net Payable</th>
                    <th>Status</th>
                    <th>Granted Date</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($g = $grants->fetch_assoc()): ?>
                    <tr>
                        <td><?= $g['grant_id'] ?></td>
                        <td>#<?= $g['application_id'] ?></td>
                        <td><?= htmlspecialchars($g['student_code'] . " - " . $g['full_name']) ?></td>
                        <td><?= htmlspecialchars($g['scheme_name'] . " (" . $g['waiver_percentage'] . "%)") ?></td>
                        <td><?= number_format((float)$g['tuition_fee'], 2) ?></td>
                        <td><?= number_format((float)$g['waiver_amount'], 2) ?></td>
                        <td><strong><?= number_format((float)$g['net_payable'], 2) ?></strong></td>
                        <td><span class="badge <?= htmlspecialchars($g['grant_status']) ?>"><?= htmlspecialchars($g['grant_status']) ?></span></td>
                        <td><?= htmlspecialchars($g['granted_date']) ?></td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>
</body>
</html>
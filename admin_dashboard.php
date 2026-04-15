<?php
declare(strict_types=1);
session_start();

// 1. SESSION & AUTH
if (!isset($_SESSION["idNumber"])) {
    header("Location: login.html");
    exit;
}
if (!isset($_SESSION["role"]) || $_SESSION["role"] !== "admin") {
    header("Location: user_dashboard.php");
    exit;
}

require_once __DIR__ . "/includes/db_connect.php";

// 2. ROUTING LOGIC
$page = $_GET['page'] ?? 'dashboard';
$searchStudentData = [];
$message = "";
$messageType = "info";

function e($value): string {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

// 3. ACTION HANDLERS (POST)
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Handle Feedback Review (Admin Side)
    if (isset($_POST["review_feedback"])) {
        $fbId = (int)$_POST["feedback_id"];
        $notes = trim($_POST["admin_notes"]);
        $status = isset($_POST["handled"]) ? "handled" : "unhandled";
        
        $stmt = $conn->prepare("UPDATE feedback SET admin_notes = ?, status = ? WHERE id = ?");
        $stmt->bind_param("ssi", $notes, $status, $fbId);
        if ($stmt->execute()) {
            $message = "Feedback updated successfully!";
            $messageType = "success";
        }
        $stmt->close();
    }

    // A. Handle Announcement Broadcast
    if (isset($_POST["announcement"])) {
        $content = trim($_POST["announcement"]);
        if (!empty($content)) {
            $stmt = $conn->prepare("INSERT INTO announcements (title, message) VALUES ('Campus News', ?)");
            $stmt->bind_param("s", $content);
            if ($stmt->execute()) {
                $message = "Announcement broadcasted successfully!";
                $messageType = "success";
            }
            $stmt->close();
        }
    }

    // B. Handle Sit-in Check-in
    if (isset($_POST["checkin"])) {
        $idNumber = trim($_POST["idNumber"] ?? "");
        $lab_room = trim($_POST["lab_room"] ?? "");
        $purpose = trim($_POST["purpose"] ?? "");

        $checkStmt = $conn->prepare("SELECT id FROM sitin_records WHERE idNumber = ? AND status = 'active'");
        $checkStmt->bind_param("s", $idNumber);
        $checkStmt->execute();
        if ($checkStmt->get_result()->num_rows > 0) {
            $message = "Student is already checked in!";
            $messageType = "error";
        } else {
            $stmt = $conn->prepare("SELECT firstName, lastName, remaining_sessions FROM users WHERE idNumber = ?");
            $stmt->bind_param("s", $idNumber);
            $stmt->execute();
            $student = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($student) {
                $rem = (int)($student["remaining_sessions"] ?? 0);
                if ($rem > 0) {
                    $fullName = $student["firstName"] . " " . $student["lastName"];
                    $stmt = $conn->prepare("INSERT INTO sitin_records (idNumber, student_name, lab_room, purpose, status) VALUES (?, ?, ?, ?, 'active')");
                    $stmt->bind_param("ssss", $idNumber, $fullName, $lab_room, $purpose);
                    if ($stmt->execute()) {
                        $conn->query("UPDATE users SET remaining_sessions = remaining_sessions - 1 WHERE idNumber = '$idNumber'");
                        $message = "Check-in successful for $fullName!";
                        $messageType = "success";
                    }
                    $stmt->close();
                } else {
                    $message = "No sessions left for this student!";
                    $messageType = "error";
                }
            } else {
                $message = "Student ID not found!";
                $messageType = "error";
            }
        }
        $checkStmt->close();
    }
}

// 4. ACTION HANDLERS (GET)
if (isset($_GET["checkout"])) {
    $recordId = (int)$_GET["checkout"];
    
    // Calculate duration before checkout
    $res = $conn->query("SELECT checkin_time FROM sitin_records WHERE id = $recordId");
    if($res && $row = $res->fetch_assoc()) {
        $checkin = new DateTime($row['checkin_time']);
        $now = new DateTime();
        $diff = $checkin->diff($now);
        $duration = sprintf("%02d:%02d:%02d", ($diff->days * 24) + $diff->h, $diff->i, $diff->s);

        $stmt = $conn->prepare("UPDATE sitin_records SET checkout_time = NOW(), duration = ?, status = 'completed' WHERE id = ? AND status = 'active'");
        $stmt->bind_param("si", $duration, $recordId);
        if ($stmt->execute() && $conn->affected_rows > 0) {
            $message = "Student checked out successfully. Duration: $duration";
            $messageType = "success";
        }
        $stmt->close();
    }
}

// 5. DATA FETCHING BASED ON PAGE
$stats = ["students" => 0, "active" => 0];
$dashData = [];
$recordsData = ["active" => [], "history" => []];
$annData = [];
$feedbackData = [];
$leaderboardData = [];

// Global Stats for Sidebar/Header
$res = $conn->query("SELECT COUNT(*) as total FROM users WHERE role = 'student'");
if ($res) $stats["students"] = $res->fetch_assoc()["total"] ?? 0;
$res = $conn->query("SELECT COUNT(*) as total FROM sitin_records WHERE status = 'active'");
if ($res) $stats["active"] = $res->fetch_assoc()["total"] ?? 0;

if ($page === "dashboard") {
    $dashData = [];
    $stmt = $conn->prepare("SELECT idNumber, firstName, lastName, email, profile_image FROM users WHERE role = 'student' ORDER BY lastName ASC LIMIT 10");
    $stmt->execute();
    $dashData = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
} elseif ($page === "search-student") {
    $search = $_GET["search"] ?? "";
    if (!empty($search)) {
        $stmt = $conn->prepare("SELECT idNumber, firstName, lastName, course, year, email, address, profile_image FROM users WHERE role = 'student' AND (idNumber LIKE ? OR firstName LIKE ? OR lastName LIKE ?)");
        $st = "%$search%";
        $stmt->bind_param("sss", $st, $st, $st);
    } else {
        $stmt = $conn->prepare("SELECT idNumber, firstName, lastName, course, year, email, address, profile_image FROM users WHERE role = 'student' ORDER BY lastName ASC LIMIT 20");
    }
    $stmt->execute();
    $searchStudentData = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
} elseif ($page === "records") {
    $res = $conn->query("SELECT * FROM sitin_records WHERE status = 'active' ORDER BY checkin_time DESC");
    if ($res) $recordsData["active"] = $res->fetch_all(MYSQLI_ASSOC);
    $res = $conn->query("SELECT * FROM sitin_records WHERE status = 'completed' ORDER BY checkout_time DESC LIMIT 50");
    if ($res) $recordsData["history"] = $res->fetch_all(MYSQLI_ASSOC);
} elseif ($page === "announcements") {
    $res = $conn->query("SELECT * FROM announcements ORDER BY created_at DESC LIMIT 20");
    if ($res) $annData = $res->fetch_all(MYSQLI_ASSOC);
} elseif ($page === "feedback") {
    $res = $conn->query("SELECT * FROM feedback ORDER BY created_at DESC");
    if ($res) $feedbackData = $res->fetch_all(MYSQLI_ASSOC);
} elseif ($page === "leaderboard") {
    $query = "
        SELECT idNumber, firstName, lastName, course, profile_image,
               remaining_sessions,
               ( ( (30 - remaining_sessions) * 10) ) AS total_score
        FROM users
        WHERE role = 'student'
        ORDER BY total_score DESC
        LIMIT 20
    ";
    $res = $conn->query($query);
    if ($res) $leaderboardData = $res->fetch_all(MYSQLI_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CCS Admin Panel | Unified</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Space+Grotesk:wght@500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="admin_dashboard.css">
</head>
<body class="admin-body">

    <!-- UNIFIED SIDEBAR -->
    <aside class="admin-sidebar">
        <div class="sidebar-brand">
            <i class="fas fa-microchip"></i>
            <span>CCS ADMIN</span>
        </div>
        <nav class="sidebar-nav">
            <a href="admin_dashboard.php?page=dashboard" class="<?= $page === 'dashboard' ? 'active' : '' ?>">
                <i class="fas fa-home"></i> Dashboard
            </a>
            <a href="admin_dashboard.php?page=search-student" class="<?= $page === 'search-student' ? 'active' : '' ?>">
                <i class="fas fa-search"></i> Search Student
            </a>
            <a href="admin_dashboard.php?page=records" class="<?= $page === 'records' ? 'active' : '' ?>">
                <i class="fas fa-clock"></i> Sit-in Records
            </a>
            <a href="admin_dashboard.php?page=announcements" class="<?= $page === 'announcements' ? 'active' : '' ?>">
                <i class="fas fa-bullhorn"></i> Announcements
            </a>
            <a href="admin_dashboard.php?page=leaderboard" class="<?= $page === 'leaderboard' ? 'active' : '' ?>">
                <i class="fas fa-trophy"></i> Leaderboard
            </a>
            <a href="admin_dashboard.php?page=feedback" class="<?= $page === 'feedback' ? 'active' : '' ?>">
                <i class="fas fa-comment-alt"></i> Feedback Inbox
            </a>
        </nav>
        <div class="sidebar-footer">
            <a href="auth_api.php?action=logout">
                <i class="fas fa-right-from-bracket"></i> Logout
            </a>
        </div>
    </aside>

    <!-- MAIN CONTENT -->
    <main class="admin-content">
        <?php if ($message): ?>
            <div class="alert alert-<?= $messageType ?>">
                <i class="fas fa-info-circle"></i> <?= e($message) ?>
            </div>
        <?php endif; ?>

        <?php if ($page === 'dashboard'): ?>
            <!-- DASHBOARD VIEW -->
            <header class="content-header">
                <div>
                    <h1>System Dashboard</h1>
                    <p>Quick overview of student registrations and system activity.</p>
                </div>
            </header>

            <div class="admin-stats-grid">
                <div class="stat-card">
                    <div class="icon-box purple"><i class="fas fa-users"></i></div>
                    <div class="stat-vals">
                        <h3>Total Students</h3>
                        <p><?= $stats['students'] ?></p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="icon-box green"><i class="fas fa-sign-in-alt"></i></div>
                    <div class="stat-vals">
                        <h3>Active Sit-ins</h3>
                        <p><?= $stats['active'] ?></p>
                    </div>
                </div>
            </div>

        <?php elseif ($page === 'search-student'): ?>
            <!-- SEARCH STUDENT PAGE -->
            <header class="content-header">
                <div>
                    <h1>Search Student</h1>
                    <p>Find a student and quickly access their sit-in form.</p>
                </div>
            </header>
            <div class="admin-card">
                <div class="card-head">
                    <h2>Student Search</h2>
                    <form class="search-mini" method="GET">
                        <input type="hidden" name="page" value="search-student">
                        <input type="text" name="search" placeholder="Search students..." value="<?= e($_GET['search'] ?? '') ?>">
                        <button type="submit"><i class="fas fa-search"></i></button>
                    </form>
                </div>
                <div class="table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>ID Number</th>
                                <th>Name</th>
                                <th>Course</th>
                                <th>Year</th>
                                <th>Email</th>
                                <th>Address</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($searchStudentData as $std): ?>
                                <tr>
                                    <td><?= e($std['idNumber']) ?></td>
                                    <td><div class="std-info"><img src="<?= e($std['profile_image'] ? $std['profile_image'] : 'images/ccslogo.png') ?>" alt=""><strong><?= e($std['firstName'] . ' ' . $std['lastName']) ?></strong></div></td>
                                    <td><?= e($std['course']) ?></td>
                                    <td><?= e($std['year']) ?></td>
                                    <td><?= e($std['email']) ?></td>
                                    <td><?= e($std['address']) ?></td>
                                    <td>
                                        <a href="admin_dashboard.php?page=sit-form&idNumber=<?= e($std['idNumber']) ?>" class="action-btn-view"><i class="fas fa-sign-in-alt"></i> Sit-in</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php elseif ($page === 'sit-form'): ?>
            <!-- SIT-IN FORM PAGE -->
            <?php
            $sitStudent = null;
            if (isset($_GET['idNumber'])) {
                $stmt = $conn->prepare("SELECT idNumber, firstName, lastName, course, year, email, address FROM users WHERE idNumber = ? LIMIT 1");
                $stmt->bind_param("s", $_GET['idNumber']);
                $stmt->execute();
                $sitStudent = $stmt->get_result()->fetch_assoc();
            }
            ?>
            <header class="content-header">
                <div>
                    <h1>Sit-in Form</h1>
                    <p>Fill in the details to check in a student for a sit-in session.</p>
                </div>
            </header>
            <div class="admin-card">
                <div class="card-head"><h2>Manual Check-in</h2></div>
                <form class="quick-checkin" method="POST">
                    <input type="text" name="idNumber" placeholder="Student ID" value="<?= e($sitStudent['idNumber'] ?? '') ?>" required readonly>
                    <input type="text" name="student_name" placeholder="Student Name" value="<?= e(($sitStudent['firstName'] ?? '') . ' ' . ($sitStudent['lastName'] ?? '')) ?>" required readonly>
                    <input type="text" name="course" placeholder="Course" value="<?= e($sitStudent['course'] ?? '') ?>" required readonly>
                    <input type="text" name="year" placeholder="Year" value="<?= e($sitStudent['year'] ?? '') ?>" required readonly>
                    <input type="text" name="email" placeholder="Email" value="<?= e($sitStudent['email'] ?? '') ?>" required readonly>
                    <input type="text" name="address" placeholder="Address" value="<?= e($sitStudent['address'] ?? '') ?>" required readonly>
                    <input type="text" name="lab_room" placeholder="Lab Room (e.g. 524)" required autofocus>
                    <select name="purpose" required>
                        <option value="">Select Purpose</option>
                        <option value="Java Programming">Java Programming</option>
                        <option value="Python Dev">Python Dev</option>
                        <option value="C++ Assignment">C++ Assignment</option>
                    </select>
                    <button type="submit" name="checkin" class="btn-checkin">Check In Student</button>
                </form>
            </div>

        <?php elseif ($page === 'records'): ?>
            <!-- RECORDS VIEW -->
            <header class="content-header">
                <div>
                    <h1>Sit-in Records</h1>
                    <p>Manage current sessions and view historical data.</p>
                </div>
            </header>

            <div class="admin-card" style="margin-bottom:2rem;">
                <div class="card-head"><h2>Manual Check-in</h2></div>
                <form class="quick-checkin" method="POST">
                    <input type="text" name="idNumber" placeholder="Student ID" value="<?= e($_GET['manual_id'] ?? '') ?>" required>
                    <input type="text" name="lab_room" placeholder="Lab Room (e.g. 524)" required autofocus>
                    <select name="purpose" required>
                        <option value="">Select Purpose</option>
                        <option value="Java Programming">Java Programming</option>
                        <option value="Python Dev">Python Dev</option>
                        <option value="C++ Assignment">C++ Assignment</option>
                    </select>
                    <button type="submit" name="checkin" class="btn-checkin">Check In Student</button>
                </form>
            </div>

            <div class="admin-card">
                <div class="card-head">
                    <h2>Active Sessions</h2>
                    <a href="admin_dashboard.php?page=records" class="refresh-btn">
                        <i class="fas fa-sync-alt"></i> Refresh
                    </a>
                </div>
                <div class="table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr><th>Student</th><th>Lab</th><th>Purpose</th><th>Time In</th><th>Actions</th></tr>
                        </thead>
                        <tbody>
                            <?php if(empty($recordsData['active'])): ?>
                                <tr><td colspan="5" style="text-align:center;">No active sessions.</td></tr>
                            <?php else: foreach ($recordsData['active'] as $row): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($row['student_name']) ?></strong><br>
                                        <small><?= e($row['idNumber']) ?></small>
                                    </td>
                                    <td><span class="badg"><?= e($row['lab_room']) ?></span></td>
                                    <td><?= e($row['purpose']) ?></td>
                                    <td><?= date('h:i A', strtotime($row['checkin_time'])) ?></td>
                                    <td>
                                        <a href="admin_dashboard.php?page=records&checkout=<?= $row['id'] ?>" class="checkout-btn">End Session</a>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="admin-card" style="margin-top: 2rem;">
                <div class="card-head">
                    <h2>Session History</h2>
                </div>
                <div class="table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>ID Number</th>
                                <th>Name</th>
                                <th>Purpose</th>
                                <th>Lab</th>
                                <th>Time In</th>
                                <th>Duration</th>
                                <th>Time Out</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($recordsData['history'])): ?>
                                <tr><td colspan="8" style="text-align:center;">No historical records found.</td></tr>
                            <?php else: foreach ($recordsData['history'] as $row): ?>
                                <tr>
                                    <td><?= e($row['idNumber']) ?></td>
                                    <td><strong><?= e($row['student_name']) ?></strong></td>
                                    <td><?= e($row['purpose']) ?></td>
                                    <td><span class="badg"><?= e($row['lab_room']) ?></span></td>
                                    <td><?= date('h:i A', strtotime($row['checkin_time'])) ?></td>
                                    <td><?= e($row['duration'] ?? '--:--:--') ?></td>
                                    <td><?= $row['checkout_time'] ? date('h:i A', strtotime($row['checkout_time'])) : '--:--' ?></td>
                                    <td>
                                        <span class="status-pill <?= strtolower($row['status']) ?>">
                                            <?= ucfirst(e($row['status'])) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($page === 'announcements'): ?>
            <!-- ANNOUNCEMENTS VIEW -->
            <header class="content-header">
                <div>
                    <h1>Broadcast Management</h1>
                    <p>Send updates directly to student dashboards.</p>
                </div>
            </header>

            <div class="admin-card" style="margin-bottom:2rem;">
                <div class="card-head"><h2>Create Announcement</h2></div>
                <form class="simple-stack" method="POST">
                    <textarea name="announcement" placeholder="What's the update for today?" required></textarea>
                    <button type="submit" class="broad-btn">Broadcast Now</button>
                </form>
            </div>

            <div class="admin-card">
                <div class="card-head"><h2>Recent Posts</h2></div>
                <div class="ann-list">
                    <?php if(empty($annData)): ?>
                        <p style="padding:2rem; text-align:center;">No history found.</p>
                    <?php else: foreach($annData as $ann): ?>
                        <div class="ann-item">
                            <span class="ann-date"><?= date('M d, Y h:i A', strtotime($ann['created_at'])) ?></span>
                            <p><?= nl2br(e($ann['message'] ?? $ann['content'] ?? '')) ?></p>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>
        <?php elseif ($page === 'leaderboard'): ?>
            <!-- LEADERBOARD VIEW -->
            <header class="content-header">
                <div>
                    <h1>Top Performers</h1>
                    <p>Student leaderboard based on sit-in activity and engagement.</p>
                </div>
            </header>

            <div class="admin-card">
                <div class="card-head">
                    <h2>Sit-in Leaderboard</h2>
                    <span class="badg gold-badg"><i class="fas fa-crown"></i> Top 20</span>
                </div>
                <div class="table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th width="80px">Rank</th>
                                <th>Student</th>
                                <th>Course</th>
                                <th>Sessions Used</th>
                                <th>Engagement Score</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $rank = 0;
                            foreach ($leaderboardData as $l): 
                                $rank++;
                            ?>
                            <tr>
                                <td>
                                    <div class="rank-badge rank-<?= $rank <= 3 ? $rank : 'default' ?>">
                                        <?= $rank ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="std-info">
                                        <img src="<?= e($l['profile_image'] ? $l['profile_image'] : 'images/ccslogo.png') ?>" alt="">
                                        <strong><?= e($l['firstName'] . ' ' . $l['lastName']) ?></strong>
                                    </div>
                                </td>
                                <td><?= e($l['course']) ?></td>
                                <td><?= 30 - (int)$l['remaining_sessions'] ?> / 30</td>
                                <td class="score-cell"><?= e($l['total_score']) ?> pts</td>
                            </tr>
                            <?php endforeach; if(empty($leaderboardData)): ?>
                                <tr><td colspan="5" style="text-align:center;">No students registered yet.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($page === 'feedback'): ?>
            <!-- FEEDBACK INBOX VIEW -->
            <header class="content-header">
                <div>
                    <h1>Feedback Inbox</h1>
                    <p>Review student concerns and feedback messages.</p>
                </div>
            </header>

            <div class="feedback-inbox-wrapper">
                <!-- Left Card: Inbox List -->
                <div class="inbox-list-card">
                    <div class="inbox-header">
                        <h2>Recent Feedback</h2>
                        <span class="badg"><?= count($feedbackData) ?> Total</span>
                    </div>
                    <div class="fb-scroll-area">
                        <?php if (empty($feedbackData)): ?>
                            <div style="padding: 20px; text-align: center; color: var(--text-muted);">
                                No feedback received yet.
                            </div>
                        <?php else: foreach ($feedbackData as $fb): ?>
                            <div class="fb-item-mini <?= isset($_GET['fb_id']) && $_GET['fb_id'] == $fb['id'] ? 'active' : '' ?> <?= $fb['status'] === 'unhandled' ? 'unhandled' : '' ?>" 
                                 onclick="window.location.href='admin_dashboard.php?page=feedback&fb_id=<?= $fb['id'] ?>'">
                                <div class="fb-mini-top">
                                    <span class="fb-mini-name"><?= e($fb['student_name']) ?></span>
                                    <span class="fb-mini-date"><?= date('M d', strtotime($fb['created_at'])) ?></span>
                                </div>
                                <div class="fb-mini-subject"><?= e($fb['subject']) ?></div>
                            </div>
                        <?php endforeach; endif; ?>
                    </div>
                </div>

                <!-- Right Card: Detail/Review View -->
                <div class="inbox-detail-card">
                    <?php 
                    $selectedFb = null;
                    if (isset($_GET['fb_id'])) {
                        foreach ($feedbackData as $fb) {
                            if ($fb['id'] == $_GET['fb_id']) { $selectedFb = $fb; break; }
                        }
                    }
                    ?>
                    
                    <?php if ($selectedFb): ?>
                        <div class="fb-detail-content">
                            <div class="fb-detail-header">
                                <h2><?= e($selectedFb['subject']) ?></h2>
                                <div class="fb-meta-info">
                                    <span><i class="fas fa-user"></i> From: <?= e($selectedFb['student_name']) ?> (<?= e($selectedFb['idNumber']) ?>)</span>
                                    <span><i class="fas fa-calendar-alt"></i> Date: <?= date('F d, Y h:i A', strtotime($selectedFb['created_at'])) ?></span>
                                </div>
                            </div>
                            
                            <div class="fb-message-body">
                                <?= nl2br(e($selectedFb['message'])) ?>
                            </div>

                            <form action="admin_dashboard.php?page=feedback&fb_id=<?= $selectedFb['id'] ?>" method="POST" class="admin-review-section">
                                <input type="hidden" name="feedback_id" value="<?= $selectedFb['id'] ?>">
                                <h3>Internal Review Notes</h3>
                                <textarea name="admin_notes" class="notes-area" placeholder="Write your internal notes here..."><?= e($selectedFb['admin_notes'] ?? '') ?></textarea>
                                
                                <label class="handled-checkbox-wrapper">
                                    <input type="checkbox" name="handled" <?= $selectedFb['status'] === 'handled' ? 'checked' : '' ?>>
                                    <span>Mark as Handled / Resolved</span>
                                </label>
                                
                                <button type="submit" name="review_feedback" class="save-review-btn">
                                    <i class="fas fa-save"></i> Save Review Changes
                                </button>
                            </form>
                        </div>
                    <?php else: ?>
                        <div class="detail-view-empty">
                            <i class="fas fa-envelope-open"></i>
                            <p>Select a feedback message from the list to preview details and add notes.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>

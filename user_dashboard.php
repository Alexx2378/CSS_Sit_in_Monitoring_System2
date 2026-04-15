<?php
session_start();

if (!isset($_SESSION["idNumber"])) {
  header("Location: login.php");
    exit;
}

if (isset($_SESSION["role"]) && $_SESSION["role"] === "admin") {
  header("Location: admin_dashboard.php");
  exit;
}

require_once __DIR__ . "/includes/db_connect.php";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function userValue(array $user, array $keys, string $fallback = ""): string {
  foreach ($keys as $key) {
    if (isset($user[$key]) && trim((string)$user[$key]) !== "") {
      return trim((string)$user[$key]);
    }
  }

  return $fallback;
}

function ensureDashboardTables(mysqli $conn): void {
  $conn->query("CREATE TABLE IF NOT EXISTS feedbacks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    idNumber VARCHAR(50) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

  $conn->query("CREATE TABLE IF NOT EXISTS notifications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    idNumber VARCHAR(50) NOT NULL,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

  $conn->query("CREATE TABLE IF NOT EXISTS user_history (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    idNumber VARCHAR(50) NOT NULL,
    activity VARCHAR(255) NOT NULL,
    details TEXT,
    activity_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    status VARCHAR(50) DEFAULT 'Completed'
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

  $conn->query("CREATE TABLE IF NOT EXISTS reservations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    idNumber VARCHAR(50) NOT NULL,
    student_name VARCHAR(255) NOT NULL,
    purpose VARCHAR(255) NOT NULL,
    lab_room VARCHAR(50) NOT NULL,
    reservation_date DATE NOT NULL,
    time_in TIME NOT NULL,
    remaining_sessions INT DEFAULT 30,
    status VARCHAR(50) DEFAULT 'Pending',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

  $conn->query("CREATE TABLE IF NOT EXISTS feedback (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    idNumber VARCHAR(50) NOT NULL,
    student_name VARCHAR(255) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    status VARCHAR(50) DEFAULT 'unhandled',
    admin_notes TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

  $colCheck = $conn->query("SHOW COLUMNS FROM users LIKE 'profile_image'");
  if ($colCheck instanceof mysqli_result && $colCheck->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN profile_image VARCHAR(255) NULL");
  }

}

function addNotification(mysqli $conn, string $idNumber, string $title, string $message): void {
  try {
    $stmt = $conn->prepare("INSERT INTO notifications (idNumber, title, message) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $idNumber, $title, $message);
    $stmt->execute();
    $stmt->close();
  } catch (Throwable $e) {
    // Do not block page actions if notification insert fails.
  }
}

ensureDashboardTables($conn);

$successMessage = "";
$errorMessage = "";
$warningMessage = "";
$allowedPages = ["home-page", "edit-profile-page", "notification-page", "history-page", "reservation-page", "feedback-page"];
$activePage = $_GET['page'] ?? "home-page";

if (!in_array($activePage, $allowedPages)) $activePage = "home-page";

// Handle Feedback Submit
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["submit_feedback"])) {
    $activePage = "feedback-page";
    $sub = trim($_POST["subject"] ?? "");
    $msg = trim($_POST["message"] ?? "");
    if ($sub !== "" && $msg !== "") {
        $stmt = $conn->prepare("INSERT INTO feedback (idNumber, student_name, subject, message) VALUES (?, ?, ?, ?)");
        $sName = ($user["firstName"] ?? "Student") . " " . ($user["lastName"] ?? "");
        $stmt->bind_param("ssss", $_SESSION["idNumber"], $sName, $sub, $msg);
        if ($stmt->execute()) {
            $successMessage = "Feedback submitted successfully!";
        }
        $stmt->close();
    }
}

// Load current user by idNumber from session
$stmt = $conn->prepare("SELECT idNumber, firstName, lastName, middleName, course, courseLevel, email, address, profile_image FROM users WHERE idNumber = ? LIMIT 1");
$stmt->bind_param("s", $_SESSION["idNumber"]);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    session_destroy();
  header("Location: login.html");
    exit;
}

// Handle Edit Profile submit
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_profile"])) {
  $activePage = "edit-profile-page";
  $idNumber    = trim($_POST["idNumber"] ?? "");
  $firstName   = trim($_POST["firstName"] ?? "");
  $lastName    = trim($_POST["lastName"] ?? "");
  $middleName  = trim($_POST["middleName"] ?? "");
  $course      = trim($_POST["course"] ?? "");
  $courseLevel = trim($_POST["courseLevel"] ?? "");
  $email       = trim($_POST["email"] ?? "");
  $address     = trim($_POST["address"] ?? "");
  $profileImage = $user["profile_image"] ?? null;
  $uploadWarning = "";

  if (
    $idNumber === "" || $firstName === "" || $lastName === "" ||
    $course === "" || $courseLevel === "" || $email === ""
  ) {
    $errorMessage = "Please fill in all required fields.";
  } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errorMessage = "Invalid email address.";
  } else {
    try {
      $currentIdNumber = $_SESSION["idNumber"];

      $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . "uploads" . DIRECTORY_SEPARATOR . "profile";
      if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
        $uploadWarning = "Profile details were saved, but image folder is not writable.";
      }

      // File upload path.
      if ($uploadWarning === "" && isset($_FILES["profile_image"]) && (int)$_FILES["profile_image"]["error"] === UPLOAD_ERR_OK && !empty($_FILES["profile_image"]["tmp_name"])) {
        $tmpPath = (string)$_FILES["profile_image"]["tmp_name"];
        $rawBytes = @file_get_contents($tmpPath);
        $imageInfo = $rawBytes !== false ? @getimagesizefromstring($rawBytes) : false;

        if ($imageInfo !== false && $rawBytes !== false) {
          $mime = (string)($imageInfo["mime"] ?? "");
          $mimeMap = [
            "image/jpeg" => "jpg",
            "image/png" => "png",
            "image/webp" => "webp",
            "image/gif" => "gif",
          ];

          if (isset($mimeMap[$mime])) {
            $extension = $mimeMap[$mime];
            $safeName = preg_replace('/[^A-Za-z0-9_-]/', '', $idNumber);
            $fileName = $safeName . "_" . time() . "." . $extension;
            $targetAbs = $uploadDir . DIRECTORY_SEPARATOR . $fileName;
            $targetRel = "uploads/profile/" . $fileName;

            $saved = @file_put_contents($targetAbs, $rawBytes) !== false;

            if ($saved) {
              $profileImage = $targetRel;
            } else {
              $uploadWarning = "Profile details were saved, but the image could not be written to disk.";
            }
          } else {
            $uploadWarning = "Profile details were saved, but image type is not supported.";
          }
        } else {
          $uploadWarning = "Profile details were saved, but the selected file is not a valid image.";
        }
      }

      // Camera snapshot fallback path.
      $cameraImageData = trim($_POST["camera_image_data"] ?? "");
      if ($uploadWarning === "" && $cameraImageData !== "" && str_starts_with($cameraImageData, "data:image/")) {
        if (preg_match('/^data:image\/(png|jpeg|jpg|webp|gif);base64,(.+)$/', $cameraImageData, $matches)) {
          $ext = strtolower($matches[1]) === "jpeg" ? "jpg" : strtolower($matches[1]);
          $raw = base64_decode(str_replace(' ', '+', $matches[2]), true);

          if ($raw !== false) {
            $safeName = preg_replace('/[^A-Za-z0-9_-]/', '', $idNumber);
            $fileName = $safeName . "_" . time() . "." . $ext;
            $targetAbs = $uploadDir . DIRECTORY_SEPARATOR . $fileName;
            $targetRel = "uploads/profile/" . $fileName;
            if (@file_put_contents($targetAbs, $raw) !== false) {
              $profileImage = $targetRel;
            } else {
              $uploadWarning = "Profile details were saved, but the camera image could not be written to disk.";
            }
          }
        }
      }

      if ($uploadWarning === "" && isset($_FILES["profile_image"]) && (int)$_FILES["profile_image"]["error"] !== UPLOAD_ERR_NO_FILE && (int)$_FILES["profile_image"]["error"] !== UPLOAD_ERR_OK) {
        $uploadWarning = "Profile details were saved, but image upload failed.";
      }

      // Unlimited edits: if new ID/email conflicts, keep current ID/email and still save everything else.
      $identityConflict = false;
      $identityCheck = $conn->prepare("SELECT idNumber FROM users WHERE (idNumber = ? OR email = ?) AND idNumber <> ? LIMIT 1");
      $identityCheck->bind_param("sss", $idNumber, $email, $currentIdNumber);
      $identityCheck->execute();
      $identityConflict = (bool)$identityCheck->get_result()->fetch_assoc();
      $identityCheck->close();

      $identityWarning = "";

      if ($identityConflict) {
        $update = $conn->prepare("\n                    UPDATE users\n                    SET firstName = ?, lastName = ?, middleName = ?,\n                        course = ?, courseLevel = ?, address = ?,\n                        profile_image = ?\n                    WHERE idNumber = ?\n                ");
        $update->bind_param(
          "ssssssss",
          $firstName,
          $lastName,
          $middleName,
          $course,
          $courseLevel,
          $address,
          $profileImage,
          $currentIdNumber
        );
        $update->execute();
        $update->close();

        $identityWarning = "ID Number and Email remained unchanged because they already exist.";
      } else {
        try {
          $update = $conn->prepare("\n                    UPDATE users\n                    SET idNumber = ?, firstName = ?, lastName = ?, middleName = ?,\n                        course = ?, courseLevel = ?, email = ?, address = ?,\n                        profile_image = ?\n                    WHERE idNumber = ?\n                ");
          $update->bind_param(
            "ssssssssss",
            $idNumber,
            $firstName,
            $lastName,
            $middleName,
            $course,
            $courseLevel,
            $email,
            $address,
            $profileImage,
            $currentIdNumber
          );
          $update->execute();
          $update->close();
        } catch (mysqli_sql_exception $ex) {
          // Race-safe fallback for duplicate key: keep current identity but save all other fields.
          if ((int)$ex->getCode() === 1062) {
            $identityConflict = true;
            $identityWarning = "ID Number and Email remained unchanged because they already exist.";

            $fallback = $conn->prepare("\n                        UPDATE users\n                        SET firstName = ?, lastName = ?, middleName = ?,\n                            course = ?, courseLevel = ?, address = ?,\n                            profile_image = ?\n                        WHERE idNumber = ?\n                    ");
            $fallback->bind_param(
              "ssssssss",
              $firstName,
              $lastName,
              $middleName,
              $course,
              $courseLevel,
              $address,
              $profileImage,
              $currentIdNumber
            );
            $fallback->execute();
            $fallback->close();
          } else {
            throw $ex;
          }
        }
      }

      if ($identityWarning !== "") {
        $uploadWarning = trim($uploadWarning . " " . $identityWarning);
      }

      if (!$identityConflict) {
        $_SESSION["idNumber"] = $idNumber;
        $_SESSION["email"] = $email;
      }
      $_SESSION["firstName"] = $firstName;
      $_SESSION["lastName"] = $lastName;

      // Post-save refresh and notifications are non-critical; failures here should not mark update as failed.
      try {
        $reload = $conn->prepare("SELECT idNumber, firstName, lastName, middleName, course, courseLevel, email, address, profile_image FROM users WHERE idNumber = ? LIMIT 1");
        if ($reload !== false) {
          $reload->bind_param("s", $_SESSION["idNumber"]);
          $reload->execute();
          $freshUser = $reload->get_result()->fetch_assoc();
          if (is_array($freshUser)) {
            $user = $freshUser;
          }
          $reload->close();
        }
      } catch (Throwable $ignore) {
      }

      addNotification($conn, $_SESSION["idNumber"], "Profile Updated", "Your profile information was updated successfully.");

      $redirectUrl = "dashboard.php?result=profile_success";
      if ($uploadWarning !== "") {
        addNotification($conn, $_SESSION["idNumber"], "Profile Image Notice", $uploadWarning);
      }

      header("Location: " . $redirectUrl);
      exit;
    } catch (mysqli_sql_exception $ex) {
      addNotification($conn, $_SESSION["idNumber"], "Profile Update Failed", "profile update is unsuccessful");
      header("Location: user_dashboard.php");
      exit;
    } catch (Throwable $ex) {
      header("Location: user_dashboard.php");
      exit;
    }
  }
}

      if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["book_reservation"])) {
        $reserveId = trim((string)($_SESSION["idNumber"] ?? ""));
        $reserveName = trim(
          userValue($user, ["firstName"], "") . " " .
          userValue($user, ["middleName"], "") . " " .
          userValue($user, ["lastName"], "")
        );
        $reservePurpose = trim($_POST["reserve_purpose"] ?? "");
        $reserveLab = trim($_POST["reserve_lab"] ?? "");
        $reserveTime = trim($_POST["reserve_time"] ?? "");
        $reserveDate = trim($_POST["reserve_date"] ?? "");
        $reserveSessions = (int)($_POST["reserve_sessions"] ?? 30);

        if ($reserveName === "" || $reservePurpose === "" || $reserveLab === "" || $reserveTime === "" || $reserveDate === "") {
          $errorMessage = "Please complete all reservation fields.";
          $activePage = "reservation-page";
        } else {
          try {
            $book = $conn->prepare("INSERT INTO reservations (idNumber, student_name, purpose, lab_room, reservation_date, time_in, remaining_sessions, status)
              VALUES (?, ?, ?, ?, ?, ?, ?, 'Pending')");
            $book->bind_param("ssssssi", $reserveId, $reserveName, $reservePurpose, $reserveLab, $reserveDate, $reserveTime, $reserveSessions);
            $book->execute();
            $book->close();

            $activity = $conn->prepare("INSERT INTO user_history (idNumber, activity, details, status) VALUES (?, 'Reservation Submitted', ?, 'Pending')");
            $details = "Purpose: {$reservePurpose}, Lab: {$reserveLab}, Date: {$reserveDate} {$reserveTime}";
            $activity->bind_param("ss", $reserveId, $details);
            $activity->execute();
            $activity->close();

            $notify = $conn->prepare("INSERT INTO notifications (idNumber, title, message) VALUES (?, 'Reservation Submitted', ?)");
            $notifyMsg = "Your reservation for {$reserveDate} at {$reserveTime} is now pending review.";
            $notify->bind_param("ss", $reserveId, $notifyMsg);
            $notify->execute();
            $notify->close();

            header("Location: user_dashboard.php?page=reservation-page&success=reservation_submitted");
            exit;
          } catch (mysqli_sql_exception $ex) {
            $errorMessage = "Unable to submit reservation right now. Please try again.";
            $activePage = "reservation-page";
          }
        }
      }

      if ($_SERVER["REQUEST_METHOD"] !== "POST" && isset($_GET["result"])) {
        if ($_GET["result"] === "profile_success") {
          $successMessage = "profile edited successfully";
        }
      }

      if ($_SERVER["REQUEST_METHOD"] !== "POST" && isset($_GET["success"])) {
        if ($_GET["success"] === "reservation_submitted") {
          $successMessage = "Reservation submitted successfully.";
        }
        if ($_GET["success"] === "feedback_submitted") {
          $successMessage = "Feedback submitted successfully!";
        }
      }

      // Handle Feedback submit
      if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["submit_feedback"])) {
        $fbSubject = trim($_POST["subject"] ?? "");
        $fbMessage = trim($_POST["message"] ?? "");
        $fbId = $_SESSION["idNumber"];

        if ($fbSubject === "" || $fbMessage === "") {
          $errorMessage = "Please complete all feedback fields.";
          $activePage = "feedback-page";
        } else {
          try {
            $fbstmt = $conn->prepare("INSERT INTO feedbacks (idNumber, subject, message) VALUES (?, ?, ?)");
            $fbstmt->bind_param("sss", $fbId, $fbSubject, $fbMessage);
            $fbstmt->execute();
            $fbstmt->close();
            header("Location: user_dashboard.php?page=feedback-page&success=feedback_submitted");
            exit;
          } catch (Throwable $e) {
            $errorMessage = "Unable to submit feedback.";
            $activePage = "feedback-page";
          }
        }
      }

      $notifications = [];
      $noteStmt = $conn->prepare("SELECT title, message, created_at FROM notifications WHERE idNumber = ? ORDER BY created_at DESC LIMIT 10");
      $noteStmt->bind_param("s", $_SESSION["idNumber"]);
      $noteStmt->execute();
      $noteResult = $noteStmt->get_result();
      while ($row = $noteResult->fetch_assoc()) {
        $notifications[] = $row;
      }
      $noteStmt->close();

$studentId = userValue($user, ["idNumber"], (string)($_SESSION["idNumber"] ?? ""));
$studentFirstName = userValue($user, ["firstName", "firstname"], (string)($_SESSION["firstName"] ?? ""));
$studentLastName = userValue($user, ["lastName", "lastname"], (string)($_SESSION["lastName"] ?? ""));
$studentMiddleName = userValue($user, ["middleName", "middlename"]);
$studentCourse = userValue($user, ["course", "program"]);
$studentYearLevel = userValue($user, ["courseLevel", "yearLevel", "year"]);
$studentEmail = userValue($user, ["email"], (string)($_SESSION["email"] ?? ""));
$studentAddress = userValue($user, ["address"]);

$fullName = trim($studentFirstName . " " . $studentMiddleName . " " . $studentLastName);
if ($fullName === "") {
    $fullName = "Student";
}

// Fetch combined activity history (Reservations + Lab Sit-ins)
$historyRows = [];

// 1. Get Reservations
$resStmt = $conn->prepare("SELECT idNumber, student_name, purpose, lab_room, time_in as login, '-' as logout, reservation_date as date, status 
    FROM reservations 
    WHERE idNumber = ? 
    ORDER BY reservation_date DESC, time_in DESC LIMIT 50");
$resStmt->bind_param("s", $_SESSION["idNumber"]);
$resStmt->execute();
$resResult = $resStmt->get_result();
while ($row = $resResult->fetch_assoc()) {
    $row['type'] = 'Reservation';
    $historyRows[] = $row;
}
$resStmt->close();

// 2. Get Lab Sit-in Records
$sitStmt = $conn->prepare("SELECT idNumber, student_name, purpose, lab_room, checkin_time as login, checkout_time as logout, DATE(checkin_time) as date, status 
    FROM sitin_records 
    WHERE idNumber = ? 
    ORDER BY checkin_time DESC LIMIT 50");
$sitStmt->bind_param("s", $_SESSION["idNumber"]);
$sitStmt->execute();
$sitResult = $sitStmt->get_result();
while ($row = $sitResult->fetch_assoc()) {
    $row['type'] = 'Sit-in';
    $historyRows[] = $row;
}
$sitStmt->close();

// Sort combined history by date decending
usort($historyRows, function($a, $b) {
    return strtotime($b['date'] . ' ' . ($a['login'] ?? '00:00')) - strtotime($a['date'] . ' ' . ($b['login'] ?? '00:00'));
});

$profileImageSrc = "profile_image.php?id=" . rawurlencode($studentId) . "&v=" . (string)time();

// Fetch latest announcements
$latestAnnouncements = [];
$showAnnouncementToast = false;
$latestAnnTitle = "";

try {
  $annResult = $conn->query("SELECT id, title, message, created_at FROM announcements ORDER BY created_at DESC LIMIT 5");
  if ($annResult instanceof mysqli_result) {
    while ($row = $annResult->fetch_assoc()) {
      $latestAnnouncements[] = $row;
    }
  }

  // Toast notification logic: trigger if most recent announcement ID is new for this user
  if (!empty($latestAnnouncements)) {
      $mostRecentId = (string)$latestAnnouncements[0]['id'];
      $cookieName = "last_ann_id_" . preg_replace('/[^A-Za-z0-9]/', '', (string)$_SESSION["idNumber"]);
      if (!isset($_COOKIE[$cookieName]) || $_COOKIE[$cookieName] !== $mostRecentId) {
          $showAnnouncementToast = true;
          $latestAnnTitle = $latestAnnouncements[0]['title'];
          // Set cookie to remember this ID for 30 days
          setcookie($cookieName, $mostRecentId, time() + (86400 * 30), "/");
      }
  }
} catch (Throwable $e) { /* Table missing or other db error */ }
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Student Dashboard</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Space+Grotesk:wght@500;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="user_dashboard.css" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    #dashboard-message-modal {
      position: fixed;
      inset: 0;
      background: rgba(15, 18, 35, 0.55);
      display: none;
      align-items: center;
      justify-content: center;
      z-index: 1200;
      padding: 20px;
    }

    #dashboard-message-modal.show {
      display: flex;
    }

    #dashboard-message-modal .message-box {
      width: min(420px, 100%);
      background: #fff;
      border: 1px solid rgba(18, 28, 58, 0.12);
      border-radius: 16px;
      box-shadow: 0 20px 50px rgba(10, 15, 35, 0.24);
      padding: 22px;
      text-align: center;
    }
  </style>
</head>
<body data-page="<?php echo e($activePage); ?>">
  <div class="bg-shape shape-one" aria-hidden="true"></div>
  <div class="bg-shape shape-two" aria-hidden="true"></div>

  <div id="dashboard-message-modal" class="message-modal" aria-hidden="true">
    <div class="message-box" role="alertdialog" aria-live="polite" aria-modal="true">
      <h3 id="dashboard-message-title">Message</h3>
      <p id="dashboard-message-text"></p>
      <button type="button" id="dashboard-message-close" class="message-close-btn">OK</button>
    </div>
  </div>

  <header class="topbar">
    <div class="brand-wrap">
      <p class="brand-eyebrow">University of Cebu</p>
      <div class="logo">Student Dashboard</div>
    </div>

    <nav class="nav-links" aria-label="Dashboard Navigation">
      <a href="#" id="home-link" class="<?php echo $activePage === 'home-page' ? 'active-nav' : ''; ?>"><i class="fa-solid fa-house"></i> Home</a>
      <a href="#" id="notification-link"><i class="fa-solid fa-bell"></i> Notifications</a>
      <a href="#" id="edit-profile-link"><i class="fa-solid fa-user-pen"></i> Edit Profile</a>
      <a href="#" id="history-link"><i class="fa-solid fa-clock-rotate-left"></i> History</a>
      <a href="#" id="reservation-link"><i class="fa-solid fa-calendar-check"></i> Reservation</a>
      <a href="#" id="feedback-link" class="<?php echo $activePage === 'feedback-page' ? 'active-nav' : ''; ?>"><i class="fa-solid fa-comment-dots"></i> Feedback</a>
      <a href="#" id="feedback-link"><i class="fa-solid fa-comment-dots"></i> Feedback</a>
      <a href="auth_api.php?action=logout" class="logout-btn">
        <i class="fa-solid fa-arrow-right-from-bracket"></i> Log out
      </a>
    </nav>
  </header>

  <main class="main-content">
    <?php
      $modalType = "";
      $modalText = "";
      if ($errorMessage !== "") {
        $modalType = "error";
        $modalText = $errorMessage;
      } elseif ($warningMessage !== "") {
        $modalType = "warning";
        $modalText = $warningMessage;
      } elseif ($successMessage !== "") {
        $modalType = "success";
        $modalText = $successMessage;
      }
    ?>

    <section id="home-page" class="page <?php echo $activePage === 'home-page' ? 'active-page' : ''; ?>" aria-label="Home Page">
      <div class="home-shell">
        <section class="home-hero" aria-label="Welcome Section">
          <div class="hero-copy">
            <p class="hero-kicker">STUDENT PORTAL</p>
            <h1>Welcome back, <?php echo e($studentFirstName !== "" ? $studentFirstName : "Student"); ?></h1>
            <p class="hero-subtitle">Track announcements, laboratory rules, and your latest activity in one clean dashboard.</p>

            <div class="hero-actions">
              <a href="#" id="hero-reservation-link" class="hero-btn hero-btn-primary">
                <i class="fa-solid fa-calendar-check"></i>
                New Reservation
              </a>
              <a href="#" id="hero-edit-link" class="hero-btn hero-btn-outline">
                <i class="fa-solid fa-user-pen"></i>
                Edit Profile
              </a>
            </div>
          </div>

          <aside class="hero-image-wrapper" aria-label="Greeting Illustration">
            <img src="images/greeting.png" alt="Greeting" class="hero-greeting-image">
          </aside>
        </section>

        <div class="quick-stats">
          <article class="stat-card">
            <div class="stat-top">
              <span class="stat-label">Remaining Sessions</span>
              <i class="fa-regular fa-hourglass-half"></i>
            </div>
            <h3>30</h3>
            <p class="stat-sub">Available this term</p>
          </article>
          <article class="stat-card">
            <div class="stat-top">
              <span class="stat-label">Current Year</span>
              <i class="fa-solid fa-layer-group"></i>
            </div>
            <h3><?php echo e($studentYearLevel !== "" ? $studentYearLevel : "N/A"); ?></h3>
            <p class="stat-sub">Academic standing</p>
          </article>
          <article class="stat-card">
            <div class="stat-top">
              <span class="stat-label">Program</span>
              <i class="fa-solid fa-graduation-cap"></i>
            </div>
            <h3><?php echo e($studentCourse !== "" ? $studentCourse : "N/A"); ?></h3>
            <p class="stat-sub">Registered program</p>
          </article>
          <article class="stat-card">
            <div class="stat-top">
              <span class="stat-label">Notifications</span>
              <i class="fa-solid fa-bell"></i>
            </div>
            <h3><?php echo e((string)count($notifications)); ?></h3>
            <p class="stat-sub">Recent updates</p>
          </article>
        </div>

        <div class="home-grid">
          <section class="card student-card">
            <div class="card-header">
              <i class="fa-solid fa-user-graduate"></i>
              <span>Student Information</span>
            </div>

            <div class="profile-section">
              <img src="<?php echo e($profileImageSrc); ?>" alt="Student Profile" class="profile-img" id="home-student-profile-img">
              <h3><?php echo e($fullName); ?></h3>
              <p class="student-role"><?php echo e($studentCourse); ?></p>
            </div>

            <div class="info-list">
              <div class="info-item">
                <i class="fa-solid fa-id-card"></i>
                <span><strong>ID Number:</strong> <?php echo e($studentId); ?></span>
              </div>
              <div class="info-item">
                <i class="fa-solid fa-book"></i>
                <span><strong>Course:</strong> <?php echo e($studentCourse); ?></span>
              </div>
              <div class="info-item">
                <i class="fa-solid fa-layer-group"></i>
                <span><strong>Year:</strong> <?php echo e($studentYearLevel); ?></span>
              </div>
              <div class="info-item">
                <i class="fa-solid fa-envelope"></i>
                <span><strong>Email:</strong> <?php echo e($studentEmail); ?></span>
              </div>
              <div class="info-item">
                <i class="fa-solid fa-location-dot"></i>
                <span><strong>Address:</strong> <?php echo e($studentAddress); ?></span>
              </div>
            </div>
          </section>

          <div class="home-main-stack">
            <section class="card announcement-card">
              <div class="card-header">
                <i class="fa-solid fa-bullhorn"></i>
                <span>Latest Announcements</span>
              </div>

              <div class="announcement-list">
                <?php if (empty($latestAnnouncements)): ?>
                  <article class="announcement-item">
                    <h4>CCS Admin • <?php echo date("Y-M-d"); ?></h4>
                    <p>Stay updated with campus activities, laboratory schedules, and department notices posted weekly.</p>
                  </article>
                <?php else: ?>
                  <?php foreach ($latestAnnouncements as $ann): ?>
                    <article class="announcement-item" style="border-bottom: 1px solid var(--border); padding-bottom: 15px; margin-bottom: 15px;">
                      <h4 style="color: var(--purple); margin-bottom: 5px;">
                        <?php echo htmlspecialchars($ann["title"]); ?> 
                        <span style="font-size: 0.75rem; color: var(--text-muted); font-weight: 400; margin-left: 10px;">
                          • <?php echo date("Y-M-d", strtotime($ann["created_at"])); ?>
                        </span>
                      </h4>
                      <p style="font-size: 0.9rem; line-height: 1.5; color: #4a3f5a;">
                        <?php echo nl2br(htmlspecialchars($ann["message"])); ?>
                      </p>
                    </article>
                  <?php endforeach; ?>
                <?php endif; ?>
              </div>
            </section>

            <section class="card rules-card">
              <div class="card-header">
                <i class="fa-solid fa-scale-balanced"></i>
                <span>Laboratory Rules and Regulation</span>
              </div>

              <div class="rules-content">
                <h2>University of Cebu</h2>
                <h3>College of Information and Computer Studies</h3>
                <h4>Laboratory Guidelines</h4>
                <p>To maintain safety, respect, and productivity in the laboratory, observe these rules:</p>
                <ol>
                  <li>Maintain silence, proper decorum, and discipline inside the laboratory.</li>
                  <li>Games and unrelated activities are not allowed during laboratory sessions.</li>
                  <li>Internet use is for academic purposes only, with instructor approval.</li>
                  <li>Observe cleanliness and keep workstations free from clutter or trash.</li>
                  <li>Eating, drinking, and vandalism are strictly prohibited in all labs.</li>
                </ol>
              </div>
            </section>
          </div>
        </div>
      </div>
    </section>

    <section id="edit-profile-page" class="page <?php echo $activePage === 'edit-profile-page' ? 'active-page' : ''; ?>" aria-label="Edit Profile Page">
      <div class="form-page-wrapper edit-profile-wrapper">
        <div class="page-head">
          <p class="hero-kicker">Account Settings</p>
          <h2 class="page-title">Edit Profile</h2>
          <p>Update your personal and academic details in one organized workspace.</p>
        </div>

        <form class="simple-form edit-profile-form" method="POST" autocomplete="off" enctype="multipart/form-data">
          <div class="profile-editor-grid">
            <aside class="profile-media-panel">
              <div class="media-card">
                <h3>Profile Photo</h3>
                <p>Upload an image or take one using your camera.</p>

                <div class="profile-circle-wrap">
                  <img src="<?php echo e($profileImageSrc); ?>" alt="Profile Preview" class="profile-preview" id="profile-preview">
                  <button type="button" id="quick-camera-btn" class="circle-action camera-trigger" title="Take photo">
                    <i class="fa-solid fa-camera"></i>
                  </button>
                  <label for="profile-image" class="circle-action upload-trigger" title="Upload image">
                    <i class="fa-solid fa-image"></i>
                  </label>
                </div>
                <p class="media-hint">Tap the circle photo to upload. Use camera icon to take a picture.</p>

                <input type="file" id="profile-image" name="profile_image" accept="image/*" capture="user" class="hidden-file-input">
                <input type="hidden" id="camera-image-data" name="camera_image_data" value="">

                <div class="camera-block">
                  <video id="camera-preview" class="camera-preview" autoplay playsinline muted></video>
                  <canvas id="camera-canvas" class="camera-canvas"></canvas>

                  <div class="camera-actions">
                      <button type="button" class="ghost-btn" id="start-camera-btn"><i class="fa-solid fa-play"></i> Start</button>
                      <button type="button" class="ghost-btn" id="capture-camera-btn"><i class="fa-solid fa-camera"></i> Capture</button>
                      <button type="button" class="ghost-btn" id="stop-camera-btn"><i class="fa-solid fa-stop"></i> Stop</button>
                  </div>
                </div>
              </div>
            </aside>

            <div class="profile-fields-panel">
              <div class="fields-panel-head">
                <h3>Student Details</h3>
                <p>Keep your profile information accurate and up to date.</p>
              </div>

              <div class="field-groups">
                <section class="field-group">
                  <h4 class="group-title">Academic Information</h4>
                  <div class="group-grid group-grid-2col">
                    <div class="simple-form-row">
                      <label for="student-id">ID Number</label>
                      <input type="text" id="student-id" name="idNumber" value="<?php echo e($studentId); ?>" required>
                    </div>

                    <div class="simple-form-row">
                      <label for="course">Course</label>
                      <select id="course" name="course" required>
                        <option value="Information Technology" <?php echo $studentCourse === "Information Technology" ? "selected" : ""; ?>>Information Technology</option>
                        <option value="Computer Science" <?php echo $studentCourse === "Computer Science" ? "selected" : ""; ?>>Computer Science</option>
                      </select>
                    </div>

                    <div class="simple-form-row">
                      <label for="year-level">Year Level</label>
                      <select id="year-level" name="courseLevel" required>
                        <option value="1" <?php echo in_array((string)$studentYearLevel, ["1", "1st Year"], true) ? "selected" : ""; ?>>1st Year</option>
                        <option value="2" <?php echo in_array((string)$studentYearLevel, ["2", "2nd Year", "Second Year"], true) ? "selected" : ""; ?>>2nd Year</option>
                        <option value="3" <?php echo in_array((string)$studentYearLevel, ["3", "3rd Year"], true) ? "selected" : ""; ?>>3rd Year</option>
                        <option value="4" <?php echo in_array((string)$studentYearLevel, ["4", "4th Year"], true) ? "selected" : ""; ?>>4th Year</option>
                      </select>
                    </div>
                  </div>
                </section>

                <section class="field-group">
                  <h4 class="group-title">Personal Information</h4>
                  <div class="group-grid group-grid-2col">
                    <div class="simple-form-row">
                      <label for="last-name">Last Name</label>
                      <input type="text" id="last-name" name="lastName" value="<?php echo e($studentLastName); ?>" required>
                    </div>

                    <div class="simple-form-row">
                      <label for="first-name">First Name</label>
                      <input type="text" id="first-name" name="firstName" value="<?php echo e($studentFirstName); ?>" required>
                    </div>

                    <div class="simple-form-row">
                      <label for="middle-name">Middle Name</label>
                      <input type="text" id="middle-name" name="middleName" value="<?php echo e($studentMiddleName); ?>">
                    </div>

                    <div class="simple-form-row">
                      <label for="email">Email</label>
                      <input type="email" id="email" name="email" value="<?php echo e($studentEmail); ?>" required>
                    </div>

                    <div class="simple-form-row full-width">
                      <label for="address">Address</label>
                      <input type="text" id="address" name="address" value="<?php echo e($studentAddress); ?>">
                    </div>
                  </div>
                </section>
              </div>
            </div>
          </div>

          <div class="simple-form-actions">
            <button type="submit" name="update_profile" value="1" class="primary-btn">Save Changes</button>
          </div>
        </form>
      </div>
    </section>

    <section id="notification-page" class="page <?php echo $activePage === 'notification-page' ? 'active-page' : ''; ?>" aria-label="Notifications Page">
      <div class="placeholder-page">
        <div class="page-head">
          <h2 class="page-title"><i class="fa-solid fa-bell"></i> Notifications</h2>
          <p>Recent updates from administrators and instructors.</p>
        </div>

        <div class="timeline-list">
          <?php 
          // Merge personal notifications and global announcements
          $allNotifications = [];
          foreach ($notifications as $n) {
              $allNotifications[] = [
                  'title' => $n['title'],
                  'message' => $n['message'],
                  'created_at' => $n['created_at'],
                  'type' => 'alert'
              ];
          }
          foreach ($latestAnnouncements as $a) {
              $allNotifications[] = [
                  'title' => "📢 Announcement: " . $a['title'],
                  'message' => $a['message'],
                  'created_at' => $a['created_at'],
                  'type' => 'broadcast'
              ];
          }
          
          // Sort by date newest first
          usort($allNotifications, function($a, $b) {
              return strtotime($b['created_at']) - strtotime($a['created_at']);
          });

          if (empty($allNotifications)): ?>
            <article class="timeline-item">
              <span class="timeline-date">No Notifications</span>
              <h4>You're all caught up</h4>
              <p>No notifications yet. Reservation, login updates, and announcements will appear here.</p>
            </article>
          <?php else: ?>
            <?php foreach ($allNotifications as $note): ?>
              <article class="timeline-item" style="border-left: 4px solid <?php echo $note['type'] === 'broadcast' ? '#DBB109' : '#2B124C'; ?>;">
                <span class="timeline-date"><?php echo e(date('M d, Y h:i A', strtotime($note['created_at']))); ?></span>
                <h4 style="color: <?php echo $note['type'] === 'broadcast' ? '#92400e' : 'inherit'; ?>;">
                    <?php echo e($note['title']); ?>
                </h4>
                <p><?php echo nl2br(e($note['message'])); ?></p>
              </article>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    </section>

    <section id="history-page" class="page <?php echo $activePage === 'history-page' ? 'active-page' : ''; ?>" aria-label="History Page">
      <div class="placeholder-page">
        <div class="page-head">
          <h2 class="page-title"><i class="fa-solid fa-clock-rotate-left"></i> Activity History</h2>
          <p>Review your latest lab entries and reservation activity.</p>
        </div>

        <div class="history-toolbar">
          <div class="search-box">
            <label for="history-search"><i class="fa-solid fa-magnifying-glass"></i> Search</label>
            <input type="text" id="history-search" placeholder="Search history..." autocomplete="off">
          </div>
        </div>

        <div class="history-table-wrap">
          <table class="history-table">
            <thead>
              <tr>
                <th>ID Number</th>
                <th>Purpose</th>
                <th>Laboratory</th>
                <th>Time In</th>
                <th>Time Out</th>
                <th>Duration</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="history-table-body">
              <?php if (count($historyRows) === 0): ?>
                <tr>
                  <td colspan="7">No history data available yet.</td>
                </tr>
              <?php else: ?>
                <?php foreach ($historyRows as $item): 
                  // Calculate duration for Sit-in types
                  $duration = "---";
                  if (isset($item['login']) && isset($item['logout']) && $item['logout'] !== '-' && $item['logout'] !== null) {
                      $start = new DateTime($item['login']);
                      $end = new DateTime($item['logout']);
                      $interval = $start->diff($end);
                      $parts = [];
                      if ($interval->h > 0) $parts[] = $interval->h . "h";
                      if ($interval->i > 0) $parts[] = $interval->i . "m";
                      if ($interval->s > 0 || empty($parts)) $parts[] = $interval->s . "s";
                      $duration = implode(" ", $parts);
                  }
                ?>
                  <tr data-history-row="1">
                    <td style="font-weight: 700; color: var(--purple);"><?php echo e($item['idNumber']); ?></td>
                    <td><span style="font-style: italic; color: var(--text-muted);"><?php echo e($item['purpose'] ?? $item['sitpurpose'] ?? '-'); ?></span></td>
                    <td><span class="lab-badge" style="background: #f0ebf5; padding: 4px 8px; border-radius: 6px; font-size: 0.8rem; font-weight: 700; border: 1px solid rgba(43,18,76,0.1);"><?php echo e($item['lab_room'] ?? $item['laboratory'] ?? '-'); ?></span></td>
                    <td><i class="far fa-clock" style="color:var(--gold); margin-right: 5px;"></i> <?php echo e($item['login'] !== '-' ? date('h:i A', strtotime((string)$item['login'])) : '-'); ?></td>
                    <td><i class="far fa-clock" style="color:var(--purple-light); margin-right: 5px;"></i> <?php echo e($item['logout'] !== '-' && $item['logout'] !== null ? date('h:i A', strtotime((string)$item['logout'])) : '-'); ?></td>
                    <td style="font-weight: 700; color: var(--purple);"><?php echo $duration; ?></td>
                    <td>
                      <span class="status-pill <?php echo strtolower((string)$item['status']) === 'pending' || strtolower((string)$item['status']) === 'active' ? 'pending' : 'done'; ?>">
                        <?php echo e($item['status']); ?>
                      </span>
                    </td>
                  </tr>
                <?php endforeach; ?>
                <tr id="history-no-results" style="display:none;">
                  <td colspan="7">No matching history records.</td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <section id="feedback-page" class="page <?php echo $activePage === 'feedback-page' ? 'active-page' : ''; ?>" aria-label="Feedback Page">
      <div class="feedback-shell">
        <header class="section-banner">
          <div class="banner-text">
            <h2>Share Your Experience</h2>
            <p>Your feedback helps us improve the laboratory services for everyone.</p>
          </div>
          <i class="fa-solid fa-comments section-icon-floating"></i>
        </header>

        <div class="feedback-grid">
          <!-- Feedback Form -->
          <div class="feedback-form-card">
            <h3 class="card-kicker"><i class="fa-solid fa-pen-nib"></i> Write a Review</h3>
            <form action="user_dashboard.php" method="POST" class="modern-feedback-form">
              <input type="hidden" name="submit_feedback" value="1">
              
              <div class="form-field-group">
                <label for="fb-subject">Subject</label>
                <div class="input-with-icon">
                  <i class="fa-solid fa-tag"></i>
                  <input type="text" id="fb-subject" name="subject" placeholder="e.g., Lab 542 PC Conditions" required>
                </div>
              </div>

              <div class="form-field-group">
                <label for="fb-message">Your Message</label>
                <textarea id="fb-message" name="message" rows="5" placeholder="Tell us about your sit-in experience..." required></textarea>
              </div>

              <button type="submit" class="fb-submit-btn">
                <span>Submit Feedback</span>
                <i class="fa-solid fa-paper-plane"></i>
              </button>
            </form>
          </div>

          <!-- Past Feedbacks -->
          <div class="feedback-history-section">
            <h3 class="card-kicker"><i class="fa-solid fa-clock-rotate-left"></i> My Recent Reviews</h3>
            
            <div class="feedback-cards-container">
              <?php
                $fbId = $_SESSION["idNumber"];
                $fbFetch = $conn->prepare("SELECT subject, message, created_at FROM feedback WHERE idNumber = ? ORDER BY created_at DESC LIMIT 10");
                $fbFetch->bind_param("s", $fbId);
                $fbFetch->execute();
                $fbRes = $fbFetch->get_result();
                
                if ($fbRes->num_rows > 0):
                  while ($fbRow = $fbRes->fetch_assoc()):
              ?>
                <article class="feedback-item-card">
                  <div class="fb-card-header">
                    <span class="fb-date"><i class="fa-regular fa-calendar"></i> <?php echo date("M d, Y", strtotime($fbRow['created_at'])); ?></span>
                  </div>
                  <h4 class="fb-subject"><?php echo e($fbRow['subject']); ?></h4>
                  <p class="fb-message"><?php echo e($fbRow['message']); ?></p>
                </article>
              <?php 
                  endwhile;
                else:
              ?>
                <div class="empty-state-card">
                  <i class="fa-solid fa-comment-slash"></i>
                  <p>You haven't submitted any feedback yet.</p>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
    </section>

    <section id="reservation-page" class="page <?php echo $activePage === 'reservation-page' ? 'active-page' : ''; ?>" aria-label="Reservation Page">
      <div class="form-page-wrapper">
        <div class="page-head">
          <h2 class="page-title"><i class="fa-solid fa-calendar-check"></i> New Reservation</h2>
          <p>Complete your laboratory reservation details.</p>
        </div>

        <form class="simple-form" method="POST" autocomplete="off">
          <div class="simple-form-grid">
            <div class="simple-form-row">
              <label for="reserve-id"><i class="fa-solid fa-id-card"></i> ID Number</label>
              <input type="text" id="reserve-id" name="reserve_id" value="<?php echo e($studentId); ?>" readonly>
            </div>

            <div class="simple-form-row">
              <label for="reserve-name"><i class="fa-solid fa-user"></i> Student Name</label>
              <input type="text" id="reserve-name" name="reserve_name" value="<?php echo e($fullName); ?>" readonly>
            </div>

            <div class="simple-form-row">
              <label for="reserve-purpose"><i class="fa-solid fa-bullseye"></i> Purpose</label>
              <input type="text" id="reserve-purpose" name="reserve_purpose" placeholder="e.g. C Programming" required>
            </div>

            <div class="simple-form-row">
              <label for="reserve-lab"><i class="fa-solid fa-flask"></i> Laboratory</label>
              <input type="text" id="reserve-lab" name="reserve_lab" placeholder="e.g. 524" required>
            </div>

            <div class="simple-form-row">
              <label for="reserve-time"><i class="fa-regular fa-clock"></i> Time In</label>
              <input type="time" id="reserve-time" name="reserve_time" required>
            </div>

            <div class="simple-form-row">
              <label for="reserve-date"><i class="fa-regular fa-calendar"></i> Date</label>
              <input type="date" id="reserve-date" name="reserve_date" required>
            </div>

            <div class="simple-form-row full-width">
              <label for="reserve-sessions"><i class="fa-regular fa-hourglass-half"></i> Remaining Sessions</label>
              <input type="text" id="reserve-sessions" name="reserve_sessions" value="30" readonly>
            </div>
          </div>

          <div class="simple-form-actions action-split">
            <button type="submit" name="book_reservation" value="1" class="primary-btn"><i class="fa-solid fa-paper-plane"></i> Submit Request</button>
            <button type="button" class="ghost-btn"><i class="fa-solid fa-bolt"></i> Reserve Now</button>
          </div>
        </form>
      </div>
    </section>
  </main>

  <script src="script.js"></script>
  <script>
    // Navigation and Page Switching
    (function () {
      const links = {
        'home-link': 'home-page',
        'hero-reservation-link': 'reservation-page',
        'reservation-link': 'reservation-page',
        'feedback-link': 'feedback-page',
        'notification-link': 'notification-page',
        'edit-profile-link': 'edit-profile-page',
        'hero-edit-link': 'edit-profile-page',
        'history-link': 'history-page'
      };

      const pages = document.querySelectorAll('.page');
      const navLinks = document.querySelectorAll('.nav-links a');

      function switchPage(pageId) {
        pages.forEach(p => p.classList.remove('active-page'));
        const targetPage = document.getElementById(pageId);
        if (targetPage) targetPage.classList.add('active-page');

        navLinks.forEach(l => l.classList.remove('active-nav'));
        const targetLink = document.getElementById(pageId.replace('-page', '-link'));
        if (targetLink) targetLink.classList.add('active-nav');

        // Update URL without refresh
        const newUrl = window.location.pathname + '?page=' + pageId;
        window.history.pushState({ page: pageId }, '', newUrl);
      }

      Object.entries(links).forEach(([linkId, pageId]) => {
        const link = document.getElementById(linkId);
        if (link) {
          link.addEventListener('click', (e) => {
            e.preventDefault();
            switchPage(pageId);
          });
        }
      });
    })();

    (function () {
      const type = <?php echo json_encode($modalType, JSON_UNESCAPED_UNICODE); ?>;
      const text = <?php echo json_encode($modalText, JSON_UNESCAPED_UNICODE); ?>;
      if (!type || !text) {
        return;
      }

      const modal = document.getElementById("dashboard-message-modal");
      const title = document.getElementById("dashboard-message-title");
      const body = document.getElementById("dashboard-message-text");
      const closeBtn = document.getElementById("dashboard-message-close");

      if (!modal || !title || !body || !closeBtn) {
        return;
      }

      const titles = {
        error: "Error",
        warning: "Notice",
        success: "Success"
      };

      title.textContent = titles[type] || "Message";
      body.textContent = text;
      modal.classList.add("show");
      modal.setAttribute("aria-hidden", "false");

      closeBtn.addEventListener("click", function () {
        modal.classList.remove("show");
        modal.setAttribute("aria-hidden", "true");
        window.history.replaceState({}, document.title, window.location.pathname);
      });
    })();

    // Simple auto-dismiss announcement toast
    (function initAnnouncementToast() {
      const showToast = <?php echo $showAnnouncementToast ? 'true' : 'false'; ?>;
      const annTitle = <?php echo json_encode($latestAnnTitle); ?>;
      
      if (!showToast || !annTitle) return;

      const toast = document.createElement('div');
      toast.style.cssText = `
        position: fixed;
        bottom: 30px;
        right: 30px;
        background: #2B124C;
        color: white;
        padding: 20px 25px;
        border-radius: 12px;
        box-shadow: 0 10px 30px rgba(0,0,0,0.25);
        z-index: 10000;
        display: flex;
        align-items: center;
        gap: 15px;
        transform: translateY(150%);
        transition: transform 0.5s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        border-left: 5px solid #DBB109;
        font-family: 'Manrope', sans-serif;
      `;

      toast.innerHTML = `
        <i class="fa-solid fa-bullhorn" style="color: #DBB109; font-size: 1.2rem;"></i>
        <div style="flex: 1;">
          <strong style="display: block; font-size: 0.8rem; text-transform: uppercase; color: #DBB109; margin-bottom: 2px;">New Announcement</strong>
          <span style="font-size: 0.95rem; font-weight: 600;">${annTitle}</span>
        </div>
        <button id="close-toast" style="background:none; border:none; color:rgba(255,255,255,0.5); cursor:pointer; padding:5px;"><i class="fa-solid fa-xmark"></i></button>
      `;

      document.body.appendChild(toast);

      // Slide in
      setTimeout(() => {
        toast.style.transform = 'translateY(0)';
      }, 100);

      const dismiss = () => {
        toast.style.transform = 'translateY(150%)';
        setTimeout(() => toast.remove(), 500);
      };

      // Auto-dismiss after 3 seconds
      setTimeout(dismiss, 3000);

      toast.querySelector('#close-toast').addEventListener('click', dismiss);
    })();
  </script>
</body>
</html>
<?php $conn->close(); ?>
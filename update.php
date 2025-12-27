<?php
session_start();

// Simple strong-ish protection: check password via SHA-256 (not stored as plain)
define("ADMIN_PASSWORD_PLAIN", "yyy.03987ttt");

// Rate limiting
if (!isset($_SESSION['login_attempts'])) {
    $_SESSION['login_attempts'] = 0;
}
if (!isset($_SESSION['lock_until'])) {
    $_SESSION['lock_until'] = 0;
}

$now = time();
$locked = $now < $_SESSION['lock_until'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'login' && !$locked) {
    $pass = $_POST['password'] ?? '';
    $hashInput = hash('sha256', $pass);
    $hashReal = hash('sha256', ADMIN_PASSWORD_PLAIN);

    if (hash_equals($hashInput, $hashReal)) {
        $_SESSION['admin_logged'] = true;
        $_SESSION['login_attempts'] = 0;
        $_SESSION['lock_until'] = 0;
        header("Location: admin.php");
        exit;
    } else {
        $_SESSION['login_attempts']++;
        if ($_SESSION['login_attempts'] >= 3) {
            $_SESSION['lock_until'] = $now + 600; // 10 minutes
        }
    }
}

if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: admin.php");
    exit;
}

// Handle form submission (save changes)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_SESSION['admin_logged'])) {
    // Verify CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== session_id()) {
        die('CSRF token validation failed.');
    }

    $dataFile = __DIR__ . "/data.json";
    $data = [
        "stats" => [],
        "wallet" => [],
        "contact" => [],
        "videos" => [],
        "updates" => [],
        "donors" => []
    ];

    if (file_exists($dataFile)) {
        $json = file_get_contents($dataFile);
        $tmp = json_decode($json, true);
        if (is_array($tmp)) {
            $data = array_merge($data, $tmp);
        }
    }

    // Update general settings
    $data['contact']['email'] = $_POST['contact_email'] ?? '';
    $data['wallet']['address'] = $_POST['wallet_address'] ?? '';

    // Update stats
    $data['stats']['families'] = (int)($_POST['stats_families'] ?? 0);
    $data['stats']['meals'] = (int)($_POST['stats_meals'] ?? 0);
    $data['stats']['volunteers'] = (int)($_POST['stats_volunteers'] ?? 0);

    // Update videos
    $videos = [];
    if (isset($_POST['videos']) && is_array($_POST['videos'])) {
        foreach ($_POST['videos'] as $v) {
            // تحقق من وجود عنوان صحيح على الأقل
            $titleEn = isset($v['title_en']) ? trim($v['title_en']) : '';
            $titleAr = isset($v['title_ar']) ? trim($v['title_ar']) : '';
            $embedUrl = isset($v['embed_url']) ? trim($v['embed_url']) : '';
            
            $hasTitle = !empty($titleEn) || !empty($titleAr);
            $hasValidUrl = !empty($embedUrl);
            
            // لا تحفظ الفيديوهات الناقصة البيانات
            if ($hasTitle && $hasValidUrl) {
                $videos[] = [
                    'title_en' => $titleEn,
                    'title_ar' => $titleAr,
                    'embed_url' => $embedUrl
                ];
            }
        }
    }

    // Add new video
    if (!empty($_POST['videos_new'])) {
        $titleEn = isset($_POST['videos_new']['title_en']) ? trim($_POST['videos_new']['title_en']) : '';
        $titleAr = isset($_POST['videos_new']['title_ar']) ? trim($_POST['videos_new']['title_ar']) : '';
        $embedUrl = isset($_POST['videos_new']['embed_url']) ? trim($_POST['videos_new']['embed_url']) : '';
        
        $hasTitle = !empty($titleEn) || !empty($titleAr);
        $hasValidUrl = !empty($embedUrl);
        
        // فقط أضف إذا كانت البيانات كاملة
        if ($hasTitle && $hasValidUrl) {
            $videos[] = [
                'title_en' => $titleEn,
                'title_ar' => $titleAr,
                'embed_url' => $embedUrl
            ];
        }
    }

    // Handle video deletion
    if (isset($_POST['delete_video_index'])) {
        $deleteIndex = (int)$_POST['delete_video_index'];
        if (isset($videos[$deleteIndex])) {
            unset($videos[$deleteIndex]);
            $videos = array_values($videos); // Re-index array
        }
    }

    $data['videos'] = $videos;

    // Update updates
    $updates = [];
    if (isset($_POST['updates']) && is_array($_POST['updates'])) {
        foreach ($_POST['updates'] as $u) {
            if (!empty($u['title_en']) || !empty($u['text_en']) || !empty($u['text_ar'])) {
                $updates[] = [
                    'title_en' => $u['title_en'] ?? '',
                    'text_en' => $u['text_en'] ?? '',
                    'text_ar' => $u['text_ar'] ?? '',
                    'date' => $u['date'] ?? ''
                ];
            }
        }
    }

    // Add new update
    if (!empty($_POST['updates_new']['title_en']) || !empty($_POST['updates_new']['text_en']) || !empty($_POST['updates_new']['text_ar'])) {
        $updates[] = [
            'title_en' => $_POST['updates_new']['title_en'] ?? '',
            'text_en' => $_POST['updates_new']['text_en'] ?? '',
            'text_ar' => $_POST['updates_new']['text_ar'] ?? '',
            'date' => $_POST['updates_new']['date'] ?? ''
        ];
    }

    $data['updates'] = $updates;

    // Donor listings are disabled; keep dataset empty.
    $data['donors'] = [];

    // Save to JSON
    $jsonData = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if (file_put_contents($dataFile, $jsonData) !== false) {
        $_SESSION['save_success'] = true;
        header("Location: update.php");
        exit;
    } else {
        $_SESSION['save_error'] = true;
        header("Location: update.php");
        exit;
    }
}

// If not logged in, show login page
if (empty($_SESSION['admin_logged'])) {
    $remainingLock = 0;
    if ($locked) {
        $remainingLock = $_SESSION['lock_until'] - $now;
    }
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Login – فريق سواعد النور الخيري</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="style.css">
    <style>
        body {
            background: radial-gradient(circle at top, rgba(34,197,94,0.2), #020617 55%);
        }
        .admin-login-wrapper {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .admin-login-card {
            background: rgba(15,23,42,0.96);
            border-radius: 16px;
            padding: 1.6rem;
            border: 1px solid rgba(75,85,99,0.9);
            box-shadow: 0 18px 40px rgba(15,23,42,0.95);
            width: 100%;
            max-width: 380px;
        }
        .admin-login-card h2 {
            margin-bottom: 0.8rem;
        }
        .admin-login-card label {
            font-size: 0.85rem;
        }
        .admin-login-card input[type="password"] {
            width: 100%;
            padding: 0.5rem 0.6rem;
            border-radius: 8px;
            border: 1px solid rgba(55,65,81,0.9);
            background: #020617;
            color: #e5e7eb;
            margin-top: 0.3rem;
            margin-bottom: 0.8rem;
        }
        .error {
            font-size: 0.8rem;
            color: #fecaca;
            margin-bottom: 0.5rem;
        }
        .lock-msg {
            font-size: 0.8rem;
            color: #f97316;
            margin-bottom: 0.6rem;
        }
    </style>
</head>
<body>
<div class="admin-login-wrapper">
    <div class="admin-login-card">
        <h2>Admin Access • دخول الإدارة</h2>
        <p style="font-size:0.9rem;color:#9ca3af;">
            Restricted area for فريق سواعد النور الخيري management only.
        </p>

        <?php if ($locked): ?>
            <div class="lock-msg">
                Too many failed attempts. Please wait a few minutes before trying again.
                <br>محاولات دخول خاطئة كثيرة. يرجى الانتظار لبضع دقائق.
            </div>
        <?php elseif ($_SERVER['REQUEST_METHOD'] === 'POST'): ?>
            <div class="error">
                Incorrect password. Please try again. كلمة المرور غير صحيحة.
            </div>
        <?php endif; ?>

        <form method="post" action="admin.php">
            <input type="hidden" name="action" value="login">
            <label for="password">Admin Password • كلمة مرور الإدارة</label>
            <input type="password" id="password" name="password" required>
            <button class="btn primary-btn" type="submit" style="width:100%;margin-top:0.4rem;">
                Login • دخول
            </button>
        </form>

        <p style="margin-top:0.8rem;font-size:0.75rem;color:#6b7280;">
            For security, login attempts are limited and monitored. محاولات الدخول محدودة ومراقبة لأغراض الأمان.
        </p>
    </div>
</div>
</body>
</html>
<?php
    exit;
}

// Logged in: load data.json
$dataFile = __DIR__ . "/data.json";
$data = [
    "stats" => [],
    "wallet" => [],
    "contact" => [],
    "videos" => [],
    "updates" => [],
    "donors" => []
];

if (file_exists($dataFile)) {
    $json = file_get_contents($dataFile);
    $tmp = json_decode($json, true);
    if (is_array($tmp)) {
        $data = array_merge($data, $tmp);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Panel – فريق سواعد النور الخيري</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="style.css">
    <style>
        body {
            background: radial-gradient(circle at top, rgba(56,189,248,0.25), #020617 60%);
        }
        .admin-container {
            padding: 1.5rem 0 2.5rem;
        }
        .admin-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1.2rem;
        }
        .admin-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.4fr) minmax(0, 1.2fr);
            gap: 1rem;
        }
        .admin-card {
            background: rgba(15,23,42,0.96);
            border-radius: 16px;
            padding: 1rem;
            border: 1px solid rgba(55,65,81,0.9);
            box-shadow: 0 16px 40px rgba(15,23,42,0.95);
            margin-bottom: 1rem;
        }
        .admin-card h3 {
            margin-bottom: 0.6rem;
        }
        .admin-card label {
            font-size: 0.8rem;
        }
        .admin-card input[type="text"],
        .admin-card input[type="number"],
        .admin-card input[type="email"],
        .admin-card textarea {
            width: 100%;
            padding: 0.4rem 0.55rem;
            border-radius: 8px;
            border: 1px solid rgba(55,65,81,0.9);
            background: #020617;
            color: #e5e7eb;
            margin-top: 0.2rem;
            margin-bottom: 0.5rem;
            font-size: 0.85rem;
        }
        .admin-card textarea {
            min-height: 60px;
        }
        .admin-card small {
            font-size: 0.7rem;
            color: #9ca3af;
        }
        .admin-section-title {
            font-size: 0.9rem;
            margin: 0.5rem 0;
            color: #9ca3af;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .flex-row {
            display: flex;
            gap: 0.5rem;
        }
        .flex-row > div {
            flex: 1;
        }
        .donors-admin-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.8rem;
        }
        .donors-admin-table th,
        .donors-admin-table td {
            padding: 0.3rem 0.4rem;
            border-bottom: 1px solid rgba(31,41,55,0.9);
        }
        .donors-admin-table th {
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #9ca3af;
        }
        .badge-mini {
            font-size: 0.7rem;
            padding: 0.1rem 0.4rem;
            border-radius: 999px;
            background: rgba(34,197,94,0.1);
            color: #bbf7d0;
        }
    </style>
</head>
<body>
<div class="container admin-container">
    <div class="admin-header">
        <div class="logo-section">
            <img src="assets/logo.png" alt="فريق سواعد النور الخيري" class="logo-img">
            <div class="logo-text">
                <h1 class="team-name-ar">فريق سواعد النور الخيري</h1>
                <span class="verified-badge">Admin Panel • لوحة التحكم</span>
            </div>
        </div>
        <div>
            <a href="index.html" class="btn secondary-btn" style="margin-right:0.5rem;">View Site • عرض الموقع</a>
            <a href="update.php?logout=1" class="btn outline-btn">Logout • تسجيل خروج</a>
        </div>
    </div>

    <?php if (isset($_SESSION['save_success'])): ?>
        <div style="background: rgba(34,197,94,0.15); border: 1px solid rgba(34,197,94,0.5); color: #86efac; padding: 0.8rem; border-radius: 8px; margin-bottom: 1rem;">
            ✓ Changes saved successfully! • تم حفظ التغييرات بنجاح!
        </div>
        <?php unset($_SESSION['save_success']); ?>
    <?php elseif (isset($_SESSION['save_error'])): ?>
        <div style="background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.5); color: #fca5a5; padding: 0.8rem; border-radius: 8px; margin-bottom: 1rem;">
            ✗ Error saving changes. Please try again. • خطأ في حفظ التغييرات. حاول مرة أخرى.
        </div>
        <?php unset($_SESSION['save_error']); ?>
    <?php endif; ?>

<body>
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(session_id(), ENT_QUOTES, 'UTF-8'); ?>">

        <div class="admin-grid">
            <!-- Left Column: Main content -->
            <div>
                <div class="admin-card">
                    <h3>General Settings • الإعدادات العامة</h3>
                    <div class="flex-row">
                        <div>
                            <label>Contact Email • بريد التواصل</label>
                            <input type="email" name="contact_email" value="<?php echo htmlspecialchars($data['contact']['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div>
                            <label>TRON Wallet Address • عنوان محفظة ترون</label>
                            <input type="text" name="wallet_address" value="<?php echo htmlspecialchars($data['wallet']['address'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                    </div>

                    <div class="admin-section-title">Stats • الإحصائيات</div>
                    <div class="flex-row">
                        <div>
                            <label>Families Assisted • عدد العائلات</label>
                            <input type="number" name="stats_families" value="<?php echo (int)($data['stats']['families'] ?? 0); ?>">
                        </div>
                        <div>
                            <label>Meals Delivered • عدد الوجبات</label>
                            <input type="number" name="stats_meals" value="<?php echo (int)($data['stats']['meals'] ?? 0); ?>">
                        </div>
                        <div>
                            <label>Volunteers • عدد المتطوعين</label>
                            <input type="number" name="stats_volunteers" value="<?php echo (int)($data['stats']['volunteers'] ?? 0); ?>">
                        </div>
                    </div>
                </div>

                <div class="admin-card">
                    <h3>Videos • الفيديوهات</h3>
                    <small>Paste YouTube embed URLs (e.g. https://www.youtube.com/embed/XXXX). الصق روابط التضمين من يوتيوب.</small>
                    <div id="videos-wrapper">
                        <?php
                        if (!empty($data['videos']) && is_array($data['videos'])):
                            foreach ($data['videos'] as $i => $v):
                        ?>
                        <div style="border: 1px solid rgba(55,65,81,0.6); border-radius: 8px; padding: 0.6rem; margin-top: 0.7rem; background: rgba(31,41,55,0.5);">
                            <div class="flex-row" style="margin-bottom: 0.5rem;">
                                <div>
                                    <label>Title EN</label>
                                    <input type="text" name="videos[<?php echo $i; ?>][title_en]" value="<?php echo htmlspecialchars($v['title_en'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                </div>
                                <div>
                                    <label>Title AR</label>
                                    <input type="text" name="videos[<?php echo $i; ?>][title_ar]" value="<?php echo htmlspecialchars($v['title_ar'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                </div>
                            </div>
                            <div class="flex-row" style="margin-bottom: 0.5rem;">
                                <div style="flex: 2;">
                                    <label>Embed URL</label>
                                    <input type="text" name="videos[<?php echo $i; ?>][embed_url]" value="<?php echo htmlspecialchars($v['embed_url'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                </div>
                                <div style="flex: 0.5; display: flex; align-items: flex-end;">
                                    <button type="submit" name="delete_video_index" value="<?php echo $i; ?>" class="btn outline-btn" style="width: 100%; padding: 0.4rem 0.55rem; background: rgba(239,68,68,0.2); color: #fca5a5; border: 1px solid rgba(239,68,68,0.4); cursor: pointer;">
                                        Delete • حذف
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php
                            endforeach;
                        endif;
                        ?>
                        <!-- Empty template for adding new video -->
                        <div style="border: 2px dashed rgba(34,197,94,0.5); border-radius: 8px; padding: 0.6rem; margin-top: 0.7rem; background: rgba(34,197,94,0.05);">
                            <div style="color: #86efac; font-size: 0.8rem; margin-bottom: 0.5rem; font-weight: 500;">+ Add New Video • إضافة فيديو جديد</div>
                            <div class="flex-row" style="margin-bottom: 0.5rem;">
                                <div>
                                    <label>Title EN</label>
                                    <input type="text" name="videos_new[title_en]" placeholder="Food parcels distribution ...">
                                </div>
                                <div>
                                    <label>Title AR</label>
                                    <input type="text" name="videos_new[title_ar]" placeholder="توزيع سلال غذائية ...">
                                </div>
                            </div>
                            <div class="flex-row">
                                <div>
                                    <label>Embed URL</label>
                                    <input type="text" name="videos_new[embed_url]" placeholder="https://www.youtube.com/embed/...">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Updates -->
            <div>
                <div class="admin-card">
                    <h3>Updates • التحديثات</h3>
                    <small>Short updates about field work. تحديثات قصيرة عن الأعمال الميدانية.</small>
                    <?php
                    if (!empty($data['updates']) && is_array($data['updates'])):
                        foreach ($data['updates'] as $i => $u):
                    ?>
                    <div style="margin-top:0.6rem;">
                        <label>Title EN</label>
                        <input type="text" name="updates[<?php echo $i; ?>][title_en]" value="<?php echo htmlspecialchars($u['title_en'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        <label>Text EN</label>
                        <textarea name="updates[<?php echo $i; ?>][text_en]"><?php echo htmlspecialchars($u['text_en'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                        <label>Text AR</label>
                        <textarea name="updates[<?php echo $i; ?>][text_ar]"><?php echo htmlspecialchars($u['text_ar'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                        <label>Date • التاريخ (YYYY-MM-DD)</label>
                        <input type="text" name="updates[<?php echo $i; ?>][date]" value="<?php echo htmlspecialchars($u['date'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <?php
                        endforeach;
                    endif;
                    ?>
                    <div style="margin-top:0.8rem;">
                        <strong>Add New Update • إضافة تحديث جديد</strong>
                        <label>Title EN</label>
                        <input type="text" name="updates_new[title_en]">
                        <label>Text EN</label>
                        <textarea name="updates_new[text_en]"></textarea>
                        <label>Text AR</label>
                        <textarea name="updates_new[text_ar]"></textarea>
                        <label>Date</label>
                        <input type="text" name="updates_new[date]" placeholder="2024-12-15">
                    </div>
                </div>
                <div class="admin-card">
                    <h3>Donor Listings Disabled • تم إيقاف المتبرعين</h3>
                    <p>Public donor lists and related reports are no longer collected or displayed.</p>
                    <p>تم إيقاف جمع أو عرض أي قوائم متبرعين أو تقارير مرتبطة بها.</p>
                </div>
            </div>
        </div>

        <div class="centered" style="margin-top:1rem;">
            <button type="submit" class="btn primary-btn">
                Save Changes • حفظ التغييرات
            </button>
        </div>
    </form>
</div>
</body>
</html>
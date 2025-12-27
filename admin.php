<?php
session_start();

define("ADMIN_PASSWORD_PLAIN", "yyy.03987ttt");

if (!isset($_SESSION['login_attempts'])) {
    $_SESSION['login_attempts'] = 0;
}
if (!isset($_SESSION['lock_until'])) {
    $_SESSION['lock_until'] = 0;
}

$now = time();
$locked = $now < $_SESSION['lock_until'];

function saveUploadedVideo(array $file): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }

    $allowed = ['mp4', 'webm', 'ogg', 'mov', 'mkv'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed, true)) {
        return null;
    }

    $uploadDir = __DIR__ . '/assets/videos';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $targetName = uniqid('vid_', true) . '.' . $ext;
    $targetPath = $uploadDir . '/' . $targetName;

    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
        return 'assets/videos/' . $targetName;
    }

    return null;
}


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
    }

    $_SESSION['login_attempts']++;
    if ($_SESSION['login_attempts'] >= 3) {
        $_SESSION['lock_until'] = $now + 600;
    }
}

if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: admin.php");
    exit;
}

$isLogged = !empty($_SESSION['admin_logged']);
if (isset($_GET['status'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'logged_in' => (bool)$isLogged,
        'csrf' => $isLogged ? session_id() : null
    ]);
    exit;
}

$saving = $_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST['action']) && !empty($_SESSION['admin_logged']);

if ($saving) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== session_id()) {
        die('CSRF token validation failed.');
    }

    $dataFile = __DIR__ . '/data.json';
    $data = [
        'stats' => [],
        'wallet' => [],
        'contact' => [],
        'videos' => [],
        'updates' => [],
        'donors' => []
    ];

    if (file_exists($dataFile)) {
        $json = file_get_contents($dataFile);
        $tmp = json_decode($json, true);
        if (is_array($tmp)) {
            $data = array_merge($data, $tmp);
        }
    }

    if (isset($_POST['contact_email'])) {
        $data['contact']['email'] = $_POST['contact_email'];
    }
    if (isset($_POST['wallet_address'])) {
        $data['wallet']['address'] = $_POST['wallet_address'];
    }

    if (isset($_POST['stats_families'])) {
        $data['stats']['families'] = (int)$_POST['stats_families'];
    }
    if (isset($_POST['stats_meals'])) {
        $data['stats']['meals'] = (int)$_POST['stats_meals'];
    }
    if (isset($_POST['stats_volunteers'])) {
        $data['stats']['volunteers'] = (int)$_POST['stats_volunteers'];
    }

    $videos = [];
    if (!empty($data['videos']) && is_array($data['videos'])) {
        $videos = $data['videos'];
    }
    $deleteIndex = isset($_POST['delete_video_index']) ? (int)$_POST['delete_video_index'] : null;

    if (!empty($_POST['videos']) && is_array($_POST['videos'])) {
        $rebuilt = [];
        foreach ($_POST['videos'] as $i => $v) {
            if ($deleteIndex !== null && $deleteIndex === (int)$i) {
                continue;
            }

            $titleEn = trim($v['title_en'] ?? '');
            $titleAr = trim($v['title_ar'] ?? '');
            $currentUrl = trim($v['url'] ?? ($v['embed_url'] ?? ''));
            $currentKind = $v['kind'] ?? '';
            $embedUrl = trim($v['embed_url'] ?? '');

            if (isset($_FILES['videos_files']['error'][$i]) && $_FILES['videos_files']['error'][$i] === UPLOAD_ERR_OK) {
                $uploadedUrl = saveUploadedVideo([
                    'name' => $_FILES['videos_files']['name'][$i],
                    'tmp_name' => $_FILES['videos_files']['tmp_name'][$i],
                    'error' => $_FILES['videos_files']['error'][$i],
                    'size' => $_FILES['videos_files']['size'][$i]
                ]);
                if ($uploadedUrl) {
                    $currentUrl = $uploadedUrl;
                    $currentKind = 'file';
                }
            }

            if ($currentUrl === '' && $embedUrl !== '') {
                $currentUrl = $embedUrl;
                $currentKind = 'embed';
            }

            if ($titleEn !== '' || $titleAr !== '' || $currentUrl !== '') {
                $rebuilt[] = [
                    'title_en' => $titleEn,
                    'title_ar' => $titleAr,
                    'url' => $currentUrl,
                    'embed_url' => $currentKind === 'embed' ? $currentUrl : '',
                    'kind' => $currentKind ?: 'embed'
                ];
            }
        }
        $videos = array_values($rebuilt);
    }

    if ($deleteIndex !== null && (empty($_POST['videos']) || !is_array($_POST['videos']))) {
        if (isset($videos[$deleteIndex])) {
            array_splice($videos, $deleteIndex, 1);
        }
    }

    $newEmbed = trim($_POST['videos_new']['embed_url'] ?? '');
    $newTitleEn = trim($_POST['videos_new']['title_en'] ?? '');
    $newTitleAr = trim($_POST['videos_new']['title_ar'] ?? '');
    $newFileUrl = null;

    if (isset($_FILES['videos_new_file']) && ($_FILES['videos_new_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        $newFileUrl = saveUploadedVideo($_FILES['videos_new_file']);
    }

    if ($newFileUrl || $newEmbed || $newTitleEn || $newTitleAr) {
        $url = $newFileUrl ?: $newEmbed;
        $kind = $newFileUrl ? 'file' : 'embed';
        $videos[] = [
            'title_en' => $newTitleEn,
            'title_ar' => $newTitleAr,
            'url' => $url,
            'embed_url' => $kind === 'embed' ? $url : '',
            'kind' => $kind
        ];
    }

    $data['videos'] = array_values($videos);

    $updates = [];
    if (!empty($data['updates']) && is_array($data['updates'])) {
        $updates = $data['updates'];
    }
    if (!empty($_POST['updates']) && is_array($_POST['updates'])) {
        $rebuiltUpdates = [];
        foreach ($_POST['updates'] as $u) {
            if (!empty($u['title_en']) || !empty($u['text_en']) || !empty($u['text_ar'])) {
                $rebuiltUpdates[] = [
                    'title_en' => $u['title_en'] ?? '',
                    'text_en' => $u['text_en'] ?? '',
                    'text_ar' => $u['text_ar'] ?? '',
                    'date' => $u['date'] ?? ''
                ];
            }
        }
        $updates = $rebuiltUpdates;
    }
    if (!empty($_POST['updates_new']['title_en']) || !empty($_POST['updates_new']['text_en']) || !empty($_POST['updates_new']['text_ar'])) {
        $updates[] = [
            'title_en' => $_POST['updates_new']['title_en'] ?? '',
            'text_en' => $_POST['updates_new']['text_en'] ?? '',
            'text_ar' => $_POST['updates_new']['text_ar'] ?? '',
            'date' => $_POST['updates_new']['date'] ?? ''
        ];
    }
    $data['updates'] = $updates;

    $donors = [];
    if (!empty($data['donors']) && is_array($data['donors'])) {
        $donors = $data['donors'];
    }
    $deleteDonorIndex = isset($_POST['delete_donor_index']) ? (int)$_POST['delete_donor_index'] : null;
    if (!empty($_POST['donors']) && is_array($_POST['donors'])) {
        $rebuiltDonors = [];
        foreach ($_POST['donors'] as $i => $d) {
            if ($deleteDonorIndex !== null && $deleteDonorIndex === (int)$i) {
                continue;
            }
            if (!empty($d['name']) || !empty($d['amount'])) {
                $rebuiltDonors[] = [
                    'name' => $d['name'] ?? '',
                    'amount' => (float)($d['amount'] ?? 0),
                    'currency' => $d['currency'] ?? 'USD',
                    'type' => $d['type'] ?? '',
                    'country' => $d['country'] ?? '',
                    'message' => $d['message'] ?? '',
                    'date' => $d['date'] ?? '',
                    'anonymous' => (bool)($d['anonymous'] ?? false)
                ];
            }
        }
        $donors = $rebuiltDonors;
    } elseif ($deleteDonorIndex !== null) {
        if (isset($donors[$deleteDonorIndex])) {
            array_splice($donors, $deleteDonorIndex, 1);
        }
    }
    if (!empty($_POST['donor_new']['name']) || !empty($_POST['donor_new']['amount'])) {
        $donors[] = [
            'name' => $_POST['donor_new']['name'] ?? '',
            'amount' => (float)($_POST['donor_new']['amount'] ?? 0),
            'currency' => $_POST['donor_new']['currency'] ?? 'USD',
            'type' => $_POST['donor_new']['type'] ?? '',
            'country' => $_POST['donor_new']['country'] ?? '',
            'message' => $_POST['donor_new']['message'] ?? '',
            'date' => $_POST['donor_new']['date'] ?? '',
            'anonymous' => (bool)($_POST['donor_new']['anonymous'] ?? false)
        ];
    }
    $data['donors'] = array_values($donors);

    $jsonData = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if (file_put_contents($dataFile, $jsonData) !== false) {
        $_SESSION['save_success'] = true;
    } else {
        $_SESSION['save_error'] = true;
    }

    header('Location: admin.php');
    exit;
}

if (empty($_SESSION['admin_logged'])) {
    ?>
                        $donors = [];
                        if (!empty($data['donors']) && is_array($data['donors'])) {
                            $donors = $data['donors'];
                        }
                        $deleteDonorIndex = isset($_POST['delete_donor_index']) ? (int)$_POST['delete_donor_index'] : null;
                        if (!empty($_POST['donors']) && is_array($_POST['donors'])) {
                            $rebuiltDonors = [];
                            foreach ($_POST['donors'] as $i => $d) {
                                if ($deleteDonorIndex !== null && $deleteDonorIndex === (int)$i) {
                                    continue;
                                }
                                if (!empty($d['name']) || !empty($d['amount'])) {
                                    $rebuiltDonors[] = [
                                        'name' => $d['name'] ?? '',
                                        'amount' => (float)($d['amount'] ?? 0),
                                        'currency' => $d['currency'] ?? 'USD',
                                        'type' => $d['type'] ?? '',
                                        'country' => $d['country'] ?? '',
                                        'message' => $d['message'] ?? '',
                                        'date' => $d['date'] ?? '',
                                        'anonymous' => (bool)($d['anonymous'] ?? false)
                                    ];
                                }
                            }
                            $donors = $rebuiltDonors;
                        } elseif ($deleteDonorIndex !== null) {
                            if (isset($donors[$deleteDonorIndex])) {
                                array_splice($donors, $deleteDonorIndex, 1);
                            }
                        }
                        if (!empty($_POST['donor_new']['name']) || !empty($_POST['donor_new']['amount'])) {
                            $donors[] = [
                                'name' => $_POST['donor_new']['name'] ?? '',
                                'amount' => (float)($_POST['donor_new']['amount'] ?? 0),
                                'currency' => $_POST['donor_new']['currency'] ?? 'USD',
                                'type' => $_POST['donor_new']['type'] ?? '',
                                'country' => $_POST['donor_new']['country'] ?? '',
                                'message' => $_POST['donor_new']['message'] ?? '',
                                'date' => $_POST['donor_new']['date'] ?? '',
                                'anonymous' => (bool)($_POST['donor_new']['anonymous'] ?? false)
                            ];
                        }
                        $data['donors'] = array_values($donors);

                        $jsonData = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                        if (file_put_contents($dataFile, $jsonData) !== false) {
                            $_SESSION['save_success'] = true;
                        } else {
                            $_SESSION['save_error'] = true;
                        }

                        header('Location: admin.php');
                        exit;
                    }

                    if (empty($_SESSION['admin_logged'])) {
                        ?>
                    <!DOCTYPE html>
                    <html lang="en">
                    <head>
                        <meta charset="UTF-8">
                        <title>Admin Login – فريق سواعد النور الخيري</title>
                        <meta name="viewport" content="width=device-width, initial-scale=1.0">
                        <link rel="stylesheet" href="style.css">
                        <style>
                            body { background: radial-gradient(circle at top, rgba(34,197,94,0.2), #020617 55%); }
                            .admin-login-wrapper { min-height: 100vh; display: flex; align-items: center; justify-content: center; }
                            .admin-login-card { background: rgba(15,23,42,0.96); border-radius: 16px; padding: 1.6rem; border: 1px solid rgba(75,85,99,0.9); box-shadow: 0 18px 40px rgba(15,23,42,0.95); width: 100%; max-width: 380px; }
                            .admin-login-card h2 { margin-bottom: 0.8rem; }
                            .admin-login-card input[type="password"] { width: 100%; padding: 0.5rem 0.6rem; border-radius: 8px; border: 1px solid rgba(55,65,81,0.9); background: #020617; color: #e5e7eb; margin-top: 0.3rem; margin-bottom: 0.8rem; }
                            .error { font-size: 0.8rem; color: #fecaca; margin-bottom: 0.5rem; }
                            .lock-msg { font-size: 0.8rem; color: #f97316; margin-bottom: 0.6rem; }
                        </style>
                    </head>
                    <body>
                    <div class="admin-login-wrapper">
                        <div class="admin-login-card">
                            <h2>Admin Access • دخول الإدارة</h2>
                            <p style="font-size:0.9rem;color:#9ca3af;">Restricted area for فريق سواعد النور الخيري management only.</p>

                            <?php if ($locked): ?>
                                <div class="lock-msg">Too many failed attempts. Please wait a few minutes.<br>محاولات دخول خاطئة كثيرة. يرجى الانتظار.</div>
                            <?php elseif ($_SERVER['REQUEST_METHOD'] === 'POST'): ?>
                                <div class="error">Incorrect password. Please try again. كلمة المرور غير صحيحة.</div>
                            <?php endif; ?>

                            <form method="post" action="admin.php">
                                <input type="hidden" name="action" value="login">
                                <label for="password">Admin Password • كلمة مرور الإدارة</label>
                                <input type="password" id="password" name="password" required>
                                <button class="btn primary-btn" type="submit" style="width:100%;margin-top:0.4rem;">Login • دخول</button>
                            </form>

                            <p style="margin-top:0.8rem;font-size:0.75rem;color:#6b7280;">For security, login attempts are limited.</p>
                        </div>
                    </div>
                    </body>
                    </html>
                    <?php
                        exit;
                    }

                    $dataFile = __DIR__ . '/data.json';
                    $data = [
                        'stats' => [],
                        'wallet' => [],
                        'contact' => [],
                        'videos' => [],
                        'updates' => [],
                        'donors' => []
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
                            body { background: #0b1220; }
                            .admin-container { padding: 1.25rem 0 2rem; max-width: 1080px; }
                            .admin-header { display: flex; justify-content: space-between; align-items: center; gap: 1rem; margin-bottom: 1rem; }
                            .admin-grid { display: flex; flex-direction: column; gap: 0.75rem; }
                            .admin-card { background: #0f172a; border-radius: 12px; padding: 0.9rem; border: 1px solid rgba(148,163,184,0.25); box-shadow: 0 12px 30px rgba(0,0,0,0.25); }
                            .admin-card h3 { margin-bottom: 0.4rem; }
                            .admin-card label { font-size: 0.82rem; }
                            .admin-card input[type="text"], .admin-card input[type="number"], .admin-card input[type="email"], .admin-card textarea, .admin-card select, .admin-card input[type="file"] { width: 100%; padding: 0.42rem 0.5rem; border-radius: 8px; border: 1px solid rgba(148,163,184,0.35); background: #0b1220; color: #e5e7eb; margin-top: 0.15rem; margin-bottom: 0.45rem; font-size: 0.86rem; }
                            .admin-card textarea { min-height: 64px; }
                            .admin-card small { font-size: 0.72rem; color: #cbd5e1; }
                            .section-note { color: #cbd5e1; font-size: 0.8rem; margin-bottom: 0.35rem; }
                            .flex-row { display: flex; gap: 0.5rem; flex-wrap: wrap; }
                            .flex-row > div { flex: 1 1 220px; }
                            .pill { display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.28rem 0.55rem; border-radius: 999px; background: rgba(148,163,184,0.15); color: #e2e8f0; font-size: 0.78rem; }
                            .item-card { border: 1px solid rgba(148,163,184,0.25); border-radius: 10px; padding: 0.65rem; background: rgba(15,23,42,0.65); margin-bottom: 0.55rem; }
                            .item-actions { display: flex; justify-content: space-between; gap: 0.5rem; align-items: center; }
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
                                <a href="admin.php?logout=1" class="btn outline-btn">Logout • تسجيل خروج</a>
                            </div>
                        </div>

                        <?php if (isset($_SESSION['save_success'])): ?>
                            <div style="background: rgba(34,197,94,0.15); border: 1px solid rgba(34,197,94,0.5); color: #86efac; padding: 0.8rem; border-radius: 8px; margin-bottom: 1rem;">✓ تم الحفظ بنجاح</div>
                            <?php unset($_SESSION['save_success']); ?>
                        <?php elseif (isset($_SESSION['save_error'])): ?>
                            <div style="background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.5); color: #fca5a5; padding: 0.8rem; border-radius: 8px; margin-bottom: 1rem;">✗ خطأ في الحفظ، حاول مرة أخرى</div>
                            <?php unset($_SESSION['save_error']); ?>
                        <?php endif; ?>

                        <form method="post" action="admin.php" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(session_id(), ENT_QUOTES, 'UTF-8'); ?>">

                            <div class="admin-grid">
                                <div class="admin-card">
                                    <h3>General • الإعدادات العامة</h3>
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
                                    <p class="section-note">ارفع فيديو من جهازك أو ضع رابط يوتيوب. يمكنك حذف أي فيديو أو تحديث عناوينه.</p>
                                    <div id="videos-wrapper">
                                        <?php
                                        if (!empty($data['videos']) && is_array($data['videos'])):
                                            foreach ($data['videos'] as $i => $v):
                                                $currentUrl = $v['url'] ?? ($v['embed_url'] ?? '');
                                                $isFile = ($v['kind'] ?? '') === 'file' || (strpos($currentUrl, 'assets/videos/') === 0);
                                        ?>
                                        <div class="item-card">
                                            <input type="hidden" name="videos[<?php echo $i; ?>][url]" value="<?php echo htmlspecialchars($currentUrl, ENT_QUOTES, 'UTF-8'); ?>">
                                            <input type="hidden" name="videos[<?php echo $i; ?>][kind]" value="<?php echo htmlspecialchars($v['kind'] ?? 'embed', ENT_QUOTES, 'UTF-8'); ?>">

                                            <div class="flex-row">
                                                <div>
                                                    <label>Title EN</label>
                                                    <input type="text" name="videos[<?php echo $i; ?>][title_en]" value="<?php echo htmlspecialchars($v['title_en'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                                </div>
                                                <div>
                                                    <label>Title AR</label>
                                                    <input type="text" name="videos[<?php echo $i; ?>][title_ar]" value="<?php echo htmlspecialchars($v['title_ar'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                                </div>
                                            </div>

                                            <div class="section-note">
                                                المصدر الحالي: <?php echo $isFile ? 'ملف مرفوع' : 'رابط تضمين'; ?>
                                                <?php if ($currentUrl): ?> • <a href="<?php echo htmlspecialchars($currentUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" style="color:#38bdf8;">Open</a><?php endif; ?>
                                            </div>

                                            <label>Embed URL (YouTube)</label>
                                            <input type="text" name="videos[<?php echo $i; ?>][embed_url]" value="<?php echo htmlspecialchars($v['embed_url'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="https://www.youtube.com/embed/...">

                                            <label>Upload Video (MP4/WebM)</label>
                                            <input type="file" name="videos_files[<?php echo $i; ?>]" accept="video/*">
                                            <small>رفع ملف يستبدل رابط التضمين لهذا الفيديو.</small>

                                            <div class="item-actions" style="margin-top:0.3rem;">
                                                <span class="pill">Video #<?php echo $i+1; ?></span>
                                                <button type="submit" name="delete_video_index" value="<?php echo $i; ?>" class="btn outline-btn" style="background: rgba(239,68,68,0.18); color: #fecdd3; border: 1px solid rgba(239,68,68,0.4);">Delete • حذف</button>
                                            </div>
                                        </div>
                                        <?php endforeach; endif; ?>

                                        <div class="item-card" style="border-style: dashed;">
                                            <div class="section-note" style="color:#86efac;">+ إضافة فيديو جديد</div>
                                            <div class="flex-row">
                                                <div>
                                                    <label>Title EN</label>
                                                    <input type="text" name="videos_new[title_en]" placeholder="Food parcels distribution ...">
                                                </div>
                                                <div>
                                                    <label>Title AR</label>
                                                    <input type="text" name="videos_new[title_ar]" placeholder="توزيع سلال غذائية ...">
                                                </div>
                                            </div>
                                            <label>Embed URL (YouTube)</label>
                                            <input type="text" name="videos_new[embed_url]" placeholder="https://www.youtube.com/embed/...">
                                            <label>Upload Video (MP4/WebM)</label>
                                            <input type="file" name="videos_new_file" accept="video/*">
                                            <small>اختر إما رابط يوتيوب أو رفع ملف من جهازك.</small>
                                        </div>
                                    </div>
                                </div>

                                <div class="admin-card">
                                    <h3>Updates • التحديثات</h3>
                                    <p class="section-note">أدخل تحديثات قصيرة عن العمل الميداني.</p>
                                    <?php
                                    if (!empty($data['updates']) && is_array($data['updates'])):
                                        foreach ($data['updates'] as $i => $u):
                                    ?>
                                    <div class="item-card">
                                        <label>Title EN</label>
                                        <input type="text" name="updates[<?php echo $i; ?>][title_en]" value="<?php echo htmlspecialchars($u['title_en'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                        <label>Text EN</label>
                                        <textarea name="updates[<?php echo $i; ?>][text_en]"><?php echo htmlspecialchars($u['text_en'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                                        <label>Text AR</label>
                                        <textarea name="updates[<?php echo $i; ?>][text_ar]"><?php echo htmlspecialchars($u['text_ar'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                                        <label>Date • التاريخ (YYYY-MM-DD)</label>
                                        <input type="text" name="updates[<?php echo $i; ?>][date]" value="<?php echo htmlspecialchars($u['date'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                    </div>
                                    <?php endforeach; endif; ?>

                                    <div class="item-card" style="border-style: dashed;">
                                        <div class="section-note" style="color:#86efac;">+ إضافة تحديث جديد</div>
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
                                    <h3>Donors • المتبرعين</h3>
                                    <p class="section-note">إدارة المتبرعين المعروضة في الصفحة العامة.</p>

                                    <?php
                                    if (!empty($data['donors']) && is_array($data['donors'])):
                                        foreach ($data['donors'] as $i => $d):
                                    ?>
                                    <div class="item-card">
                                        <div class="flex-row">
                                            <div>
                                                <label>Name • الاسم</label>
                                                <input type="text" name="donors[<?php echo $i; ?>][name]" value="<?php echo htmlspecialchars($d['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                            </div>
                                            <div>
                                                <label>Amount</label>
                                                <input type="number" step="0.01" name="donors[<?php echo $i; ?>][amount]" value="<?php echo htmlspecialchars($d['amount'] ?? 0, ENT_QUOTES, 'UTF-8'); ?>">
                                            </div>
                                        </div>

                                        <div class="flex-row">
                                            <div>
                                                <label>Type</label>
                                                <input type="text" name="donors[<?php echo $i; ?>][type]" value="<?php echo htmlspecialchars($d['type'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                            </div>
                                            <div>
                                                <label>Country</label>
                                                <input type="text" name="donors[<?php echo $i; ?>][country]" value="<?php echo htmlspecialchars($d['country'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                            </div>
                                        </div>

                                        <div class="flex-row">
                                            <div>
                                                <label>Currency</label>
                                                <input type="text" name="donors[<?php echo $i; ?>][currency]" value="<?php echo htmlspecialchars($d['currency'] ?? 'USD', ENT_QUOTES, 'UTF-8'); ?>">
                                            </div>
                                            <div>
                                                <label>Date</label>
                                                <input type="text" name="donors[<?php echo $i; ?>][date]" value="<?php echo htmlspecialchars($d['date'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="2024-12-10">
                                            </div>
                                        </div>

                                        <label>Message</label>
                                        <input type="text" name="donors[<?php echo $i; ?>][message]" value="<?php echo htmlspecialchars($d['message'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="رسالة المتبرع">

                                        <label>Anonymous?</label>
                                        <select name="donors[<?php echo $i; ?>][anonymous]">
                                            <option value="0" <?php echo !($d['anonymous'] ?? false) ? 'selected' : ''; ?>>No</option>
                                            <option value="1" <?php echo ($d['anonymous'] ?? false) ? 'selected' : ''; ?>>Yes</option>
                                        </select>

                                        <div class="item-actions" style="margin-top:0.3rem;">
                                            <span class="pill">Donor #<?php echo $i+1; ?></span>
                                            <button type="submit" name="delete_donor_index" value="<?php echo $i; ?>" class="btn outline-btn" style="background: rgba(239,68,68,0.18); color: #fecdd3; border: 1px solid rgba(239,68,68,0.4);">Delete • حذف</button>
                                        </div>
                                    </div>
                                    <?php endforeach; endif; ?>

                                    <div class="item-card" style="border-style: dashed;">
                                        <div class="section-note" style="color:#86efac;">+ إضافة متبرع جديد</div>
                                        <div class="flex-row">
                                            <div>
                                                <label>Name • الاسم</label>
                                                <input type="text" name="donor_new[name]" placeholder="Name or Anonymous">
                                            </div>
                                            <div>
                                                <label>Amount • المبلغ</label>
                                                <input type="number" step="0.01" name="donor_new[amount]">
                                            </div>
                                        </div>
                                        <div class="flex-row">
                                            <div>
                                                <label>Type • نوع التبرع</label>
                                                <input type="text" name="donor_new[type]" placeholder="Money, food, clothes ...">
                                            </div>
                                            <div>
                                                <label>Country • الدولة</label>
                                                <input type="text" name="donor_new[country]" placeholder="Gaza, Qatar, ...">
                                            </div>
                                        </div>
                                        <div class="flex-row">
                                            <div>
                                                <label>Currency • العملة</label>
                                                <input type="text" name="donor_new[currency]" value="USD">
                                            </div>
                                            <div>
                                                <label>Date • التاريخ</label>
                                                <input type="text" name="donor_new[date]" placeholder="2024-12-18">
                                            </div>
                                        </div>
                                        <label>Message • رسالة</label>
                                        <input type="text" name="donor_new[message]" placeholder="For the children in tents ...">
                                        <label>Anonymous? • متبرع مجهول؟</label>
                                        <select name="donor_new[anonymous]">
                                            <option value="0">No • لا</option>
                                            <option value="1">Yes • نعم</option>
                                        </select>
                                    </div>

                                    <div class="centered" style="margin-top:0.6rem;">
                                        <a href="donors.html" class="btn secondary-btn" target="_blank">عرض صفحة المتبرعين</a>
                                        <button type="button" class="btn outline-btn" onclick="window.open('donors.html','_blank');setTimeout(()=>window.print(),800);">PDF</button>
                                    </div>
                                </div>
                            </div>

                            <div class="centered" style="margin-top:1rem;">
                                <button type="submit" class="btn primary-btn">Save Changes • حفظ التغييرات</button>
                            </div>
                        </form>
                    </div>
                    </body>
                    </html>
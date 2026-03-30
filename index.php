<?php
session_start();
$db = new PDO('sqlite:system.db');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// --- 1. إعداد الجداول ---
$db->exec("CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT UNIQUE, password TEXT, role TEXT DEFAULT 'User', p_dashboard INTEGER DEFAULT 1, p_archive INTEGER DEFAULT 1, p_control INTEGER DEFAULT 0)");
$db->exec("CREATE TABLE IF NOT EXISTS tasks (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT, description TEXT, status TEXT DEFAULT 'Pending', user_id INTEGER, deadline TEXT, priority TEXT DEFAULT 'Medium')");

try { $db->exec("ALTER TABLE users ADD COLUMN p_dashboard INTEGER DEFAULT 1"); } catch(Exception $e) {}
try { $db->exec("ALTER TABLE users ADD COLUMN p_archive INTEGER DEFAULT 1"); } catch(Exception $e) {}

$checkAdmin = $db->query("SELECT * FROM users WHERE username = 'Admin'")->fetch();
if (!$checkAdmin) {
    $db->exec("INSERT INTO users (username, password, role, p_dashboard, p_archive, p_control) VALUES ('Admin', 'admin123', 'Admin', 1, 1, 1)");
} else {
    $db->exec("UPDATE users SET p_dashboard=1, p_archive=1, p_control=1, role='Admin' WHERE username='Admin'");
}

// --- 2. التحكم (Logic) ---
if (isset($_GET['lang'])) { $_SESSION['lang'] = $_GET['lang']; header("Location: index.php"); exit(); }
$l = $_SESSION['lang'] ?? 'en'; 

if (isset($_POST['login'])) {
    $stmt = $db->prepare("SELECT * FROM users WHERE username = ? AND password = ?");
    $stmt->execute([$_POST['username'], $_POST['password']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user) {
        $_SESSION['user_id'] = $user['id']; $_SESSION['username'] = $user['username']; 
        $_SESSION['p_dashboard'] = $user['p_dashboard']; $_SESSION['p_archive'] = $user['p_archive']; $_SESSION['p_control'] = $user['p_control'];
        
        $default_view = $user['p_dashboard'] ? 'dashboard' : ($user['p_archive'] ? 'archive' : ($user['p_control'] ? 'control' : 'logout'));
        if($default_view == 'logout') { session_destroy(); header("Location: index.php?error=no_access"); exit(); }
        header("Location: index.php?view=$default_view"); exit();
    }
}
if (isset($_GET['logout'])) { session_destroy(); header("Location: index.php"); exit(); }

if (isset($_POST['add_user'])) {
    $role = isset($_POST['p_ctrl']) ? 'Admin' : 'User';
    $db->prepare("INSERT INTO users (username, password, role, p_dashboard, p_archive, p_control) VALUES (?, ?, ?, ?, ?, ?)")
       ->execute([$_POST['new_user'], $_POST['new_pass'], $role, isset($_POST['p_dash'])?1:0, isset($_POST['p_arch'])?1:0, isset($_POST['p_ctrl'])?1:0]);
    header("Location: index.php?view=control"); exit();
}

if (isset($_POST['save_edit_user'])) {
    $role = isset($_POST['e_ctrl']) ? 'Admin' : 'User';
    if (!empty($_POST['e_pass'])) {
        $db->prepare("UPDATE users SET username=?, password=?, role=?, p_dashboard=?, p_archive=?, p_control=? WHERE id=?")
           ->execute([$_POST['e_user'], $_POST['e_pass'], $role, isset($_POST['e_dash'])?1:0, isset($_POST['e_arch'])?1:0, isset($_POST['e_ctrl'])?1:0, $_POST['user_id']]);
    } else {
        $db->prepare("UPDATE users SET username=?, role=?, p_dashboard=?, p_archive=?, p_control=? WHERE id=?")
           ->execute([$_POST['e_user'], $role, isset($_POST['e_dash'])?1:0, isset($_POST['e_arch'])?1:0, isset($_POST['e_ctrl'])?1:0, $_POST['user_id']]);
    }
    header("Location: index.php?view=control"); exit();
}
if (isset($_GET['del_user'])) { $db->prepare("DELETE FROM users WHERE id=?")->execute([$_GET['del_user']]); header("Location: index.php?view=control"); exit(); }

if (isset($_POST['add_task'])) {
    $deadline = !empty($_POST['time']) ? (new DateTime($_POST['time']))->format('Y-m-d\TH:i:s\Z') : null;
    $db->prepare("INSERT INTO tasks (title, description, user_id, deadline, priority) VALUES (?, ?, ?, ?, ?)")->execute([$_POST['title'], $_POST['desc'], $_SESSION['user_id'], $deadline, $_POST['priority']]);
    header("Location: index.php?view=dashboard"); exit();
}
if (isset($_POST['save_edit_task'])) {
    $db->prepare("UPDATE tasks SET title=?, description=? WHERE id=?")->execute([$_POST['e_title'], $_POST['e_desc'], $_POST['task_id']]);
    header("Location: index.php?view=".$_POST['current_view']); exit();
}
if (isset($_GET['done'])) { 
    $db->prepare("UPDATE tasks SET status='Archived' WHERE id=?")->execute([$_GET['done']]); 
    header("Location: index.php?view=dashboard"); exit(); 
}
if (isset($_GET['restore'])) { 
    $db->prepare("UPDATE tasks SET status='Pending' WHERE id=?")->execute([$_GET['restore']]); 
    header("Location: index.php?view=archive"); exit(); 
}
if (isset($_GET['del_task'])) { $db->prepare("DELETE FROM tasks WHERE id=?")->execute([$_GET['del_task']]); header("Location: index.php?view=".$_GET['view']); exit(); }

// --- 3. الحسابات والبيانات ---
$view = $_GET['view'] ?? 'dashboard';

if (isset($_SESSION['user_id'])) {
    if ($view == 'dashboard' && !$_SESSION['p_dashboard']) $view = 'archive';
    if ($view == 'archive' && !$_SESSION['p_archive']) $view = 'control';
    if ($view == 'control' && !$_SESSION['p_control']) $view = 'dashboard';
}

$tasks = []; $total = 0; $done = 0; $prog = 0;
if (isset($_SESSION['user_id'])) {
    $total = $db->query("SELECT COUNT(*) FROM tasks WHERE user_id=".$_SESSION['user_id'])->fetchColumn();
    $done = $db->query("SELECT COUNT(*) FROM tasks WHERE user_id=".$_SESSION['user_id']." AND status='Archived'")->fetchColumn();
    $prog = ($total > 0) ? (int)(($done / $total) * 100) : 0;

    if ($view == 'dashboard') {
        $stmt = $db->prepare("SELECT * FROM tasks WHERE user_id = ? AND status = 'Pending' ORDER BY id DESC");
        $stmt->execute([$_SESSION['user_id']]); $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($view == 'archive') {
        $stmt = $db->prepare("SELECT * FROM tasks WHERE user_id = ? AND status = 'Archived' ORDER BY id DESC");
        $stmt->execute([$_SESSION['user_id']]); $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($view == 'control') {
        $all_users = $db->query("SELECT * FROM users ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>

<!DOCTYPE html>
<html lang="<?=$l?>" dir="<?=$l=='ar'?'rtl':'ltr'?>" data-theme="dark" data-color="blue">
<head>
    <meta charset="UTF-8">
    <title>Saber Ultra | V2</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;700;900&family=Tajawal:wght@400;500;700;900&display=swap" rel="stylesheet">
    <style>
        :root { 
            --accent: #00d2ff; 
            --high: #ff4b2b; --med: #ffb400; --low: #00f260;
            --anim: 0.3s ease-out;
        }
        
        [data-theme="dark"] {
            --bg: #050505; --card: #111111; --text: #ffffff; --border: #222; 
            --input-bg: #1a1a1a; --input-focus: #151515; --text-muted: #888;
        }
        [data-theme="light"] {
            --bg: #f2f2f7; --card: #ffffff; --text: #1a1a1a; --border: #e5e5ea; 
            --input-bg: #f8f8f8; --input-focus: #ffffff; --text-muted: #666;
        }

        [data-color="purple"] { --accent: #a100ff; }
        [data-color="gold"] { --accent: #ffcc00; }
        [data-color="red"] { --accent: #ff0044; }

        * { box-sizing: border-box; font-family: 'Poppins', 'Tajawal', sans-serif; outline: none; transition: background var(--anim), color var(--anim), border var(--anim), box-shadow var(--anim), transform var(--anim), opacity var(--anim); }
        body { background: var(--bg); color: var(--text); margin: 0; padding-bottom: 60px; overflow-x: hidden; }

        /* Header */
        header { direction: ltr; padding: 20px 40px; display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border); background: var(--bg); position: sticky; top:0; z-index: 1000; }
        .header-left { display: flex; align-items: center; gap: 30px; }
        .brand-box { display: flex; align-items: center; gap: 15px; text-decoration: none; color: var(--text); }
        .logo { width: 45px; height: 45px; border: 3px solid var(--accent); border-radius: 50%; display: flex; justify-content: center; align-items: center; font-weight: 900; font-size: 22px; color: var(--accent); box-shadow: 0 0 10px rgba(0,210,255,0.1); }
        .brand-box:hover .logo { transform: rotate(180deg); box-shadow: 0 0 20px var(--accent); }
        .brand-text { display: flex; flex-direction: column; line-height: 1.1; }
        .brand-title { font-weight: 900; font-size: 16px; letter-spacing: 0.5px; }
        .brand-sub { font-size: 10px; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: 1px; }

        nav { display: flex; gap: 8px; margin-inline-start: 20px; }
        .nav-link { text-decoration: none; color: var(--text-muted); padding: 10px 22px; border-radius: 50px; font-weight: 700; font-size: 13px; border: 1px solid var(--border); background: transparent; }
        .nav-link:hover { color: var(--text); border-color: var(--accent); box-shadow: 0 0 10px rgba(0, 210, 255, 0.15); transform: translateY(-1px); }
        .nav-link.active { background: var(--input-bg); color: var(--accent); border-color: var(--accent); box-shadow: 0 0 15px rgba(0, 210, 255, 0.2); }

        .header-right { display: flex; align-items: center; gap: 20px; }
        .logout-btn { color: var(--text-muted); text-decoration: none; font-weight: 600; font-size: 13px; letter-spacing: 1px; cursor: pointer; border:none; background:transparent; padding: 10px; border-radius: 10px; }
        .logout-btn:hover { color: var(--high); text-shadow: 0 0 10px rgba(255, 75, 43, 0.3); background: rgba(255,75,43,0.05); }

        /* Settings Hub */
        .settings-container { position: relative; }
        .settings-btn { cursor: pointer; font-size: 18px; color: var(--text-muted); background: transparent; border: none; padding: 5px; }
        .settings-btn:hover { color: var(--text); transform: rotate(45deg); }
        .settings-menu { position: absolute; top: 45px; right: 0; background: var(--card); border: 1px solid var(--border); padding: 20px; border-radius: 25px; display: none; flex-direction: column; gap: 20px; z-index: 1000; box-shadow: 0 10px 30px rgba(0,0,0,0.2); width: 220px; }
        .settings-menu.active { display: flex; animation: slideDown var(--anim) forwards; }
        @keyframes slideDown { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }
        .set-item { display: flex; justify-content: space-between; align-items: center; font-size: 13px; font-weight: 700; color: var(--text); }
        .set-btn { background: var(--input-bg); color: var(--text); border: 1px solid var(--border); padding: 6px 12px; border-radius: 50px; cursor: pointer; font-size: 12px; font-weight: 700; text-decoration: none; text-align: center; }
        .set-btn:hover { border-color: var(--accent); color: var(--accent); }
        .color-dot { width: 20px; height: 20px; border-radius: 50%; cursor: pointer; border: 2px solid transparent; }
        .color-dot:hover { transform: scale(1.1); border-color: var(--text); }

        /* Container & Progress */
        .container { max-width: 1200px; margin: 40px auto; padding: 0 20px; }
        .prog-container { background: var(--card); padding: 25px 35px; border-radius: 50px; border: 1px solid var(--border); margin-bottom: 30px; }
        .prog-header { display: flex; justify-content: space-between; font-weight: 900; margin-bottom: 15px; font-size: 15px; }
        .prog-track { background: var(--input-bg); height: 12px; border-radius: 50px; overflow: hidden; border: 1px solid var(--border); }
        .prog-fill { background: var(--accent); height: 100%; width: <?=$prog?>%; box-shadow: 0 0 15px var(--accent); }

        /* Form Row */
        .form-row { display: flex; gap: 12px; background: var(--card); padding: 15px; border-radius: 50px; border: 1px solid var(--border); margin-bottom: 50px; align-items: center; }
        input, select { background: var(--input-bg); border: 1px solid transparent; padding: 15px 25px; border-radius: 50px; color: var(--text); font-size: 14px; font-weight: 600; flex: 1; min-width: 120px; }
        input:focus, select:focus { border-color: var(--accent); background: var(--input-focus); box-shadow: inset 0 0 10px rgba(0,210,255,0.05); }
        input[type="time"] { flex: 0.5; text-align: center; color-scheme: dark; }
        [data-theme="light"] input[type="time"] { color-scheme: light; }
        .btn-launch { background: transparent; color: var(--text); border: 2px solid var(--text-muted); padding: 15px 40px; border-radius: 50px; font-weight: 900; cursor: pointer; text-transform: uppercase; font-size: 14px; letter-spacing: 1px; }
        .btn-launch:hover { background: var(--accent); color: #000; border-color: var(--accent); box-shadow: 0 0 15px rgba(0,210,255,0.3); transform: translateY(-1px); }

        /* Permissions Checkboxes */
        .perm-group { display: flex; gap: 15px; padding: 0 15px; align-items: center; flex-wrap: wrap; justify-content: center; }
        .perm-label { color: var(--text); font-size: 13px; font-weight: 600; display: flex; align-items: center; gap: 6px; cursor: pointer; background: var(--input-bg); padding: 10px 18px; border-radius: 50px; border: 1px solid var(--border); }
        .perm-label:hover { border-color: var(--accent); }

        /* 🚨 Task Grid & Fixed Cards 🚨 */
        .task-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 25px; }
        .task-card { background: var(--card); border-radius: 35px; padding: 25px 30px; border: 1px solid var(--border); display: flex; flex-direction: column; justify-content: space-between; position: relative; border-inline-start: 8px solid var(--p-color); }
        .task-card:hover { transform: translateY(-3px); border-color: var(--text-muted); box-shadow: 0 10px 25px rgba(0,0,0,0.15); }
        
        .card-top { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; min-height: 26px; }
        
        /* أيقونة التفاصيل ! */
        /* 🚨 أيقونة التفاصيل ! (مطلقة في الزاوية) 🚨 */
        .info-icon { position: absolute; top: 20px; right: 25px; cursor: pointer; width: 26px; height: 26px; border-radius: 50%; border: 1px solid var(--text-muted); color: var(--text-muted); display: flex; justify-content: center; align-items: center; font-weight: 900; font-size: 14px; transition: var(--anim); z-index: 10; }
        html[dir="rtl"] .info-icon { right: auto; left: 25px; } /* عشان تروح شمال لو الموقع عربي */
        .info-icon:hover { color: var(--accent); border-color: var(--accent); box-shadow: 0 0 10px rgba(0, 210, 255, 0.3); transform: scale(1.1); }
        
        /* ثبات حجم النص */
        .task-title { font-size: 18px; font-weight: 900; margin: 0 0 8px 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .task-desc { color: var(--text-muted); font-size: 13px; line-height: 1.6; margin: 0 0 20px 0; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .timer-text { color: var(--accent); font-weight: 900; font-size: 12px; background: rgba(0,210,255,0.05); padding: 6px 12px; border-radius: 50px; display: inline-block; border: 1px solid rgba(0,210,255,0.1); }

        /* 🚨 Card Actions (Transparent default -> Colorful Hover) 🚨 */
        .card-actions { display: flex; gap: 10px; margin-top: 20px; border-top: 1px solid var(--border); padding-top: 20px; }
        .btn-action { flex: 1; text-align: center; text-decoration: none; padding: 12px 0; border-radius: 50px; font-size: 12px; font-weight: 900; text-transform: uppercase; border: 1px solid var(--text-muted); color: var(--text); background: transparent; cursor: pointer; }
        
        .btn-done:hover { background: #00f260; color: #000; border-color: #00f260; box-shadow: 0 5px 15px rgba(0, 242, 96, 0.3); transform: translateY(-2px); }
        .btn-edit:hover { background: #ffb400; color: #000; border-color: #ffb400; box-shadow: 0 5px 15px rgba(255, 180, 0, 0.3); transform: translateY(-2px); }
        .btn-del:hover { background: #ff4b2b; color: #fff; border-color: #ff4b2b; box-shadow: 0 5px 15px rgba(255, 75, 43, 0.3); transform: translateY(-2px); }
        .btn-archive:hover { background: var(--accent); color: #000; border-color: var(--accent); box-shadow: 0 5px 15px rgba(0, 210, 255, 0.3); transform: translateY(-2px); }
        .btn-undo:hover { background: #fff; color: #000; border-color: #fff; transform: translateY(-2px); }
        .btn-restore:hover { background: #ffb400; color: #000; border-color: #ffb400; box-shadow: 0 5px 15px rgba(255, 180, 0, 0.3); transform: translateY(-2px); }

        /* Users Lists */
        .user-list { display: flex; flex-direction: column; gap: 15px; }
        .user-row { background: var(--card); padding: 15px 30px; border-radius: 50px; border-inline-start: 8px solid var(--accent); border-top: 1px solid var(--border); border-bottom: 1px solid var(--border); border-right: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; }
        .user-row:hover { border-color: var(--text-muted); transform: translateX(3px); box-shadow: 0 5px 15px rgba(0,0,0,0.05); }
        .user-row .card-actions { margin-top: 0; border-top: none; padding-top: 0; width: 280px; }

        /* Modals */
        .modal-overlay { position: fixed; top:0; left:0; width:100%; height:100%; background: rgba(0,0,0,0.5); backdrop-filter: blur(5px); display: none; justify-content: center; align-items: center; z-index: 2000; opacity: 0; visibility: hidden; }
        .modal-overlay.active { display: flex; opacity: 1; visibility: visible; }
        .modal-content { background: var(--card); padding: 35px; border-radius: 35px; border: 1px solid var(--border); width: 450px; transform: scale(0.95); box-shadow: 0 15px 40px rgba(0,0,0,0.3); }
        .modal-overlay.active .modal-content { transform: scale(1); }

        /* Toggle Switches */
        .perm-list { display: flex; flex-direction: column; gap: 15px; margin-top: 15px; }
        .perm-item { display: flex; justify-content: space-between; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--border); }
        .perm-item:last-child { border-bottom: none; }
        .perm-text h4 { margin: 0 0 4px 0; font-size: 15px; font-weight: 700; color: var(--text); }
        .perm-text p { margin: 0; font-size: 11px; color: var(--text-muted); }
        .switch { position: relative; display: inline-block; width: 44px; height: 24px; flex-shrink: 0; }
        .switch input { opacity: 0; width: 0; height: 0; }
        .slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: var(--input-bg); border: 1px solid var(--border); border-radius: 34px; transition: .3s; }
        .slider:before { position: absolute; content: ""; height: 16px; width: 16px; left: 3px; bottom: 3px; background-color: var(--text-muted); border-radius: 50%; transition: .3s; }
        input:checked + .slider { background-color: var(--accent); border-color: var(--accent); }
        input:checked + .slider:before { transform: translateX(20px); background-color: #000; }
    </style>
</head>
<body data-color="<?= $_SESSION['color'] ?? 'blue' ?>">

<?php if(!isset($_SESSION['user_id'])): ?>
    <div style="height: 100vh; display: flex; justify-content: center; align-items: center; background: linear-gradient(to bottom, #000000 0%, #3a0000 100%);">
        <form method="POST" style="background:var(--card); padding:50px; border-radius:50px; width:400px; text-align:center; border:1px solid var(--border); box-shadow: 0 10px 40px rgba(0,0,0,0.05);">
            <img src="logo.png" alt="Saber Group" style="width: 100px; height: 100px; object-fit: contain; margin: 0 auto 20px; display: block; transition: var(--anim);">
            <h1 style="margin-bottom:10px; font-weight:900;">Saber Group</h1>
            <p style="color:var(--text-muted); font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:1px; margin-bottom:30px;">Task Management</p>
            <input name="username" placeholder="Username" style="margin-bottom:15px; width:100%; text-align:center;" required>
            <input type="password" name="password" placeholder="Password" style="margin-bottom:30px; width:100%; text-align:center;" required>
            <button name="login" class="btn-launch" style="width:100%">LOGIN</button>
            <?php if(isset($_GET['error']) && $_GET['error']=='no_access') echo "<p style='color:var(--high); margin-top:15px; font-size:12px;'>Access Denied. No permissions assigned.</p>"; ?>
        </form>
    </div>
<?php else: ?>

    <header>
        <div class="header-left" dir="<?=$l=='ar'?'rtl':'ltr'?>">
            <a href="index.php" class="brand-box">
                <div class="logo">S</div>
                <div class="brand-text">
                    <span class="brand-title">Saber Group</span>
                    <span class="brand-sub">Task Management</span>
                </div>
            </a>
            <nav>
                <?php if($_SESSION['p_control']): ?><a href="?view=control" class="nav-link <?=$view=='control'?'active':''?>"><?=$l=='ar'?'لوحة التحكم':'Control Center'?></a><?php endif; ?>
                <?php if($_SESSION['p_dashboard']): ?><a href="?view=dashboard" class="nav-link <?=$view=='dashboard'?'active':''?>"><?=$l=='ar'?'الرئيسية':'Dashboard'?></a><?php endif; ?>
                <?php if($_SESSION['p_archive']): ?><a href="?view=archive" class="nav-link <?=$view=='archive'?'active':''?>"><?=$l=='ar'?'الأرشيف':'Archive'?></a><?php endif; ?>
            </nav>
        </div>

        <div class="header-right">
            <div class="settings-container">
                <button class="settings-btn" onclick="toggleSettings(event)">⚙️</button>
                <div class="settings-menu" id="settingsMenu" dir="<?=$l=='ar'?'rtl':'ltr'?>">
                    <div class="set-item">
                        <span><?=$l=='ar'?'اللغة':'Language'?></span>
                        <a href="?lang=<?=$l=='ar'?'en':'ar'?>" class="set-btn"><?=$l=='ar'?'English':'عربي'?></a>
                    </div>
                    <div class="set-item">
                        <span><?=$l=='ar'?'المظهر':'Theme'?></span>
                        <button class="set-btn" onclick="toggleDarkMode()" id="themeToggleBtn"><?=$l=='ar'?'نهاري ☀️':'Light ☀️'?></button>
                    </div>
                    <div class="set-item" style="border-top: 1px solid var(--border); padding-top: 15px; margin-top: 5px;">
                        <span><?=$l=='ar'?'اللون':'Accent'?></span>
                        <div style="display:flex; gap:10px;">
                            <div class="color-dot" style="background:#00d2ff" onclick="setTheme('blue')"></div>
                            <div class="color-dot" style="background:#a100ff" onclick="setTheme('purple')"></div>
                            <div class="color-dot" style="background:#ffcc00" onclick="setTheme('gold')"></div>
                            <div class="color-dot" style="background:#ff0044" onclick="setTheme('red')"></div>
                        </div>
                    </div>
                </div>
            </div>
            <button class="logout-btn" onclick="openLogoutModal()">LOGOUT</button>
        </div>
    </header>

    <div class="container" dir="<?=$l=='ar'?'rtl':'ltr'?>">
        
        <?php if($view != 'control'): ?>
        <div class="prog-container">
            <div class="prog-header"><span style="color:var(--text-muted);"><?=$l=='ar'?'نسبة الإنجاز (المهام الحالية)':'Missions Progress (Active)'?></span><span style="color:var(--accent);"><?=$prog?>%</span></div>
            <div class="prog-track"><div class="prog-fill"></div></div>
        </div>
        <?php endif; ?>

        <?php if($view == 'dashboard'): ?>
        <form class="form-row" method="POST">
            <input name="title" placeholder="<?=$l=='ar'?'عنوان المهمة':'Mission Title'?>" required>
            <input name="desc" placeholder="<?=$l=='ar'?'التفاصيل':'Details'?>">
            <select name="priority">
                <option value="Low"><?=$l=='ar'?'عادي':'Low'?> 🟢</option>
                <option value="Medium" selected><?=$l=='ar'?'متوسط':'Medium'?> 🟡</option>
                <option value="High"><?=$l=='ar'?'عاجل':'High'?> 🔴</option>
            </select>
            <input type="time" name="time">
            <button name="add_task" class="btn-launch"><?=$l=='ar'?'إطلاق':'LAUNCH'?></button>
        </form>
        <?php endif; ?>

        <?php if($view == 'control' && $_SESSION['p_control']): ?>
        <form method="POST" class="form-row" style="flex-wrap: wrap; border-radius:35px; justify-content: center; padding:25px;">
            <div style="display:flex; gap:15px; width:100%; margin-bottom:15px;">
                <input name="new_user" placeholder="Username" required>
                <input name="new_pass" placeholder="Password" required>
            </div>
            <div class="perm-group" style="width:100%;">
                <label class="perm-label"><input type="checkbox" name="p_dash" checked> Dashboard</label>
                <label class="perm-label"><input type="checkbox" name="p_arch" checked> Archive</label>
                <label class="perm-label" style="border-color:var(--high);"><input type="checkbox" name="p_ctrl"> Control Center</label>
            </div>
            <button name="add_user" class="btn-launch" style="margin-top:15px; width:100%;">ADD USER</button>
        </form>

        <div class="user-list">
            <?php foreach($all_users as $u): ?>
                <div class="user-row" style="border-inline-start-color: <?=$u['role']=='Admin'?'var(--high)':'var(--accent)'?>;">
                    <div style="display:flex; align-items:center; gap:20px;">
                        <div class="logo" style="width:40px; height:40px; font-size:16px;">👤</div>
                        <div>
                            <h3 style="margin:0; font-size:16px;"><?=$u['username']?></h3>
                            <div style="font-size:11px; color:var(--text-muted); margin-top:4px; display:flex; gap:8px;">
                                <?=$u['p_dashboard']?'<span style="color:var(--accent)">Dash</span>':''?>
                                <?=$u['p_archive']?'<span style="color:var(--accent)">Arch</span>':''?>
                                <?=$u['p_control']?'<span style="color:var(--high)">Admin</span>':''?>
                            </div>
                        </div>
                    </div>
                    <div class="card-actions">
                        <button type="button" class="btn-action btn-edit" onclick="openUserModal(<?=$u['id']?>, '<?=$u['username']?>', <?=$u['p_dashboard']?>, <?=$u['p_archive']?>, <?=$u['p_control']?>)">EDIT</button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if($view != 'control'): ?>
        <div class="task-grid">
            <?php foreach($tasks as $t): 
                $pc = ($t['priority'] == 'High') ? 'var(--high)' : (($t['priority'] == 'Medium') ? 'var(--med)' : 'var(--low)');
            ?>
                <div class="task-card" style="--p-color: <?=$pc?>;">
                    <div>
                        <div class="info-icon" onclick="openInfoModal('<?=htmlspecialchars($t['title'], ENT_QUOTES)?>', '<?=htmlspecialchars($t['description'], ENT_QUOTES)?>')">!</div>
                        
                        <div class="card-top">
                            <?php if($t['deadline']): ?>
                                <div class="timer-text" data-time="<?=$t['deadline']?>">⏳ 00:00:00</div>
                            <?php else: ?>
                                <div></div>
                            <?php endif; ?>
                        </div>
                        <h3 class="task-title"><?=$t['title']?></h3>
                        <p class="task-desc"><?=$t['description']?></p>
                    </div>

                    <div class="card-actions">
                        <?php if($view == 'dashboard'): ?>
                            <a href="?done=<?=$t['id']?>" class="btn-action btn-done">DONE</a>
                            <button type="button" class="btn-action btn-edit" onclick="openTaskModal(<?=$t['id']?>, '<?=htmlspecialchars($t['title'], ENT_QUOTES)?>', '<?=htmlspecialchars($t['description'], ENT_QUOTES)?>')">EDIT</button>
                        <?php elseif($view == 'archive'): ?>
                            <a href="?restore=<?=$t['id']?>" class="btn-action btn-restore">RESTORE</a>
                        <?php endif; ?>
                        <a href="?del_task=<?=$t['id']?>&view=<?=$view?>" class="btn-action btn-del" onclick="return confirm('Delete Task?');">DEL</a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <div id="logoutModal" class="modal-overlay">
        <div class="modal-content" style="text-align:center; width:350px;">
            <h2 style="margin-top:0;"><?=$l=='ar'?'تسجيل الخروج':'Logout'?> 👋</h2>
            <p style="color:var(--text-muted); font-size:14px; margin-bottom:25px;"><?=$l=='ar'?'هل أنت متأكد من مغادرة النظام؟':'Are you sure you want to leave?'?></p>
            <div style="display:flex; gap:10px;">
                <a href="?logout=1" class="btn-launch" style="flex:1; background:var(--high); color:#fff; border-color:var(--high); text-align:center; text-decoration:none; padding:12px; font-size:13px;"><?=$l=='ar'?'نعم، خروج':'Yes, Logout'?></a>
                <button type="button" class="btn-launch" style="flex:1; background:var(--input-bg); color:var(--text); border-color:var(--border); padding:12px; font-size:13px;" onclick="document.getElementById('logoutModal').classList.remove('active')"><?=$l=='ar'?'إلغاء':'Cancel'?></button>
            </div>
        </div>
    </div>

    <div id="infoModal" class="modal-overlay">
        <div class="modal-content" dir="<?=$l=='ar'?'rtl':'ltr'?>" style="width: 50vw; min-width: 340px; max-width: 800px; max-height: 85vh; display: flex; flex-direction: column;">
            <h2 id="info_title" style="margin-top:0; border-bottom:1px solid var(--border); padding-bottom:15px; word-wrap: break-word; max-height: 150px; overflow-y: auto; flex-shrink: 0;"></h2>
            <div style="flex-grow: 1; overflow-y: auto; padding-right: 10px; margin-bottom: 20px;">
                <p id="info_desc" style="color:var(--text-muted); font-size:15px; line-height:1.8; word-wrap: break-word; margin: 0; white-space: pre-wrap;"></p>
            </div>
            <div style="display:flex; flex-shrink: 0;">
                <button type="button" class="btn-launch" style="width:100%; border-radius: 50px;" onclick="document.getElementById('infoModal').classList.remove('active')"><?=$l=='ar'?'إغلاق':'Close'?></button>
            </div>
        </div>
    </div>

    <div id="taskModal" class="modal-overlay">
        <div class="modal-content" dir="<?=$l=='ar'?'rtl':'ltr'?>">
            <h2 style="margin-top:0; border-bottom:1px solid var(--border); padding-bottom:15px;">Edit Mission ✏️</h2>
            <form method="POST" style="display:flex; flex-direction:column; gap:20px;">
                <input type="hidden" name="task_id" id="e_task_id">
                <input type="hidden" name="current_view" value="<?=$view?>">
                <input name="e_title" id="e_task_title" required>
                <input name="e_desc" id="e_task_desc">
                <div style="display:flex; gap:15px; margin-top:10px;">
                    <button type="submit" name="save_edit_task" class="btn-launch" style="flex:1; padding:15px;">SAVE CHANGES</button>
                    <button type="button" class="btn-launch" style="flex:1; background:transparent; color:var(--text-muted); border-color:var(--text-muted); padding:15px;" onclick="document.getElementById('taskModal').classList.remove('active')">CANCEL</button>
                </div>
            </form>
        </div>
    </div>

    <div id="userModal" class="modal-overlay">
        <div class="modal-content" dir="<?=$l=='ar'?'rtl':'ltr'?>" style="width: 520px; padding: 40px;">
            <h2 style="margin-top:0; font-size: 24px; font-weight: 900; margin-bottom: 25px;">Edit User</h2>
            <form method="POST">
                <input type="hidden" name="user_id" id="e_user_id">
                
                <div style="display:flex; gap:15px; margin-bottom: 25px;">
                    <input name="e_user" id="e_username" placeholder="Username" required style="flex:1;">
                    <input name="e_pass" placeholder="New Password (Optional)" style="flex:1;">
                </div>

                <h3 style="font-size: 13px; color: var(--text-muted); margin-bottom: 5px; text-transform: uppercase; letter-spacing: 1px;">Permissions</h3>
                <div class="perm-list">
                    <div class="perm-item">
                        <div class="perm-text">
                            <h4>Dashboard</h4>
                            <p>Can view active missions and progress.</p>
                        </div>
                        <label class="switch"><input type="checkbox" name="e_dash" id="e_dash_check"><span class="slider"></span></label>
                    </div>
                    <div class="perm-item">
                        <div class="perm-text">
                            <h4>Archive</h4>
                            <p>Can access completed and archived missions.</p>
                        </div>
                        <label class="switch"><input type="checkbox" name="e_arch" id="e_arch_check"><span class="slider"></span></label>
                    </div>
                    <div class="perm-item">
                        <div class="perm-text">
                            <h4>Control Center</h4>
                            <p>Admin access to manage users and system.</p>
                        </div>
                        <label class="switch"><input type="checkbox" name="e_ctrl" id="e_ctrl_check"><span class="slider"></span></label>
                    </div>
                </div>

                <div style="display:flex; justify-content: space-between; align-items: center; margin-top: 30px; padding-top: 25px; border-top: 1px solid var(--border);">
                    <a href="#" id="e_del_user_btn" class="btn-action" style="color: var(--high); border: 1px solid var(--high); padding: 12px 20px; text-decoration: none; border-radius: 50px; display: flex; align-items: center; gap: 8px; flex: none;" onclick="return confirm('Delete this user?');">🗑️ Delete user</a>
                    
                    <div style="display:flex; gap:10px;">
                        <button type="button" class="btn-launch" style="background:transparent; color:var(--text); border: 1px solid var(--border); padding:12px 25px; border-radius: 50px;" onclick="document.getElementById('userModal').classList.remove('active')">Cancel</button>
                        <button type="submit" name="save_edit_user" class="btn-launch" style="background:var(--text); color:var(--bg); border: none; padding:12px 25px; border-radius: 50px;">Save changes</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<script>
    function toggleSettings(e) { e.stopPropagation(); document.getElementById('settingsMenu').classList.toggle('active'); }
    document.addEventListener('click', function(e) { const menu = document.getElementById('settingsMenu'); if (menu && menu.classList.contains('active') && !e.target.closest('.settings-container')) { menu.classList.remove('active'); } });

    const isArabic = '<?=$l?>' === 'ar';
    let currentMode = localStorage.getItem('saber_mode') || 'dark';
    document.documentElement.setAttribute('data-theme', currentMode);
    updateThemeBtn();

    function toggleDarkMode() {
        currentMode = currentMode === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', currentMode);
        localStorage.setItem('saber_mode', currentMode);
        updateThemeBtn();
    }
    function updateThemeBtn() {
        const btn = document.getElementById('themeToggleBtn');
        if(btn) { btn.innerHTML = currentMode === 'dark' ? (isArabic ? 'نهاري ☀️' : 'Light ☀️') : (isArabic ? 'ليلي 🌙' : 'Dark 🌙'); }
    }

    const currentColor = localStorage.getItem('saber_color_theme') || 'blue';
    document.documentElement.setAttribute('data-color', currentColor);
    function setTheme(color) { document.documentElement.setAttribute('data-color', color); localStorage.setItem('saber_color_theme', color); document.getElementById('settingsMenu').classList.remove('active'); }

    setInterval(() => {
        document.querySelectorAll("[data-time]").forEach(el => {
            const diff = new Date(el.dataset.time).getTime() - new Date().getTime();
            if (diff <= 0) { el.innerHTML = "Expired ⛔"; el.style.color = "var(--high)"; el.style.borderColor = "rgba(255,75,43,0.2)"; el.style.background = "rgba(255,75,43,0.05)"; return; }
            const h = Math.floor(diff / 3600000), m = Math.floor((diff % 3600000) / 60000), s = Math.floor((diff % 60000) / 1000);
            el.innerHTML = `⏳ ${h}h ${m}m ${s}s`;
        });
    }, 1000);

    function openLogoutModal() { document.getElementById('logoutModal').classList.add('active'); }
    function openTaskModal(id, title, desc) { document.getElementById('e_task_id').value = id; document.getElementById('e_task_title').value = title; document.getElementById('e_task_desc').value = desc; document.getElementById('taskModal').classList.add('active'); }
    
    function openUserModal(id, username, p_dash, p_arch, p_ctrl) { 
        document.getElementById('e_user_id').value = id; 
        document.getElementById('e_username').value = username; 
        document.getElementById('e_dash_check').checked = (p_dash == 1); 
        document.getElementById('e_arch_check').checked = (p_arch == 1); 
        document.getElementById('e_ctrl_check').checked = (p_ctrl == 1); 
        
        const delBtn = document.getElementById('e_del_user_btn');
        if (username === 'Admin') {
            delBtn.style.display = 'none';
        } else {
            delBtn.style.display = 'flex';
            delBtn.href = '?del_user=' + id;
        }
        document.getElementById('userModal').classList.add('active'); 
    }

    // 🚨 دالة تشغيل صندوق التفاصيل 🚨
    function openInfoModal(title, desc) { 
        document.getElementById('info_title').innerText = title; 
        document.getElementById('info_desc').innerText = desc || '<?=$l=='ar'?'لا توجد تفاصيل إضافية.':'No details provided.'?>'; 
        document.getElementById('infoModal').classList.add('active'); 
    }
</script>
</body>
</html>
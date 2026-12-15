<?php
if (session_status() === PHP_SESSION_NONE) {
  ini_set('session.use_strict_mode', '1');
  ini_set('session.use_only_cookies', '1');
  session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Lax',
  ]);
  session_start();
}
try {
  $dbHost = getenv('ICT_ASSIST_DB_HOST') ?: 'localhost';
  $dbName = getenv('ICT_ASSIST_DB_NAME') ?: 'ict_assist';
  $dbUser = getenv('ICT_ASSIST_DB_USER') ?: 'root';
  $dbPassword = getenv('ICT_ASSIST_DB_PASSWORD') ?: '';
  $pdo = new PDO("mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4", $dbUser, $dbPassword, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]);
} catch (PDOException $e) {
  error_log('Database connection failed: ' . $e->getMessage());
  http_response_code(500);
  exit('Database connection unavailable. Please contact the ICT administrator.');
}
function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function q($sql, $p = []){ global $pdo; $s = $pdo->prepare($sql); $s->execute($p); return $s; }
function me($refresh = false){
  if (empty($_SESSION['u']['id'])) return null;
  static $cached = null;
  if ($refresh) $cached = null;
  if ($cached !== null) return $cached;
  try {
    $row = q("SELECT id, name, full_name, email, role, avatar, profile_image FROM users WHERE id=? AND is_active=1", [$_SESSION['u']['id']])->fetch();
    if ($row) {
      $_SESSION['u'] = array_merge($_SESSION['u'], $row);
      $cached = $_SESSION['u'];
      return $cached;
    }
    // Account deactivated or deleted: invalidate session
    $_SESSION['u'] = null;
    unset($_SESSION['u']);
    $cached = null;
    return null;
  } catch (Exception $e) {
    error_log('me() lookup error: ' . $e->getMessage());
  }
  return $_SESSION['u'] ?? null;
}
function refreshMe(){ return me(true); }
function need($role = null){
  $u = me();
  if (!$u) {
    if ($role === 'coordinator' || $role === 'staff') {
      header('Location: staff-login.php');
    } else {
      header('Location: login.html');
    }
    exit;
  }
  if ($role && $u['role'] !== $role) {
    http_response_code(403);
    head('Access Denied');
    echo '<div class="max-w-md mx-auto mt-12 bg-white rounded-3xl p-8 border border-slate-200 text-center shadow-sm">
            <div class="w-14 h-14 bg-rose-50 text-rose-500 rounded-2xl flex items-center justify-center mx-auto mb-3">
              <i data-lucide="shield-alert" class="w-7 h-7"></i>
            </div>
            <h2 class="text-lg font-bold text-slate-800">Permission Restricted</h2>
            <p class="text-xs text-slate-500 mt-2 leading-relaxed">This section is restricted to authorized '.e(ucfirst($role)).' accounts. Your current account permissions do not grant access to this feature.</p>
            <a href="dashboard.php" class="inline-flex items-center gap-2 mt-5 bg-slate-900 text-white font-semibold text-xs px-5 py-2.5 rounded-xl hover:bg-slate-800 transition">Return to My Dashboard</a>
          </div>';
    foot();
    exit;
  }
}
function csrf(){ return $_SESSION['t'] ?? ($_SESSION['t'] = bin2hex(random_bytes(16))); }
function check(){
  if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $token = $_POST['t'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($token) || $token === '' || !hash_equals(csrf(), $token)) {
      $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
             || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);
      http_response_code(403);
      if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Invalid or expired security token. Please refresh the page and try again.']);
      } else {
        echo 'Invalid or expired security token. Please go back, refresh the page, and try again.';
      }
      exit;
    }
  }
}
function tok(){ return '<input type="hidden" name="t" value="'.csrf().'">'; }
function validateAndSaveUpload($file, $prefix = 'file_', $allowPdf = false, $maxBytes = 10485760){
  if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    return ['success' => false, 'error' => 'File upload failed. Please choose a valid file.'];
  }
  if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxBytes) {
    $mb = round($maxBytes / (1024 * 1024));
    return ['success' => false, 'error' => "File size must be under {$mb}MB."];
  }
  $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
  $allowedMimeToExt = [
    'image/jpeg' => ['jpg', 'jpeg'],
    'image/png'  => ['png'],
    'image/gif'  => ['gif'],
    'image/webp' => ['webp'],
  ];
  if ($allowPdf) {
    $allowedMimeToExt['application/pdf'] = ['pdf'];
  }
  $finfo = new finfo(FILEINFO_MIME_TYPE);
  $mime = $finfo->file($file['tmp_name']);
  if (!$mime || !isset($allowedMimeToExt[$mime]) || !in_array($ext, $allowedMimeToExt[$mime], true)) {
    return ['success' => false, 'error' => $allowPdf ? 'Invalid file type. Allowed: JPG, PNG, GIF, WEBP, or PDF.' : 'Invalid image type. Allowed: JPG, PNG, GIF, or WEBP.'];
  }
  if ($mime !== 'application/pdf' && @getimagesize($file['tmp_name']) === false) {
    return ['success' => false, 'error' => 'The selected file is not a valid image.'];
  }
  $uploadDir = __DIR__ . '/uploads';
  if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
    return ['success' => false, 'error' => 'Server upload directory is unavailable.'];
  }
  $filename = $prefix . bin2hex(random_bytes(8)) . '.' . $ext;
  if (!move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $filename)) {
    return ['success' => false, 'error' => 'Failed to save uploaded file.'];
  }
  return ['success' => true, 'filename' => $filename];
}
function notify($uid, $tid, $title, $sub, $type = 'info', $prefKey = null){
  $allowedPrefs = ['ticket_status_changes', 'tech_assigned'];
  if ($prefKey && in_array($prefKey, $allowedPrefs, true)) {
    try {
      $pref = q("SELECT `$prefKey` FROM notification_settings WHERE user_id=?", [$uid])->fetch();
      if ($pref && isset($pref[$prefKey]) && (int)$pref[$prefKey] === 0) {
        return; // User opted out in notification settings
      }
    } catch (Exception $e) {}
  }
  q("INSERT INTO notifications(user_id,ticket_id,title,subtitle,type) VALUES(?,?,?,?,?)", [$uid,$tid,$title,$sub,$type]);
}

function assignTechnician($ticketId, $techId, $coordinatorUser = null){
  if (!$coordinatorUser) {
    $coordinatorUser = me();
  }
  $id = (int)$ticketId;
  $techId = (int)$techId;

  $t = q("SELECT v.*, t.created_by uid, t.assigned_tech_id FROM v_tickets v JOIN tickets t ON t.id=v.id WHERE v.id=?", [$id])->fetch();
  if (!$t || $t['status'] === 'Resolved') {
    return ['success' => false, 'error' => 'Ticket not found or already resolved'];
  }

  $tc = q("SELECT te.id, te.user_id, us.name, te.specialization FROM technicians te JOIN users us ON us.id=te.user_id WHERE te.id=?", [$techId])->fetch();
  if (!$tc) {
    return ['success' => false, 'error' => 'Technician not found'];
  }

  $oldTechId = $t['assigned_tech_id'];
  $isReassign = (!empty($oldTechId) && (int)$oldTechId !== (int)$tc['id']);

  q("UPDATE tickets SET assigned_tech_id=?, status='In Progress' WHERE id=?", [$tc['id'], $id]);

  $actionText = $isReassign ? 'Reassigned to ' . $tc['name'] : 'Assigned to ' . $tc['name'];
  q("INSERT INTO ticket_updates(ticket_id, author_id, note, new_status) VALUES(?, ?, ?, 'In Progress')", 
    [$id, $coordinatorUser['id'], $actionText]);

  // 1. Notify newly assigned Staff
  notify(
    $tc['user_id'], 
    $id, 
    "New task assigned #TX-$id", 
    "Helpdesk Coordinator {$coordinatorUser['name']} assigned you to '{$t['title']}' ({$t['category']} · {$t['priority']} priority · {$t['branch']}).", 
    $t['priority'] === 'High' ? 'warning' : 'info',
    'tech_assigned'
  );

  // 2. Notify Employee
  if ($isReassign) {
    notify(
      $t['uid'], 
      $id, 
      "Technician reassigned for ticket #TX-$id", 
      "Helpdesk Coordinator reassigned your request to {$tc['name']} ({$tc['specialization']} Technician).", 
      'info',
      'tech_assigned'
    );
  } else {
    notify(
      $t['uid'], 
      $id, 
      "Technician assigned to your ticket #TX-$id", 
      "Coordinator assigned {$tc['name']} ({$tc['specialization']} Technician) to attend to your request.", 
      'info',
      'tech_assigned'
    );
  }

  // 3. Notify previous staff if reassigning
  if ($isReassign) {
    $oldTech = q("SELECT te.user_id FROM technicians te WHERE te.id=?", [$oldTechId])->fetch();
    if ($oldTech && !empty($oldTech['user_id'])) {
      notify(
        $oldTech['user_id'],
        $id,
        "Task #TX-$id reassigned",
        "Ticket '{$t['title']}' has been reassigned to {$tc['name']} by Coordinator {$coordinatorUser['name']}.",
        'info',
        'tech_assigned'
      );
    }
  }

  // 4. Audit notify other coordinators
  foreach (q("SELECT id FROM users WHERE role='coordinator' AND id != ?", [$coordinatorUser['id']])->fetchAll() as $c) {
    notify(
      $c['id'],
      $id,
      "Ticket #TX-$id assigned to {$tc['name']}",
      "Assigned by {$coordinatorUser['name']}. Status set to In Progress.",
      'info'
    );
  }

  return ['success' => true, 'tech_name' => $tc['name'], 'is_reassign' => $isReassign];
}

function badge($s){
  $map = [
    'pending' => 'bg-amber-50 text-amber-700 border border-amber-200',
    'inprogress' => 'bg-emerald-50 text-emerald-700 border border-emerald-200',
    'resolved' => 'bg-blue-50 text-blue-700 border border-blue-200',
    'high' => 'bg-rose-50 text-rose-700 border border-rose-200',
    'medium' => 'bg-amber-50 text-amber-700 border border-amber-200',
    'low' => 'bg-slate-100 text-slate-600 border border-slate-200',
  ];
  $k = strtolower(str_replace(' ','',$s));
  $cls = $map[$k] ?? 'bg-slate-100 text-slate-600 border border-slate-200';
  return '<span class="inline-block px-2.5 py-0.5 rounded-full text-[11px] font-semibold '.$cls.'">'.e($s).'</span>';
}

function initials($name){
  $parts = preg_split('/[\s\._-]+/', trim((string)$name));
  $in = '';
  foreach ($parts as $p) {
    if ($p !== '') $in .= strtoupper($p[0]);
    if (strlen($in) >= 2) break;
  }
  return $in ?: 'US';
}

function head($t){
  $u = me();
  $n = 0;
  if ($u) {
    $n = (int)q("SELECT COUNT(*) c FROM notifications WHERE user_id=? AND is_read=0", [$u['id']])->fetch()['c'];
  }
  $initials = $u ? initials($u['name']) : 'US';
  $cur = basename($_SERVER['PHP_SELF'] ?? '');

  $role = $u['role'] ?? 'employee';
  $secBarGradient = $role === 'coordinator' ? 'linear-gradient(#7e22ce, #c084fc)' : ($role === 'staff' ? 'linear-gradient(#059669, #34d399)' : 'linear-gradient(#1D5BDB, #60A5FA)');
  $liftShadow = $role === 'coordinator' ? 'rgba(126,34,206,.28)' : ($role === 'staff' ? 'rgba(5,150,105,.25)' : 'rgba(29,91,219,.25)');
  $focusOutline = $role === 'coordinator' ? '#7e22ce' : ($role === 'staff' ? '#059669' : '#1D5BDB');

  echo '<!DOCTYPE html>';
  echo '<html lang="en">';
  echo '<head>';
  echo '<meta charset="UTF-8">';
  echo '<meta name="viewport" content="width=device-width, initial-scale=1.0">';
  echo '<title>'.e($t).' - ICT Assist</title>';
  echo '<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Space+Grotesk:wght@500;700&display=swap" rel="stylesheet">';
  echo '<script src="https://cdn.tailwindcss.com"></script>';
  echo '<script src="https://unpkg.com/lucide@latest"></script>';
  echo '<script src="shared.js"></script>';
  echo '<link rel="stylesheet" href="assets/style.css">';
  echo '<script>';
  echo 'tailwind.config = { theme: { extend: {';
  echo '  fontFamily: { sans: [\'"DM Sans"\', \'system-ui\', \'sans-serif\'], display: [\'"Space Grotesk"\', \'sans-serif\'] },';
  echo '  colors: { neon: \'#1D5BDB\', pink: \'#F59E0B\', lime: \'#059669\' }';
  echo '} } };';
  echo '</script>';
  echo '<style>';
  echo 'body { background: #F4F6FB; }';
  echo '.card { background: #fff; border: 1px solid #E2E8F0; box-shadow: 0 1px 3px rgba(15,23,42,.06); }';
  echo '.pulse-dot { animation: pulse 2s ease-in-out infinite; }';
  echo '@keyframes pulse { 50% { opacity: .35; } }';
  echo '@media (prefers-reduced-motion: reduce) { .pulse-dot { animation: none; } }';
  echo '.reveal { opacity: 0; transform: translateY(14px); animation: up .6s cubic-bezier(.2,.7,.2,1) forwards; animation-delay: var(--d, 0s); }';
  echo '@keyframes up { to { opacity: 1; transform: none; } }';
  echo '.lift { transition: transform .25s ease, box-shadow .25s ease, border-color .25s ease; }';
  echo '.lift:hover { transform: translateY(-4px); box-shadow: 0 12px 24px -8px '.$liftShadow.'; }';
  echo '.ping-ring { animation: ping 2s cubic-bezier(0,0,.2,1) infinite; }';
  echo '@keyframes ping { 75%, 100% { transform: scale(1.8); opacity: 0; } }';
  echo '.sec-title { display: flex; align-items: center; gap: .6rem; font-family: \'Space Grotesk\', sans-serif; font-weight: 700; color: #0f172a; font-size: 1rem; margin-bottom: .75rem; }';
  echo '.sec-title::before { content: \'\'; width: 4px; height: 18px; border-radius: 4px; background: '.$secBarGradient.'; }';
  echo '@media (prefers-reduced-motion: reduce) { .reveal { opacity: 1; transform: none; animation: none; } .ping-ring { animation: none; } .lift:hover { transform: none; } }';
  echo '.flow { stroke-dasharray: 4 10; animation: flow 1.6s linear infinite; }';
  echo '@keyframes flow { to { stroke-dashoffset: -28; } }';
  echo '.orbit { position: absolute; left: 50%; top: 50%; width: 40px; height: 40px; margin: -20px 0 0 -20px; animation: orbit var(--t, 28s) linear infinite; }';
  echo '@keyframes orbit { from { transform: rotate(var(--a)) translateX(var(--r)) rotate(calc(-1 * var(--a))); } to { transform: rotate(calc(var(--a) + 360deg)) translateX(var(--r)) rotate(calc(-1 * (var(--a) + 360deg))); } }';
  echo '.spin-slow { transform-origin: 190px 160px; animation: spin 40s linear infinite; }';
  echo '@keyframes spin { to { transform: rotate(360deg); } }';
  echo '.chip-link { transition: all .2s ease; }';
  echo '.chip-link:hover { background: #fff; color: #1D5BDB; transform: translateY(-2px); }';
  echo '@media (prefers-reduced-motion: reduce) { .flow, .orbit, .spin-slow { animation: none; } .orbit { transform: rotate(var(--a)) translateX(var(--r)) rotate(calc(-1 * var(--a))); } }';
  echo 'summary::-webkit-details-marker { display: none; }';
  echo 'a:focus-visible, button:focus-visible, summary:focus-visible { outline: 2px solid '.$focusOutline.'; outline-offset: 2px; }';
  echo '</style>';
  echo '</head>';
  echo '<body class="font-sans text-slate-700 min-h-screen lg:flex">';

  if ($u) {
    $role = $u['role'];
    $roleDisplay = ucfirst($role);

    $isDash = in_array($cur, ['dashboard.php', 'employee-dashboard.html', 'coordinator-dashboard.html', 'staff-dashboard.html']);
    $isNewReq = in_array($cur, ['new_request.php', 'new-request.html']);
    $isTicket = in_array($cur, ['ticket_status.php', 'ticket-status.html', 'ticket.php']);
    $isAssign = in_array($cur, ['assign_staff.php']);
    $isNotif = in_array($cur, ['notifications.php', 'notifications.html']);
    $isProfile = in_array($cur, ['profile.php', 'profile.html']);
    $isReports = in_array($cur, ['reports.php']);

    $unassignedCount = 0;
    if ($role === 'coordinator') {
      try {
        $unassignedCount = (int)q("SELECT COUNT(*) c FROM tickets WHERE assigned_tech_id IS NULL AND status != 'Resolved'")->fetch()['c'];
      } catch (Exception $e) {}
    }

    $activeBg = $role === 'coordinator' ? 'bg-purple-600 text-white' : ($role === 'staff' ? 'bg-emerald-600 text-white' : 'bg-neon text-white');
    $portalSubtitle = $role === 'coordinator' ? 'Coordinator Portal' : ($role === 'staff' ? 'Technician Portal' : 'Service Desk Portal');

    $linkActive = 'flex items-center gap-3 px-3 py-2.5 rounded-xl '.$activeBg.' font-medium text-sm shadow-xs';
    $linkInactive = 'flex items-center gap-3 px-3 py-2.5 rounded-xl text-slate-400 hover:text-white hover:bg-white/5 font-medium text-sm transition';

    echo '<!-- Left Navigation Sidebar -->';
    echo '<aside id="sidebar" class="hidden lg:flex fixed lg:sticky top-0 left-0 z-40 h-screen w-64 bg-[#0B1530] border-r border-white/10 flex-col justify-between p-4 shrink-0 overflow-y-auto select-none">';
    echo '  <div>';
    echo '    <div class="p-3 flex items-center gap-3 mb-6">';
    echo '      <div class="w-10 h-10 rounded-xl bg-white/10 flex items-center justify-center text-white shrink-0"><i data-lucide="monitor" class="w-5 h-5"></i></div>';
    echo '      <div>';
    echo '        <h1 class="font-display text-lg font-bold text-white leading-tight">ICT Assist</h1>';
    echo '        <p class="text-xs text-slate-400">'.e($portalSubtitle).'</p>';
    echo '      </div>';
    echo '    </div>';

    echo '    <p class="text-xs font-bold text-slate-400 px-3 mb-2">'.e($roleDisplay).'</p>';
    echo '    <nav class="space-y-1 text-sm font-medium mb-6">';
    echo '      <a href="dashboard.php" class="'.($isDash ? $linkActive : $linkInactive).'"><i data-lucide="layout-dashboard" class="w-4 h-4"></i><span>Dashboard</span></a>';
    
    if ($role === 'employee') {
      echo '      <a href="new_request.php" class="'.($isNewReq ? $linkActive : $linkInactive).'"><i data-lucide="plus-circle" class="w-4 h-4"></i><span>New Request</span></a>';
      echo '      <a href="ticket_status.php" class="'.($isTicket ? $linkActive : $linkInactive).'"><i data-lucide="clock" class="w-4 h-4"></i><span>Ticket Status</span></a>';
    } elseif ($role === 'coordinator') {
      $badgeAssign = $unassignedCount ? '<span class="ml-auto '.($isAssign ? 'bg-white/20 text-white' : 'bg-amber-500 text-white').' text-xs font-bold min-w-[20px] h-5 px-1.5 rounded-full flex items-center justify-center shrink-0" title="'.$unassignedCount.' awaiting staff assignment">'.$unassignedCount.'</span>' : '';
      echo '      <a href="assign_staff.php" class="'.($isAssign ? $linkActive : $linkInactive).'"><i data-lucide="user-check" class="w-4 h-4"></i><span>Assign Staff</span>'.$badgeAssign.'</a>';
      echo '      <a href="ticket_status.php" class="'.($isTicket ? $linkActive : $linkInactive).'"><i data-lucide="clock" class="w-4 h-4"></i><span>All Tickets</span></a>';
      echo '      <a href="reports.php" class="'.($isReports ? $linkActive : $linkInactive).'"><i data-lucide="bar-chart-3" class="w-4 h-4"></i><span>Reports & Stats</span></a>';
    } elseif ($role === 'staff') {
      echo '      <a href="ticket_status.php" class="'.($isTicket ? $linkActive : $linkInactive).'"><i data-lucide="wrench" class="w-4 h-4"></i><span>Assigned Tasks</span></a>';
    }
    echo '    </nav>';

    echo '    <p class="text-xs font-bold text-slate-400 px-3 mb-2">General</p>';
    echo '    <nav class="space-y-1 text-sm font-medium">';
    $notifBadge = $n ? '<span class="ml-auto bg-red-600 text-white text-xs font-bold min-w-[20px] h-5 px-1.5 rounded-full flex items-center justify-center shrink-0">'.$n.'</span>' : '';
    echo '      <a href="notifications.php" class="'.($isNotif ? $linkActive : $linkInactive).'"><i data-lucide="bell" class="w-4 h-4"></i><span>Notifications</span>'.$notifBadge.'</a>';
    echo '      <a href="profile.php" class="'.($isProfile ? $linkActive : $linkInactive).'"><i data-lucide="user" class="w-4 h-4"></i><span>Profile</span></a>';
    echo '    </nav>';
    echo '  </div>';

    echo '  <!-- Bottom Switcher -->';
    echo '  <div class="space-y-2 pt-4 border-t border-white/10 text-sm">';
    echo '    <a href="profile.php" class="flex items-center gap-3 p-2.5 mb-2 rounded-2xl bg-white/5 border border-white/10 hover:bg-white/10 transition group">';
    if (!empty($u['profile_image']) && file_exists(__DIR__ . '/uploads/' . $u['profile_image'])) {
      echo '      <span class="w-10 h-10 rounded-full overflow-hidden border border-white/20 shrink-0 block"><img src="uploads/'.e($u['profile_image']).'" alt="'.e($u['name']).'" class="w-full h-full object-cover"></span>';
    } else {
      $avatarBg = $role === 'coordinator' ? 'bg-purple-600' : ($role === 'staff' ? 'bg-emerald-600' : 'bg-blue-600');
      echo '      <span class="w-10 h-10 rounded-full '.$avatarBg.' text-white text-xs font-bold flex items-center justify-center shrink-0">'.e($initials).'</span>';
    }
    echo '      <span class="leading-tight min-w-0">';
    echo '        <span class="block text-xs font-bold text-white truncate group-hover:text-blue-200 transition">'.e($u['full_name'] ?: $u['name']).'</span>';
    echo '        <span class="block text-[11px] text-slate-400 capitalize">'.e($role).'</span>';
    echo '      </span>';
    echo '    </a>';
    echo '    <a href="logout.php" class="flex items-center justify-center gap-2 p-2 text-rose-400 hover:bg-rose-500/10 rounded-xl transition font-medium"><i data-lucide="log-out" class="w-4 h-4"></i>Sign Out</a>';
    echo '  </div>';
    echo '</aside>';

    echo '<!-- Main Layout Container -->';
    echo '<div class="flex-1 flex flex-col min-w-0">';
    echo '  <!-- Top Header Bar -->';
    echo '  <header class="h-16 bg-white border-b border-slate-200 flex items-center justify-between px-4 sm:px-8 sticky top-0 z-30">';
    echo '    <div class="flex items-center gap-3">';
    echo '      <button id="menuBtn" class="lg:hidden p-2 -ml-2 rounded-lg hover:bg-slate-100" aria-label="Open menu"><i data-lucide="menu" class="w-5 h-5"></i></button>';
    echo '      <h2 class="font-display text-base font-bold text-slate-900">'.e($t).'</h2>';
    echo '    </div>';
    echo '    <div class="flex items-center gap-4">';
    echo '      <span class="hidden sm:flex items-center gap-2 text-xs text-slate-400">ICT Assist Service Desk</span>';
    echo '      <a href="notifications.php" class="relative text-amber-500 hover:text-amber-600 transition" aria-label="Notifications">';
    echo '        <i data-lucide="bell" class="w-5 h-5"></i>';
    if ($n > 0) {
      echo '        <span class="absolute -top-1.5 -right-1.5 w-4 h-4 bg-red-600 text-white text-[10px] font-bold rounded-full flex items-center justify-center">'.$n.'</span>';
    }
    echo '      </a>';
    $avatarBg = $role === 'coordinator' ? 'bg-purple-600' : ($role === 'staff' ? 'bg-emerald-600' : 'bg-blue-600');
    if (!empty($u['profile_image']) && file_exists(__DIR__ . '/uploads/' . $u['profile_image'])) {
      echo '      <a href="profile.php" class="w-9 h-9 rounded-full overflow-hidden border border-slate-200 block transition hover:scale-105 shrink-0 shadow-xs ring-2 ring-slate-100" aria-label="Profile"><img src="uploads/'.e($u['profile_image']).'" alt="'.e($u['name']).'" class="w-full h-full object-cover"></a>';
    } else {
      echo '      <a href="profile.php" class="w-9 h-9 rounded-full '.$avatarBg.' text-white text-xs font-bold flex items-center justify-center transition hover:scale-105 shrink-0" aria-label="Profile">'.e($initials).'</a>';
    }
    echo '    </div>';
    echo '  </header>';
  }

  echo '  <main class="flex-1 p-4 sm:p-8 max-w-6xl mx-auto w-full space-y-6">';
}

function foot(){
  echo '  </main>';
  echo '</div>';
  echo '<script>';
  echo 'if(window.lucide) lucide.createIcons();';
  echo 'const sb = document.getElementById("sidebar");';
  echo 'const mb = document.getElementById("menuBtn");';
  echo 'if (mb && sb) { mb.addEventListener("click", () => sb.classList.toggle("hidden")); }';
  echo '</script>';
  echo '</body></html>';
}

function ticketsTable($rows, $coordinator = false){
  $u = me();
  $role = $u['role'] ?? 'employee';
  $isCoord = $coordinator || $role === 'coordinator';
  $isStaff = $role === 'staff';

  if (!$rows) {
    $emptyClass = $isCoord
      ? 'bg-white p-8 rounded-2xl border border-violet-100 text-center text-xs text-slate-400 shadow-sm'
      : ($isStaff ? 'bg-white p-8 rounded-2xl border border-emerald-100 text-center text-xs text-slate-400 shadow-sm' : 'bg-white p-6 rounded-2xl border border-slate-200 text-center text-xs text-slate-400 shadow-xs');
    echo '<div class="'.$emptyClass.'">No tickets found.</div>';
    return;
  }
  $containerClass = $isCoord
    ? 'bg-white rounded-2xl border border-violet-100 shadow-sm overflow-hidden'
    : ($isStaff ? 'bg-white rounded-2xl border border-emerald-100 shadow-sm overflow-hidden' : 'bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden');
  $headerClass = $isCoord
    ? 'bg-violet-50/60 text-slate-500 font-bold uppercase text-[10px] tracking-wider border-b border-violet-100'
    : ($isStaff ? 'bg-emerald-50/60 text-slate-500 font-bold uppercase text-[10px] tracking-wider border-b border-emerald-100' : 'bg-slate-50 text-slate-500 font-bold uppercase text-[10px] tracking-wider border-b border-slate-200');
  $rowClass = $isCoord
    ? 'hover:bg-violet-50/40 transition cursor-pointer'
    : ($isStaff ? 'hover:bg-emerald-50/40 transition cursor-pointer' : 'hover:bg-slate-50/80 transition cursor-pointer');
  $ticketClass = $isCoord ? 'text-violet-700' : ($isStaff ? 'text-emerald-700' : 'text-blue-600');
  $titleHoverClass = $isCoord ? 'hover:text-violet-700' : ($isStaff ? 'hover:text-emerald-700' : 'hover:text-blue-600');
  $tableClass = ($isCoord || $isStaff) ? 'w-full min-w-[900px] text-left text-xs border-collapse' : 'w-full text-left text-xs border-collapse';
  $cellPadding = ($isCoord || $isStaff) ? 'py-3 px-4' : 'py-3.5 px-4';

  echo '<div class="'.$containerClass.'">';
  echo '  <div class="overflow-x-auto">';
  echo '    <table class="'.$tableClass.'">';
  echo '      <thead class="'.$headerClass.'">';
  echo '        <tr>';
  echo '          <th class="py-3 px-4">Ticket</th>';
  echo '          <th class="py-3 px-4">Title</th>';
  echo '          <th class="py-3 px-4">Category</th>';
  echo '          <th class="py-3 px-4">Priority</th>';
  echo '          <th class="py-3 px-4">Status</th>';
  echo '          <th class="py-3 px-4">Assigned To</th>';
  echo '          <th class="py-3 px-4">Date</th>';
  if ($isCoord) echo '          <th class="py-3 px-4 text-center">Action</th>';
  echo '        </tr>';
  echo '      </thead>';
  echo '      <tbody class="divide-y divide-slate-100">';
  foreach ($rows as $r) {
    echo '      <tr class="'.$rowClass.'" onclick="window.location.href=\'ticket.php?id='.$r['id'].'\'">';
    echo '        <td class="'.$cellPadding.' font-bold '.$ticketClass.' whitespace-nowrap"><a href="ticket.php?id='.$r['id'].'" class="inline-flex items-center gap-2 hover:underline">'.($isCoord ? '<span class="w-1 h-5 rounded-full bg-violet-300"></span>' : ($isStaff ? '<span class="w-1 h-5 rounded-full bg-emerald-400"></span>' : '')).e($r['ticket_no']).'</a></td>';
    echo '        <td class="'.$cellPadding.' font-semibold text-slate-800'.(($isCoord || $isStaff) ? ' max-w-[280px]' : '').'"><a href="ticket.php?id='.$r['id'].'" class="'.$titleHoverClass.(($isCoord || $isStaff) ? ' block truncate' : '').'"'.(($isCoord || $isStaff) ? ' title="'.e($r['title']).'"' : '').'>'.e($r['title']).'</a></td>';
    echo '        <td class="'.$cellPadding.' text-slate-600'.(($isCoord || $isStaff) ? ' whitespace-nowrap' : '').'">'.e($r['category']).'</td>';
    echo '        <td class="'.$cellPadding.(($isCoord || $isStaff) ? ' whitespace-nowrap' : '').'">'.badge($r['priority']).'</td>';
    echo '        <td class="'.$cellPadding.(($isCoord || $isStaff) ? ' whitespace-nowrap' : '').'">'.badge($r['status']).'</td>';
    echo '        <td class="'.$cellPadding.' text-slate-500'.(($isCoord || $isStaff) ? ' whitespace-nowrap' : '').'">'.e($r['assigned_to'] ?: '—').'</td>';
    echo '        <td class="'.$cellPadding.' text-slate-400'.(($isCoord || $isStaff) ? ' whitespace-nowrap' : '').'">'.e(substr($r['created_at'], 0, 10)).'</td>';
    if ($isCoord) {
      echo '        <td class="'.$cellPadding.' text-center whitespace-nowrap" onclick="event.stopPropagation()">';
      if ($r['status'] !== 'Resolved') {
        if (empty($r['assigned_to'])) {
          echo '<button type="button" onclick="openAssignModal('.$r['id'].', \''.e($r['ticket_no']).'\', \''.addslashes(e($r['title'])).'\', \''.e($r['category']).'\')" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-purple-600 hover:bg-purple-700 text-white shadow-xs transition hover:scale-105 active:scale-95"><i data-lucide="user-plus" class="w-3.5 h-3.5"></i><span>Assign Staff</span></button>';
        } else {
          echo '<button type="button" onclick="openAssignModal('.$r['id'].', \''.e($r['ticket_no']).'\', \''.addslashes(e($r['title'])).'\', \''.e($r['category']).'\', '.(int)$r['assigned_tech_id'].')" class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl text-xs font-semibold text-purple-700 bg-purple-50 hover:bg-purple-100 border border-purple-200 transition hover:scale-105 active:scale-95"><i data-lucide="refresh-cw" class="w-3 h-3"></i><span>Reassign</span></button>';
        }
      } else {
        echo '<span class="inline-flex items-center gap-1 text-[11px] text-slate-400 font-medium"><i data-lucide="check" class="w-3 h-3 text-emerald-500"></i>Closed</span>';
      }
      echo '</td>';
    }
    echo '      </tr>';
  }
  echo '      </tbody>';
  echo '    </table>';
  echo '  </div>';
  echo '</div>';
}

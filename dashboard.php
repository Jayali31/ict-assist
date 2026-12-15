<?php
require_once 'config.php';
need();
$u = me();
check();

if ($u['role'] === 'coordinator' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
  if (isset($_POST['assign_ticket_id']) && isset($_POST['tech_id'])) {
    $res = assignTechnician((int)$_POST['assign_ticket_id'], (int)$_POST['tech_id'], $u);
    if ($res['success']) {
      header("Location: dashboard.php?assigned=1&tech=" . urlencode($res['tech_name']) . "&ticket=" . (int)$_POST['assign_ticket_id']);
      exit;
    }
  }
  if (isset($_POST['add_announcement'])) {
    $annTitle = trim($_POST['ann_title'] ?? '');
    $annMsg   = trim($_POST['ann_message'] ?? '');
    $annLevel = in_array($_POST['ann_level'] ?? 'info', ['info', 'warning', 'urgent'], true) ? $_POST['ann_level'] : 'info';
    if ($annTitle !== '' && $annMsg !== '') {
      q("INSERT INTO announcements (title, message, level, created_by) VALUES (?, ?, ?, ?)", [$annTitle, $annMsg, $annLevel, $u['id']]);
      header("Location: dashboard.php?ann_saved=1");
      exit;
    }
  }
  if (isset($_POST['delete_announcement_id'])) {
    $delId = (int)$_POST['delete_announcement_id'];
    if ($delId > 0) {
      q("DELETE FROM announcements WHERE id=?", [$delId]);
      header("Location: dashboard.php?ann_deleted=1");
      exit;
    }
  }
}

$tech = null;
if ($u['role'] === 'staff') {
  $tech = q("SELECT * FROM technicians WHERE user_id=?", [$u['id']])->fetch();
  if ($tech && isset($_POST['status']) && in_array($_POST['status'], ['Free','Busy'], true)) {
    q("UPDATE technicians SET status=? WHERE id=?", [$_POST['status'], $tech['id']]);
    $tech['status'] = $_POST['status'];
  }
  $rows = $tech
    ? q("SELECT * FROM v_tickets WHERE assigned_tech_id=? ORDER BY FIELD(status,'In Progress','Pending','Resolved'), FIELD(priority,'High','Medium','Low'), id DESC", [$tech['id']])->fetchAll()
    : [];
} elseif ($u['role'] === 'employee') {
  $rows = q("SELECT v.* FROM v_tickets v JOIN tickets t ON t.id=v.id WHERE t.created_by=? ORDER BY v.id DESC", [$u['id']])->fetchAll();
} else {
  $rows = q("SELECT * FROM v_tickets ORDER BY FIELD(status,'Pending','In Progress','Resolved'), FIELD(priority,'High','Medium','Low'), id DESC")->fetchAll();
}

$announcements = [];
try {
  $announcements = q("SELECT a.*, u.name AS author_name FROM announcements a LEFT JOIN users u ON u.id=a.created_by WHERE a.is_active=1 ORDER BY a.id DESC LIMIT 5")->fetchAll();
} catch (Exception $e) {}

$c = ['Pending' => 0, 'In Progress' => 0, 'Resolved' => 0];
foreach ($rows as $r) {
  if (isset($c[$r['status']])) {
    $c[$r['status']]++;
  }
}

$pageTitle = ['employee' => 'Dashboard', 'coordinator' => 'Coordinator Dashboard', 'staff' => 'Technician Console'][$u['role']];
head($pageTitle);

$recentTicket = $rows[0] ?? null;
?>

<?php if ($u['role'] === 'employee'): ?>
  <!-- Hero Banner -->
  <section class="reveal relative overflow-hidden rounded-3xl bg-gradient-to-r from-[#05080F] via-[#0B1A45] to-[#1F5AE6] shadow-lg p-6 sm:p-10 min-h-[380px] flex items-center">
    <!-- Background photo: fades in from the right -->
    <img src="assets/images/employee-hero.jpg" alt="Corporate Employee" class="absolute inset-y-0 right-0 w-3/4 h-full object-cover opacity-30 mix-blend-luminosity" style="-webkit-mask-image:linear-gradient(to right,transparent,#000 65%);mask-image:linear-gradient(to right,transparent,#000 65%)" onerror="this.remove()">
    <div class="absolute -right-24 -top-24 w-80 h-80 rounded-full bg-blue-400/30 blur-3xl"></div>

    <div class="relative max-w-xl z-10">
      <span class="inline-flex items-center gap-2 text-xs font-medium text-blue-100 bg-white/10 border border-white/20 rounded-full px-3 py-1">Employee Service Desk</span>
      <span id="today" class="hidden sm:inline-flex ml-2 text-xs text-blue-200"></span>
      <p id="greeting" class="text-sm font-medium text-slate-200 mt-4"><?= date('H') < 12 ? 'Good morning,' : (date('H') < 17 ? 'Good afternoon,' : 'Good evening,') ?></p>
      <h2 class="font-display text-4xl sm:text-5xl font-bold text-white mt-1"><?= e($u['name']) ?></h2>
      <p class="text-slate-200 mt-3">Tech trouble? Send a request and track it right here.</p>
      <div class="flex flex-wrap gap-3 mt-6">
        <a href="new_request.php" class="inline-flex items-center gap-2 bg-white text-neon font-bold text-sm px-6 py-3.5 rounded-xl shadow-md hover:bg-slate-100 transition"><i data-lucide="plus" class="w-4 h-4"></i>Submit New Request</a>
        <a href="ticket_status.php" class="inline-flex items-center gap-2 bg-white/10 border border-white/30 text-white font-medium text-sm px-6 py-3.5 rounded-xl hover:bg-white/20 transition">My tickets</a>
      </div>
      <div class="flex flex-wrap items-center gap-2 mt-6">
        <span class="text-xs text-blue-200 mr-1">Common issues:</span>
        <a href="new_request.php" class="chip-link inline-flex items-center gap-1.5 text-xs font-medium text-white bg-white/10 border border-white/20 rounded-full px-3 py-1.5"><i data-lucide="printer" class="w-3.5 h-3.5"></i>Printer</a>
        <a href="new_request.php" class="chip-link inline-flex items-center gap-1.5 text-xs font-medium text-white bg-white/10 border border-white/20 rounded-full px-3 py-1.5"><i data-lucide="wifi" class="w-3.5 h-3.5"></i>Wi-Fi</a>
        <a href="new_request.php" class="chip-link inline-flex items-center gap-1.5 text-xs font-medium text-white bg-white/10 border border-white/20 rounded-full px-3 py-1.5"><i data-lucide="lock" class="w-3.5 h-3.5"></i>Password</a>
        <a href="new_request.php" class="chip-link inline-flex items-center gap-1.5 text-xs font-medium text-white bg-white/10 border border-white/20 rounded-full px-3 py-1.5"><i data-lucide="mail" class="w-3.5 h-3.5"></i>Email</a>
      </div>
    </div>

    <!-- Creative visual: helpdesk chip with orbiting service icons -->
    <div class="hidden lg:block absolute right-4 top-1/2 -translate-y-1/2 w-[380px] h-[320px]" aria-hidden="true">
      <svg viewBox="0 0 380 320" class="w-full h-full" fill="none">
        <defs>
          <linearGradient id="chip" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#60A5FA"/><stop offset="1" stop-color="#1D4ED8"/></linearGradient>
          <radialGradient id="aura"><stop offset="0" stop-color="#60A5FA" stop-opacity=".55"/><stop offset="1" stop-color="#60A5FA" stop-opacity="0"/></radialGradient>
          <filter id="gl"><feGaussianBlur stdDeviation="6"/></filter>
        </defs>
        <circle cx="190" cy="160" r="150" fill="url(#aura)"/>
        <circle class="spin-slow" cx="190" cy="160" r="112" stroke="#93C5FD" stroke-opacity=".45" stroke-width="1.5" stroke-dasharray="3 9"/>
        <circle cx="190" cy="160" r="72" stroke="#93C5FD" stroke-opacity=".3" stroke-width="1"/>
        <g transform="translate(20,20)" stroke="#60A5FA" stroke-opacity=".8" stroke-width="2" stroke-linecap="round">
          <path class="flow" d="M0 70h70l20 20h40M0 140h60l15-15h55M0 210h80l20-20h30M340 60h-80l-20 20h-40M340 150h-70l-15-15h-45M340 220h-90l-20-20h-30"/>
          <path class="flow" d="M150 0v60M190 0v40l-20 20M150 280v-60M190 280v-45l-15-15"/>
        </g>
        <g transform="translate(20,20)">
          <rect x="105" y="85" width="130" height="110" rx="22" fill="#3B82F6" opacity=".55" filter="url(#gl)"/>
          <rect x="105" y="85" width="130" height="110" rx="22" fill="url(#chip)" stroke="#BFDBFE" stroke-opacity=".6" stroke-width="2"/>
          <rect x="125" y="105" width="90" height="70" rx="12" fill="#0B1A45" opacity=".55"/>
          <path d="M148 140l16 16 30-34" stroke="#fff" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/>
        </g>
      </svg>
      <!-- orbiting service icons -->
      <div class="orbit" style="--a:-90deg;--r:112px;--t:30s"><span class="w-10 h-10 rounded-full bg-white/15 backdrop-blur border border-white/30 text-white flex items-center justify-center shadow-lg"><i data-lucide="headphones" class="w-[18px] h-[18px]"></i></span></div>
      <div class="orbit" style="--a:-18deg;--r:112px;--t:30s"><span class="w-10 h-10 rounded-full bg-white/15 backdrop-blur border border-white/30 text-sky-200 flex items-center justify-center shadow-lg"><i data-lucide="wifi" class="w-[18px] h-[18px]"></i></span></div>
      <div class="orbit" style="--a:54deg;--r:112px;--t:30s"><span class="w-10 h-10 rounded-full bg-white/15 backdrop-blur border border-white/30 text-white flex items-center justify-center shadow-lg"><i data-lucide="printer" class="w-[18px] h-[18px]"></i></span></div>
      <div class="orbit" style="--a:126deg;--r:112px;--t:30s"><span class="w-10 h-10 rounded-full bg-white/15 backdrop-blur border border-white/30 text-amber-300 flex items-center justify-center shadow-lg"><i data-lucide="lock" class="w-[18px] h-[18px]"></i></span></div>
      <div class="orbit" style="--a:198deg;--r:112px;--t:30s"><span class="w-10 h-10 rounded-full bg-white/15 backdrop-blur border border-white/30 text-emerald-300 flex items-center justify-center shadow-lg"><i data-lucide="mail" class="w-[18px] h-[18px]"></i></span></div>
    </div>
  </section>

  <!-- Stats -->
  <?php 
    $tot = max(1, $c['Pending'] + $c['In Progress'] + $c['Resolved']);
    $pOpen = round(($c['Pending'] / $tot) * 100);
    $pProg = round(($c['In Progress'] / $tot) * 100);
    $pRes = round(($c['Resolved'] / $tot) * 100);
  ?>
  <section class="grid grid-cols-3 gap-4">
    <div class="reveal lift card rounded-2xl p-5" style="--d:0.1s">
      <div class="flex items-center justify-between">
        <span class="w-11 h-11 rounded-xl bg-blue-50 text-neon flex items-center justify-center"><i data-lucide="inbox" class="w-5 h-5"></i></span>
        <span class="font-display text-4xl font-bold text-slate-900"><?= $c['Pending'] ?></span>
      </div>
      <p class="text-sm font-medium text-slate-600 mt-3">Open</p>
      <div class="h-1.5 rounded-full bg-slate-100 mt-2 overflow-hidden"><div class="h-full rounded-full bg-neon" style="width:<?= $pOpen ?>%"></div></div>
    </div>
    <div class="reveal lift card rounded-2xl p-5" style="--d:0.2s">
      <div class="flex items-center justify-between">
        <span class="w-11 h-11 rounded-xl bg-amber-50 text-amber-500 flex items-center justify-center"><i data-lucide="loader" class="w-5 h-5"></i></span>
        <span class="font-display text-4xl font-bold text-slate-900"><?= $c['In Progress'] ?></span>
      </div>
      <p class="text-sm font-medium text-slate-600 mt-3">In progress</p>
      <div class="h-1.5 rounded-full bg-slate-100 mt-2 overflow-hidden"><div class="h-full rounded-full bg-amber-400" style="width:<?= $pProg ?>%"></div></div>
    </div>
    <div class="reveal lift card rounded-2xl p-5" style="--d:0.3s">
      <div class="flex items-center justify-between">
        <span class="w-11 h-11 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center"><i data-lucide="check-circle-2" class="w-5 h-5"></i></span>
        <span class="font-display text-4xl font-bold text-slate-900"><?= $c['Resolved'] ?></span>
      </div>
      <p class="text-sm font-medium text-slate-600 mt-3">Resolved</p>
      <div class="h-1.5 rounded-full bg-slate-100 mt-2 overflow-hidden"><div class="h-full rounded-full bg-emerald-500" style="width:<?= $pRes ?>%"></div></div>
    </div>
  </section>

  <div class="grid lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 space-y-6">

      <!-- Most Recent Ticket -->
      <section class="reveal lift card rounded-3xl p-6" style="--d:.4s">
        <?php if ($recentTicket): 
          $st = $recentTicket['status'];
          $hasTech = !empty($recentTicket['assigned_to']);
          $s1 = true;
          $s2 = $hasTech || $st === 'In Progress' || $st === 'Resolved';
          $s3 = $st === 'In Progress' || $st === 'Resolved';
          $s4 = $st === 'Resolved';
          $progW = $s4 ? '100%' : ($s3 ? '66%' : ($s2 ? '33%' : '0%'));
          $catIcons = ['Hardware' => 'cpu', 'Network' => 'wifi', 'Software' => 'app-window', 'Telephone' => 'phone'];
          $recentIcon = $catIcons[$recentTicket['category']] ?? 'ticket';
        ?>
        <div class="flex justify-between items-start gap-4">
          <div class="flex gap-4">
            <div class="w-12 h-12 rounded-xl bg-indigo-50 text-neon flex items-center justify-center shrink-0"><i data-lucide="<?= $recentIcon ?>" class="w-6 h-6"></i></div>
            <div>
              <p class="text-xs font-bold text-neon">#<?= e($recentTicket['ticket_no']) ?> · Your most recent ticket</p>
              <h3 class="text-lg font-bold text-slate-900"><?= e($recentTicket['title']) ?></h3>
              <p class="text-sm text-slate-500"><?= e($recentTicket['department'] ?: 'IT Department') ?> · <?= e(substr($recentTicket['created_at'], 0, 16)) ?></p>
            </div>
          </div>
          <div><?= badge($recentTicket['status']) ?></div>
        </div>
        <ol class="relative grid grid-cols-4 mt-7 text-center text-xs font-medium">
          <div class="absolute top-4 left-[12.5%] right-[12.5%] h-0.5 bg-slate-200"><div class="h-full bg-gradient-to-r from-neon to-amber-400" style="width:<?= $progW ?>"></div></div>
          <li class="relative"><span class="mx-auto w-8 h-8 rounded-full <?= $s1 ? 'bg-neon text-white' : 'bg-slate-200 text-slate-400' ?> flex items-center justify-center ring-4 ring-white"><i data-lucide="check" class="w-4 h-4"></i></span><span class="block mt-2 <?= $s1 ? 'text-neon' : 'text-slate-500' ?>">Submitted</span></li>
          <li class="relative"><span class="mx-auto w-8 h-8 rounded-full <?= $s2 ? 'bg-neon text-white' : 'bg-slate-200 text-slate-400' ?> flex items-center justify-center ring-4 ring-white"><i data-lucide="user-check" class="w-4 h-4"></i></span><span class="block mt-2 <?= $s2 ? 'text-neon' : 'text-slate-500' ?>">Assigned</span></li>
          <li class="relative"><span class="relative mx-auto w-8 h-8 rounded-full <?= $s3 ? 'bg-amber-400 text-white' : 'bg-slate-200 text-slate-400' ?> flex items-center justify-center ring-4 ring-white"><?php if ($s3 && !$s4): ?><span class="ping-ring absolute inset-0 rounded-full bg-amber-400/60"></span><?php endif; ?><i data-lucide="wrench" class="relative w-4 h-4"></i></span><span class="block mt-2 <?= $s3 ? 'text-amber-600' : 'text-slate-500' ?>">In progress</span></li>
          <li class="relative"><span class="mx-auto w-8 h-8 rounded-full <?= $s4 ? 'bg-emerald-500 text-white' : 'bg-slate-200 text-slate-400' ?> flex items-center justify-center ring-4 ring-white"><i data-lucide="flag" class="w-4 h-4"></i></span><span class="block mt-2 <?= $s4 ? 'text-emerald-600' : 'text-slate-500' ?>">Resolved</span></li>
        </ol>
        <div class="flex items-center gap-3 mt-5">
          <a href="ticket.php?id=<?= $recentTicket['id'] ?>" class="inline-flex items-center gap-2 text-sm font-bold text-neon border border-neon hover:bg-blue-50 px-4 py-2 rounded-lg transition">View Details<i data-lucide="arrow-right" class="w-4 h-4"></i></a>
          <?php if ($recentTicket['assigned_to']): ?>
          <span class="text-xs text-slate-500">Technician: <strong class="text-slate-700"><?= e($recentTicket['assigned_to']) ?></strong></span>
          <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="text-center py-6 text-sm text-slate-400">
          <i data-lucide="inbox" class="w-8 h-8 mx-auto mb-2 text-slate-300"></i>
          You have not submitted any tickets yet. Click "Submit New Request" above to get IT assistance.
        </div>
        <?php endif; ?>
      </section>

      <!-- Quick Actions -->
      <section>
        <h3 class="sec-title">Quick actions</h3>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
          <a href="new_request.php" class="reveal lift card group rounded-2xl min-h-[170px] p-6 flex flex-col justify-center text-center" style="--d:0.5s">
            <span class="mx-auto w-12 h-12 rounded-2xl bg-blue-50 text-neon flex items-center justify-center transition group-hover:scale-110"><i data-lucide="plus" class="w-6 h-6"></i></span>
            <p class="text-sm font-bold text-slate-900 mt-3">New Request</p><p class="text-xs text-slate-500">Report a problem</p></a>
          <a href="ticket_status.php" class="reveal lift card group rounded-2xl min-h-[170px] p-6 flex flex-col justify-center text-center" style="--d:0.6s">
            <span class="mx-auto w-12 h-12 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center transition group-hover:scale-110"><i data-lucide="ticket" class="w-6 h-6"></i></span>
            <p class="text-sm font-bold text-slate-900 mt-3">My Tickets</p><p class="text-xs text-slate-500">Track progress</p></a>
          <a href="notifications.php" class="reveal lift card group rounded-2xl min-h-[170px] p-6 flex flex-col justify-center text-center" style="--d:0.7s">
            <span class="mx-auto w-12 h-12 rounded-2xl bg-amber-50 text-amber-500 flex items-center justify-center transition group-hover:scale-110"><i data-lucide="bell" class="w-6 h-6"></i></span>
            <p class="text-sm font-bold text-slate-900 mt-3">Notifications</p><p class="text-xs text-slate-500">See updates</p></a>
          <a href="ticket_status.php" class="reveal lift card group rounded-2xl min-h-[170px] p-6 flex flex-col justify-center text-center" style="--d:0.8s">
            <span class="mx-auto w-12 h-12 rounded-2xl bg-indigo-50 text-indigo-500 flex items-center justify-center transition group-hover:scale-110"><i data-lucide="history" class="w-6 h-6"></i></span>
            <p class="text-sm font-bold text-slate-900 mt-3">History</p><p class="text-xs text-slate-500">Past requests</p></a>
        </div>
      </section>

      <!-- Quick Help -->
      <section>
        <h3 class="sec-title">Quick help</h3>
        <div class="card rounded-2xl divide-y divide-slate-100">
          <details class="group px-5 py-4">
            <summary class="flex items-center justify-between cursor-pointer list-none">
              <span class="flex items-center gap-3 text-sm font-bold text-slate-900"><span class="w-9 h-9 rounded-lg bg-indigo-50 flex items-center justify-center"><i data-lucide="printer" class="w-4 h-4 text-neon"></i></span>Printer not printing?</span>
              <i data-lucide="chevron-down" class="w-4 h-4 text-slate-500 transition-transform group-open:rotate-180"></i>
            </summary>
            <p class="text-sm text-slate-500 mt-3 pl-12 leading-relaxed">Check the printer has paper and isn't showing an error light. Try restarting it from the power switch. Still stuck? Submit a request under "Printer" category.</p>
          </details>
          <details class="group px-5 py-4">
            <summary class="flex items-center justify-between cursor-pointer list-none">
              <span class="flex items-center gap-3 text-sm font-bold text-slate-900"><span class="w-9 h-9 rounded-lg bg-indigo-50 flex items-center justify-center"><i data-lucide="wifi" class="w-4 h-4 text-pink"></i></span>Can't connect to Wi-Fi?</span>
              <i data-lucide="chevron-down" class="w-4 h-4 text-slate-500 transition-transform group-open:rotate-180"></i>
            </summary>
            <p class="text-sm text-slate-500 mt-3 pl-12 leading-relaxed">Forget the network on your device and reconnect using the password on the noticeboard. If it still fails after two tries, submit a "Network" request.</p>
          </details>
          <details class="group px-5 py-4">
            <summary class="flex items-center justify-between cursor-pointer list-none">
              <span class="flex items-center gap-3 text-sm font-bold text-slate-900"><span class="w-9 h-9 rounded-lg bg-indigo-50 flex items-center justify-center"><i data-lucide="lock" class="w-4 h-4 text-lime"></i></span>Forgot your password?</span>
              <i data-lucide="chevron-down" class="w-4 h-4 text-slate-500 transition-transform group-open:rotate-180"></i>
            </summary>
            <p class="text-sm text-slate-500 mt-3 pl-12 leading-relaxed">Use "Forgot password?" on the sign-in screen to notify the ICT Helpdesk Coordinator for assistance.</p>
          </details>
        </div>
      </section>
    </div>

    <!-- Right column -->
    <aside class="space-y-6">
      <section>
        <h3 class="sec-title">Announcements</h3>
        <div class="space-y-3">
          <?php if (!$announcements): ?>
          <div class="reveal card rounded-2xl p-5 text-center text-xs text-slate-400">
            <i data-lucide="megaphone" class="w-5 h-5 mx-auto mb-1.5 text-slate-300"></i>
            No active ICT announcements right now.
          </div>
          <?php else: ?>
          <?php foreach ($announcements as $ann):
            $isUrgent = $ann['level'] === 'urgent';
            $isWarn   = $ann['level'] === 'warning';
            $borderCls = $isUrgent ? 'border-l-rose-500' : ($isWarn ? 'border-l-amber-400' : 'border-l-neon');
            $iconCls   = $isUrgent ? 'text-rose-500' : ($isWarn ? 'text-amber-400' : 'text-neon');
            $iconName  = $isUrgent ? 'alert-triangle' : ($isWarn ? 'wrench' : 'megaphone');
          ?>
          <div class="reveal lift card rounded-2xl p-4 flex gap-3 border-l-2 <?= $borderCls ?>">
            <i data-lucide="<?= $iconName ?>" class="w-5 h-5 <?= $iconCls ?> shrink-0 mt-0.5"></i>
            <div class="min-w-0">
              <p class="text-sm text-slate-600">
                <?php if ($isUrgent): ?><span class="bg-rose-100 text-rose-600 text-[10px] font-bold px-1.5 py-0.5 rounded mr-1 align-middle">URGENT</span><?php endif; ?>
                <strong class="text-slate-900"><?= e($ann['title']) ?></strong> — <?= e($ann['message']) ?>
              </p>
              <p class="text-xs text-slate-500 mt-1"><?= e(substr($ann['created_at'], 0, 16)) ?></p>
            </div>
          </div>
          <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </section>

    </aside>
  </div>

  <!-- All My Tickets Table Section -->
  <section id="tickets-section" class="pt-4">
    <div class="flex items-center justify-between mb-3">
      <div>
        <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">All Support Tickets</p>
        <h3 class="font-display text-base font-bold text-slate-800">Submitted Requests (<?= count($rows) ?>)</h3>
      </div>
      <a href="new_request.php" class="text-xs font-bold text-neon hover:underline flex items-center gap-1">
        <i data-lucide="plus" class="w-3.5 h-3.5"></i> Create New
      </a>
    </div>
    <?php ticketsTable($rows); ?>
  </section>

<?php elseif ($u['role'] === 'coordinator'): ?>
  <?php if (isset($_GET['assigned']) && !empty($_GET['tech'])): ?>
  <div class="reveal bg-emerald-50 border border-emerald-200 rounded-2xl p-4 sm:p-5 flex items-center justify-between gap-4 shadow-sm mb-6 animate-fade-in">
    <div class="flex items-center gap-3.5">
      <div class="w-10 h-10 rounded-xl bg-emerald-600 text-white flex items-center justify-center shrink-0 shadow-xs">
        <i data-lucide="check-circle-2" class="w-5 h-5"></i>
      </div>
      <div>
        <h4 class="text-sm font-bold text-slate-900">Successfully assigned</h4>
        <p class="text-xs text-slate-600 mt-0.5">Technician <strong class="text-emerald-700"><?= e($_GET['tech']) ?></strong> was successfully assigned to ticket <strong>#TX-<?= (int)($_GET['ticket'] ?? 0) ?></strong>. Staff and employee notifications have been dispatched.</p>
      </div>
    </div>
    <a href="dashboard.php" class="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg transition" title="Dismiss"><i data-lucide="x" class="w-4 h-4"></i></a>
  </div>
  <?php endif; ?>

  <!-- Urgent High Priority Attention Banner -->
  <?php
  $urgentTickets = array_filter($rows, function($r) {
    return $r['priority'] === 'High' && empty($r['assigned_to']) && $r['status'] !== 'Resolved';
  });
  if ($urgentTickets):
  ?>
  <div class="reveal bg-rose-50 border border-rose-200 rounded-2xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-sm mb-4">
    <div class="flex items-center gap-3">
      <div class="w-10 h-10 rounded-xl bg-rose-600 text-white flex items-center justify-center shrink-0 shadow-xs">
        <i data-lucide="alert-triangle" class="w-5 h-5"></i>
      </div>
      <div>
        <h4 class="text-sm font-bold text-rose-950">Urgent SLA Attention Required</h4>
        <p class="text-xs text-rose-700 mt-0.5">There are <strong><?= count($urgentTickets) ?></strong> unassigned High-Priority tickets requiring immediate technician dispatch.</p>
      </div>
    </div>
    <a href="assign_staff.php?filter=unassigned" class="px-3.5 py-2 bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold rounded-xl shadow-xs transition shrink-0 inline-flex items-center gap-1.5 self-start sm:self-auto">
      <span>Dispatch Urgent Tasks</span>
      <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
    </a>
  </div>
  <?php endif; ?>

  <!-- Coordinator Hero Card -->
  <section class="reveal relative overflow-hidden rounded-3xl bg-gradient-to-r from-[#1B1040] via-[#4A1D96] to-[#8B2FD0] shadow-lg p-6 sm:p-10 min-h-[320px] flex flex-col lg:flex-row lg:items-center lg:justify-between gap-8">
    <img src="assets/images/coordinator-hero.jpg" alt="IT Helpdesk Coordinator"
         class="absolute inset-y-0 right-0 w-3/4 h-full object-cover opacity-30 mix-blend-luminosity"
         style="-webkit-mask-image:linear-gradient(to right,transparent,#000 65%);mask-image:linear-gradient(to right,transparent,#000 65%)"
         onerror="this.remove()">
    <div class="absolute -right-24 -top-24 w-80 h-80 rounded-full bg-fuchsia-400/30 blur-3xl"></div>
    <div class="absolute -left-20 -bottom-24 w-72 h-72 rounded-full bg-violet-500/20 blur-3xl"></div>

    <div class="relative z-10 max-w-xl">
      <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
        <span class="inline-flex items-center gap-2 text-xs font-medium text-purple-50 bg-white/10 border border-white/20 rounded-full px-3 py-1.5">
          <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>Coordinator Operations
        </span>
        <span id="today" class="text-xs text-purple-100"></span>
      </div>

      <p class="text-sm font-medium text-purple-100 mt-5">Welcome back,</p>
      <h2 class="font-display text-4xl sm:text-5xl font-bold text-white mt-1"><?= e($u['name']) ?></h2>
      <p class="text-purple-100 mt-3">Monitor incidents, coordinate dispatch, and keep every support request moving.</p>

      <div class="flex flex-wrap gap-3 mt-6">
        <a href="#tickets-section" class="inline-flex items-center gap-2 bg-white text-purple-700 font-bold text-sm px-6 py-3.5 rounded-xl shadow-md hover:bg-purple-50 transition">
          <i data-lucide="inbox" class="w-4 h-4"></i>Review Incident Queue
        </a>
        <a href="reports.php" class="inline-flex items-center gap-2 bg-white/10 border border-white/30 text-white font-medium text-sm px-6 py-3.5 rounded-xl hover:bg-white/20 transition">
          <i data-lucide="bar-chart-2" class="w-4 h-4"></i>View Reports
        </a>
      </div>
    </div>

    <div class="relative z-10 w-full lg:w-[290px] lg:h-[255px] shrink-0">
      <div class="hidden lg:block absolute inset-0" aria-hidden="true">
        <svg viewBox="0 0 290 255" class="w-full h-full" fill="none" style="overflow:visible">
          <defs>
            <radialGradient id="aura"><stop offset="0" stop-color="#E879F9" stop-opacity=".45"/><stop offset="1" stop-color="#E879F9" stop-opacity="0"/></radialGradient>
          </defs>
          <circle cx="145" cy="127" r="150" fill="url(#aura)"/>
          <circle class="spin-slow" cx="145" cy="127" r="140" stroke="#E9D5FF" stroke-opacity=".4" stroke-width="1.5" stroke-dasharray="3 9" style="transform-origin:145px 127px"/>
          <circle cx="145" cy="127" r="105" stroke="#E9D5FF" stroke-opacity=".2" stroke-width="1"/>
        </svg>
        <div class="orbit" style="--a:-90deg;--r:140px;--t:30s"><span class="w-10 h-10 rounded-full bg-white/15 backdrop-blur border border-white/30 text-white flex items-center justify-center shadow-lg"><i data-lucide="headphones" class="w-[18px] h-[18px]"></i></span></div>
        <div class="orbit" style="--a:30deg;--r:140px;--t:30s"><span class="w-10 h-10 rounded-full bg-white/15 backdrop-blur border border-white/30 text-amber-300 flex items-center justify-center shadow-lg"><i data-lucide="truck" class="w-[18px] h-[18px]"></i></span></div>
        <div class="orbit" style="--a:150deg;--r:140px;--t:30s"><span class="w-10 h-10 rounded-full bg-white/15 backdrop-blur border border-white/30 text-emerald-300 flex items-center justify-center shadow-lg"><i data-lucide="shield-check" class="w-[18px] h-[18px]"></i></span></div>
      </div>

      <div class="lg:absolute lg:left-1/2 lg:top-1/2 lg:-translate-x-1/2 lg:-translate-y-1/2 lg:w-max rounded-3xl bg-white/10 border border-white/25 backdrop-blur-md p-3 shadow-xl">
        <div class="grid grid-cols-2 gap-2">
          <div class="rounded-2xl bg-white/15 p-3 w-full lg:w-[78px]">
            <i data-lucide="inbox" class="w-4 h-4 text-purple-100"></i>
            <p id="statTotal" class="font-display text-2xl font-bold text-white mt-2 leading-none"><?= count($rows) ?></p>
            <p class="text-[11px] text-purple-100 mt-1 leading-tight">Total incidents</p>
          </div>
          <div class="rounded-2xl bg-white/15 p-3 w-full lg:w-[78px]">
            <i data-lucide="clock" class="w-4 h-4 text-amber-300"></i>
            <p id="statAwaiting" class="font-display text-2xl font-bold text-white mt-2 leading-none"><?= $c['Pending'] ?></p>
            <p class="text-[11px] text-purple-100 mt-1 leading-tight">Awaiting dispatch</p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <section class="grid grid-cols-2 sm:grid-cols-4 gap-4">
    <div class="reveal lift card rounded-2xl p-5" style="--d:0.1s">
      <div class="flex items-center justify-between"><span class="w-11 h-11 rounded-xl bg-purple-50 text-purple-700 flex items-center justify-center"><i data-lucide="layers-3" class="w-5 h-5"></i></span><span class="font-display text-4xl font-bold text-slate-900"><?= count($rows) ?></span></div>
      <p class="text-sm font-medium text-slate-600 mt-3">Total tickets</p>
    </div>
    <div class="reveal lift card rounded-2xl p-5" style="--d:0.2s">
      <div class="flex items-center justify-between"><span class="w-11 h-11 rounded-xl bg-amber-50 text-amber-500 flex items-center justify-center"><i data-lucide="clock-3" class="w-5 h-5"></i></span><span class="font-display text-4xl font-bold text-slate-900"><?= $c['Pending'] ?></span></div>
      <p class="text-sm font-medium text-slate-600 mt-3">Pending assignment</p>
    </div>
    <div class="reveal lift card rounded-2xl p-5" style="--d:0.3s">
      <div class="flex items-center justify-between"><span class="w-11 h-11 rounded-xl bg-violet-50 text-violet-600 flex items-center justify-center"><i data-lucide="loader-circle" class="w-5 h-5"></i></span><span class="font-display text-4xl font-bold text-slate-900"><?= $c['In Progress'] ?></span></div>
      <p class="text-sm font-medium text-slate-600 mt-3">In progress</p>
    </div>
    <div class="reveal lift card rounded-2xl p-5" style="--d:0.4s">
      <div class="flex items-center justify-between"><span class="w-11 h-11 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center"><i data-lucide="circle-check" class="w-5 h-5"></i></span><span class="font-display text-4xl font-bold text-slate-900"><?= $c['Resolved'] ?></span></div>
      <p class="text-sm font-medium text-slate-600 mt-3">Resolved</p>
    </div>
  </section>

  <section id="tickets-section" class="pt-2">
    <div class="flex items-center justify-between mb-3">
      <div>
        <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">All Support Tickets</p>
        <h3 class="font-display text-base font-bold text-slate-800">Incident Queue (<?= count($rows) ?>)</h3>
      </div>
      <div class="flex items-center gap-3">
        <a href="ticket_status.php" class="text-xs font-bold text-slate-600 hover:text-purple-700 hover:underline flex items-center gap-1"><i data-lucide="search" class="w-3.5 h-3.5"></i>Search &amp; filter</a>
        <a href="reports.php" class="text-xs font-bold text-purple-700 hover:underline flex items-center gap-1"><i data-lucide="chart-no-axes-column-increasing" class="w-3.5 h-3.5"></i>View reports</a>
      </div>
    </div>
    <?php ticketsTable($rows, true); ?>
  </section>

  <!-- Coordinator Announcements Management -->
  <section class="bg-white rounded-3xl border border-slate-200 p-6 shadow-xs space-y-4">
    <div class="flex items-center justify-between">
      <div>
        <h3 class="font-display text-base font-bold text-slate-900 flex items-center gap-2">
          <i data-lucide="megaphone" class="w-4 h-4 text-purple-600"></i>
          <span>Portal Announcements</span>
        </h3>
        <p class="text-xs text-slate-500">Publish real-time maintenance or IT service notices to employee dashboards.</p>
      </div>
    </div>
    <form method="post" class="grid sm:grid-cols-12 gap-3 bg-slate-50 p-4 rounded-2xl border border-slate-200">
      <?= tok() ?>
      <input type="hidden" name="add_announcement" value="1">
      <div class="sm:col-span-3">
        <input type="text" name="ann_title" required maxlength="150" placeholder="Notice title..." class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs">
      </div>
      <div class="sm:col-span-5">
        <input type="text" name="ann_message" required placeholder="Announcement details..." class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs">
      </div>
      <div class="sm:col-span-2">
        <select name="ann_level" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold">
          <option value="info">Info</option>
          <option value="warning">Maintenance</option>
          <option value="urgent">Urgent</option>
        </select>
      </div>
      <div class="sm:col-span-2">
        <button type="submit" class="w-full py-2 px-3 bg-purple-600 hover:bg-purple-700 text-white font-bold text-xs rounded-xl transition">Publish</button>
      </div>
    </form>
    <?php if ($announcements): ?>
    <div class="divide-y divide-slate-100">
      <?php foreach ($announcements as $ann): ?>
      <div class="py-2.5 flex items-center justify-between gap-3 text-xs">
        <div class="min-w-0">
          <span class="font-bold text-slate-800"><?= e($ann['title']) ?></span>
          <span class="text-slate-500 ml-1">— <?= e($ann['message']) ?></span>
          <span class="text-[10px] text-slate-400 ml-2">(<?= e($ann['level']) ?> · <?= e(substr($ann['created_at'], 0, 16)) ?>)</span>
        </div>
        <form method="post" class="shrink-0" onsubmit="return confirm('Remove this announcement?');">
          <?= tok() ?>
          <input type="hidden" name="delete_announcement_id" value="<?= (int)$ann['id'] ?>">
          <button type="submit" class="text-rose-600 hover:text-rose-800 font-semibold px-2 py-1 rounded-lg hover:bg-rose-50 transition">Delete</button>
        </form>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </section>

  <!-- Coordinator Assign Staff Modal with Confirmation -->
  <?php $allTechs = q("SELECT * FROM v_technician_stats")->fetchAll(); ?>
  <div id="assignModal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-slate-200 transform transition-all animate-fade-in">
      <div class="flex items-center justify-between pb-4 border-b border-slate-100">
        <div class="flex items-center gap-2.5">
          <div class="w-9 h-9 rounded-xl bg-purple-100 text-purple-700 flex items-center justify-center">
            <i data-lucide="user-check" class="w-4 h-4"></i>
          </div>
          <div>
            <h3 class="text-base font-bold text-slate-900" id="assignModalTitle">Assign Staff to Ticket</h3>
            <p class="text-xs text-slate-400" id="assignModalSub">Select technician to attend request</p>
          </div>
        </div>
        <button type="button" onclick="closeAssignModal()" class="text-slate-400 hover:text-slate-600 p-1.5 rounded-xl hover:bg-slate-100 transition">
          <i data-lucide="x" class="w-4 h-4"></i>
        </button>
      </div>

      <form method="post" id="dashboardAssignForm" class="mt-4 space-y-4">
        <?= tok() ?>
        <input type="hidden" name="assign_ticket_id" id="modalTicketId" value="">

        <!-- Ticket Summary Box in Modal -->
        <div class="bg-slate-50 rounded-2xl p-3.5 border border-slate-200/80">
          <div class="flex items-center justify-between">
            <span class="font-mono text-xs font-bold text-purple-700 bg-purple-50 px-2.5 py-0.5 rounded-lg border border-purple-200" id="modalTicketNo">#TX-</span>
            <span class="text-xs font-semibold text-slate-600 bg-white px-2 py-0.5 rounded-md border border-slate-200" id="modalTicketCat">Hardware</span>
          </div>
          <p class="text-xs font-bold text-slate-800 mt-2 truncate" id="modalTicketTitle">Ticket Title</p>
        </div>

        <div>
          <label class="block text-xs font-bold text-slate-700 uppercase mb-1.5">Select Staff Technician</label>
          <select name="tech_id" id="modalTechSelect" class="w-full rounded-xl border-slate-200 text-xs focus:ring-2 focus:ring-purple-500 py-2.5 px-3 bg-white">
            <?php foreach ($allTechs as $tc): ?>
            <option value="<?= $tc['technician_id'] ?>" data-name="<?= e($tc['name']) ?>" data-spec="<?= e($tc['specialization']) ?>">
              <?= e($tc['name']) ?> · <?= e($tc['specialization']) ?> (Status: <?= e($tc['status']) ?>, <?= (int)$tc['active_count'] ?> active)
            </option>
            <?php endforeach; ?>
          </select>
          <p class="text-[11px] text-slate-400 mt-1">Recommended: Select technician specialized in the ticket category.</p>
        </div>

        <!-- Confirmation Notice -->
        <div class="bg-purple-50/60 border border-purple-100 rounded-xl p-3 text-xs text-purple-900 flex items-start gap-2.5">
          <i data-lucide="info" class="w-4 h-4 text-purple-600 shrink-0 mt-0.5"></i>
          <span>After confirming, the assigned staff member will be alerted and the employee will receive an assignment confirmation.</span>
        </div>

        <div class="flex items-center justify-end gap-2.5 pt-2">
          <button type="button" onclick="closeAssignModal()" class="px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 transition">
            Cancel
          </button>
          <button type="button" onclick="openDashboardConfirmStep()" class="px-5 py-2.5 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-xs font-bold shadow-md transition inline-flex items-center gap-2 hover:scale-105 active:scale-95">
            <i data-lucide="check" class="w-4 h-4"></i>
            <span>Confirm Assignment</span>
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- Dashboard Confirmation Step Modal -->
  <div id="dashboardConfirmModal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-200 animate-fade-in">
      <div class="w-12 h-12 rounded-2xl bg-purple-100 text-purple-700 flex items-center justify-center mb-4">
        <i data-lucide="user-check" class="w-6 h-6"></i>
      </div>
      <h3 class="text-base font-bold text-slate-900">Confirm Staff Assignment</h3>
      <p class="text-xs text-slate-600 mt-2 leading-relaxed">
        Are you sure you want to assign <strong id="confirmModalTechName" class="text-purple-700"></strong> to ticket <strong id="confirmModalTicketNo" class="text-slate-900"></strong>?
      </p>
      <p class="text-[11px] text-slate-500 mt-2 bg-slate-50 p-2.5 rounded-xl border border-slate-100">
        Both the technician and requesting employee will receive notifications immediately, and status will advance to <em>In Progress</em>.
      </p>
      <div class="flex items-center justify-end gap-2.5 mt-5">
        <button type="button" onclick="closeDashboardConfirmStep()" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50">Back</button>
        <button type="button" onclick="submitDashboardAssign()" class="px-5 py-2 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-xs font-bold shadow-md inline-flex items-center gap-1.5 hover:scale-105 transition">
          <i data-lucide="check" class="w-3.5 h-3.5"></i>Confirm &amp; Assign
        </button>
      </div>
    </div>
  </div>

  <script>
    function openAssignModal(ticketId, ticketNo, title, category, currentTechId = 0) {
      document.getElementById('modalTicketId').value = ticketId;
      document.getElementById('modalTicketNo').textContent = '#' + ticketNo.replace(/^#/, '');
      document.getElementById('modalTicketTitle').textContent = title;
      document.getElementById('modalTicketCat').textContent = category;
      
      const titleEl = document.getElementById('assignModalTitle');
      if (currentTechId > 0) {
        titleEl.textContent = 'Reassign Staff to Ticket ' + ticketNo;
      } else {
        titleEl.textContent = 'Assign Staff to Ticket ' + ticketNo;
      }

      const select = document.getElementById('modalTechSelect');
      if (currentTechId > 0) {
        select.value = currentTechId;
      } else {
        for (let i = 0; i < select.options.length; i++) {
          if (select.options[i].getAttribute('data-spec') === category) {
            select.selectedIndex = i;
            break;
          }
        }
      }

      document.getElementById('assignModal').classList.remove('hidden');
      if (window.lucide) lucide.createIcons();
    }

    function closeAssignModal() {
      document.getElementById('assignModal').classList.add('hidden');
    }

    function openDashboardConfirmStep() {
      const sel = document.getElementById('modalTechSelect');
      const opt = sel.options[sel.selectedIndex];
      const techName = opt.getAttribute('data-name') || opt.text.split('·')[0].trim();
      const ticketNo = document.getElementById('modalTicketNo').textContent;

      document.getElementById('confirmModalTechName').textContent = techName;
      document.getElementById('confirmModalTicketNo').textContent = ticketNo;
      document.getElementById('dashboardConfirmModal').classList.remove('hidden');
      if (window.lucide) lucide.createIcons();
    }

    function closeDashboardConfirmStep() {
      document.getElementById('dashboardConfirmModal').classList.add('hidden');
    }

    function submitDashboardAssign() {
      document.getElementById('dashboardAssignForm').submit();
    }
  </script>


<?php elseif ($u['role'] === 'staff'): ?>
  <!-- Staff Technician Hero Card -->
  <section class="reveal relative overflow-hidden rounded-3xl bg-gradient-to-r from-[#04241a] via-[#064e3b] to-[#059669] shadow-lg p-6 sm:p-10 min-h-[320px] flex flex-col lg:flex-row lg:items-center lg:justify-between gap-8">
    <img src="assets/images/it-tech-specialist.jpg" alt="IT Technical Specialist"
         class="absolute inset-y-0 right-0 w-3/4 h-full object-cover opacity-25 mix-blend-screen"
         style="-webkit-mask-image:linear-gradient(to right,transparent,#000 60%);mask-image:linear-gradient(to right,transparent,#000 60%)"
         onerror="this.remove()">
    <div class="absolute -right-24 -top-24 w-80 h-80 rounded-full bg-emerald-400/25 blur-3xl"></div>
    <div class="absolute -left-20 -bottom-24 w-72 h-72 rounded-full bg-teal-500/20 blur-3xl"></div>

    <div class="relative z-10 max-w-xl">
      <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
        <span class="inline-flex items-center gap-2 text-xs font-medium text-emerald-50 bg-white/10 border border-white/20 rounded-full px-3 py-1.5">
          <span class="w-1.5 h-1.5 rounded-full bg-emerald-300"></span>Technician Operations Console
        </span>
        <span id="today" class="text-xs text-emerald-100"></span>
      </div>

      <p class="text-sm font-medium text-emerald-100 mt-5">Welcome back,</p>
      <h2 class="font-display text-4xl sm:text-5xl font-bold text-white mt-1"><?= e($u['name']) ?></h2>
      <p class="text-emerald-100 mt-3">Diagnose issues, record resolution notes, and keep assigned tickets moving toward completion.</p>

      <div class="flex flex-wrap items-center gap-3 mt-6">
        <a href="#tickets-section" class="inline-flex items-center gap-2 bg-white text-emerald-950 font-bold text-sm px-6 py-3.5 rounded-xl shadow-md hover:bg-emerald-50 transition">
          <i data-lucide="wrench" class="w-4 h-4 text-emerald-700"></i>View Assigned Tasks
        </a>
        <?php if ($tech): ?>
        <form method="post" class="inline-flex items-center gap-3 bg-white/10 border border-white/30 backdrop-blur-xs p-2 px-3.5 rounded-xl">
          <?= tok() ?>
          <span class="text-xs text-emerald-100">Status: <strong class="text-white"><?= e($tech['status']) ?></strong></span>
          <button name="status" value="<?= $tech['status'] === 'Free' ? 'Busy' : 'Free' ?>" class="bg-white/20 hover:bg-white text-emerald-100 hover:text-emerald-950 font-semibold text-xs py-1.5 px-3 rounded-lg transition">
            Set <?= $tech['status'] === 'Free' ? 'Busy' : 'Free' ?>
          </button>
        </form>
        <?php endif; ?>
      </div>
    </div>

    <!-- Rotating Animation Visual with Orbiting Service Icons (matches other 2 dashboards) -->
    <div class="relative z-10 w-full lg:w-[290px] lg:h-[255px] shrink-0">
      <div class="hidden lg:block absolute inset-0" aria-hidden="true">
        <svg viewBox="0 0 290 255" class="w-full h-full" fill="none" style="overflow:visible">
          <defs>
            <radialGradient id="auraStaff"><stop offset="0" stop-color="#34D399" stop-opacity=".45"/><stop offset="1" stop-color="#34D399" stop-opacity="0"/></radialGradient>
          </defs>
          <circle cx="145" cy="127" r="150" fill="url(#auraStaff)"/>
          <circle class="spin-slow" cx="145" cy="127" r="140" stroke="#A7F3D0" stroke-opacity=".4" stroke-width="1.5" stroke-dasharray="3 9" style="transform-origin:145px 127px"/>
          <circle cx="145" cy="127" r="105" stroke="#A7F3D0" stroke-opacity=".2" stroke-width="1"/>
        </svg>
        <div class="orbit" style="--a:-90deg;--r:140px;--t:30s"><span class="w-10 h-10 rounded-full bg-white/15 backdrop-blur border border-white/30 text-white flex items-center justify-center shadow-lg"><i data-lucide="wrench" class="w-[18px] h-[18px]"></i></span></div>
        <div class="orbit" style="--a:30deg;--r:140px;--t:30s"><span class="w-10 h-10 rounded-full bg-white/15 backdrop-blur border border-white/30 text-amber-300 flex items-center justify-center shadow-lg"><i data-lucide="cpu" class="w-[18px] h-[18px]"></i></span></div>
        <div class="orbit" style="--a:150deg;--r:140px;--t:30s"><span class="w-10 h-10 rounded-full bg-white/15 backdrop-blur border border-white/30 text-emerald-300 flex items-center justify-center shadow-lg"><i data-lucide="shield-check" class="w-[18px] h-[18px]"></i></span></div>
      </div>

      <div class="lg:absolute lg:left-1/2 lg:top-1/2 lg:-translate-x-1/2 lg:-translate-y-1/2 lg:w-max rounded-3xl bg-white/10 border border-white/25 backdrop-blur-md p-3 shadow-xl">
        <div class="grid grid-cols-2 gap-2">
          <div class="rounded-2xl bg-white/15 p-3 w-full lg:w-[78px]">
            <i data-lucide="layers-3" class="w-4 h-4 text-emerald-100"></i>
            <p id="statStaffTotal" class="font-display text-2xl font-bold text-white mt-2 leading-none"><?= count($rows) ?></p>
            <p class="text-[11px] text-emerald-100 mt-1 leading-tight">Assigned tasks</p>
          </div>
          <div class="rounded-2xl bg-white/15 p-3 w-full lg:w-[78px]">
            <i data-lucide="loader-circle" class="w-4 h-4 text-teal-300"></i>
            <p id="statStaffProg" class="font-display text-2xl font-bold text-white mt-2 leading-none"><?= $c['In Progress'] ?></p>
            <p class="text-[11px] text-emerald-100 mt-1 leading-tight">In progress</p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <section class="grid grid-cols-2 sm:grid-cols-4 gap-4">
    <div class="reveal lift card rounded-2xl p-5" style="--d:0.1s">
      <div class="flex items-center justify-between"><span class="w-11 h-11 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center"><i data-lucide="wrench" class="w-5 h-5"></i></span><span class="font-display text-4xl font-bold text-slate-900"><?= count($rows) ?></span></div>
      <p class="text-sm font-medium text-slate-600 mt-3">Total assigned</p>
    </div>
    <div class="reveal lift card rounded-2xl p-5" style="--d:0.2s">
      <div class="flex items-center justify-between"><span class="w-11 h-11 rounded-xl bg-amber-50 text-amber-500 flex items-center justify-center"><i data-lucide="clock-3" class="w-5 h-5"></i></span><span class="font-display text-4xl font-bold text-slate-900"><?= $c['Pending'] ?></span></div>
      <p class="text-sm font-medium text-slate-600 mt-3">Awaiting action</p>
    </div>
    <div class="reveal lift card rounded-2xl p-5" style="--d:0.3s">
      <div class="flex items-center justify-between"><span class="w-11 h-11 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center"><i data-lucide="loader-circle" class="w-5 h-5"></i></span><span class="font-display text-4xl font-bold text-slate-900"><?= $c['In Progress'] ?></span></div>
      <p class="text-sm font-medium text-slate-600 mt-3">In progress</p>
    </div>
    <div class="reveal lift card rounded-2xl p-5" style="--d:0.4s">
      <div class="flex items-center justify-between"><span class="w-11 h-11 rounded-xl bg-green-50 text-green-600 flex items-center justify-center"><i data-lucide="circle-check" class="w-5 h-5"></i></span><span class="font-display text-4xl font-bold text-slate-900"><?= $c['Resolved'] ?></span></div>
      <p class="text-sm font-medium text-slate-600 mt-3">Resolved</p>
    </div>
  </section>

  <div class="grid lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 space-y-6">
      <section class="reveal lift card rounded-3xl p-6" style="--d:.5s">
        <?php if ($recentTicket): ?>
        <div class="flex justify-between items-start gap-4">
          <div class="flex gap-4">
            <div class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center shrink-0"><i data-lucide="ticket" class="w-6 h-6"></i></div>
            <div>
              <p class="text-xs font-bold text-emerald-700"><?= e($recentTicket['ticket_no']) ?> · Assigned task highlight</p>
              <h3 class="text-lg font-bold text-slate-900"><?= e($recentTicket['title']) ?></h3>
              <p class="text-sm text-slate-500"><?= e($recentTicket['department'] ?: 'Department not specified') ?> · <?= e(substr($recentTicket['created_at'], 0, 16)) ?></p>
            </div>
          </div>
          <div><?= badge($recentTicket['status']) ?></div>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 mt-5">
          <p class="text-xs text-slate-500">Priority: <?= badge($recentTicket['priority']) ?> <span class="ml-2">Category: <strong class="text-slate-700"><?= e($recentTicket['category']) ?></strong></span></p>
          <a href="ticket.php?id=<?= $recentTicket['id'] ?>" class="inline-flex items-center gap-2 text-sm font-bold text-emerald-700 border border-emerald-200 hover:bg-emerald-50 px-4 py-2 rounded-lg transition">Update task<i data-lucide="arrow-right" class="w-4 h-4"></i></a>
        </div>
        <?php else: ?>
        <div class="text-center py-6 text-sm text-slate-400"><i data-lucide="check-circle-2" class="w-8 h-8 mx-auto mb-2 text-emerald-400"></i>No pending assigned tasks right now!</div>
        <?php endif; ?>
      </section>

      <section>
        <h3 class="sec-title">Technician tools</h3>
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-4">
          <a href="#tickets-section" class="reveal lift card group rounded-2xl min-h-[150px] p-5 flex flex-col justify-center text-center" style="--d:.6s">
            <span class="mx-auto w-12 h-12 rounded-2xl bg-emerald-50 text-emerald-700 flex items-center justify-center transition group-hover:scale-110"><i data-lucide="list-checks" class="w-6 h-6"></i></span>
            <p class="text-sm font-bold text-slate-900 mt-3">Work Queue</p><p class="text-xs text-slate-500">Review all tasks</p>
          </a>
          <a href="ticket_status.php" class="reveal lift card group rounded-2xl min-h-[150px] p-5 flex flex-col justify-center text-center" style="--d:.7s">
            <span class="mx-auto w-12 h-12 rounded-2xl bg-teal-50 text-teal-600 flex items-center justify-center transition group-hover:scale-110"><i data-lucide="clock" class="w-6 h-6"></i></span>
            <p class="text-sm font-bold text-slate-900 mt-3">Task Status</p><p class="text-xs text-slate-500">Track task filters</p>
          </a>
          <a href="notifications.php" class="reveal lift card group rounded-2xl min-h-[150px] p-5 flex flex-col justify-center text-center" style="--d:.8s">
            <span class="mx-auto w-12 h-12 rounded-2xl bg-lime-50 text-lime-700 flex items-center justify-center transition group-hover:scale-110"><i data-lucide="bell" class="w-6 h-6"></i></span>
            <p class="text-sm font-bold text-slate-900 mt-3">Notifications</p><p class="text-xs text-slate-500">Assignment alerts</p>
          </a>
        </div>
      </section>
    </div>

    <aside class="space-y-6">
      <section>
        <h3 class="sec-title">Task progress</h3>
        <div class="card rounded-2xl p-5">
          <div class="flex items-center justify-between text-sm"><span class="text-slate-600">Awaiting action</span><strong class="text-amber-600"><?= $c['Pending'] ?></strong></div>
          <div class="h-2 rounded-full bg-slate-100 mt-2 overflow-hidden"><div class="h-full rounded-full bg-amber-400" style="width:<?= count($rows) ? round(($c['Pending'] / count($rows)) * 100) : 0 ?>%"></div></div>
          <div class="flex items-center justify-between text-sm mt-5"><span class="text-slate-600">Currently in progress</span><strong class="text-teal-600"><?= $c['In Progress'] ?></strong></div>
          <div class="h-2 rounded-full bg-slate-100 mt-2 overflow-hidden"><div class="h-full rounded-full bg-teal-500" style="width:<?= count($rows) ? round(($c['In Progress'] / count($rows)) * 100) : 0 ?>%"></div></div>
          <div class="flex items-center justify-between text-sm mt-5"><span class="text-slate-600">Completed &amp; resolved</span><strong class="text-emerald-600"><?= $c['Resolved'] ?></strong></div>
          <div class="h-2 rounded-full bg-slate-100 mt-2 overflow-hidden"><div class="h-full rounded-full bg-emerald-500" style="width:<?= count($rows) ? round(($c['Resolved'] / count($rows)) * 100) : 0 ?>%"></div></div>
        </div>
      </section>
      <?php if ($tech): ?>
      <section class="reveal lift card rounded-2xl p-5 border-l-2 border-l-emerald-500" style="--d:.7s">
        <div class="flex gap-3"><i data-lucide="shield-check" class="w-5 h-5 text-emerald-600 shrink-0 mt-0.5"></i><div><p class="text-sm font-bold text-slate-900">Specialization &amp; Duty</p><p class="text-xs text-slate-500 mt-1">Specialized in <strong class="text-slate-700"><?= e($tech['specialization']) ?></strong>. Current availability is <span class="font-bold <?= $tech['status'] === 'Free' ? 'text-emerald-600' : 'text-amber-600' ?>"><?= e($tech['status']) ?></span>.</p><a href="profile.php" class="inline-flex items-center gap-1 text-xs font-bold text-emerald-700 mt-3 hover:underline">Manage technician profile<i data-lucide="arrow-right" class="w-3.5 h-3.5"></i></a></div></div>
      </section>
      <?php endif; ?>
    </aside>
  </div>

  <section id="tickets-section" class="pt-2">
    <div class="flex items-center justify-between mb-3">
      <div>
        <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Work Queue</p>
        <h3 class="font-display text-base font-bold text-slate-800">Your Assigned Incidents (<?= count($rows) ?>)</h3>
      </div>
      <a href="ticket_status.php" class="text-xs font-bold text-emerald-700 hover:underline flex items-center gap-1"><i data-lucide="list-filter" class="w-3.5 h-3.5"></i>Filter status</a>
    </div>
    <?php ticketsTable($rows); ?>
  </section>
<?php endif; ?>

<!-- Urgent Helpdesk Call Banner -->
<div class="bg-white rounded-2xl border border-slate-200 shadow-xs p-4 text-center text-xs text-slate-500 flex items-center justify-center gap-2">
  <i data-lucide="phone-call" class="w-4 h-4 text-rose-500"></i>
  <span>For urgent assistance, contact your ICT Helpdesk Coordinator.</span>
</div>

<p class="text-center text-[11px] text-slate-400 pt-2">ICT Assist v1.0 (Web) · ICT Unit &copy; 2026</p>

<script>
  document.querySelectorAll('#today').forEach(el => {
    el.textContent = '· ' + new Date().toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long' });
  });
</script>
<?php foot(); ?>

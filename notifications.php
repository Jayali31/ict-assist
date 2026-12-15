<?php
require_once 'config.php';
need();
check();
$u = me();

// Handle Mark All As Read
if (isset($_POST['mark_all'])) {
  q("UPDATE notifications SET is_read=1 WHERE user_id=?", [$u['id']]);
  header('Location: notifications.php');
  exit;
}

// Handle Mark Single As Read
if (isset($_POST['mark_read_id'])) {
  $notifId = (int)$_POST['mark_read_id'];
  q("UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?", [$notifId, $u['id']]);
  header('Location: notifications.php');
  exit;
}

// Handle Delete Single Notification
if (isset($_POST['delete_notif_id'])) {
  $notifId = (int)$_POST['delete_notif_id'];
  q("DELETE FROM notifications WHERE id=? AND user_id=?", [$notifId, $u['id']]);
  header('Location: notifications.php');
  exit;
}

// Handle Clear All Read Notifications
if (isset($_POST['clear_read'])) {
  q("DELETE FROM notifications WHERE user_id=? AND is_read=1", [$u['id']]);
  header('Location: notifications.php');
  exit;
}

// Handle Direct View with Auto-Mark-As-Read
if (isset($_GET['read']) && isset($_GET['tid'])) {
  $notifId = (int)$_GET['read'];
  $ticketId = (int)$_GET['tid'];
  q("UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?", [$notifId, $u['id']]);
  header("Location: ticket.php?id=$ticketId");
  exit;
}

$rows = q("SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 100", [$u['id']])->fetchAll();
$unreadCount = 0;
foreach ($rows as $r) {
  if (!$r['is_read']) $unreadCount++;
}

$isCoord = $u['role'] === 'coordinator';
$isStaff = $u['role'] === 'staff';
$isEmp   = $u['role'] === 'employee';

head('Notifications');
?>

<div class="space-y-4">
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-1">
    <div>
      <div class="flex items-center gap-2">
        <h2 class="text-xl sm:text-2xl font-bold text-slate-900">Notifications</h2>
        <span class="text-xs font-bold <?= $unreadCount ? 'bg-rose-50 text-rose-600 border border-rose-200' : 'bg-slate-100 text-slate-500' ?> px-2.5 py-0.5 rounded-full">
          <?= $unreadCount ?> unread
        </span>
      </div>
      <p class="text-xs text-slate-500 mt-1">
        <?php if ($isCoord): ?>
          Incident queue alerts, technician assignments, and status updates across all branches.
        <?php elseif ($isStaff): ?>
          Direct task assignments and dispatch alerts from the Helpdesk Coordinator.
        <?php else: ?>
          Live updates and technician progress on your submitted support requests.
        <?php endif; ?>
      </p>
    </div>

    <div class="flex flex-wrap items-center gap-2">
      <?php if ($unreadCount > 0): ?>
      <form method="post" class="inline">
        <?= tok() ?>
        <button name="mark_all" value="1" class="bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold px-4 py-2.5 rounded-xl border border-slate-200 shadow-xs transition flex items-center gap-2">
          <i data-lucide="check-check" class="w-4 h-4 text-emerald-600"></i>
          <span>Mark all as read</span>
        </button>
      </form>
      <?php endif; ?>
      <?php if (count($rows) > $unreadCount): ?>
      <form method="post" class="inline" onsubmit="return confirm('Clear all read notifications?');">
        <?= tok() ?>
        <button name="clear_read" value="1" class="bg-white hover:bg-rose-50 text-rose-600 text-xs font-semibold px-4 py-2.5 rounded-xl border border-rose-200 shadow-xs transition flex items-center gap-2">
          <i data-lucide="trash-2" class="w-4 h-4"></i>
          <span>Clear read</span>
        </button>
      </form>
      <?php endif; ?>
    </div>
  </div>

  <?php if (!$rows): ?>
  <div class="bg-white rounded-3xl border border-slate-200 p-12 text-center shadow-xs">
    <div class="w-14 h-14 bg-slate-100 text-slate-400 rounded-2xl flex items-center justify-center mx-auto mb-3">
      <i data-lucide="bell-off" class="w-7 h-7"></i>
    </div>
    <h3 class="text-sm font-bold text-slate-700">No notifications yet</h3>
    <p class="text-xs text-slate-400 mt-1 max-w-sm mx-auto">You're all caught up! Updates regarding tickets, tasks, assignments, and incident alerts will appear here in real time.</p>
  </div>
  <?php else: ?>
  <div class="space-y-3">
    <?php foreach ($rows as $n):
      $isRead = (bool)$n['is_read'];
      $type = $n['type'] ?? 'info';
      
      // Determine tag and theme
      $borderCls = $isCoord ? 'border-l-4 border-purple-600' : ($isStaff ? 'border-l-4 border-emerald-600' : 'border-l-4 border-blue-500');
      $icon = 'info';
      $iconColor = $isCoord ? 'text-purple-600 bg-purple-50' : ($isStaff ? 'text-emerald-600 bg-emerald-50' : 'text-blue-500 bg-blue-50');
      $tagLabel = 'Information';
      $tagBg = 'bg-slate-100 text-slate-600';

      if (stripos($n['title'], 'assign') !== false) {
        $tagLabel = 'Assignment';
        $tagBg = $isCoord ? 'bg-purple-50 text-purple-700' : ($isStaff ? 'bg-emerald-50 text-emerald-700' : 'bg-blue-50 text-blue-700');
      } elseif (stripos($n['title'], 'resolved') !== false) {
        $tagLabel = 'Resolved';
        $tagBg = 'bg-emerald-50 text-emerald-700';
      } elseif (stripos($n['title'], 'progress') !== false || stripos($n['title'], 'status') !== false) {
        $tagLabel = 'Update';
        $tagBg = 'bg-amber-50 text-amber-700';
      } elseif (stripos($n['title'], 'submitted') !== false || stripos($n['title'], 'pending') !== false) {
        $tagLabel = 'Submission';
        $tagBg = 'bg-sky-50 text-sky-700';
      }

      if ($type === 'warning') {
        $borderCls = 'border-l-4 border-amber-500';
        $icon = 'alert-triangle';
        $iconColor = 'text-amber-500 bg-amber-50';
      } elseif ($type === 'success') {
        $borderCls = 'border-l-4 border-emerald-500';
        $icon = 'check-circle-2';
        $iconColor = 'text-emerald-500 bg-emerald-50';
      }
      $viewBtnCls = $isCoord ? 'text-purple-700 border-purple-200 hover:bg-purple-50' : ($isStaff ? 'text-emerald-700 border-emerald-200 hover:bg-emerald-50' : 'text-neon border-blue-200 hover:bg-blue-50');
    ?>
    <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200 <?= $borderCls ?> shadow-xs flex items-start justify-between gap-4 <?= $isRead ? 'opacity-80 hover:opacity-100' : 'ring-1 ring-slate-100' ?> transition">
      <div class="flex items-start space-x-3.5 min-w-0">
        <div class="w-9 h-9 rounded-xl <?= $iconColor ?> flex items-center justify-center shrink-0 mt-0.5">
          <i data-lucide="<?= $icon ?>" class="w-4 h-4"></i>
        </div>
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-md <?= $tagBg ?>"><?= $tagLabel ?></span>
            <h4 class="text-xs sm:text-sm font-bold text-slate-900"><?= e($n['title']) ?></h4>
            <?php if (!$isRead): ?>
            <span class="w-2 h-2 rounded-full bg-rose-500 shrink-0" title="Unread"></span>
            <?php endif; ?>
          </div>
          <p class="text-xs text-slate-600 mt-1 leading-relaxed"><?= e($n['subtitle']) ?></p>
          <span class="inline-block text-[11px] text-slate-400 mt-2 font-medium"><?= e($n['created_at']) ?></span>
        </div>
      </div>

      <div class="flex items-center gap-2 shrink-0">
        <?php if (!$isRead): ?>
        <form method="post" class="inline" title="Mark as read">
          <?= tok() ?>
          <input type="hidden" name="mark_read_id" value="<?= (int)$n['id'] ?>">
          <button type="submit" class="p-1.5 rounded-lg text-slate-400 hover:text-emerald-600 hover:bg-emerald-50 transition" title="Mark read">
            <i data-lucide="check" class="w-4 h-4"></i>
          </button>
        </form>
        <?php endif; ?>

        <?php if (!empty($n['ticket_id'])): ?>
        <a href="notifications.php?read=<?= (int)$n['id'] ?>&tid=<?= (int)$n['ticket_id'] ?>" class="text-xs font-semibold <?= $viewBtnCls ?> border px-3 py-1.5 rounded-lg transition flex items-center gap-1">
          <span>View Ticket</span>
          <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
        </a>
        <?php endif; ?>

        <form method="post" class="inline" title="Delete notification">
          <?= tok() ?>
          <input type="hidden" name="delete_notif_id" value="<?= (int)$n['id'] ?>">
          <button type="submit" class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition" title="Delete">
            <i data-lucide="trash-2" class="w-4 h-4"></i>
          </button>
        </form>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<?php foot(); ?>

<?php
require_once 'config.php';
need();
check();

$u = me();
$id = (int)($_GET['id'] ?? 0);

$t = q("SELECT v.*, t.created_by uid, t.assigned_tech_id FROM v_tickets v JOIN tickets t ON t.id=v.id WHERE v.id=?", [$id])->fetch();
if (!$t) {
  http_response_code(404);
  head('Ticket Not Found');
  echo '<div class="max-w-md mx-auto mt-12 bg-white rounded-3xl p-8 border border-slate-200 text-center shadow-sm">
          <div class="w-14 h-14 bg-slate-100 text-slate-400 rounded-2xl flex items-center justify-center mx-auto mb-3">
            <i data-lucide="file-question" class="w-7 h-7"></i>
          </div>
          <h2 class="text-lg font-bold text-slate-800">Ticket Not Found</h2>
          <p class="text-xs text-slate-500 mt-2">The requested support ticket does not exist or may have been removed.</p>
          <a href="dashboard.php" class="inline-flex items-center gap-2 mt-5 bg-slate-900 text-white font-semibold text-xs px-5 py-2.5 rounded-xl hover:bg-slate-800 transition">Return to Dashboard</a>
        </div>';
  foot();
  exit;
}

$myTech = null;
if ($u['role'] === 'staff') {
  $techRow = q("SELECT id FROM technicians WHERE user_id=?", [$u['id']])->fetch();
  $myTech = $techRow['id'] ?? 0;
}

// Access Control
if (($u['role'] === 'employee' && (int)$t['uid'] !== (int)$u['id']) ||
    ($u['role'] === 'staff' && (!$myTech || (int)$t['assigned_tech_id'] !== (int)$myTech))) {
  http_response_code(403);
  head('Access Denied');
  echo '<div class="max-w-md mx-auto mt-12 bg-white rounded-3xl p-8 border border-slate-200 text-center shadow-sm">
          <div class="w-14 h-14 bg-rose-50 text-rose-500 rounded-2xl flex items-center justify-center mx-auto mb-3">
            <i data-lucide="shield-alert" class="w-7 h-7"></i>
          </div>
          <h2 class="text-lg font-bold text-slate-800">Permission Restricted</h2>
          <p class="text-xs text-slate-500 mt-2 leading-relaxed">You do not have access to view this ticket. You can only view tickets raised by yourself or assigned to your technician profile.</p>
          <a href="dashboard.php" class="inline-flex items-center gap-2 mt-5 bg-slate-900 text-white font-semibold text-xs px-5 py-2.5 rounded-xl hover:bg-slate-800 transition">Return to Dashboard</a>
        </div>';
  foot();
  exit;
}

$msg = '';
$msgType = 'success';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
  // 1. Coordinator: Assign or Reassign Technician
  if ($u['role'] === 'coordinator' && isset($_POST['tech_id'])) {
    $techId = (int)$_POST['tech_id'];
    $res = assignTechnician($id, $techId, $u);
    if ($res['success']) {
      header("Location: ticket.php?id=$id&assigned=1&tech=" . urlencode($res['tech_name']));
      exit;
    }
  }

  // 2. Coordinator: Adjust Priority
  if ($u['role'] === 'coordinator' && isset($_POST['coord_priority']) && in_array($_POST['coord_priority'], ['High', 'Medium', 'Low'])) {
    $newPri = $_POST['coord_priority'];
    if ($newPri !== $t['priority']) {
      q("UPDATE tickets SET priority=? WHERE id=?", [$newPri, $id]);
      $note = "Priority adjusted from {$t['priority']} to $newPri by Coordinator {$u['name']}";
      q("INSERT INTO ticket_updates(ticket_id, author_id, note) VALUES(?, ?, ?)", [$id, $u['id'], $note]);

      // Notify Employee
      notify($t['uid'], $id, "Priority changed for #TX-$id", "Coordinator {$u['name']} adjusted priority to $newPri.", $newPri === 'High' ? 'warning' : 'info', 'ticket_status_changes');

      // Notify Staff
      if (!empty($t['assigned_tech_id'])) {
        $assignedTech = q("SELECT te.user_id FROM technicians te WHERE te.id=?", [$t['assigned_tech_id']])->fetch();
        if ($assignedTech && !empty($assignedTech['user_id'])) {
          notify($assignedTech['user_id'], $id, "Priority updated for #TX-$id", "Priority set to $newPri by Coordinator {$u['name']}.", $newPri === 'High' ? 'warning' : 'info', 'ticket_status_changes');
        }
      }
    }
  }

  // 3. Coordinator: Reclassify Category
  if ($u['role'] === 'coordinator' && isset($_POST['coord_category'])) {
    $newCat = trim($_POST['coord_category']);
    $catRow = q("SELECT id FROM categories WHERE name=?", [$newCat])->fetch();
    if ($catRow && $newCat !== $t['category']) {
      q("UPDATE tickets SET category_id=? WHERE id=?", [$catRow['id'], $id]);
      $note = "Category reclassified from '{$t['category']}' to '$newCat' by Coordinator {$u['name']}";
      q("INSERT INTO ticket_updates(ticket_id, author_id, note) VALUES(?, ?, ?)", [$id, $u['id'], $note]);
    }
  }

  // 4. Coordinator: Reopen Resolved Ticket
  if ($u['role'] === 'coordinator' && isset($_POST['coord_reopen'])) {
    $st = !empty($t['assigned_tech_id']) ? 'In Progress' : 'Pending';
    $reopenReason = trim($_POST['reopen_reason'] ?? '') ?: 'Ticket reopened by Helpdesk Coordinator for further diagnostics.';
    q("UPDATE tickets SET status=?, resolved_at=NULL WHERE id=?", [$st, $id]);
    q("INSERT INTO ticket_updates(ticket_id, author_id, note, new_status) VALUES(?, ?, ?, ?)", [$id, $u['id'], $reopenReason, $st]);

    notify($t['uid'], $id, "Ticket #TX-$id Reopened", "Coordinator {$u['name']}: $reopenReason", 'warning', 'ticket_status_changes');
    if (!empty($t['assigned_tech_id'])) {
      $assignedTech = q("SELECT te.user_id FROM technicians te WHERE te.id=?", [$t['assigned_tech_id']])->fetch();
      if ($assignedTech && !empty($assignedTech['user_id'])) {
        notify($assignedTech['user_id'], $id, "Task #TX-$id Reopened", "Coordinator reopened this task: $reopenReason", 'warning', 'ticket_status_changes');
      }
    }
  }

  // 5. Coordinator: Update Status or Post Dispatch Directive
  if ($u['role'] === 'coordinator' && isset($_POST['coord_status']) && in_array($_POST['coord_status'], ['Pending', 'In Progress', 'Resolved'])) {
    $st = $_POST['coord_status'];
    $rawNote = trim($_POST['coord_note'] ?? '');
    $isDirective = !empty($_POST['is_directive']);

    $note = $rawNote ?: "Status set to $st by Coordinator";
    if ($isDirective) {
      $note = "[Coordinator Directive] " . ($rawNote ?: "Urgent dispatch directive logged by {$u['name']}");
    }
    
    q("UPDATE tickets SET status=?, resolved_at=IF(?='Resolved',NOW(),NULL) WHERE id=?", [$st, $st, $id]);
    q("INSERT INTO ticket_updates(ticket_id, author_id, note, new_status) VALUES(?, ?, ?, ?)", [$id, $u['id'], $note, $st]);

    // Notify Employee
    if ($st === 'Resolved') {
      notify($t['uid'], $id, "Ticket #TX-$id has been resolved", "Coordinator {$u['name']} marked your ticket as resolved. Note: $note", 'success', 'ticket_status_changes');
    } else {
      notify($t['uid'], $id, "Status update on ticket #TX-$id", "Coordinator {$u['name']}: $note", 'info', 'ticket_status_changes');
    }

    // Notify Assigned Staff (if ticket has an assigned technician)
    if (!empty($t['assigned_tech_id'])) {
      $assignedTech = q("SELECT te.user_id FROM technicians te WHERE te.id=?", [$t['assigned_tech_id']])->fetch();
      if ($assignedTech && !empty($assignedTech['user_id'])) {
        notify(
          $assignedTech['user_id'],
          $id,
          $isDirective ? "🚨 Directive on task #TX-$id from Coordinator" : ($st === 'Resolved' ? "Task #TX-$id marked resolved by Coordinator" : "Coordinator update on task #TX-$id"),
          "Coordinator {$u['name']}: $note",
          $isDirective ? 'warning' : ($st === 'Resolved' ? 'success' : 'info'),
          'ticket_status_changes'
        );
      }
    }

    // Notify other coordinators
    foreach (q("SELECT id FROM users WHERE role='coordinator' AND id != ?", [$u['id']])->fetchAll() as $c) {
      notify($c['id'], $id, "Ticket #TX-$id updated to $st by {$u['name']}", $note, $st === 'Resolved' ? 'success' : 'info');
    }
  }

  // 3. Staff: Update Progress or Mark Resolved
  if ($u['role'] === 'staff' && in_array($_POST['status'] ?? '', ['In Progress', 'Resolved'])) {
    $st = $_POST['status'];
    $note = trim($_POST['note'] ?? '') ?: "Status changed to $st";
    
    q("UPDATE tickets SET status=?, resolved_at=IF(?='Resolved',NOW(),NULL) WHERE id=?", [$st, $st, $id]);
    q("INSERT INTO ticket_updates(ticket_id, author_id, note, new_status) VALUES(?, ?, ?, ?)", [$id, $u['id'], $note, $st]);

    if ($st === 'Resolved') {
      // Notify Employee that ticket is resolved
      notify(
        $t['uid'], 
        $id, 
        "Ticket #TX-$id has been resolved", 
        "Technician {$u['name']} completed your request. Resolution: $note", 
        'success', 
        'ticket_status_changes'
      );
      // Notify Coordinators that technician resolved ticket
      foreach (q("SELECT id FROM users WHERE role='coordinator'")->fetchAll() as $c) {
        notify(
          $c['id'], 
          $id, 
          "Ticket #TX-$id resolved by {$u['name']}", 
          "Technician completed task. Resolution: $note", 
          'success', 
          'ticket_status_changes'
        );
      }
    } else {
      // Notify Employee of progress update
      notify(
        $t['uid'], 
        $id, 
        "Progress update on ticket #TX-$id", 
        "Technician {$u['name']}: $note", 
        'info', 
        'ticket_status_changes'
      );
      // Notify Coordinators of technician progress
      foreach (q("SELECT id FROM users WHERE role='coordinator'")->fetchAll() as $c) {
        notify(
          $c['id'], 
          $id, 
          "Progress on #TX-$id by {$u['name']}", 
          "Diagnostic note: $note", 
          'info', 
          'ticket_status_changes'
        );
      }
    }
  }

  // 4. Employee: Post Follow-up Message / Question
  if ($u['role'] === 'employee' && isset($_POST['employee_note']) && $t['status'] !== 'Resolved') {
    $empNote = trim($_POST['employee_note']);
    if ($empNote !== '') {
      q("INSERT INTO ticket_updates(ticket_id, author_id, note) VALUES(?, ?, ?)", [$id, $u['id'], $empNote]);

      // Notify Assigned Staff (if assigned)
      if (!empty($t['assigned_tech_id'])) {
        $assignedTech = q("SELECT te.user_id FROM technicians te WHERE te.id=?", [$t['assigned_tech_id']])->fetch();
        if ($assignedTech && !empty($assignedTech['user_id'])) {
          notify(
            $assignedTech['user_id'],
            $id,
            "Employee update on task #TX-$id",
            "{$u['name']}: $empNote",
            'info'
          );
        }
      }

      // Notify Coordinators
      foreach (q("SELECT id FROM users WHERE role='coordinator'")->fetchAll() as $c) {
        notify(
          $c['id'],
          $id,
          "Employee note on #TX-$id by {$u['name']}",
          "'{$t['title']}': $empNote",
          'info'
        );
      }
    }
  }

  // 5. Employee: Edit Pending Unassigned Ticket
  if ($u['role'] === 'employee' && isset($_POST['employee_edit']) && $t['status'] === 'Pending' && empty($t['assigned_tech_id'])) {
    $newTitle = mb_substr(trim($_POST['edit_title'] ?? ''), 0, 200);
    $newDesc  = mb_substr(trim($_POST['edit_description'] ?? ''), 0, 2000);
    $newPri   = in_array($_POST['edit_priority'] ?? '', ['High', 'Medium', 'Low'], true) ? $_POST['edit_priority'] : $t['priority'];
    if ($newTitle !== '' && $newDesc !== '') {
      q("UPDATE tickets SET title=?, description=?, priority=? WHERE id=? AND created_by=?", [$newTitle, $newDesc, $newPri, $id, $u['id']]);
      q("INSERT INTO ticket_updates(ticket_id, author_id, note) VALUES(?, ?, ?)", [$id, $u['id'], 'Ticket details updated by requester']);
    }
  }

  // 6. Delete Ticket (Coordinator anytime, or Employee while Pending & unassigned)
  if (isset($_POST['delete_ticket'])) {
    $canDelete = ($u['role'] === 'coordinator') ||
                 ($u['role'] === 'employee' && (int)$t['uid'] === (int)$u['id'] && $t['status'] === 'Pending' && empty($t['assigned_tech_id']));
    if ($canDelete) {
      try {
        $pdo->beginTransaction();
        q("DELETE FROM notifications WHERE ticket_id=?", [$id]);
        q("DELETE FROM ticket_updates WHERE ticket_id=?", [$id]);
        q("DELETE FROM tickets WHERE id=?", [$id]);
        $pdo->commit();
        if (!empty($t['attachment'])) {
          $attPath = __DIR__ . '/uploads/' . basename($t['attachment']);
          if (file_exists($attPath)) {
            @unlink($attPath);
          }
        }
        header('Location: ticket_status.php?deleted=1');
        exit;
      } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Delete ticket error: ' . $e->getMessage());
      }
    }
  }

  header("Location: ticket.php?id=$id");
  exit;
}

// Reload fresh ticket record & timeline after any updates
$t = q("SELECT v.*, t.created_by uid, t.assigned_tech_id FROM v_tickets v JOIN tickets t ON t.id=v.id WHERE v.id=?", [$id])->fetch();
$log = q("SELECT tu.*, u.name, u.role, u.profile_image FROM ticket_updates tu LEFT JOIN users u ON u.id=tu.author_id WHERE ticket_id=? ORDER BY tu.id ASC", [$id])->fetchAll();

$isCoord = $u['role'] === 'coordinator';
$isStaff = $u['role'] === 'staff';
$isEmp   = $u['role'] === 'employee';

head($t['ticket_no'] . ' - ' . $t['title']);
?>

<div class="space-y-6">
  <?php if (isset($_GET['assigned']) && !empty($_GET['tech'])): ?>
  <div class="reveal bg-emerald-50 border border-emerald-200 rounded-2xl p-4 sm:p-5 flex items-center justify-between gap-4 shadow-sm animate-fade-in">
    <div class="flex items-center gap-3.5">
      <div class="w-10 h-10 rounded-xl bg-emerald-600 text-white flex items-center justify-center shrink-0 shadow-xs">
        <i data-lucide="check-circle-2" class="w-5 h-5"></i>
      </div>
      <div>
        <h4 class="text-sm font-bold text-slate-900">Successfully assigned</h4>
        <p class="text-xs text-slate-600 mt-0.5">Technician <strong class="text-emerald-700"><?= e($_GET['tech']) ?></strong> was successfully assigned to this ticket. Both the technician and requesting employee have been notified.</p>
      </div>
    </div>
    <button onclick="this.closest('.reveal').remove()" class="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg transition" title="Dismiss"><i data-lucide="x" class="w-4 h-4"></i></button>
  </div>
  <?php endif; ?>

  <!-- Top Navigation & Status Banner -->
  <div class="flex flex-wrap items-center justify-between gap-4">
    <div class="flex items-center gap-3">
      <a href="dashboard.php" class="w-10 h-10 rounded-xl bg-white border border-slate-200 text-slate-600 hover:text-slate-900 hover:bg-slate-50 flex items-center justify-center transition shadow-xs" title="Back to Dashboard">
        <i data-lucide="arrow-left" class="w-4 h-4"></i>
      </a>
      <div>
        <div class="flex items-center gap-2">
          <span class="font-mono text-xs font-bold <?= $isCoord ? 'text-purple-700 bg-purple-50' : ($isStaff ? 'text-emerald-700 bg-emerald-50' : 'text-blue-700 bg-blue-50') ?> px-2.5 py-1 rounded-lg">#<?= e($t['ticket_no']) ?></span>
          <span class="text-xs text-slate-400">Created <?= e(substr($t['created_at'], 0, 16)) ?></span>
        </div>
        <h1 class="text-xl sm:text-2xl font-bold text-slate-900 mt-1"><?= e($t['title']) ?></h1>
      </div>
    </div>
    <div class="flex items-center gap-2">
      <?= badge($t['priority']) ?>
      <?= badge($t['status']) ?>
    </div>
  </div>

  <div class="grid lg:grid-cols-3 gap-6">
    <!-- Left Column: Incident Description, Timeline & Actions -->
    <div class="lg:col-span-2 space-y-6">
      <!-- Incident Description Card -->
      <div class="bg-white rounded-3xl border border-slate-200 p-6 shadow-xs">
        <h3 class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-2">Problem Description</h3>
        <p class="text-sm text-slate-700 whitespace-pre-line leading-relaxed"><?= e($t['description']) ?></p>

        <?php if (!empty($t['attachment'])): 
          $attFile = basename($t['attachment']);
          $attPath = __DIR__ . '/uploads/' . $attFile;
          $attExists = file_exists($attPath);
          $attExt = strtolower(pathinfo($attFile, PATHINFO_EXTENSION));
          $isImgAtt = in_array($attExt, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
        ?>
        <div class="mt-5 pt-4 border-t border-slate-100 space-y-3">
          <div class="flex items-center justify-between">
            <span class="inline-flex items-center gap-2 text-xs font-semibold text-slate-600">
              <i data-lucide="paperclip" class="w-4 h-4 text-slate-400"></i>Attachment: <?= e($attFile) ?>
            </span>
            <?php if ($attExists): ?>
            <a href="uploads/<?= e($attFile) ?>" target="_blank" class="inline-flex items-center gap-1.5 text-xs font-bold <?= $isCoord ? 'text-purple-700 hover:text-purple-800' : ($isStaff ? 'text-emerald-700 hover:text-emerald-800' : 'text-neon hover:text-blue-700') ?> hover:underline">
              <i data-lucide="external-link" class="w-3.5 h-3.5"></i>Open Full File
            </a>
            <?php else: ?>
            <span class="text-[11px] text-slate-400 italic">File unavailable on disk</span>
            <?php endif; ?>
          </div>
          <?php if ($attExists && $isImgAtt): ?>
          <a href="uploads/<?= e($attFile) ?>" target="_blank" class="block max-w-xs rounded-2xl overflow-hidden border border-slate-200 hover:opacity-95 transition">
            <img src="uploads/<?= e($attFile) ?>" alt="Ticket attachment" class="w-full h-auto max-h-48 object-cover">
          </a>
          <?php endif; ?>
        </div>
        <?php endif; ?>
      </div>

      <!-- Coordinator Command Center (Full Incident Management) -->
      <?php if ($isCoord): $techs = q("SELECT * FROM v_technician_stats")->fetchAll(); ?>
      <div class="bg-white rounded-3xl border border-purple-200 border-l-4 border-l-purple-600 p-6 shadow-sm space-y-6">
        
        <!-- Header -->
        <div class="flex items-center justify-between pb-3 border-b border-purple-100">
          <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-purple-100 text-purple-700 flex items-center justify-center shrink-0 shadow-sm">
              <i data-lucide="shield-check" class="w-5 h-5"></i>
            </div>
            <div>
              <div class="flex items-center gap-2">
                <h3 class="text-base font-bold text-slate-900">Coordinator Command Center</h3>
                <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-full bg-purple-100 text-purple-700">Dispatcher Controls</span>
              </div>
              <p class="text-xs text-slate-500">Manage dispatch, priority, categorization, and ticket lifecycle.</p>
            </div>
          </div>
          <?php if ($t['status'] === 'Resolved'): ?>
          <span class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-bold bg-blue-100 text-blue-700">
            <i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i>Resolved Incident
          </span>
          <?php endif; ?>
        </div>

        <!-- 1. Staff Assignment & Reassignment -->
        <div class="space-y-3">
          <div class="flex items-center justify-between">
            <h4 class="text-xs font-bold text-slate-700 uppercase tracking-wider flex items-center gap-1.5">
              <i data-lucide="user-check" class="w-3.5 h-3.5 text-purple-600"></i>
              <span>Technician Dispatch</span>
            </h4>
            <?php if ($t['assigned_to']): ?>
            <span class="text-xs text-purple-700 font-semibold">Currently Assigned: <strong><?= e($t['assigned_to']) ?></strong></span>
            <?php else: ?>
            <span class="text-xs text-amber-600 font-bold bg-amber-50 px-2 py-0.5 rounded-md border border-amber-200">Awaiting Dispatch</span>
            <?php endif; ?>
          </div>

          <form method="post" id="ticketAssignForm" class="flex flex-col sm:flex-row gap-2.5">
            <?= tok() ?>
            <select name="tech_id" id="ticketTechSelect" class="flex-1 rounded-xl border-slate-200 text-xs py-2.5 px-3 bg-slate-50 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 font-medium">
              <?php foreach ($techs as $x): 
                $isSelected = ($x['technician_id'] == $t['assigned_tech_id']) || (!$t['assigned_tech_id'] && $x['specialization'] == $t['category']);
              ?>
                <option value="<?= $x['technician_id'] ?>" data-name="<?= e($x['name']) ?>" <?= $isSelected ? 'selected' : '' ?>>
                  <?= e($x['name']) ?> · <?= e($x['specialization']) ?> (Status: <?= e($x['status']) ?>, <?= (int)$x['active_count'] ?> active tasks)
                </option>
              <?php endforeach; ?>
            </select>
            <button type="button" onclick="openTicketConfirmModal()" class="bg-purple-600 hover:bg-purple-700 text-white font-semibold text-xs py-2.5 px-5 rounded-xl shadow-xs transition inline-flex items-center justify-center gap-1.5 hover:scale-105 active:scale-95 shrink-0">
              <i data-lucide="user-check" class="w-3.5 h-3.5"></i>
              <span><?= $t['assigned_to'] ? 'Reassign Tech' : 'Dispatch Tech' ?></span>
            </button>
          </form>
        </div>

        <!-- Confirm Modal -->
        <div id="ticketConfirmModal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
          <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-200">
            <div class="w-12 h-12 rounded-2xl bg-purple-100 text-purple-700 flex items-center justify-center mb-4">
              <i data-lucide="user-check" class="w-6 h-6"></i>
            </div>
            <h3 class="text-base font-bold text-slate-900">Confirm Staff Assignment</h3>
            <p class="text-xs text-slate-600 mt-2 leading-relaxed">
              Dispatch <strong id="confirmTechName" class="text-purple-700"></strong> to ticket <strong class="text-slate-900">#<?= e($t['ticket_no']) ?></strong>?
            </p>
            <p class="text-[11px] text-slate-500 mt-2 bg-slate-50 p-2.5 rounded-xl border border-slate-100">
              Both the technician and requesting employee will receive notifications immediately.
            </p>
            <div class="flex items-center justify-end gap-2.5 mt-5">
              <button type="button" onclick="closeTicketConfirmModal()" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50">Cancel</button>
              <button type="button" onclick="submitTicketAssign()" class="px-5 py-2 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-xs font-bold shadow-md inline-flex items-center gap-1.5 hover:scale-105 transition">
                <i data-lucide="check" class="w-3.5 h-3.5"></i>Confirm
              </button>
            </div>
          </div>
        </div>

        <script>
          function openTicketConfirmModal() {
            const sel = document.getElementById('ticketTechSelect');
            const opt = sel.options[sel.selectedIndex];
            const techName = opt.getAttribute('data-name') || opt.text.split('·')[0].trim();
            document.getElementById('confirmTechName').textContent = techName;
            document.getElementById('ticketConfirmModal').classList.remove('hidden');
            if (window.lucide) lucide.createIcons();
          }
          function closeTicketConfirmModal() {
            document.getElementById('ticketConfirmModal').classList.add('hidden');
          }
          function submitTicketAssign() {
            document.getElementById('ticketAssignForm').submit();
          }
        </script>

        <hr class="border-purple-100">

        <!-- 2. Priority & Category Management -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <!-- Priority Changer -->
          <form method="post" class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 space-y-2">
            <?= tok() ?>
            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider flex items-center justify-between">
              <span>Ticket Priority</span>
              <?= badge($t['priority']) ?>
            </label>
            <div class="flex gap-2">
              <select name="coord_priority" class="flex-1 rounded-xl border-slate-200 text-xs py-2 px-3 bg-white focus:ring-2 focus:ring-purple-500 font-semibold">
                <option value="Low" <?= $t['priority'] === 'Low' ? 'selected' : '' ?>>Low Priority</option>
                <option value="Medium" <?= $t['priority'] === 'Medium' ? 'selected' : '' ?>>Medium Priority</option>
                <option value="High" <?= $t['priority'] === 'High' ? 'selected' : '' ?>>High Priority (Urgent)</option>
              </select>
              <button type="submit" class="px-3.5 py-2 bg-slate-800 hover:bg-slate-900 text-white rounded-xl text-xs font-bold transition shrink-0">
                Update
              </button>
            </div>
          </form>

          <!-- Category Reclassification -->
          <form method="post" class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 space-y-2">
            <?= tok() ?>
            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider flex items-center justify-between">
              <span>Incident Category</span>
              <span class="text-xs font-bold text-purple-700"><?= e($t['category']) ?></span>
            </label>
            <div class="flex gap-2">
              <select name="coord_category" class="flex-1 rounded-xl border-slate-200 text-xs py-2 px-3 bg-white focus:ring-2 focus:ring-purple-500 font-semibold">
                <option value="Hardware" <?= $t['category'] === 'Hardware' ? 'selected' : '' ?>>Hardware</option>
                <option value="Network" <?= $t['category'] === 'Network' ? 'selected' : '' ?>>Network</option>
                <option value="Software" <?= $t['category'] === 'Software' ? 'selected' : '' ?>>Software</option>
                <option value="Telephone" <?= $t['category'] === 'Telephone' ? 'selected' : '' ?>>Telephone</option>
              </select>
              <button type="submit" class="px-3.5 py-2 bg-slate-800 hover:bg-slate-900 text-white rounded-xl text-xs font-bold transition shrink-0">
                Reclassify
              </button>
            </div>
          </form>
        </div>

        <hr class="border-purple-100">

        <!-- 3. Lifecycle Status Control & Reopen Options -->
        <?php if ($t['status'] === 'Resolved'): ?>
        <!-- Reopen Ticket Panel -->
        <form method="post" class="p-4 rounded-2xl bg-amber-50 border border-amber-200 space-y-3">
          <?= tok() ?>
          <input type="hidden" name="coord_reopen" value="1">
          <div class="flex items-center gap-2 text-amber-900 font-bold text-xs uppercase tracking-wider">
            <i data-lucide="refresh-cw" class="w-4 h-4 text-amber-600"></i>
            <span>Re-open Resolved Incident</span>
          </div>
          <p class="text-xs text-amber-800 leading-snug">
            If the employee reports that the issue persisted or recurred, you can re-open this ticket to return it to the active queue.
          </p>
          <div class="flex flex-col sm:flex-row gap-2">
            <input type="text" name="reopen_reason" placeholder="Reason for reopening (e.g. Printer jamming again on tray 2)..." required class="flex-1 rounded-xl border-amber-200 bg-white text-xs py-2 px-3 focus:ring-2 focus:ring-amber-500">
            <button type="submit" class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs rounded-xl shadow-xs transition inline-flex items-center justify-center gap-1.5 shrink-0">
              <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
              <span>Re-open Ticket</span>
            </button>
          </div>
        </form>
        <?php else: ?>
        <!-- Update Status & Directives -->
        <form method="post" class="space-y-3">
          <?= tok() ?>
          <h4 class="text-xs font-bold text-slate-700 uppercase tracking-wider flex items-center justify-between">
            <span>Status &amp; Dispatch Directives</span>
            <span class="text-[11px] text-slate-400 font-normal">Directly update state or log instructions</span>
          </h4>
          <div class="grid sm:grid-cols-3 gap-3">
            <div>
              <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Incident Status</label>
              <select name="coord_status" class="w-full rounded-xl border-slate-200 text-xs py-2.5 px-3 bg-slate-50 focus:ring-2 focus:ring-purple-500 font-semibold">
                <option value="Pending" <?= $t['status'] === 'Pending' ? 'selected' : '' ?>>Pending (Waiting)</option>
                <option value="In Progress" <?= $t['status'] === 'In Progress' ? 'selected' : '' ?>>In Progress (Active)</option>
                <option value="Resolved" <?= $t['status'] === 'Resolved' ? 'selected' : '' ?>>Resolved (Close Ticket)</option>
              </select>
            </div>
            <div class="sm:col-span-2">
              <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Directive / Operational Note</label>
              <input type="text" name="coord_note" placeholder="Instructions for technician or employee updates..." class="w-full rounded-xl border-slate-200 text-xs py-2.5 px-3 bg-slate-50 focus:ring-2 focus:ring-purple-500">
            </div>
          </div>
          <div class="flex items-center justify-between pt-1">
            <label class="flex items-center gap-2 cursor-pointer text-xs text-purple-950 font-semibold select-none">
              <input type="checkbox" name="is_directive" value="1" class="rounded border-slate-300 text-purple-600 focus:ring-purple-500">
              <span>Mark as High-Priority Dispatch Directive</span>
            </label>
            <button type="submit" class="bg-purple-700 hover:bg-purple-800 text-white font-bold text-xs py-2.5 px-5 rounded-xl shadow-xs transition inline-flex items-center gap-1.5 hover:scale-105 active:scale-95">
              <i data-lucide="check" class="w-3.5 h-3.5"></i>
              <span>Apply Status / Directive</span>
            </button>
          </div>
        </form>
        <?php endif; ?>

        <hr class="border-purple-100">
        <div class="flex items-center justify-between gap-3 pt-1">
          <p class="text-[11px] text-slate-400">Need to remove a duplicate or invalid ticket?</p>
          <form method="post" onsubmit="return confirm('Permanently delete ticket #<?= e($t['ticket_no']) ?> and all its history?');">
            <?= tok() ?>
            <input type="hidden" name="delete_ticket" value="1">
            <button type="submit" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold transition">
              <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
              <span>Delete Ticket</span>
            </button>
          </form>
        </div>

      </div>
      <?php endif; ?>

      <!-- Action Box for Staff (Technician Diagnostic Notes & Resolution) -->
      <?php if ($isStaff && $t['status'] !== 'Resolved'): ?>
      <div class="bg-white rounded-3xl border border-emerald-200 border-l-4 border-l-emerald-600 p-6 shadow-sm space-y-4">
        <div class="flex items-center gap-3">
          <div class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0">
            <i data-lucide="wrench" class="w-5 h-5"></i>
          </div>
          <div>
            <h3 class="text-base font-bold text-slate-900">Update Task Progress</h3>
            <p class="text-xs text-slate-500">Record diagnostic actions taken, parts replaced, or mark the incident resolved.</p>
          </div>
        </div>

        <form method="post" class="space-y-4">
          <?= tok() ?>
          <div>
            <label class="block text-xs font-bold text-slate-600 uppercase mb-1.5">Action / Status</label>
            <select name="status" class="w-full rounded-xl border-slate-200 text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 py-2.5 px-3 bg-slate-50">
              <option value="In Progress" <?= $t['status'] === 'In Progress' ? 'selected' : '' ?>>Keep In Progress (Record Diagnostic Update)</option>
              <option value="Resolved" <?= $t['status'] === 'Resolved' ? 'selected' : '' ?>>Mark Resolved (Fix Tested & Completed)</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-600 uppercase mb-1.5">Diagnostic / Resolution Notes</label>
            <textarea name="note" rows="3" required placeholder="Describe steps taken (e.g. replaced power cable, reconfigured router gateway, rebuilt user profile)..." class="w-full rounded-xl border-slate-200 text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 p-3 bg-slate-50"></textarea>
          </div>
          <button class="bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-xs py-2.5 px-5 rounded-xl shadow-xs transition inline-flex items-center gap-2">
            <i data-lucide="check" class="w-4 h-4"></i>
            <span>Submit Update & Notify Parties</span>
          </button>
        </form>
      </div>
      <?php endif; ?>

      <!-- Action Box for Employee (Edit Pending Ticket or Add Follow-up Message) -->
      <?php if ($isEmp && $t['status'] === 'Pending' && empty($t['assigned_tech_id'])): ?>
      <div class="bg-white rounded-3xl border border-slate-200 p-6 shadow-xs space-y-4">
        <div class="flex items-center justify-between">
          <div>
            <h3 class="text-sm font-bold text-slate-900">Edit or Withdraw Pending Request</h3>
            <p class="text-xs text-slate-500">You can modify details or cancel this request before a technician is assigned.</p>
          </div>
          <form method="post" onsubmit="return confirm('Withdraw and delete this pending request?');">
            <?= tok() ?>
            <input type="hidden" name="delete_ticket" value="1">
            <button type="submit" class="px-3 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold transition">Withdraw</button>
          </form>
        </div>
        <form method="post" class="space-y-3 pt-2 border-t border-slate-100">
          <?= tok() ?>
          <input type="hidden" name="employee_edit" value="1">
          <div class="grid sm:grid-cols-3 gap-3">
            <div class="sm:col-span-2">
              <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Summary Title</label>
              <input type="text" name="edit_title" value="<?= e($t['title']) ?>" required maxlength="200" class="w-full rounded-xl border border-slate-200 text-xs py-2 px-3 bg-slate-50">
            </div>
            <div>
              <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Priority</label>
              <select name="edit_priority" class="w-full rounded-xl border border-slate-200 text-xs py-2 px-3 bg-slate-50 font-semibold">
                <option value="High" <?= $t['priority'] === 'High' ? 'selected' : '' ?>>High</option>
                <option value="Medium" <?= $t['priority'] === 'Medium' ? 'selected' : '' ?>>Medium</option>
                <option value="Low" <?= $t['priority'] === 'Low' ? 'selected' : '' ?>>Low</option>
              </select>
            </div>
          </div>
          <div>
            <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Description</label>
            <textarea name="edit_description" rows="2" required maxlength="2000" class="w-full rounded-xl border border-slate-200 text-xs p-3 bg-slate-50"><?= e($t['description']) ?></textarea>
          </div>
          <button type="submit" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white font-semibold text-xs rounded-xl transition">Save Request Changes</button>
        </form>
      </div>
      <?php endif; ?>

      <?php if ($isEmp && $t['status'] !== 'Resolved'): ?>
      <div class="bg-white rounded-3xl border border-blue-200 border-l-4 border-l-neon p-6 shadow-sm space-y-4">
        <div class="flex items-center gap-3">
          <div class="w-10 h-10 rounded-xl bg-blue-50 text-neon flex items-center justify-center shrink-0">
            <i data-lucide="message-square" class="w-5 h-5"></i>
          </div>
          <div>
            <h3 class="text-base font-bold text-slate-900">Add Follow-up / Information</h3>
            <p class="text-xs text-slate-500">Provide extra details, answer technician questions, or report updates.</p>
          </div>
        </div>

        <form method="post" class="space-y-4">
          <?= tok() ?>
          <div>
            <textarea name="employee_note" rows="2" required placeholder="Type your follow-up message here..." class="w-full rounded-xl border-slate-200 text-sm focus:ring-2 focus:ring-blue-500 p-3 bg-slate-50"></textarea>
          </div>
          <button class="bg-neon hover:bg-blue-700 text-white font-semibold text-xs py-2.5 px-5 rounded-xl shadow-xs transition inline-flex items-center gap-2">
            <i data-lucide="send" class="w-4 h-4"></i>
            <span>Send Update to ICT Support</span>
          </button>
        </form>
      </div>
      <?php endif; ?>

      <!-- Timeline & Progress History -->
      <div class="bg-white rounded-3xl border border-slate-200 p-6 shadow-xs">
        <div class="flex items-center justify-between mb-5">
          <h3 class="text-base font-bold text-slate-900">Incident Timeline</h3>
          <span class="text-xs text-slate-400"><?= count($log) ?> events</span>
        </div>

        <?php if (!$log): ?>
        <p class="text-xs text-slate-400 text-center py-4">No activity logged yet.</p>
        <?php else: ?>
        <ol class="relative border-l border-slate-200 ml-3 space-y-6">
          <?php foreach ($log as $l): 
            $roleTag = $l['role'] === 'coordinator' ? 'bg-purple-100 text-purple-700' : ($l['role'] === 'staff' ? 'bg-emerald-100 text-emerald-700' : 'bg-blue-100 text-blue-700');
            $dotColor = $l['role'] === 'coordinator' ? 'bg-purple-500' : ($l['role'] === 'staff' ? 'bg-emerald-500' : 'bg-blue-500');
          ?>
          <li class="ml-6">
            <span class="absolute -left-2 flex items-center justify-center w-4 h-4 rounded-full bg-white ring-4 ring-white">
              <span class="w-2 h-2 rounded-full <?= $dotColor ?>"></span>
            </span>
            <div class="flex flex-wrap items-center gap-2">
              <span class="text-xs font-bold text-slate-900"><?= e($l['name'] ?: 'System') ?></span>
              <span class="text-[10px] font-semibold uppercase px-2 py-0.5 rounded-full <?= $roleTag ?>"><?= e($l['role'] ?: 'System') ?></span>
              <span class="text-[11px] text-slate-400 ml-auto"><?= e($l['created_at']) ?></span>
            </div>
            <?php 
              $isDirective = strpos($l['note'], '[Coordinator Directive]') !== false;
              $noteText = str_replace('[Coordinator Directive]', '', $l['note']);
            ?>
            <?php if ($isDirective): ?>
            <div class="mt-1.5 p-3 rounded-xl bg-purple-50 border border-purple-200 text-purple-900 text-xs font-medium">
              <div class="flex items-center gap-1.5 font-bold text-purple-800 text-[11px] uppercase mb-1">
                <i data-lucide="alert-octagon" class="w-3.5 h-3.5 text-purple-600"></i>
                <span>Coordinator Dispatch Directive</span>
              </div>
              <?= nl2br(e(trim($noteText))) ?>
            </div>
            <?php else: ?>
            <p class="text-xs text-slate-600 mt-1.5 leading-relaxed"><?= nl2br(e($l['note'])) ?></p>
            <?php endif; ?>
            <?php if (!empty($l['new_status'])): ?>
            <div class="mt-2"><?= badge($l['new_status']) ?></div>
            <?php endif; ?>
          </li>
          <?php endforeach; ?>
        </ol>
        <?php endif; ?>
      </div>
    </div>

    <!-- Right Column: Incident Details & Stakeholders -->
    <div class="space-y-6">
      <!-- Assigned Technician Card -->
      <div class="bg-white rounded-3xl border border-slate-200 p-6 shadow-xs">
        <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-4">Assigned Technician</h4>
        <?php if ($t['assigned_to']): ?>
        <div class="flex items-center gap-3.5">
          <?php if (!empty($t['assigned_to_photo']) && file_exists(__DIR__ . '/uploads/' . $t['assigned_to_photo'])): ?>
          <img src="uploads/<?= e($t['assigned_to_photo']) ?>" alt="<?= e($t['assigned_to']) ?>" class="w-12 h-12 rounded-2xl object-cover border border-slate-200">
          <?php else: ?>
          <div class="w-12 h-12 rounded-2xl bg-emerald-600 text-white font-bold text-sm flex items-center justify-center">
            <?= e(initials($t['assigned_to'])) ?>
          </div>
          <?php endif; ?>
          <div>
            <p class="text-sm font-bold text-slate-900"><?= e($t['assigned_to']) ?></p>
            <p class="text-xs text-emerald-600 font-medium">ICT Support Specialist</p>
          </div>
        </div>
        <div class="mt-4 pt-4 border-t border-slate-100 space-y-2 text-xs">
          <div class="flex justify-between">
            <span class="text-slate-500">Status</span>
            <span class="font-semibold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full">Active on Ticket</span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-500">Category</span>
            <span class="font-semibold text-slate-700"><?= e($t['category']) ?></span>
          </div>
        </div>
        <?php else: ?>
        <div class="text-center py-6 bg-slate-50 rounded-2xl border border-dashed border-slate-200">
          <i data-lucide="user-x" class="w-8 h-8 mx-auto text-slate-300"></i>
          <p class="text-xs font-bold text-slate-600 mt-2">Unassigned</p>
          <p class="text-[11px] text-slate-400 mt-0.5">Awaiting coordinator dispatch</p>
        </div>
        <?php endif; ?>
      </div>

      <!-- Requester Information -->
      <div class="bg-white rounded-3xl border border-slate-200 p-6 shadow-xs">
        <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-4">Requester Details</h4>
        <div class="flex items-center gap-3.5 mb-4">
          <?php if (!empty($t['created_by_photo']) && file_exists(__DIR__ . '/uploads/' . $t['created_by_photo'])): ?>
          <img src="uploads/<?= e($t['created_by_photo']) ?>" alt="<?= e($t['created_by']) ?>" class="w-11 h-11 rounded-2xl object-cover border border-slate-200">
          <?php else: ?>
          <div class="w-11 h-11 rounded-2xl bg-blue-600 text-white font-bold text-xs flex items-center justify-center">
            <?= e(initials($t['created_by'])) ?>
          </div>
          <?php endif; ?>
          <div>
            <p class="text-sm font-bold text-slate-900"><?= e($t['created_by']) ?></p>
            <p class="text-xs text-slate-500"><?= e($t['department'] ?: 'Staff Member') ?></p>
          </div>
        </div>
        <div class="space-y-2.5 text-xs pt-3 border-t border-slate-100">
          <div class="flex justify-between">
            <span class="text-slate-500">Branch Location</span>
            <span class="font-semibold text-slate-800"><?= e($t['branch'] ?: 'Main Office') ?></span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-500">Department</span>
            <span class="font-semibold text-slate-800"><?= e($t['department'] ?: 'General') ?></span>
          </div>
          <div class="flex justify-between">
            <span class="text-slate-500">Incident ID</span>
            <span class="font-mono font-semibold text-slate-800">#<?= e($t['ticket_no']) ?></span>
          </div>
        </div>
      </div>

      <!-- Quick Links -->
      <div class="bg-gradient-to-br from-slate-900 to-slate-800 rounded-3xl p-6 text-white shadow-sm">
        <div class="flex items-center gap-2 text-amber-400 mb-2">
          <i data-lucide="bell" class="w-4 h-4"></i>
          <span class="text-xs font-bold uppercase tracking-wider">Relationship Alerts</span>
        </div>
        <p class="text-xs text-slate-300 leading-relaxed">Notifications are automatically synced among Employee, Staff, and Coordinator whenever tickets are assigned, progressed, or resolved.</p>
        <a href="notifications.php" class="inline-flex items-center gap-2 mt-4 text-xs font-bold text-amber-400 hover:text-amber-300 transition">
          <span>Go to Notification Center</span>
          <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
        </a>
      </div>
    </div>
  </div>
</div>

<?php foot(); ?>

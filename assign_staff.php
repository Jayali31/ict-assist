<?php
require_once 'config.php';
need('coordinator');
check();
$u = me();

$errorMsg = '';

// Handle Coordinator Adding a New Field Technician
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['add_technician'])) {
  $techFullName = trim($_POST['tech_full_name'] ?? '');
  $techEmail    = strtolower(trim($_POST['tech_email'] ?? ''));
  $techPass     = $_POST['tech_password'] ?? '';
  $techSpec     = trim($_POST['tech_specialization'] ?? 'Hardware');
  $techPhone    = trim($_POST['tech_phone'] ?? '');
  $techDeptId   = (int)($_POST['tech_department_id'] ?? 0);
  $techBranchId = (int)($_POST['tech_branch_id'] ?? 0);

  if ($techFullName === '' || $techEmail === '' || $techPass === '') {
    $errorMsg = 'Please fill in full name, email, and initial password for the new technician.';
  } elseif (!filter_var($techEmail, FILTER_VALIDATE_EMAIL)) {
    $errorMsg = 'Please enter a valid work email address.';
  } elseif (strlen($techPass) < 12) {
    $errorMsg = 'Initial password must be at least 12 characters.';
  } elseif (!in_array($techSpec, ['Hardware', 'Network', 'Software', 'Telephone'], true)) {
    $errorMsg = 'Please select a valid specialization.';
  } elseif (q("SELECT id FROM users WHERE email=?", [$techEmail])->fetch()) {
    $errorMsg = 'A user with this email address already exists.';
  } else {
    try {
      $pdo->beginTransaction();
      $shortName = mb_substr($techFullName, 0, 100);
      $avatar = initials($techFullName);
      $hash = password_hash($techPass, PASSWORD_DEFAULT);
      $roleTitle = $techSpec . ' Technician';
      $deptRow = $techDeptId > 0 ? q("SELECT id FROM departments WHERE id=?", [$techDeptId])->fetch() : null;
      $branchRow = $techBranchId > 0 ? q("SELECT id FROM branches WHERE id=?", [$techBranchId])->fetch() : null;

      q("INSERT INTO users (name, full_name, email, password_hash, role, role_title, department_id, branch_id, phone, avatar, is_active) VALUES (?, ?, ?, ?, 'staff', ?, ?, ?, ?, ?, 1)", [
        $shortName, $techFullName, $techEmail, $hash, $roleTitle, $deptRow['id'] ?? null, $branchRow['id'] ?? null, ($techPhone !== '' ? $techPhone : null), $avatar
      ]);
      $newUid = (int)$pdo->lastInsertId();
      q("INSERT INTO technicians (user_id, specialization, status) VALUES (?, ?, 'Free')", [$newUid, $techSpec]);
      q("INSERT INTO notification_settings (user_id) VALUES (?)", [$newUid]);
      $pdo->commit();
      header("Location: assign_staff.php?tech_added=" . urlencode($techFullName));
      exit;
    } catch (Exception $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      error_log('Add technician failed: ' . $e->getMessage());
      $errorMsg = 'Failed to create technician account.';
    }
  }
}

// Handle Coordinator Toggling Technician Free/Busy Status
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['toggle_tech_id']) && isset($_POST['new_tech_status'])) {
  $toggleId = (int)$_POST['toggle_tech_id'];
  $newStatus = in_array($_POST['new_tech_status'], ['Free', 'Busy']) ? $_POST['new_tech_status'] : 'Free';
  q("UPDATE technicians SET status=? WHERE id=?", [$newStatus, $toggleId]);
  header("Location: assign_staff.php?status_updated=1");
  exit;
}

// Handle Staff Assignment from Coordinator
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['assign_ticket_id']) && isset($_POST['tech_id'])) {
  $ticketId = (int)$_POST['assign_ticket_id'];
  $techId   = (int)$_POST['tech_id'];

  if ($ticketId <= 0 || $techId <= 0) {
    $errorMsg = 'Please select both a valid ticket and a technician.';
  } else {
    $res = assignTechnician($ticketId, $techId, $u);
    if (!empty($res['success'])) {
      header("Location: assign_staff.php?assigned=1&tech=" . urlencode($res['tech_name']) . "&ticket=" . $ticketId);
      exit;
    } else {
      $errorMsg = $res['error'] ?? 'Failed to assign technician.';
    }
  }
}

// Fetch technician stats & lookups
$techs = q("SELECT * FROM v_technician_stats ORDER BY status ASC, active_count ASC")->fetchAll();
$allDepts = q("SELECT id, name FROM departments ORDER BY name ASC")->fetchAll();
$allBranches = q("SELECT id, name FROM branches ORDER BY name ASC")->fetchAll();

// Fetch tickets for table view
$filter = $_GET['filter'] ?? 'unassigned';
$catFilter = $_GET['category'] ?? 'all';
$techFilter = $_GET['tech'] ?? 'all';
$priFilter = $_GET['priority'] ?? 'all';
$searchQ = trim($_GET['q'] ?? '');

$sql = "SELECT * FROM v_tickets WHERE status != 'Resolved'";
$params = [];

if ($filter === 'unassigned') {
  $sql .= " AND (assigned_tech_id IS NULL OR assigned_tech_id = 0)";
} elseif ($filter === 'assigned') {
  $sql .= " AND assigned_tech_id IS NOT NULL AND assigned_tech_id > 0";
}

if ($catFilter !== 'all') {
  $sql .= " AND category = ?";
  $params[] = $catFilter;
}

if (in_array($priFilter, ['High', 'Medium', 'Low'], true)) {
  $sql .= " AND priority = ?";
  $params[] = $priFilter;
}

if ($techFilter !== 'all' && is_numeric($techFilter)) {
  $sql .= " AND assigned_tech_id = ?";
  $params[] = (int)$techFilter;
}

if ($searchQ !== '') {
  $like = '%' . $searchQ . '%';
  $sql .= " AND (ticket_no LIKE ? OR title LIKE ? OR description LIKE ? OR created_by LIKE ? OR branch LIKE ?)";
  array_push($params, $like, $like, $like, $like, $like);
}

$sql .= " ORDER BY FIELD(priority,'High','Medium','Low'), id DESC";
$rows = q($sql, $params)->fetchAll();

// Counts for tabs
$unassignedCount = (int)q("SELECT COUNT(*) c FROM tickets WHERE (assigned_tech_id IS NULL OR assigned_tech_id = 0) AND status != 'Resolved'")->fetch()['c'];
$assignedCount   = (int)q("SELECT COUNT(*) c FROM tickets WHERE assigned_tech_id IS NOT NULL AND assigned_tech_id > 0 AND status != 'Resolved'")->fetch()['c'];
$allActiveCount  = $unassignedCount + $assignedCount;

head('Assign Staff');
?>

<div class="space-y-6">
  <!-- Success Alert Banner -->
  <?php if (isset($_GET['assigned']) && !empty($_GET['tech'])): ?>
  <div class="reveal bg-emerald-50 border border-emerald-200 rounded-2xl p-4 sm:p-5 flex items-center justify-between gap-4 shadow-sm animate-fade-in">
    <div class="flex items-center gap-3.5">
      <div class="w-10 h-10 rounded-xl bg-emerald-600 text-white flex items-center justify-center shrink-0 shadow-xs">
        <i data-lucide="check-circle-2" class="w-5 h-5"></i>
      </div>
      <div>
        <h4 class="text-sm font-bold text-slate-900">Successfully assigned</h4>
        <p class="text-xs text-slate-600 mt-0.5">Technician <strong class="text-emerald-700"><?= e($_GET['tech']) ?></strong> was successfully assigned to ticket <strong>#TX-<?= (int)($_GET['ticket'] ?? 0) ?></strong>. Staff and employee notifications have been dispatched.</p>
      </div>
    </div>
    <a href="assign_staff.php" class="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg transition" title="Dismiss"><i data-lucide="x" class="w-4 h-4"></i></a>
  </div>
  <?php endif; ?>

  <?php if (isset($_GET['tech_added']) && !empty($_GET['tech_added'])): ?>
  <div class="reveal bg-emerald-50 border border-emerald-200 rounded-2xl p-4 sm:p-5 flex items-center justify-between gap-4 shadow-sm animate-fade-in">
    <div class="flex items-center gap-3.5">
      <div class="w-10 h-10 rounded-xl bg-emerald-600 text-white flex items-center justify-center shrink-0 shadow-xs">
        <i data-lucide="user-plus" class="w-5 h-5"></i>
      </div>
      <div>
        <h4 class="text-sm font-bold text-slate-900">Technician account created</h4>
        <p class="text-xs text-slate-600 mt-0.5"><strong class="text-emerald-700"><?= e($_GET['tech_added']) ?></strong> can now log in via the Staff Portal and receive ticket assignments.</p>
      </div>
    </div>
    <a href="assign_staff.php" class="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg transition" title="Dismiss"><i data-lucide="x" class="w-4 h-4"></i></a>
  </div>
  <?php endif; ?>

  <!-- Error Alert Banner -->
  <?php if (!empty($errorMsg)): ?>
  <div class="reveal bg-rose-50 border border-rose-200 rounded-2xl p-4 sm:p-5 flex items-center justify-between gap-4 shadow-sm animate-fade-in">
    <div class="flex items-center gap-3.5">
      <div class="w-10 h-10 rounded-xl bg-rose-600 text-white flex items-center justify-center shrink-0 shadow-xs">
        <i data-lucide="alert-circle" class="w-5 h-5"></i>
      </div>
      <div>
        <h4 class="text-sm font-bold text-slate-900">Assignment Error</h4>
        <p class="text-xs text-rose-700 mt-0.5"><?= e($errorMsg) ?></p>
      </div>
    </div>
    <button type="button" onclick="this.closest('.reveal').remove()" class="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg transition" title="Dismiss"><i data-lucide="x" class="w-4 h-4"></i></button>
  </div>
  <?php endif; ?>

  <!-- Page Header -->
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div>
      <div class="flex items-center gap-2">
        <span class="w-8 h-8 rounded-lg bg-purple-100 text-purple-700 flex items-center justify-center">
          <i data-lucide="user-check" class="w-4 h-4"></i>
        </span>
        <h2 class="text-xl sm:text-2xl font-bold text-slate-900">Assign Staff &amp; Dispatch</h2>
      </div>
      <p class="text-xs text-slate-500 mt-1">Assign unassigned incident requests to specialized technical staff and balance team workload.</p>
    </div>
    <div class="flex items-center gap-2">
      <button type="button" onclick="document.getElementById('addTechModal').classList.remove('hidden')" class="text-xs font-bold px-3.5 py-2 rounded-xl bg-purple-600 hover:bg-purple-700 text-white shadow-xs transition inline-flex items-center gap-1.5">
        <i data-lucide="user-plus" class="w-3.5 h-3.5"></i>
        <span>Add Technician</span>
      </button>
      <span class="text-xs font-semibold px-3 py-1.5 rounded-xl bg-purple-50 text-purple-700 border border-purple-200">
        <strong class="font-bold"><?= $unassignedCount ?></strong> unassigned tickets
      </span>
    </div>
  </div>

  <!-- Technician Availability & Workload Grid -->
  <section class="space-y-3">
    <div class="flex items-center justify-between">
      <h3 class="text-xs font-bold text-slate-500 uppercase tracking-wider">ICT Support Staff Availability (<?= count($techs) ?>)</h3>
      <span class="text-[11px] text-slate-400">Real-time status</span>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <?php foreach ($techs as $t): 
        $isFree = $t['status'] === 'Free';
        $statusBg = $isFree ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-700 border-amber-200';
      ?>
      <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs flex flex-col justify-between gap-3 hover:border-purple-200 transition">
        <div class="flex items-center gap-3 min-w-0">
          <?php if (!empty($t['profile_image']) && file_exists(__DIR__ . '/uploads/' . $t['profile_image'])): ?>
          <img src="uploads/<?= e($t['profile_image']) ?>" alt="<?= e($t['name']) ?>" class="w-10 h-10 rounded-xl object-cover border border-slate-200 shrink-0">
          <?php else: ?>
          <div class="w-10 h-10 rounded-xl bg-purple-600 text-white font-bold text-xs flex items-center justify-center shrink-0">
            <?= e(initials($t['name'])) ?>
          </div>
          <?php endif; ?>
          <div class="min-w-0 flex-1">
            <h4 class="text-xs font-bold text-slate-900 truncate"><?= e($t['name']) ?></h4>
            <p class="text-[11px] text-purple-700 font-semibold truncate"><?= e($t['specialization']) ?> Tech</p>
            <p class="text-[10px] text-slate-400 mt-0.5"><?= (int)$t['active_count'] ?> active ticket<?= $t['active_count'] == 1 ? '' : 's' ?></p>
          </div>
        </div>
        
        <div class="flex items-center justify-between pt-2 border-t border-slate-100">
          <span class="text-[10px] font-bold px-2 py-0.5 rounded-full border shrink-0 <?= $statusBg ?>">
            <?= e($t['status']) ?>
          </span>
          <form method="post" class="inline">
            <?= tok() ?>
            <input type="hidden" name="toggle_tech_id" value="<?= (int)$t['technician_id'] ?>">
            <input type="hidden" name="new_tech_status" value="<?= $isFree ? 'Busy' : 'Free' ?>">
            <button type="submit" class="text-[10px] font-semibold text-purple-700 hover:text-purple-900 bg-purple-50 hover:bg-purple-100 px-2 py-1 rounded-lg border border-purple-200 transition" title="Toggle Free/Busy state">
              Set <?= $isFree ? 'Busy' : 'Free' ?>
            </button>
          </form>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- Filter & Assignment Queue -->
  <section class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
    <!-- Filter Tabs Header -->
    <div class="p-4 sm:p-5 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-4">
      <div class="flex flex-wrap items-center gap-2">
        <a href="assign_staff.php?filter=unassigned&category=<?= e($catFilter) ?>&tech=<?= e($techFilter) ?>" class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition <?= $filter === 'unassigned' ? 'bg-purple-600 text-white shadow-xs' : 'text-slate-600 bg-slate-100 hover:bg-slate-200' ?>">
          <span>Awaiting Staff</span>
          <span class="ml-1.5 text-[11px] px-1.5 py-0.2 rounded-full <?= $filter === 'unassigned' ? 'bg-white/20' : 'bg-slate-200' ?>"><?= $unassignedCount ?></span>
        </a>
        <a href="assign_staff.php?filter=assigned&category=<?= e($catFilter) ?>&tech=<?= e($techFilter) ?>" class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition <?= $filter === 'assigned' ? 'bg-purple-600 text-white shadow-xs' : 'text-slate-600 bg-slate-100 hover:bg-slate-200' ?>">
          <span>In Progress (Reassign)</span>
          <span class="ml-1.5 text-[11px] px-1.5 py-0.2 rounded-full <?= $filter === 'assigned' ? 'bg-white/20' : 'bg-slate-200' ?>"><?= $assignedCount ?></span>
        </a>
        <a href="assign_staff.php?filter=all&category=<?= e($catFilter) ?>&tech=<?= e($techFilter) ?>" class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition <?= $filter === 'all' ? 'bg-purple-600 text-white shadow-xs' : 'text-slate-600 bg-slate-100 hover:bg-slate-200' ?>">
          <span>All Active</span>
          <span class="ml-1.5 text-[11px] px-1.5 py-0.2 rounded-full <?= $filter === 'all' ? 'bg-white/20' : 'bg-slate-200' ?>"><?= $allActiveCount ?></span>
        </a>
      </div>

      <!-- Filters: Search, Priority, Staff Member & Category -->
      <form method="get" class="flex flex-wrap items-center gap-2">
        <input type="hidden" name="filter" value="<?= e($filter) ?>">
        <div class="relative">
          <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
          <input type="search" name="q" value="<?= e($searchQ) ?>" placeholder="Search ticket or requester..." class="text-xs rounded-xl border-slate-200 py-1.5 pl-8 pr-3 bg-slate-50 focus:bg-white w-44">
        </div>
        <select name="priority" onchange="this.form.submit()" class="text-xs rounded-xl border-slate-200 py-1.5 px-2.5 bg-slate-50 font-medium text-slate-700">
          <option value="all" <?= $priFilter === 'all' ? 'selected' : '' ?>>All Priorities</option>
          <option value="High" <?= $priFilter === 'High' ? 'selected' : '' ?>>High</option>
          <option value="Medium" <?= $priFilter === 'Medium' ? 'selected' : '' ?>>Medium</option>
          <option value="Low" <?= $priFilter === 'Low' ? 'selected' : '' ?>>Low</option>
        </select>
        <select name="tech" onchange="this.form.submit()" class="text-xs rounded-xl border-slate-200 py-1.5 px-2.5 bg-slate-50 font-medium text-slate-700">
          <option value="all" <?= $techFilter === 'all' ? 'selected' : '' ?>>All Staff Members</option>
          <?php foreach ($techs as $tc): ?>
          <option value="<?= $tc['technician_id'] ?>" <?= ((string)$techFilter === (string)$tc['technician_id']) ? 'selected' : '' ?>>
            <?= e($tc['name']) ?> (<?= e($tc['specialization']) ?>)
          </option>
          <?php endforeach; ?>
        </select>
        <select name="category" onchange="this.form.submit()" class="text-xs rounded-xl border-slate-200 py-1.5 px-2.5 bg-slate-50 font-medium text-slate-700">
          <option value="all" <?= $catFilter === 'all' ? 'selected' : '' ?>>All Categories</option>
          <option value="Hardware" <?= $catFilter === 'Hardware' ? 'selected' : '' ?>>Hardware</option>
          <option value="Network" <?= $catFilter === 'Network' ? 'selected' : '' ?>>Network</option>
          <option value="Software" <?= $catFilter === 'Software' ? 'selected' : '' ?>>Software</option>
          <option value="Telephone" <?= $catFilter === 'Telephone' ? 'selected' : '' ?>>Telephone</option>
        </select>
        <button type="submit" class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-semibold">Go</button>
      </form>
    </div>

    <!-- Ticket Queue Table -->
    <?php if (!$rows): ?>
    <div class="text-center py-14 p-6">
      <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3">
        <i data-lucide="check-circle" class="w-6 h-6 text-emerald-500"></i>
      </div>
      <h3 class="text-sm font-bold text-slate-800">No tickets found in this queue</h3>
      <p class="text-xs text-slate-400 mt-1 max-w-sm mx-auto">All tickets are assigned or no active requests match the selected category filter.</p>
    </div>
    <?php else: ?>
    <div class="overflow-x-auto">
      <table class="w-full text-left text-xs border-collapse min-w-[850px]">
        <thead class="bg-violet-50/60 text-slate-500 font-bold uppercase text-[10px] tracking-wider border-b border-violet-100">
          <tr>
            <th class="py-3.5 px-4">Ticket</th>
            <th class="py-3.5 px-4">Issue Title</th>
            <th class="py-3.5 px-4">Category</th>
            <th class="py-3.5 px-4">Priority</th>
            <th class="py-3.5 px-4">Requester &amp; Branch</th>
            <th class="py-3.5 px-4">Select Staff Member</th>
            <th class="py-3.5 px-4 text-center">Action</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($rows as $r): 
            $isUnassigned = empty($r['assigned_to']);
          ?>
          <tr class="hover:bg-violet-50/40 transition cursor-pointer" onclick="window.location.href='ticket.php?id=<?= $r['id'] ?>'">
            <td class="py-3 px-4 font-bold text-purple-700 whitespace-nowrap">
              <a href="ticket.php?id=<?= $r['id'] ?>" class="inline-flex items-center gap-1.5 hover:underline">
                <span class="w-1 h-5 rounded-full bg-violet-400"></span>
                <span>#<?= e($r['ticket_no']) ?></span>
              </a>
            </td>
            <td class="py-3 px-4 font-semibold text-slate-900 max-w-[260px]">
              <a href="ticket.php?id=<?= $r['id'] ?>" class="block truncate hover:text-purple-700" title="<?= e($r['title']) ?>">
                <?= e($r['title']) ?>
              </a>
              <span class="block text-[11px] text-slate-400 truncate"><?= e($r['description']) ?></span>
            </td>
            <td class="py-3 px-4 text-slate-600 whitespace-nowrap">
              <span class="inline-flex items-center gap-1.5 font-medium">
                <i data-lucide="tag" class="w-3.5 h-3.5 text-slate-400"></i>
                <?= e($r['category']) ?>
              </span>
            </td>
            <td class="py-3 px-4 whitespace-nowrap">
              <?= badge($r['priority']) ?>
            </td>
            <td class="py-3 px-4 text-slate-600 whitespace-nowrap">
              <p class="font-medium text-slate-800"><?= e($r['created_by']) ?></p>
              <p class="text-[11px] text-slate-400"><?= e($r['branch'] ?: 'Main Office') ?></p>
            </td>
            <td class="py-3 px-4 whitespace-nowrap" onclick="event.stopPropagation()">
              <div class="relative min-w-[220px] max-w-[280px]">
                <select id="rowTechSelect_<?= (int)$r['id'] ?>"
                        onchange="handleRowMemberChange(<?= (int)$r['id'] ?>, '<?= e($r['ticket_no']) ?>', '<?= addslashes(e($r['title'])) ?>', this)"
                        class="w-full text-xs font-semibold rounded-xl border <?= $isUnassigned ? 'border-purple-300 bg-purple-50/50 text-purple-950 focus:border-purple-500' : 'border-slate-200 bg-white text-slate-800' ?> py-2 pl-3 pr-8 focus:ring-2 focus:ring-purple-400 hover:border-purple-400 transition cursor-pointer shadow-2xs">
                  <option value="" <?= $isUnassigned ? 'selected' : '' ?> disabled>-- Select Staff Member --</option>
                  <?php foreach ($techs as $tc): 
                    $isCurrent = ((int)($r['assigned_tech_id'] ?? 0) === (int)$tc['technician_id']);
                    $isCatMatch = ($tc['specialization'] === $r['category']);
                  ?>
                  <option value="<?= $tc['technician_id'] ?>" data-name="<?= e($tc['name']) ?>" <?= $isCurrent ? 'selected' : '' ?>>
                    <?= e($tc['name']) ?> (<?= e($tc['specialization']) ?>) · <?= e($tc['status']) ?><?= $isCatMatch && !$isCurrent ? ' ★ Match' : '' ?>
                  </option>
                  <?php endforeach; ?>
                </select>
              </div>
            </td>
            <td class="py-3 px-4 text-center whitespace-nowrap" onclick="event.stopPropagation()">
              <button type="button" 
                      id="rowAssignBtn_<?= (int)$r['id'] ?>"
                      onclick="triggerRowAssignment(<?= (int)$r['id'] ?>, '<?= e($r['ticket_no']) ?>', '<?= addslashes(e($r['title'])) ?>')" 
                      class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold <?= $isUnassigned ? 'bg-purple-600 hover:bg-purple-700 text-white shadow-xs' : 'text-purple-700 bg-purple-50 hover:bg-purple-100 border border-purple-200' ?> transition hover:scale-105 active:scale-95 cursor-pointer">
                <i data-lucide="<?= $isUnassigned ? 'user-plus' : 'refresh-cw' ?>" class="w-3.5 h-3.5"></i>
                <span><?= $isUnassigned ? 'Assign' : 'Reassign' ?></span>
              </button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </section>
</div>

<!-- Modal 1: Select Staff Member Modal (Dropdown ONLY for selecting staff member) -->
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

    <form method="post" id="assignStaffForm" class="mt-4 space-y-4">
      <?= tok() ?>
      <input type="hidden" name="assign_ticket_id" id="modalTicketId" value="">

      <!-- Selected Ticket Information (Read-Only) -->
      <div class="bg-slate-50 rounded-2xl p-4 border border-slate-200/80 space-y-2">
        <div class="flex items-center justify-between">
          <span class="font-mono text-xs font-bold text-purple-700 bg-purple-50 px-2.5 py-0.5 rounded-lg border border-purple-200" id="modalTicketNo">#TX-</span>
          <div class="flex items-center gap-1.5">
            <span class="text-[11px] font-semibold text-slate-600 bg-white px-2 py-0.5 rounded-md border border-slate-200" id="modalTicketCat">Hardware</span>
            <span id="modalTicketPriorityBadge"></span>
          </div>
        </div>
        <p class="text-xs font-bold text-slate-900" id="modalTicketTitle">Ticket Title</p>
        <div class="flex items-center justify-between text-[11px] text-slate-500 pt-1.5 border-t border-slate-200/60">
          <span>Requester: <strong class="text-slate-700" id="modalTicketRequester">-</strong> (<span id="modalTicketBranch">-</span>)</span>
          <span id="modalTicketCurrentAssignee" class="font-medium text-purple-700"></span>
        </div>
      </div>

      <!-- The ONLY Dropdown: Select Staff Member -->
      <div>
        <label for="modalTechSelect" class="block text-xs font-bold text-slate-700 uppercase mb-1.5 flex items-center justify-between">
          <span>Select Staff Member <span class="text-rose-500">*</span></span>
          <span id="techMatchHint" class="text-[10px] font-semibold text-emerald-600 normal-case hidden">Matched with Category</span>
        </label>
        <div class="relative">
          <select name="tech_id" id="modalTechSelect" required class="w-full rounded-xl border-slate-200 text-xs focus:ring-2 focus:ring-purple-500 py-2.5 px-3 bg-white font-medium text-slate-800">
            <option value="" disabled selected>-- Select a staff member --</option>
            <?php foreach ($techs as $tc): ?>
            <option value="<?= $tc['technician_id'] ?>" data-name="<?= e($tc['name']) ?>" data-spec="<?= e($tc['specialization']) ?>">
              <?= e($tc['name']) ?> · <?= e($tc['specialization']) ?> Tech (Status: <?= e($tc['status']) ?>, <?= (int)$tc['active_count'] ?> active)
            </option>
            <?php endforeach; ?>
          </select>
        </div>
        <p class="text-[11px] text-slate-400 mt-1">Recommended: Select technician specialized in the ticket category.</p>
      </div>

      <!-- Notice -->
      <div class="bg-purple-50/60 border border-purple-100 rounded-xl p-3 text-xs text-purple-900 flex items-start gap-2.5">
        <i data-lucide="info" class="w-4 h-4 text-purple-600 shrink-0 mt-0.5"></i>
        <span>After confirming, the assigned staff member will be alerted and the employee will receive an assignment confirmation.</span>
      </div>

      <div class="flex items-center justify-end gap-2.5 pt-2">
        <button type="button" onclick="closeAssignModal()" class="px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 transition">
          Cancel
        </button>
        <button type="button" onclick="openConfirmStepModal()" class="px-5 py-2.5 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-xs font-bold shadow-md transition inline-flex items-center gap-2 hover:scale-105 active:scale-95">
          <i data-lucide="check" class="w-4 h-4"></i>
          <span>Confirm Assignment</span>
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Modal 2: Confirmation Step Modal -->
<div id="confirmStepModal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-200 animate-fade-in">
    <div class="w-12 h-12 rounded-2xl bg-purple-100 text-purple-700 flex items-center justify-center mb-4">
      <i data-lucide="user-check" class="w-6 h-6"></i>
    </div>
    <h3 class="text-base font-bold text-slate-900">Confirm Staff Assignment</h3>
    <p class="text-xs text-slate-600 mt-2 leading-relaxed">
      Are you sure you want to assign <strong id="confirmModalTechName" class="text-purple-700"></strong> to ticket <strong id="confirmModalTicketNo" class="text-slate-900"></strong> (<span id="confirmModalTicketTitle" class="italic text-slate-600"></span>)?
    </p>
    <p class="text-[11px] text-slate-500 mt-2 bg-slate-50 p-2.5 rounded-xl border border-slate-100">
      Both the technician and requesting employee will receive notifications immediately, and status will advance to <em>In Progress</em>.
    </p>
    <div class="flex items-center justify-end gap-2.5 mt-5">
      <button type="button" onclick="closeConfirmStepModal()" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50">Back</button>
      <button type="button" onclick="submitFinalAssignment()" class="px-5 py-2 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-xs font-bold shadow-md inline-flex items-center gap-1.5 hover:scale-105 transition">
        <i data-lucide="check" class="w-3.5 h-3.5"></i>Confirm &amp; Assign
      </button>
    </div>
  </div>
</div>

<script>
  function escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function getPriorityBadgeHtml(p) {
    const pLower = (p || '').toLowerCase();
    let cls = 'bg-slate-100 text-slate-600 border border-slate-200';
    if (pLower === 'high') {
      cls = 'bg-rose-50 text-rose-700 border border-rose-200';
    } else if (pLower === 'medium') {
      cls = 'bg-amber-50 text-amber-700 border border-amber-200';
    } else if (pLower === 'low') {
      cls = 'bg-slate-100 text-slate-600 border border-slate-200';
    }
    return '<span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-semibold ' + cls + '">' + escapeHtml(p || 'Normal') + '</span>';
  }

  function openAssignModal(ticketId, ticketNo, title, category, priority = 'Medium', requester = '', branch = 'Main Office', currentTechId = 0, currentTechName = '') {
    document.getElementById('modalTicketId').value = ticketId;
    document.getElementById('modalTicketNo').textContent = '#' + String(ticketNo).replace(/^#/, '');
    document.getElementById('modalTicketTitle').textContent = title;
    document.getElementById('modalTicketCat').textContent = category;
    document.getElementById('modalTicketRequester').textContent = requester || 'Unknown';
    document.getElementById('modalTicketBranch').textContent = branch || 'Main Office';

    const pBadge = document.getElementById('modalTicketPriorityBadge');
    if (pBadge) {
      pBadge.innerHTML = getPriorityBadgeHtml(priority);
    }

    const titleEl = document.getElementById('assignModalTitle');
    const subEl = document.getElementById('assignModalSub');
    const assigneeEl = document.getElementById('modalTicketCurrentAssignee');
    const matchHint = document.getElementById('techMatchHint');

    if (currentTechId > 0) {
      titleEl.textContent = 'Reassign Staff to Ticket #' + String(ticketNo).replace(/^#/, '');
      subEl.textContent = 'Change assigned technician for this ticket';
      assigneeEl.innerHTML = '<span class="text-slate-500">Currently:</span> <span class="font-semibold text-slate-800">' + escapeHtml(currentTechName || 'Assigned') + '</span>';
    } else {
      titleEl.textContent = 'Assign Staff to Ticket #' + String(ticketNo).replace(/^#/, '');
      subEl.textContent = 'Select staff technician to attend request';
      assigneeEl.innerHTML = '<span class="text-purple-600 font-semibold flex items-center gap-1"><span class="w-1.5 h-1.5 rounded-full bg-purple-500 animate-pulse"></span> Unassigned</span>';
    }

    // Auto-select matching technician or current technician
    const select = document.getElementById('modalTechSelect');
    let matched = false;
    if (currentTechId > 0) {
      select.value = currentTechId;
      matched = true;
      if (matchHint) {
        matchHint.textContent = 'Current technician selected';
        matchHint.className = 'text-[10px] font-semibold text-slate-500 normal-case';
        matchHint.classList.remove('hidden');
      }
    } else {
      for (let i = 0; i < select.options.length; i++) {
        if (select.options[i].getAttribute('data-spec') === category) {
          select.selectedIndex = i;
          matched = true;
          break;
        }
      }
      if (matchHint) {
        if (matched) {
          matchHint.textContent = 'Auto-matched to ' + category + ' specialization';
          matchHint.className = 'text-[10px] font-semibold text-emerald-600 normal-case';
          matchHint.classList.remove('hidden');
        } else {
          matchHint.classList.add('hidden');
        }
      }
    }

    document.getElementById('assignModal').classList.remove('hidden');
    if (window.lucide) lucide.createIcons();
  }

  function closeAssignModal() {
    document.getElementById('assignModal').classList.add('hidden');
  }

  function handleRowMemberChange(ticketId, ticketNo, ticketTitle, selectEl) {
    if (!selectEl || !selectEl.value) return;
    const opt = selectEl.options[selectEl.selectedIndex];
    const techName = opt.getAttribute('data-name') || opt.text.split('·')[0].trim();
    
    // Update button text to emphasize ready to confirm
    const btn = document.getElementById('rowAssignBtn_' + ticketId);
    if (btn) {
      btn.className = 'inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm transition hover:scale-105 active:scale-95';
      btn.innerHTML = '<i data-lucide="check" class="w-3.5 h-3.5"></i><span>Confirm</span>';
      if (window.lucide) lucide.createIcons();
    }

    openConfirmDirect(ticketId, ticketNo, ticketTitle, selectEl.value, techName);
  }

  function triggerRowAssignment(ticketId, ticketNo, ticketTitle) {
    const selectEl = document.getElementById('rowTechSelect_' + ticketId);
    if (!selectEl || !selectEl.value) {
      alert('Please select a staff member from the dropdown selection first.');
      if (selectEl) selectEl.focus();
      return;
    }
    const opt = selectEl.options[selectEl.selectedIndex];
    const techName = opt.getAttribute('data-name') || opt.text.split('·')[0].trim();
    openConfirmDirect(ticketId, ticketNo, ticketTitle, selectEl.value, techName);
  }

  function openConfirmDirect(ticketId, ticketNo, ticketTitle, techId, techName) {
    document.getElementById('modalTicketId').value = ticketId;
    const techSel = document.getElementById('modalTechSelect');
    if (techSel) techSel.value = techId;

    document.getElementById('confirmModalTechName').textContent = techName;
    document.getElementById('confirmModalTicketNo').textContent = '#' + String(ticketNo).replace(/^#/, '');
    const titleSpan = document.getElementById('confirmModalTicketTitle');
    if (titleSpan) titleSpan.textContent = ticketTitle;

    document.getElementById('confirmStepModal').classList.remove('hidden');
    if (window.lucide) lucide.createIcons();
  }

  function openConfirmStepModal() {
    const techSel = document.getElementById('modalTechSelect');
    if (!techSel || techSel.selectedIndex < 0 || !techSel.value) {
      alert('Please select a staff member.');
      techSel.focus();
      return;
    }
    const opt = techSel.options[techSel.selectedIndex];
    const techName = opt.getAttribute('data-name') || opt.text.split('·')[0].trim();
    const ticketNo = document.getElementById('modalTicketNo').textContent;
    const ticketTitle = document.getElementById('modalTicketTitle').textContent;

    document.getElementById('confirmModalTechName').textContent = techName;
    document.getElementById('confirmModalTicketNo').textContent = ticketNo;
    const titleSpan = document.getElementById('confirmModalTicketTitle');
    if (titleSpan) titleSpan.textContent = ticketTitle;

    document.getElementById('confirmStepModal').classList.remove('hidden');
    if (window.lucide) lucide.createIcons();
  }

  function closeConfirmStepModal() {
    document.getElementById('confirmStepModal').classList.add('hidden');
  }

  function submitFinalAssignment() {
    document.getElementById('assignStaffForm').submit();
  }
</script>

<!-- Modal 3: Add New Technical Staff Member -->
<div id="addTechModal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-slate-200">
    <div class="flex items-center justify-between pb-4 border-b border-slate-100">
      <div class="flex items-center gap-2.5">
        <div class="w-9 h-9 rounded-xl bg-purple-100 text-purple-700 flex items-center justify-center">
          <i data-lucide="user-plus" class="w-4 h-4"></i>
        </div>
        <div>
          <h3 class="text-base font-bold text-slate-900">Add Technical Staff Member</h3>
          <p class="text-xs text-slate-400">Create a new technician login for the Internal Staff Portal</p>
        </div>
      </div>
      <button type="button" onclick="document.getElementById('addTechModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-600 p-1.5 rounded-xl hover:bg-slate-100 transition">
        <i data-lucide="x" class="w-4 h-4"></i>
      </button>
    </div>

    <form method="post" class="mt-4 space-y-3 text-xs">
      <?= tok() ?>
      <input type="hidden" name="add_technician" value="1">
      <div class="grid sm:grid-cols-2 gap-3">
        <div>
          <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Full Name *</label>
          <input type="text" name="tech_full_name" required placeholder="e.g. R.K. Perera" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white">
        </div>
        <div>
          <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Work Email *</label>
          <input type="email" name="tech_email" required placeholder="name@ictassist.com" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white">
        </div>
      </div>
      <div class="grid sm:grid-cols-2 gap-3">
        <div>
          <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Specialization *</label>
          <select name="tech_specialization" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white font-semibold">
            <option value="Hardware">Hardware</option>
            <option value="Network">Network</option>
            <option value="Software">Software</option>
            <option value="Telephone">Telephone</option>
          </select>
        </div>
        <div>
          <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Phone</label>
          <input type="text" name="tech_phone" placeholder="+94 7X XXX XXXX" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white">
        </div>
      </div>
      <div class="grid sm:grid-cols-2 gap-3">
        <div>
          <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Department</label>
          <select name="tech_department_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white">
            <?php foreach ($allDepts as $d): ?>
            <option value="<?= (int)$d['id'] ?>"><?= e($d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Branch</label>
          <select name="tech_branch_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white">
            <?php foreach ($allBranches as $b): ?>
            <option value="<?= (int)$b['id'] ?>"><?= e($b['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div>
        <label class="block font-bold text-slate-600 uppercase text-[10px] mb-1">Initial Password (min 6 chars) *</label>
        <input type="password" name="tech_password" required minlength="12" placeholder="At least 12 characters" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white">
      </div>
      <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
        <button type="button" onclick="document.getElementById('addTechModal').classList.add('hidden')" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 font-semibold hover:bg-slate-50">Cancel</button>
        <button type="submit" class="px-5 py-2 rounded-xl bg-purple-600 hover:bg-purple-700 text-white font-bold shadow-xs">Create Technician</button>
      </div>
    </form>
  </div>
</div>

<?php foot(); ?>

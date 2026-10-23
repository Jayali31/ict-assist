<?php
require_once 'config.php';
need('coordinator');
check();
$u = me();

// Handle Staff Assignment from Coordinator
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['assign_ticket_id']) && isset($_POST['tech_id'])) {
  $ticketId = (int)$_POST['assign_ticket_id'];
  $techId   = (int)$_POST['tech_id'];

  $res = assignTechnician($ticketId, $techId, $u);
  if ($res['success']) {
    header("Location: assign_staff.php?assigned=1&tech=" . urlencode($res['tech_name']) . "&ticket=" . $ticketId);
    exit;
  }
}

// Fetch technician stats
$techs = q("SELECT * FROM v_technician_stats ORDER BY status ASC, active_count ASC")->fetchAll();

// Fetch tickets
$filter = $_GET['filter'] ?? 'unassigned';
$catFilter = $_GET['category'] ?? 'all';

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
      <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs flex items-center justify-between gap-3 hover:border-purple-200 transition">
        <div class="flex items-center gap-3 min-w-0">
          <?php if (!empty($t['profile_image']) && file_exists(__DIR__ . '/uploads/' . $t['profile_image'])): ?>
          <img src="uploads/<?= e($t['profile_image']) ?>" alt="<?= e($t['name']) ?>" class="w-10 h-10 rounded-xl object-cover border border-slate-200 shrink-0">
          <?php else: ?>
          <div class="w-10 h-10 rounded-xl bg-purple-600 text-white font-bold text-xs flex items-center justify-center shrink-0">
            <?= e(initials($t['name'])) ?>
          </div>
          <?php endif; ?>
          <div class="min-w-0">
            <h4 class="text-xs font-bold text-slate-900 truncate"><?= e($t['name']) ?></h4>
            <p class="text-[11px] text-purple-700 font-semibold truncate"><?= e($t['specialization']) ?> Tech</p>
            <p class="text-[10px] text-slate-400 mt-0.5"><?= (int)$t['active_count'] ?> active ticket<?= $t['active_count'] == 1 ? '' : 's' ?></p>
          </div>
        </div>
        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full border shrink-0 <?= $statusBg ?>">
          <?= e($t['status']) ?>
        </span>
      </div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- Filter & Assignment Queue -->
  <section class="bg-white rounded-3xl border border-slate-200 shadow-xs overflow-hidden">
    <!-- Filter Tabs Header -->
    <div class="p-4 sm:p-5 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-4">
      <div class="flex flex-wrap items-center gap-2">
        <a href="assign_staff.php?filter=unassigned&category=<?= e($catFilter) ?>" class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition <?= $filter === 'unassigned' ? 'bg-purple-600 text-white shadow-xs' : 'text-slate-600 bg-slate-100 hover:bg-slate-200' ?>">
          <span>Awaiting Staff</span>
          <span class="ml-1.5 text-[11px] px-1.5 py-0.2 rounded-full <?= $filter === 'unassigned' ? 'bg-white/20' : 'bg-slate-200' ?>"><?= $unassignedCount ?></span>
        </a>
        <a href="assign_staff.php?filter=assigned&category=<?= e($catFilter) ?>" class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition <?= $filter === 'assigned' ? 'bg-purple-600 text-white shadow-xs' : 'text-slate-600 bg-slate-100 hover:bg-slate-200' ?>">
          <span>In Progress (Reassign)</span>
          <span class="ml-1.5 text-[11px] px-1.5 py-0.2 rounded-full <?= $filter === 'assigned' ? 'bg-white/20' : 'bg-slate-200' ?>"><?= $assignedCount ?></span>
        </a>
        <a href="assign_staff.php?filter=all&category=<?= e($catFilter) ?>" class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition <?= $filter === 'all' ? 'bg-purple-600 text-white shadow-xs' : 'text-slate-600 bg-slate-100 hover:bg-slate-200' ?>">
          <span>All Active</span>
          <span class="ml-1.5 text-[11px] px-1.5 py-0.2 rounded-full <?= $filter === 'all' ? 'bg-white/20' : 'bg-slate-200' ?>"><?= $allActiveCount ?></span>
        </a>
      </div>

      <!-- Category Filter -->
      <div class="flex items-center gap-2">
        <span class="text-xs font-semibold text-slate-500">Category:</span>
        <select onchange="window.location.href='assign_staff.php?filter=<?= e($filter) ?>&category=' + encodeURIComponent(this.value)" class="text-xs rounded-xl border-slate-200 py-1.5 px-3 bg-slate-50 focus:ring-2 focus:ring-purple-500">
          <option value="all" <?= $catFilter === 'all' ? 'selected' : '' ?>>All Categories</option>
          <option value="Hardware" <?= $catFilter === 'Hardware' ? 'selected' : '' ?>>Hardware</option>
          <option value="Network" <?= $catFilter === 'Network' ? 'selected' : '' ?>>Network</option>
          <option value="Software" <?= $catFilter === 'Software' ? 'selected' : '' ?>>Software</option>
          <option value="Telephone" <?= $catFilter === 'Telephone' ? 'selected' : '' ?>>Telephone</option>
        </select>
      </div>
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
            <th class="py-3.5 px-4">Assigned Staff</th>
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
            <td class="py-3 px-4 whitespace-nowrap">
              <?php if ($isUnassigned): ?>
              <span class="inline-flex items-center gap-1.5 text-xs text-purple-600 bg-purple-50 border border-purple-200 px-2.5 py-1 rounded-full font-semibold">
                <span class="w-1.5 h-1.5 rounded-full bg-purple-500 animate-pulse"></span>
                <span>Unassigned</span>
              </span>
              <?php else: ?>
              <span class="inline-flex items-center gap-1.5 text-xs text-slate-700 font-semibold">
                <i data-lucide="user" class="w-3.5 h-3.5 text-emerald-600"></i>
                <?= e($r['assigned_to']) ?>
              </span>
              <?php endif; ?>
            </td>
            <td class="py-3 px-4 text-center whitespace-nowrap" onclick="event.stopPropagation()">
              <?php if ($isUnassigned): ?>
              <button type="button" onclick="openAssignModal(<?= $r['id'] ?>, '<?= e($r['ticket_no']) ?>', '<?= addslashes(e($r['title'])) ?>', '<?= e($r['category']) ?>')" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl text-xs font-bold bg-purple-600 hover:bg-purple-700 text-white shadow-xs transition hover:scale-105 active:scale-95">
                <i data-lucide="user-plus" class="w-3.5 h-3.5"></i>
                <span>Assign Staff</span>
              </button>
              <?php else: ?>
              <button type="button" onclick="openAssignModal(<?= $r['id'] ?>, '<?= e($r['ticket_no']) ?>', '<?= addslashes(e($r['title'])) ?>', '<?= e($r['category']) ?>', <?= (int)$r['assigned_tech_id'] ?>)" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold text-purple-700 bg-purple-50 hover:bg-purple-100 border border-purple-200 transition hover:scale-105 active:scale-95">
                <i data-lucide="refresh-cw" class="w-3 h-3"></i>
                <span>Reassign</span>
              </button>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </section>
</div>

<!-- Modal 1: Select Staff Technician -->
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
          <?php foreach ($techs as $tc): ?>
          <option value="<?= $tc['technician_id'] ?>" data-name="<?= e($tc['name']) ?>" data-spec="<?= e($tc['specialization']) ?>">
            <?= e($tc['name']) ?> · <?= e($tc['specialization']) ?> (Status: <?= e($tc['status']) ?>, <?= (int)$tc['active_count'] ?> active)
          </option>
          <?php endforeach; ?>
        </select>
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
      Are you sure you want to assign <strong id="confirmModalTechName" class="text-purple-700"></strong> to ticket <strong id="confirmModalTicketNo" class="text-slate-900"></strong>?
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

  function openConfirmStepModal() {
    const sel = document.getElementById('modalTechSelect');
    const opt = sel.options[sel.selectedIndex];
    const techName = opt.getAttribute('data-name') || opt.text.split('·')[0].trim();
    const ticketNo = document.getElementById('modalTicketNo').textContent;

    document.getElementById('confirmModalTechName').textContent = techName;
    document.getElementById('confirmModalTicketNo').textContent = ticketNo;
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

<?php foot(); ?>

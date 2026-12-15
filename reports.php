<?php
require 'config.php';
need('coordinator');

$branchFilter = $_GET['branch'] ?? 'all';
$dateFrom = trim($_GET['from'] ?? '');
$dateTo   = trim($_GET['to'] ?? '');

$where = ["1=1"];
$params = [];

if ($branchFilter !== 'all' && is_numeric($branchFilter)) {
  $where[] = "t.branch_id = ?";
  $params[] = (int)$branchFilter;
}
if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
  $where[] = "DATE(t.created_at) >= ?";
  $params[] = $dateFrom;
}
if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
  $where[] = "DATE(t.created_at) <= ?";
  $params[] = $dateTo;
}

$whereSql = implode(' AND ', $where);

// Handle CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
  $exportRows = q("SELECT t.id, CONCAT('TX-', t.id) AS ticket_no, t.title, c.name AS category, t.priority, t.status,
                          d.name AS department, b.name AS branch, u.name AS requester, tu.name AS technician,
                          t.created_at, t.resolved_at
                   FROM tickets t
                   JOIN categories c ON c.id = t.category_id
                   JOIN users u ON u.id = t.created_by
                   LEFT JOIN departments d ON d.id = t.department_id
                   LEFT JOIN branches b ON b.id = t.branch_id
                   LEFT JOIN technicians te ON te.id = t.assigned_tech_id
                   LEFT JOIN users tu ON tu.id = te.user_id
                   WHERE $whereSql
                   ORDER BY t.id DESC", $params)->fetchAll();

  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="ict-assist-report-' . date('Ymd-His') . '.csv"');
  $out = fopen('php://output', 'w');
  fputcsv($out, ['Ticket No', 'Title', 'Category', 'Priority', 'Status', 'Department', 'Branch', 'Requester', 'Assigned Technician', 'Created At', 'Resolved At']);
  foreach ($exportRows as $er) {
    fputcsv($out, [
      $er['ticket_no'], $er['title'], $er['category'], $er['priority'], $er['status'],
      $er['department'] ?: '-', $er['branch'] ?: '-', $er['requester'], $er['technician'] ?: 'Unassigned',
      $er['created_at'], $er['resolved_at'] ?: '-'
    ]);
  }
  fclose($out);
  exit;
}

$branches = q("SELECT id, name FROM branches ORDER BY name ASC")->fetchAll();

$cat = q("SELECT c.name AS category, COUNT(t.id) AS total
          FROM categories c
          LEFT JOIN tickets t ON t.category_id = c.id AND $whereSql
          GROUP BY c.id, c.name
          ORDER BY c.id ASC", $params)->fetchAll();

$tech = q("SELECT te.id AS technician_id, u.name, u.avatar, u.profile_image, te.specialization, te.status,
                  COALESCE(SUM(t.status = 'In Progress'), 0) AS active_count,
                  COALESCE(SUM(t.status = 'Resolved'), 0) AS resolved_count,
                  COUNT(t.id) AS assigned_total
           FROM technicians te
           JOIN users u ON u.id = te.user_id
           LEFT JOIN tickets t ON t.assigned_tech_id = te.id AND $whereSql
           GROUP BY te.id, u.name, u.avatar, u.profile_image, te.specialization, te.status
           ORDER BY resolved_count DESC, active_count DESC", $params)->fetchAll();

$tot = max(1, array_sum(array_column($cat, 'total')));

$ticketStats = q("SELECT 
  COUNT(*) as total,
  SUM(t.status = 'Resolved') as resolved,
  SUM(t.status = 'In Progress') as in_progress,
  SUM(t.status = 'Pending') as pending,
  SUM(t.priority = 'High') as high_pri,
  SUM(t.priority = 'Medium') as medium_pri,
  SUM(t.priority = 'Low') as low_pri,
  AVG(CASE WHEN t.status = 'Resolved' AND t.resolved_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR, t.created_at, t.resolved_at) END) as avg_res_hours
FROM tickets t WHERE $whereSql", $params)->fetch();

$totalTickets = (int)($ticketStats['total'] ?? 0);
$resolvedTickets = (int)($ticketStats['resolved'] ?? 0);
$inProgressTickets = (int)($ticketStats['in_progress'] ?? 0);
$pendingTickets = (int)($ticketStats['pending'] ?? 0);
$highPriorityTickets = (int)($ticketStats['high_pri'] ?? 0);
$mediumPriorityTickets = (int)($ticketStats['medium_pri'] ?? 0);
$lowPriorityTickets = (int)($ticketStats['low_pri'] ?? 0);
$resolutionRate = $totalTickets > 0 ? round(($resolvedTickets / $totalTickets) * 100) : 0;
$avgResHours = $ticketStats['avg_res_hours'] !== null ? round((float)$ticketStats['avg_res_hours'], 1) : null;

$colors = [
  'Hardware'  => 'bg-blue-600',
  'Network'   => 'bg-emerald-500',
  'Software'  => 'bg-amber-500',
  'Telephone' => 'bg-purple-500'
];

$exportQuery = http_build_query([
  'branch' => $branchFilter,
  'from'   => $dateFrom,
  'to'     => $dateTo,
  'export' => 'csv'
]);

head('Reports & Stats');
?>

<div class="space-y-6">
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
    <div>
      <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-purple-100 text-purple-700 mb-2">
        <i data-lucide="bar-chart-3" class="w-3.5 h-3.5"></i>
        <span>Coordinator Operations Analytics</span>
      </span>
      <h2 class="text-xl font-bold text-slate-900">Incident Analytics &amp; Performance Reports</h2>
      <p class="text-xs text-slate-500">Live statistics across incident categories, branches, priorities, and technician dispatch.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
      <a href="reports.php?<?= e($exportQuery) ?>" class="text-xs font-bold text-emerald-700 hover:text-emerald-900 bg-emerald-50 hover:bg-emerald-100 px-3.5 py-2 rounded-xl border border-emerald-200 shadow-xs inline-flex items-center gap-1.5 transition">
        <i data-lucide="download" class="w-3.5 h-3.5"></i>
        <span>Export CSV</span>
      </a>
      <button onclick="window.print()" class="text-xs font-bold text-slate-700 hover:text-slate-900 bg-white hover:bg-slate-50 px-3.5 py-2 rounded-xl border border-slate-200 shadow-xs inline-flex items-center gap-1.5 transition">
        <i data-lucide="printer" class="w-3.5 h-3.5"></i>
        <span>Print Report</span>
      </button>
      <a href="dashboard.php" class="text-xs font-semibold text-purple-600 hover:text-purple-800 transition flex items-center gap-1 px-3.5 py-2 bg-purple-50 hover:bg-purple-100 rounded-xl border border-purple-200">
        <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i>
        <span>Back to Dashboard</span>
      </a>
    </div>
  </div>

  <!-- Live Database Report Filters -->
  <form method="get" class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
    <div>
      <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Branch</label>
      <select name="branch" class="w-full text-xs rounded-xl border-slate-200 bg-slate-50 py-2 px-3 font-medium">
        <option value="all" <?= $branchFilter === 'all' ? 'selected' : '' ?>>All Branches</option>
        <?php foreach ($branches as $b): ?>
        <option value="<?= (int)$b['id'] ?>" <?= ((string)$branchFilter === (string)$b['id']) ? 'selected' : '' ?>><?= e($b['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">From Date</label>
      <input type="date" name="from" value="<?= e($dateFrom) ?>" class="w-full text-xs rounded-xl border-slate-200 bg-slate-50 py-2 px-3">
    </div>
    <div>
      <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">To Date</label>
      <input type="date" name="to" value="<?= e($dateTo) ?>" class="w-full text-xs rounded-xl border-slate-200 bg-slate-50 py-2 px-3">
    </div>
    <div class="flex gap-2">
      <button type="submit" class="flex-1 py-2 px-3 bg-purple-600 hover:bg-purple-700 text-white font-bold text-xs rounded-xl transition">Apply Filter</button>
      <a href="reports.php" class="py-2 px-3 border border-slate-200 text-slate-600 hover:bg-slate-50 font-semibold text-xs rounded-xl transition">Reset</a>
    </div>
  </form>

  <!-- KPI Overview Cards -->
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
      <div class="flex items-center justify-between text-slate-400 mb-1">
        <span class="text-xs font-semibold uppercase">Total Requests</span>
        <i data-lucide="ticket" class="w-4 h-4 text-purple-600"></i>
      </div>
      <p class="text-2xl font-extrabold text-slate-900"><?= $totalTickets ?></p>
      <span class="text-[10px] text-slate-400"><?= $pendingTickets ?> pending &middot; <?= $inProgressTickets ?> active</span>
    </div>

    <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
      <div class="flex items-center justify-between text-slate-400 mb-1">
        <span class="text-xs font-semibold uppercase">Resolution Rate</span>
        <i data-lucide="check-circle" class="w-4 h-4 text-emerald-600"></i>
      </div>
      <p class="text-2xl font-extrabold text-emerald-600"><?= $resolutionRate ?>%</p>
      <span class="text-[10px] text-slate-400"><?= $resolvedTickets ?> solved tickets</span>
    </div>

    <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
      <div class="flex items-center justify-between text-slate-400 mb-1">
        <span class="text-xs font-semibold uppercase">Avg Resolution</span>
        <i data-lucide="clock" class="w-4 h-4 text-amber-500"></i>
      </div>
      <p class="text-2xl font-extrabold text-amber-500"><?= $avgResHours !== null ? $avgResHours . 'h' : 'N/A' ?></p>
      <span class="text-[10px] text-slate-400">Mean hours to resolve</span>
    </div>

    <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
      <div class="flex items-center justify-between text-slate-400 mb-1">
        <span class="text-xs font-semibold uppercase">High Priority</span>
        <i data-lucide="alert-triangle" class="w-4 h-4 text-rose-500"></i>
      </div>
      <p class="text-2xl font-extrabold text-rose-600"><?= $highPriorityTickets ?></p>
      <span class="text-[10px] text-slate-400"><?= $mediumPriorityTickets ?> Med &middot; <?= $lowPriorityTickets ?> Low</span>
    </div>
  </div>

  <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
    <!-- Requests by Category Card -->
    <div class="bg-white p-6 rounded-3xl border border-slate-200 shadow-xs">
      <div class="flex items-center justify-between mb-4">
        <h3 class="text-sm font-bold text-slate-800">Requests by Category</h3>
        <span class="text-xs text-slate-400 font-medium">Total: <strong><?= $totalTickets ?></strong></span>
      </div>
      <div class="space-y-4 text-xs">
        <?php foreach ($cat as $c): 
          $color = $colors[$c['category']] ?? 'bg-blue-600';
          $pct = $totalTickets > 0 ? round(($c['total'] / $tot) * 100) : 0;
        ?>
        <div>
          <div class="flex justify-between mb-1.5 font-medium">
            <span class="text-slate-700"><?= e($c['category']) ?></span>
            <strong class="text-slate-900"><?= (int)$c['total'] ?> Request<?= $c['total'] != 1 ? 's' : '' ?></strong>
          </div>
          <div class="w-full bg-slate-100 h-2.5 rounded-full overflow-hidden">
            <div class="<?= $color ?> h-full rounded-full transition-all duration-500" style="width: <?= $c['total'] > 0 ? max(5, $pct) : 0 ?>%"></div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Technician Performance Card -->
    <div class="bg-white p-6 rounded-3xl border border-slate-200 shadow-xs">
      <div class="flex items-center justify-between mb-4">
        <h3 class="text-sm font-bold text-slate-800">Technician Performance</h3>
        <span class="text-xs text-slate-400 font-medium"><?= count($tech) ?> Technicians</span>
      </div>
      <div class="space-y-3 text-xs">
        <?php foreach ($tech as $t): ?>
        <div class="flex justify-between items-center p-3.5 bg-slate-50 hover:bg-slate-100/70 rounded-xl transition">
          <div>
            <span class="font-bold text-slate-800"><?= e($t['name']) ?></span>
            <span class="text-slate-400 font-normal ml-1">(<?= e($t['specialization']) ?>)</span>
            <span class="ml-2 text-[10px] px-2 py-0.5 rounded-full font-semibold <?= $t['status'] === 'Free' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200' ?>">
              <?= e($t['status']) ?>
            </span>
          </div>
          <div class="text-right">
            <span class="font-bold text-emerald-600"><?= (int)$t['resolved_count'] ?> Resolved</span>
            <span class="text-[11px] text-slate-400 ml-2"><?= (int)$t['active_count'] ?> active</span>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<?php foot(); ?>

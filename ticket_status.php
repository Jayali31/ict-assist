<?php
require_once 'config.php';
need();
$u = me();

if ($u['role'] === 'employee') {
  $rows = q("SELECT v.* FROM v_tickets v JOIN tickets t ON t.id=v.id WHERE t.created_by=? ORDER BY v.id DESC", [$u['id']])->fetchAll();
} elseif ($u['role'] === 'staff') {
  $tech = q("SELECT id FROM technicians WHERE user_id=?", [$u['id']])->fetch();
  $rows = $tech ? q("SELECT * FROM v_tickets WHERE assigned_tech_id=? ORDER BY id DESC", [$tech['id']])->fetchAll() : [];
} else {
  $rows = q("SELECT * FROM v_tickets ORDER BY id DESC")->fetchAll();
}

$ticketsData = [];
foreach ($rows as $r) {
  $ticketsData[] = [
    'id'            => (int)$r['id'],
    'ticket_no'     => $r['ticket_no'],
    'title'         => $r['title'],
    'description'   => $r['description'],
    'category'      => $r['category'],
    'priority'      => $r['priority'],
    'status'        => $r['status'],
    'branch'        => $r['branch'] ?: 'Branch not specified',
    'department'    => $r['department'] ?: '',
    'createdBy'     => $r['created_by'] ?: '',
    'assignedTo'    => $r['assigned_to'] ?: '',
    'assignedPhoto' => $r['assigned_to_photo'] ?: '',
    'created_at'    => substr($r['created_at'], 0, 10)
  ];
}

$cats = q("SELECT name FROM categories ORDER BY name ASC")->fetchAll(PDO::FETCH_COLUMN);

head('Ticket Status');
?>

<div class="space-y-4">
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
  .ticket-status-page { font-family: 'Plus Jakarta Sans', sans-serif; }
  .ticket-status-page .font-head { font-family: 'Bricolage Grotesque', sans-serif; }
  @media (prefers-reduced-motion: reduce) {
    .ticket-status-page *, .ticket-status-page *::before, .ticket-status-page *::after { transition: none !important; }
  }
</style>

<div class="ticket-status-page">
  <?php if (isset($_GET['deleted'])): ?>
  <div class="mb-4 p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold flex items-center justify-between gap-2">
    <span class="flex items-center gap-2"><i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-600"></i>Ticket has been removed.</span>
    <a href="ticket_status.php" class="text-emerald-700 hover:underline">Dismiss</a>
  </div>
  <?php endif; ?>

  <div class="flex flex-wrap items-end justify-between gap-4">
    <div>
      <h2 class="font-head font-extrabold text-2xl md:text-3xl text-slate-900">Incident ticket status</h2>
      <p class="text-sm text-slate-500 mt-1">Track, search, filter, and sort support incidents from the live database.</p>
    </div>
    <div id="tabs" class="flex flex-wrap gap-1 bg-white border border-slate-200 rounded-2xl p-1.5 shadow-sm" role="tablist" aria-label="Filter tickets by status"></div>
  </div>

  <!-- Search, Category, Priority & Sort Controls -->
  <div class="mt-4 bg-white border border-slate-200 rounded-2xl p-3.5 shadow-xs grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
    <div class="relative">
      <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
      <input type="search" id="searchInput" placeholder="Search ticket #, title, branch..." class="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-200 text-xs bg-slate-50 focus:bg-white">
    </div>
    <select id="catFilter" class="rounded-xl border border-slate-200 text-xs py-2 px-3 bg-slate-50 font-medium text-slate-700">
      <option value="All">All Categories</option>
      <?php foreach ($cats as $catName): ?>
      <option value="<?= e($catName) ?>"><?= e($catName) ?></option>
      <?php endforeach; ?>
    </select>
    <select id="priFilter" class="rounded-xl border border-slate-200 text-xs py-2 px-3 bg-slate-50 font-medium text-slate-700">
      <option value="All">All Priorities</option>
      <option value="High">High Priority</option>
      <option value="Medium">Medium Priority</option>
      <option value="Low">Low Priority</option>
    </select>
    <select id="sortOrder" class="rounded-xl border border-slate-200 text-xs py-2 px-3 bg-slate-50 font-medium text-slate-700">
      <option value="newest">Sort: Newest First</option>
      <option value="oldest">Sort: Oldest First</option>
      <option value="priority">Sort: Highest Priority</option>
      <option value="status">Sort: Status</option>
    </select>
  </div>

  <div class="overflow-x-auto mt-4 -mx-2 px-2">
    <table class="w-full min-w-[920px] border-separate border-spacing-y-3 text-sm">
      <thead>
        <tr class="text-left text-xs font-semibold text-slate-400">
          <th class="px-5 pb-1 font-semibold">Ticket</th>
          <th class="px-3 pb-1 font-semibold">Issue</th>
          <th class="px-3 pb-1 font-semibold">Category</th>
          <th class="px-3 pb-1 font-semibold">Priority</th>
          <th class="px-3 pb-1 font-semibold w-48">Status</th>
          <th class="px-5 pb-1 font-semibold">Assigned tech</th>
        </tr>
      </thead>
      <tbody id="rows"></tbody>
    </table>
  </div>
  <div id="empty" class="hidden text-center py-14 bg-white rounded-3xl border border-dashed border-slate-300">
    <i data-lucide="inbox" class="w-10 h-10 mx-auto text-slate-300"></i>
    <p class="font-head font-bold mt-3">No matching tickets</p>
    <p class="text-sm text-slate-500">Adjust your search or filters to view tickets.</p>
  </div>
</div>

<script>
const userRole = <?= json_encode($u['role']) ?>;
const tickets = <?= json_encode($ticketsData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const catIcon = { Printer: 'printer', Hardware: 'cpu', Network: 'wifi', Software: 'app-window', Telephone: 'phone' };
const priorities = {
  High: { hex: '#ef4444', pill: 'bg-red-50 text-red-700', dot: 'bg-red-500', rank: 1 },
  Medium: { hex: '#fbbf24', pill: 'bg-amber-50 text-amber-800', dot: 'bg-amber-400', rank: 2 },
  Low: { hex: '#22c55e', pill: 'bg-green-50 text-green-700', dot: 'bg-green-500', rank: 3 }
};
const statuses = {
  Pending: { pill: userRole === 'coordinator' ? 'bg-purple-50 text-purple-700 border border-purple-200' : 'bg-blue-50 text-blue-700', fill: userRole === 'coordinator' ? 'bg-purple-600' : 'bg-blue-600', step: 1, rank: 1 },
  'In Progress': { pill: 'bg-amber-50 text-amber-800', fill: 'bg-amber-400', step: 3, rank: 2 },
  Resolved: { pill: 'bg-emerald-50 text-emerald-700', fill: 'bg-emerald-500', step: 4, rank: 3 }
};
const statusFilters = ['All', 'Pending', 'In Progress', 'Resolved'];
let activeFilter = 'All';

function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, character => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  })[character]);
}

function getFilteredSortedRows() {
  const q = (document.getElementById('searchInput').value || '').trim().toLowerCase();
  const cat = document.getElementById('catFilter').value;
  const pri = document.getElementById('priFilter').value;
  const sort = document.getElementById('sortOrder').value;

  const filtered = tickets.filter(t => {
    if (activeFilter !== 'All' && t.status !== activeFilter) return false;
    if (cat !== 'All' && t.category !== cat) return false;
    if (pri !== 'All' && t.priority !== pri) return false;
    if (q !== '') {
      const hay = `${t.ticket_no} ${t.title} ${t.description} ${t.branch} ${t.department} ${t.createdBy} ${t.assignedTo}`.toLowerCase();
      if (!hay.includes(q)) return false;
    }
    return true;
  });

  filtered.sort((a, b) => {
    if (sort === 'oldest') return a.id - b.id;
    if (sort === 'priority') {
      const ra = (priorities[a.priority] || priorities.Medium).rank;
      const rb = (priorities[b.priority] || priorities.Medium).rank;
      return ra !== rb ? ra - rb : b.id - a.id;
    }
    if (sort === 'status') {
      const sa = (statuses[a.status] || statuses.Pending).rank;
      const sb = (statuses[b.status] || statuses.Pending).rank;
      return sa !== sb ? sa - sb : b.id - a.id;
    }
    return b.id - a.id;
  });

  return filtered;
}

function renderTabs() {
  const isCoord = userRole === 'coordinator';
  const isStaff = userRole === 'staff';
  const outlineClass = isCoord ? 'focus-visible:outline-purple-400' : (isStaff ? 'focus-visible:outline-emerald-400' : 'focus-visible:outline-blue-300');
  const badgeActive = isCoord ? 'text-purple-300' : (isStaff ? 'text-emerald-300' : 'text-blue-300');

  document.getElementById('tabs').innerHTML = statusFilters.map(status => {
    const count = status === 'All' ? tickets.length : tickets.filter(ticket => ticket.status === status).length;
    const selected = status === activeFilter;
    const activeBg = isCoord ? 'bg-purple-900 text-white shadow' : (isStaff ? 'bg-emerald-800 text-white shadow' : 'bg-slate-900 text-white shadow');
    return `<button type="button" role="tab" aria-selected="${selected}" data-filter="${status}" class="px-4 py-2 rounded-xl text-sm font-semibold transition focus-visible:outline focus-visible:outline-2 ${outlineClass} ${selected ? activeBg : 'text-slate-500 hover:bg-slate-100'}">${status}<span class="ml-2 text-xs ${selected ? badgeActive : 'text-slate-400'}">${count}</span></button>`;
  }).join('');
}

function renderRows() {
  const isCoord = userRole === 'coordinator';
  const isStaff = userRole === 'staff';
  const rows = getFilteredSortedRows();
  document.getElementById('empty').classList.toggle('hidden', rows.length > 0);
  document.getElementById('rows').innerHTML = rows.map(ticket => {
    const priority = priorities[ticket.priority] || priorities.Medium;
    const status = statuses[ticket.status] || statuses.Pending;
    const cellHover = isCoord ? 'group-hover:bg-purple-50/50' : (isStaff ? 'group-hover:bg-emerald-50/50' : 'group-hover:bg-blue-50/60');
    const cell = `bg-white py-4 border-y border-slate-200 ${cellHover} transition`;
    const progress = [1, 2, 3, 4].map(step =>
      `<span class="h-1.5 flex-1 rounded-full ${step <= status.step ? status.fill : 'bg-slate-200'}"></span>`
    ).join('');
    const ticketUrl = `ticket.php?id=${encodeURIComponent(ticket.id)}`;
    const badgeCls = isCoord 
      ? 'font-mono text-xs font-bold text-purple-700 bg-purple-50 px-2.5 py-1 rounded-lg hover:underline hover:bg-purple-100'
      : (isStaff ? 'font-mono text-xs font-bold text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-lg hover:underline hover:bg-emerald-100' : 'font-mono text-xs font-bold text-blue-700 bg-blue-50 px-2.5 py-1 rounded-lg hover:underline');
    const titleHoverCls = isCoord ? 'hover:text-purple-700' : (isStaff ? 'hover:text-emerald-700' : 'hover:text-blue-700');
    const avatarBg = isCoord ? 'bg-purple-900' : (isStaff ? 'bg-emerald-800' : 'bg-slate-900');
    const unassignedCls = isCoord ? 'text-purple-500 bg-purple-50/60 border border-purple-200' : (isStaff ? 'text-emerald-600 bg-emerald-50/60 border border-emerald-200' : 'text-slate-400 border border-dashed border-slate-300');

    const techAvatar = ticket.assignedPhoto
      ? `<img src="uploads/${escapeHtml(ticket.assignedPhoto)}" alt="${escapeHtml(ticket.assignedTo)}" class="w-8 h-8 rounded-full object-cover border border-slate-200 shrink-0">`
      : `<span class="w-8 h-8 rounded-full ${avatarBg} text-white text-[11px] font-bold grid place-items-center shrink-0">${escapeHtml(ticket.assignedTo.split(/[ .]+/).filter(Boolean).slice(0, 2).map(part => part[0]).join('').toUpperCase())}</span>`;

    const assigned = ticket.assignedTo
      ? `<span class="inline-flex items-center gap-2">${techAvatar}${escapeHtml(ticket.assignedTo)}</span>`
      : `<span class="inline-flex items-center gap-2 text-xs italic ${unassignedCls} rounded-full px-3 py-1.5"><i data-lucide="user-plus" class="w-3.5 h-3.5"></i>Unassigned</span>`;

    const requesterNote = (isCoord || isStaff) && ticket.createdBy ? ` &middot; ${escapeHtml(ticket.createdBy)}` : '';

    return `<tr class="group">
      <td class="${cell} pl-5 pr-3 rounded-l-2xl" style="border-left:5px solid ${priority.hex}">
        <a href="${ticketUrl}" class="${badgeCls}">#${escapeHtml(ticket.ticket_no)}</a></td>
      <td class="${cell} px-3">
        <a href="${ticketUrl}" class="font-semibold text-slate-900 ${titleHoverCls}">${escapeHtml(ticket.title)}</a>
        <p class="text-xs text-slate-400 mt-0.5">${escapeHtml(ticket.branch)}${requesterNote} &middot; ${escapeHtml(ticket.created_at)}</p></td>
      <td class="${cell} px-3">
        <span class="inline-flex items-center gap-2 text-slate-600"><span class="w-8 h-8 rounded-xl bg-slate-100 text-slate-500 grid place-items-center"><i data-lucide="${catIcon[ticket.category] || 'ticket'}" class="w-4 h-4"></i></span>${escapeHtml(ticket.category)}</span></td>
      <td class="${cell} px-3">
        <span class="inline-flex items-center gap-1.5 text-xs font-bold px-3 py-1 rounded-full ${priority.pill}"><span class="w-2 h-2 rounded-full ${priority.dot}"></span>${escapeHtml(ticket.priority)}</span></td>
      <td class="${cell} px-3">
        <span class="inline-block text-xs font-bold px-3 py-1 rounded-full ${status.pill}">${escapeHtml(ticket.status)}</span>
        <div class="flex gap-1 mt-2 w-32" aria-hidden="true">${progress}</div></td>
      <td class="${cell} pl-3 pr-5 rounded-r-2xl border-r border-slate-200">${assigned}</td>
    </tr>`;
  }).join('');
  if (window.lucide) lucide.createIcons();
}

function render() {
  renderTabs();
  renderRows();
}

document.getElementById('tabs').addEventListener('click', event => {
  const button = event.target.closest('[data-filter]');
  if (!button) return;
  activeFilter = button.dataset.filter;
  render();
});
['searchInput', 'catFilter', 'priFilter', 'sortOrder'].forEach(id => {
  const el = document.getElementById(id);
  if (el) el.addEventListener(id === 'searchInput' ? 'input' : 'change', renderRows);
});

render();
</script>

<?php foot(); ?>

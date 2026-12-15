<?php
require_once 'config.php';

// If already logged in (GET request only):
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && me()) {
  $role = me()['role'] ?? 'employee';
  // If already staff or coordinator, send straight to dashboard
  if ($role === 'coordinator' || $role === 'staff') {
    if (isset($_GET['format']) && $_GET['format'] === 'json') {
      header('Content-Type: application/json');
      echo json_encode(['success' => true, 'redirect' => 'dashboard.php']);
      exit;
    }
    header('Location: dashboard.php');
    exit;
  }
}

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
         || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

  $email = strtolower(trim($_POST['email'] ?? ''));
  $password = $_POST['password'] ?? '';

  if ($email === '' || $password === '') {
    $err = 'Please enter both your staff email and password.';
  } else {
    $u = q("SELECT * FROM users WHERE email=? AND is_active=1", [$email])->fetch();

    if ($u && password_verify($password, $u['password_hash'])) {
      // ENFORCE INTERNAL ROLES ONLY (Coordinator and Staff / Technician)
      if (!in_array($u['role'], ['coordinator', 'staff'], true)) {
        $err = 'Access Denied: Employee accounts cannot sign in through the Internal IT Portal. Please use the Employee Helpdesk.';
        if ($isAjax) {
          header('Content-Type: application/json');
          http_response_code(403);
          echo json_encode([
            'success' => false,
            'error' => $err,
            'employee_redirect' => 'login.html'
          ]);
          exit;
        }
        header('Location: staff-login.php?error=' . urlencode($err));
        exit;
      }

      // Valid internal staff or coordinator: clear stale session before setting internal user
      $_SESSION = [];
      session_regenerate_id(true);
      $_SESSION['u'] = [
        'id' => $u['id'],
        'name' => $u['name'],
        'full_name' => $u['full_name'],
        'role' => $u['role'],
        'email' => $u['email'],
        'profile_image' => $u['profile_image'] ?? null
      ];

      if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode([
          'success' => true,
          'redirect' => 'dashboard.php',
          'role' => $u['role'],
          'user' => $_SESSION['u']
        ]);
        exit;
      }

      header('Location: dashboard.php');
      exit;
    }

    $err = 'Invalid internal staff credentials or account disabled.';
  }
  if ($isAjax) {
    header('Content-Type: application/json');
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => $err]);
    exit;
  }
  header('Location: staff-login.php?error=' . urlencode($err));
  exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Internal IT Operations Portal - ICT Assist</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://unpkg.com/lucide@latest"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          fontFamily: {
            sans: ['"Plus Jakarta Sans"', 'system-ui', 'sans-serif'],
            display: ['"Space Grotesk"', 'sans-serif'],
          }
        }
      }
    };
  </script>
  <style>
    body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; }
    .tech-grid {
      background-image: radial-gradient(rgba(147, 51, 234, 0.22) 1.2px, transparent 1.2px);
      background-size: 24px 24px;
    }
    .tech-lines {
      background-image:
        linear-gradient(to right, rgba(255, 255, 255, 0.035) 1px, transparent 1px),
        linear-gradient(to bottom, rgba(255, 255, 255, 0.035) 1px, transparent 1px);
      background-size: 40px 40px;
    }
  </style>
</head>
<body class="bg-[#090D1A] min-h-screen flex items-center justify-center p-3 sm:p-6 selection:bg-purple-500 selection:text-white">

  <!-- Main Container -->
  <div class="relative z-10 w-full max-w-4xl rounded-3xl overflow-hidden shadow-2xl border border-purple-500/20 grid grid-cols-1 lg:grid-cols-12 bg-[#0E1528] text-white">

    <!-- LEFT PANEL: Internal Security & Dispatch Overview -->
    <div class="lg:col-span-5 relative p-6 sm:p-8 flex flex-col justify-between overflow-hidden bg-gradient-to-b from-[#120B2E] via-[#0D122B] to-[#0A0E1F] border-b lg:border-b-0 lg:border-r border-purple-500/20">
      <div class="absolute inset-0 tech-lines opacity-40 pointer-events-none"></div>
      <div class="absolute inset-0 tech-grid opacity-50 pointer-events-none"></div>

      <!-- Glow Orbs -->
      <div class="absolute -top-16 -left-16 w-60 h-60 bg-purple-600/30 rounded-full blur-[60px] pointer-events-none"></div>
      <div class="absolute -bottom-16 -right-16 w-60 h-60 bg-emerald-600/20 rounded-full blur-[60px] pointer-events-none"></div>

      <div class="relative z-10 space-y-4">
        <!-- Security Pill -->
        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-purple-500/15 border border-purple-400/30 text-purple-300 text-[11px] font-bold tracking-wider uppercase">
          <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
          <span>Internal Restricted Access</span>
        </div>

        <div class="flex items-center gap-3">
          <div class="w-11 h-11 rounded-2xl bg-gradient-to-tr from-purple-600 via-indigo-600 to-emerald-500 flex items-center justify-center text-white shadow-lg shadow-purple-600/30">
            <i data-lucide="shield-alert" class="w-5 h-5"></i>
          </div>
          <div>
            <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight text-white font-display">ICT Internal</h1>
            <p class="text-[11px] font-bold text-purple-300 tracking-wider uppercase">Staff &amp; Coordinator Portal</p>
          </div>
        </div>

        <p class="text-slate-300 text-xs leading-relaxed">
          Central operations terminal for Helpdesk Coordinators and Field Technicians. Unauthorized employee login attempts are blocked and logged.
        </p>

        <!-- Role Highlights -->
        <div class="space-y-2 pt-2">
          <div class="p-3 rounded-2xl bg-purple-950/40 border border-purple-500/30 flex items-center gap-3">
            <div class="w-8 h-8 rounded-xl bg-purple-600/80 text-white flex items-center justify-center shrink-0">
              <i data-lucide="clipboard-list" class="w-4 h-4"></i>
            </div>
            <div>
              <span class="font-bold text-xs text-purple-100 block">Helpdesk Coordinator</span>
              <span class="text-[10px] text-slate-400">Incident triage, staff dispatching &amp; ticket reports</span>
            </div>
          </div>

          <div class="p-3 rounded-2xl bg-emerald-950/40 border border-emerald-500/30 flex items-center gap-3">
            <div class="w-8 h-8 rounded-xl bg-emerald-600/80 text-white flex items-center justify-center shrink-0">
              <i data-lucide="wrench" class="w-4 h-4"></i>
            </div>
            <div>
              <span class="font-bold text-xs text-emerald-100 block">Field Technical Staff</span>
              <span class="text-[10px] text-slate-400">Hardware, network &amp; software incident resolution</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Bottom link to external employee portal -->
      <div class="relative z-10 pt-4 mt-4 border-t border-white/10 text-xs">
        <a href="login.html" class="inline-flex items-center gap-2 text-cyan-400 hover:text-cyan-300 transition font-medium">
          <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i>
          <span>Switch to Employee Helpdesk</span>
        </a>
      </div>
    </div>

    <!-- RIGHT PANEL: Secure Sign In Form -->
    <div class="lg:col-span-7 p-6 sm:p-9 md:p-10 flex flex-col justify-center bg-white text-slate-900">
      
      <div class="mb-5">
        <span class="text-xs font-bold text-purple-600 uppercase tracking-wider block mb-1">ICT Staff Authentication</span>
        <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2">
          Staff Terminal Sign In 🔒
        </h2>
        <p class="text-xs text-slate-500 mt-1">Please authenticate with your ICT Department credentials.</p>
      </div>

      <!-- Alert Box -->
      <div id="alert-box" class="hidden mb-4 p-3 rounded-2xl text-xs flex items-center gap-3 transition shadow-sm">
        <span id="staff-alert-icon-container" class="shrink-0 flex items-center"></span>
        <span id="alert-message" class="font-medium flex-1"></span>
      </div>

      <form id="staff-form" method="POST" action="staff-login.php" onsubmit="handleStaffSubmit(event)" class="space-y-4">

        <!-- Email -->
        <div>
          <label for="staff-email" class="block text-xs font-bold text-slate-700 mb-1 uppercase tracking-wider">
            Staff Work Email
          </label>
          <div class="relative">
            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
              <i data-lucide="mail" class="w-4 h-4"></i>
            </span>
            <input
              type="email"
              id="staff-email"
              name="email"
              value=""
              placeholder="name@ictassist.com"
              autocomplete="email"
              required
              class="w-full pl-10 pr-4 py-3 rounded-xl border border-slate-200 bg-white text-sm focus:outline-none focus:ring-4 focus:ring-purple-500/15 focus:border-purple-600 text-slate-900 placeholder-slate-400 transition font-medium"
            />
          </div>
        </div>

        <!-- Password -->
        <div>
          <div class="flex items-center justify-between mb-1">
            <label for="staff-password" class="text-xs font-bold text-slate-700 uppercase tracking-wider">
              Password
            </label>
            <span class="text-[11px] text-slate-400">Authorized ICT personnel only</span>
          </div>
          <div class="relative">
            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
              <i data-lucide="lock" class="w-4 h-4"></i>
            </span>
            <input
              type="password"
              id="staff-password"
              name="password"
              value=""
              placeholder="Enter password"
              autocomplete="current-password"
              required
              class="w-full pl-10 pr-11 py-3 rounded-xl border border-slate-200 bg-white text-sm focus:outline-none focus:ring-4 focus:ring-purple-500/15 focus:border-purple-600 text-slate-900 placeholder-slate-400 transition font-medium"
            />
            <button
              type="button"
              onclick="toggleStaffPassword()"
              class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-400 hover:text-purple-600 transition"
              aria-label="Toggle password"
            >
              <i id="staff-eye" data-lucide="eye" class="w-4 h-4"></i>
            </button>
          </div>
        </div>

        <!-- Submit Button -->
        <button
          type="submit"
          id="staff-submit-btn"
          class="w-full bg-gradient-to-r from-purple-700 via-indigo-600 to-purple-800 hover:from-purple-800 hover:to-indigo-700 text-white font-bold py-3.5 px-4 rounded-xl shadow-lg shadow-purple-600/25 transition duration-200 flex items-center justify-center gap-2 text-sm cursor-pointer"
        >
          <span id="staff-btn-text">Authenticate to Internal Console</span>
          <i data-lucide="shield-check" class="w-4 h-4"></i>
        </button>
      </form>

      <!-- Return link for general employees -->
      <div class="mt-6 pt-4 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
        <span>Are you a general corporate employee?</span>
        <a href="login.html" class="inline-flex items-center gap-1 font-bold text-blue-600 hover:text-blue-700 hover:underline">
          <span>Employee Portal</span>
          <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
        </a>
      </div>

    </div>

  </div>

  <script>
    function toggleStaffPassword() {
      const input = document.getElementById('staff-password');
      const eye = document.getElementById('staff-eye');
      if (input.type === 'password') {
        input.type = 'text';
        eye.setAttribute('data-lucide', 'eye-off');
      } else {
        input.type = 'password';
        eye.setAttribute('data-lucide', 'eye');
      }
      if (window.lucide) lucide.createIcons();
    }

    function showStaffAlert(type, message) {
      const box = document.getElementById('alert-box');
      const msg = document.getElementById('alert-message');
      const iconContainer = document.getElementById('staff-alert-icon-container');
      if (!box || !msg) return;

      if (type === 'success') {
        box.className = "mb-4 p-3 rounded-2xl text-xs flex items-center gap-3 transition bg-emerald-50 border border-emerald-200 text-emerald-800 shadow-sm";
        if (iconContainer) {
          iconContainer.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-emerald-600"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>';
        }
      } else {
        box.className = "mb-4 p-3 rounded-2xl text-xs flex items-center gap-3 transition bg-rose-50 border border-rose-200 text-rose-800 shadow-sm";
        if (iconContainer) {
          iconContainer.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-rose-600"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>';
        }
      }
      msg.innerHTML = message;
      box.classList.remove('hidden');
    }

    async function handleStaffSubmit(e) {
      if (e && e.preventDefault) e.preventDefault();
      const form = document.getElementById('staff-form');
      const btn = document.getElementById('staff-submit-btn');
      const btnText = document.getElementById('staff-btn-text');

      if (btnText) btnText.innerText = 'Verifying credentials...';
      if (btn) btn.disabled = true;

      try {
        const formData = new FormData(form);
        const res = await fetch('staff-login.php', {
          method: 'POST',
          body: formData,
          headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json'
          }
        });

        const data = await res.json();
        if (res.ok && data.success) {
          if (btnText) btnText.innerText = 'Access Granted &bull; Entering Portal...';
          window.location.href = data.redirect || 'dashboard.php';
          return;
        } else {
          showStaffAlert('error', data.error || 'Authentication failed. Please verify your staff credentials.');
          if (btnText) btnText.innerText = 'Authenticate to Internal Console';
          if (btn) btn.disabled = false;
        }
      } catch (err) {
        console.warn('Fallback to standard submit:', err);
        form.submit();
      }
    }

    const params = new URLSearchParams(window.location.search);
    if (params.has('error')) {
      showStaffAlert('error', params.get('error'));
    }

    if (window.lucide) lucide.createIcons();
  </script>
</body>
</html>


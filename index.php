<?php
require 'config.php';

// Check session endpoint for AJAX requests from login.html
if (isset($_GET['action']) && $_GET['action'] === 'check_session') {
  header('Content-Type: application/json');
  $curr = me();
  echo json_encode([
    'logged_in' => ($curr !== null && $curr['role'] === 'employee'),
    'user' => ($curr && $curr['role'] === 'employee') ? $curr : null
  ]);
  exit;
}

// Dynamic lookups (departments & branches) for registration form
if (isset($_GET['action']) && $_GET['action'] === 'lookups') {
  header('Content-Type: application/json');
  try {
    $departments = q("SELECT id, name FROM departments ORDER BY name ASC")->fetchAll();
    $branches = q("SELECT id, name FROM branches ORDER BY name ASC")->fetchAll();
    echo json_encode([
      'success' => true,
      'departments' => $departments,
      'branches' => $branches
    ]);
  } catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Failed to load departments and branches.']);
  }
  exit;
}

// If GET request and already logged in as employee, redirect directly to dashboard
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && me()) {
  if (me()['role'] === 'employee') {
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

  $action = trim($_POST['action'] ?? 'login');

  // ==========================================
  // PASSWORD RESET ASSISTANCE REQUEST
  // ==========================================
  if ($action === 'forgot_password') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
      if ($isAjax) {
        header('Content-Type: application/json');
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Please enter a valid work email address.']);
        exit;
      }
      header('Location: login.html?error=' . urlencode('Please enter a valid work email address.'));
      exit;
    }

    try {
      $empUser = q("SELECT id, name, full_name, email FROM users WHERE email=? AND role='employee' AND is_active=1", [$email])->fetch();
      if ($empUser) {
        foreach (q("SELECT id FROM users WHERE role='coordinator' AND is_active=1")->fetchAll() as $c) {
          notify(
            $c['id'],
            null,
            "Password assistance requested",
            "Employee {$empUser['full_name']} ({$empUser['email']}) requested password reset assistance from the login portal.",
            'warning'
          );
        }
      }
    } catch (Exception $e) {
      error_log('Forgot password request error: ' . $e->getMessage());
    }

    $msg = 'If an active employee account exists for that email, a password reset assistance request has been forwarded to the ICT Coordinator.';
    if ($isAjax) {
      header('Content-Type: application/json');
      echo json_encode(['success' => true, 'message' => $msg]);
      exit;
    }
    header('Location: login.html');
    exit;
  }

  // ==========================================
  // REGISTRATION (CREATE EMPLOYEE ACCOUNT)
  // ==========================================
  if ($action === 'register') {
    $fullName = trim($_POST['full_name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $deptId = (int)($_POST['department_id'] ?? 0);
    $branchId = (int)($_POST['branch_id'] ?? 0);
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($fullName === '' || $email === '' || $password === '') {
      $err = 'Please fill in all required fields.';
    } elseif (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 150) {
      $err = 'Full name must be between 2 and 150 characters.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
      $err = 'Please enter a valid email address.';
    } elseif (strlen($password) < 12) {
      $err = 'Password must be at least 12 characters.';
    } elseif ($password !== $confirmPassword) {
      $err = 'Passwords do not match.';
    } else {
      $existing = q("SELECT id FROM users WHERE email=?", [$email])->fetch();
      if ($existing) {
        $err = 'An account with this email address already exists.';
      } else {
        $deptRow = $deptId > 0 ? q("SELECT id FROM departments WHERE id=?", [$deptId])->fetch() : null;
        $branchRow = $branchId > 0 ? q("SELECT id FROM branches WHERE id=?", [$branchId])->fetch() : null;

        if (($deptId > 0 && !$deptRow) || ($branchId > 0 && !$branchRow)) {
          $err = 'Please select a valid department and branch.';
        } else {
          $dbRole = 'employee';
          $roleTitle = 'Employee';
          $name = mb_substr($fullName, 0, 100);
          $avatar = initials($fullName);
          $passwordHash = password_hash($password, PASSWORD_DEFAULT);

          try {
            $pdo->beginTransaction();
            q("INSERT INTO users (name, full_name, email, password_hash, role, role_title, department_id, branch_id, phone, avatar, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)", [
              $name, $fullName, $email, $passwordHash, $dbRole, $roleTitle, $deptRow['id'] ?? null, $branchRow['id'] ?? null, ($phone !== '' ? $phone : null), $avatar
            ]);
            $newUserId = (int)$pdo->lastInsertId();

            q("INSERT INTO notification_settings (user_id) VALUES (?)", [$newUserId]);
            notify($newUserId, null, 'Welcome to ICT Assist!', 'Your account has been successfully created. You can now submit and track support requests.', 'success');
            $pdo->commit();

            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['u'] = [
              'id' => $newUserId,
              'name' => $name,
              'full_name' => $fullName,
              'role' => $dbRole,
              'email' => $email,
              'profile_image' => null
            ];

            if ($isAjax) {
              header('Content-Type: application/json');
              echo json_encode([
                'success' => true,
                'redirect' => 'dashboard.php',
                'message' => 'Account created successfully! Welcome to ICT Assist.',
                'user' => $_SESSION['u']
              ]);
              exit;
            }

            header('Location: dashboard.php');
            exit;
          } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Registration error: ' . $e->getMessage());
            $err = 'Unable to create account right now. Please try again.';
          }
        }
      }
    }

    if ($isAjax) {
      header('Content-Type: application/json');
      http_response_code(422);
      echo json_encode(['success' => false, 'error' => $err]);
      exit;
    }
    header('Location: login.html?tab=register&error=' . urlencode($err));
    exit;
  }

  // ==========================================
  // SIGN IN HANDLER (EMPLOYEES ONLY)
  // ==========================================
  $email = strtolower(trim($_POST['email'] ?? ''));
  $password = $_POST['password'] ?? '';

  if ($email === '' || $password === '') {
    $err = 'Please enter both your email address and password.';
  } else {
    $u = q("SELECT * FROM users WHERE email=? AND is_active=1", [$email])->fetch();
    if ($u && password_verify($password, $u['password_hash'])) {
      if ($u['role'] !== 'employee') {
        $err = 'Access Denied: Coordinator and IT Staff accounts must log in via the Internal Staff Portal.';
        if ($isAjax) {
          header('Content-Type: application/json');
          http_response_code(403);
          echo json_encode([
            'success' => false,
            'error' => $err,
            'staff_redirect' => 'staff-login.php'
          ]);
          exit;
        }
        header('Location: login.html?error=' . urlencode($err));
        exit;
      }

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
          'user' => $_SESSION['u']
        ]);
        exit;
      }
      header('Location: dashboard.php');
      exit;
    }
    $err = 'Invalid email or password.';
  }

  if ($isAjax) {
    header('Content-Type: application/json');
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => $err]);
    exit;
  }
  header('Location: login.html?error=' . urlencode($err));
  exit;
}

header('Location: login.html');
exit;

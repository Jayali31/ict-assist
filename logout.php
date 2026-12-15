<?php
require_once 'config.php';
$role = me()['role'] ?? 'employee';
$_SESSION = [];
if (ini_get("session.use_cookies")) {
  $params = session_get_cookie_params();
  setcookie(session_name(), '', time() - 42000,
    $params["path"], $params["domain"],
    $params["secure"], $params["httponly"]
  );
}
session_destroy();
if ($role === 'coordinator' || $role === 'staff') {
  header('Location: staff-login.php');
} else {
  header('Location: login.html');
}
exit;

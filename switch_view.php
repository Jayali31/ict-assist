<?php
require_once 'config.php';

// Role switching / demo impersonation has been disabled for production security.
// Users authenticate into their own role account via login.html (Employee) or staff-login.php (Coordinator / Staff).
$u = me();
if ($u) {
  header('Location: dashboard.php');
} else {
  header('Location: login.html');
}
exit;

<?php
if (PHP_SAPI !== 'cli') {
  http_response_code(404);
  exit;
}

require_once __DIR__ . '/config.php';

function readSecret($label)
{
  if (PHP_OS_FAMILY === 'Windows') {
    $script = '$secure = Read-Host -Prompt "' . $label . '" -AsSecureString; '
      . '$ptr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure); '
      . 'try { [Runtime.InteropServices.Marshal]::PtrToStringBSTR($ptr) } '
      . 'finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr) }';
    $process = proc_open(['powershell.exe', '-NoProfile', '-Command', $script], [
      0 => STDIN,
      1 => ['pipe', 'w'],
      2 => ['pipe', 'w']
    ], $pipes);
    if (!is_resource($process)) {
      throw new RuntimeException('Unable to start a secure password prompt.');
    }
    $secret = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $result = proc_close($process);
    if ($result !== 0) {
      throw new RuntimeException(trim($error) ?: 'Unable to read password input.');
    }
    return rtrim($secret, "\r\n");
  }

  fwrite(STDOUT, $label . ' (input will be visible): ');
  return trim((string)fgets(STDIN));
}

$lockName = 'ict_assist_initial_coordinator';
$lock = q('SELECT GET_LOCK(?, 5) AS acquired', [$lockName])->fetch();
if ((int)($lock['acquired'] ?? 0) !== 1) {
  fwrite(STDERR, "Unable to acquire the coordinator setup lock. Try again.\n");
  exit(1);
}

try {
  $existingCoordinator = (int)q("SELECT COUNT(*) FROM users WHERE role='coordinator'")->fetchColumn();
  if ($existingCoordinator > 0) {
    throw new RuntimeException('A coordinator account already exists; bootstrap is disabled.');
  }

  fwrite(STDOUT, "Initial ICT Assist coordinator setup\n");
  fwrite(STDOUT, "Full name: ");
  $fullName = trim((string)fgets(STDIN));
  fwrite(STDOUT, "Work email: ");
  $email = strtolower(trim((string)fgets(STDIN)));
  $password = readSecret('Password (minimum 12 characters)');
  $passwordConfirmation = readSecret('Confirm password');

  if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 150) {
    throw new RuntimeException('Full name must be between 2 and 150 characters.');
  }
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    throw new RuntimeException('Enter a valid work email address.');
  }
  if (strlen($password) < 12) {
    throw new RuntimeException('Password must be at least 12 characters.');
  }
  if (!hash_equals($password, $passwordConfirmation)) {
    throw new RuntimeException('Passwords do not match.');
  }
  if (q('SELECT id FROM users WHERE email=?', [$email])->fetch()) {
    throw new RuntimeException('That email address is already in use.');
  }

  $shortName = mb_substr($fullName, 0, 100);
  $pdo->beginTransaction();
  q("INSERT INTO users (name, full_name, email, password_hash, role, role_title, avatar, is_active)
     VALUES (?, ?, ?, ?, 'coordinator', 'Helpdesk Coordinator', ?, 1)", [
    $shortName,
    $fullName,
    $email,
    password_hash($password, PASSWORD_DEFAULT),
    initials($fullName)
  ]);
  $userId = (int)$pdo->lastInsertId();
  q('INSERT INTO notification_settings (user_id) VALUES (?)', [$userId]);
  $pdo->commit();

  fwrite(STDOUT, "Coordinator account created. Sign in at staff-login.php.\n");
} catch (Throwable $e) {
  if ($pdo->inTransaction()) {
    $pdo->rollBack();
  }
  fwrite(STDERR, $e->getMessage() . "\n");
  $exitCode = 1;
} finally {
  q('SELECT RELEASE_LOCK(?)', [$lockName]);
}

exit($exitCode ?? 0);
<?php
ini_set('display_errors', '0');
require __DIR__ . '/src/core.php'; require __DIR__ . '/src/auction.php'; require __DIR__ . '/src/actions.php';
header('Content-Type: application/json'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
function out($status, $message = '', $data = [], $extra = []) { echo json_encode(['status' => $status, 'message' => $message, 'data' => (object)$data] + $extra); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_APP'] ?? '') !== '1') { http_response_code(400); out('ERROR', 'Request tidak valid.'); }
$area = ($_GET['area'] ?? '') === 'admin' ? 'admin' : 'user';
session_name("AR_$area"); session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]); session_start();
$in = json_decode(file_get_contents('php://input'), true); $action = (string)($in['action'] ?? ''); $d = is_array($in['data'] ?? null) ? $in['data'] : [];
try {
  $c = require __DIR__ . '/config.php';
  $db = new PDO("mysql:host={$c['db_host']};dbname={$c['db_name']};charset=utf8mb4", $c['db_user'], $c['db_pass'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
  $db->exec("SET time_zone='+00:00'");
  if ($action === 'LOGOUT') { $_SESSION = []; session_destroy(); out('SUCCESS'); }
  if (!in_array($action, ['LOGIN','REGISTER','GET_CSRF','SUBMIT_ADMIN_REQUEST'], true) && empty($_SESSION['uid'])) out('ERROR', 'Silakan login terlebih dahulu.', [], ['code' => 'NO_SESSION']);
  if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
  if ($action === 'GET_CSRF') out('SUCCESS', '', ['csrf' => $_SESSION['csrf']]);
  $write = in_array($action, ['REGISTER','SUBMIT_ADMIN_REQUEST','REVIEW_ADMIN_REQUEST','CHANGE_PASSWORD','CHANGE_ADMIN_PASSWORD','TOP_UP','CREATE_ROOM','ADD_ITEM','DELETE_ROOM','JOIN_ROOM','LEAVE_ROOM','START_AUCTION','PLACE_BID','END_AUCTION','CANCEL_AUCTION','SEND_MESSAGE','SHARE_ROOM'], true);
  if ($write && $action !== 'REGISTER') {
    $csrf = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!hash_equals((string)$_SESSION['csrf'], $csrf)) out('ERROR', 'Token CSRF tidak valid.', [], ['code' => 'CSRF_INVALID']);
  }
  if ($area === 'user' && !empty($_SESSION['force_password_change']) && !in_array($action, ['LOGOUT','CHANGE_PASSWORD','LOGIN','REGISTER'], true))
    out('ERROR', 'Ganti password sementara sebelum menggunakan fitur utama.', [], ['code' => 'PASSWORD_CHANGE_REQUIRED']);
  $expired = val("SELECT 1 FROM rooms WHERE status='RUNNING' AND end_epoch<=?", microtime(true));
  // Satu kunci global: semua penulisan berurutan (setara auction_lock + BEGIN IMMEDIATE).
  if ($expired) { $db->beginTransaction(); val('SELECT id FROM app_lock WHERE id=1 FOR UPDATE'); finalize_expired(); $db->commit(); }
  if ($write) { $db->beginTransaction(); val('SELECT id FROM app_lock WHERE id=1 FOR UPDATE'); finalize_expired(); }
  [$msg, $data] = handle($action, $d, $area, $c);
  if ($write) $db->commit();
  out('SUCCESS', $msg, $data);
} catch (Fail $e) {
  if (isset($db) && $db->inTransaction()) $db->rollBack();
  out('ERROR', $e->getMessage(), [], $action === 'PLACE_BID' ? ['code' => 'BID_REJECTED'] : []);
} catch (Throwable $e) {
  if (isset($db) && $db->inTransaction()) $db->rollBack();
  error_log($e); out('ERROR', 'Kesalahan server.');
}

<?php
class Fail extends Exception {}
function need($ok, $msg) { if (!$ok) throw new Fail($msg); }
function q($sql, ...$a) { global $db; $s = $db->prepare($sql); $s->execute($a); return $s; }
function row($sql, ...$a) { return q($sql, ...$a)->fetch() ?: null; }
function all($sql, ...$a) { return q($sql, ...$a)->fetchAll(); }
function val($sql, ...$a) { return q($sql, ...$a)->fetchColumn(); }
function money($v) { $v = is_int($v) ? (string)$v : (is_string($v) ? trim($v) : ''); return preg_match('/^[0-9]{1,1000}$/D', $v) ? (ltrim($v, '0') ?: '0') : null; }
function rp($n) { return 'Rp' . strrev(implode('.', str_split(strrev((string)$n), 3))); }
function emit($event, $data, $room = null, $user = null) { q('INSERT INTO events(room_id,user_id,event,data,ts) VALUES(?,?,?,?,?)', $room, $user, $event, json_encode($data), time()); }
function prehash($p) { return base64_encode(hash('sha384', $p, true)); } // bcrypt hanya membaca 72 byte
function tx($uid, $rid, $kind, $amt, $bal, $hold, $note, $key = null) {
  need(bccomp($hold, '0') >= 0 && bccomp($bal, $hold) >= 0, 'Invarian saldo dilanggar.');
  q('UPDATE users SET bal=?,hold=? WHERE id=?', $bal, $hold, $uid);
  q('INSERT INTO balance_transactions(user_id,room_id,kind,amount,bal_after,hold_after,note,idempotency_key) VALUES(?,?,?,?,?,?,?,?)', $uid, $rid, $kind, $amt, $bal, $hold, $note, $key);
  emit('BALANCE_UPDATED', wallet($uid), null, $uid);
}
function wallet($uid) { $u = row('SELECT bal,hold FROM users WHERE id=?', $uid); return ['balance' => $u['bal'], 'held' => $u['hold'], 'available' => bcsub($u['bal'], $u['hold'])]; }
function chat($rid, $sender, $role, $text) {
  q('INSERT INTO chat_messages(room_id,sender,sender_role,message) VALUES(?,?,?,?)', $rid, $sender, $role, $text);
  $m = row('SELECT id,room_id,sender,sender_role AS role,message,created_at FROM chat_messages WHERE id=LAST_INSERT_ID()');
  emit('NEW_MESSAGE', $m, $rid); return $m;
}
function display($status, $n) { return ['RUNNING' => 'Berlangsung', 'FINISHED' => 'Selesai', 'WAITING' => 'Menunggu Barang'][$status] ?? ($n ? 'Siap Dimulai' : 'Menunggu Peserta'); }
function room($rid) { return row('SELECT r.*,(SELECT COUNT(*) FROM room_participants p WHERE p.room_id=r.id) AS participants FROM rooms r WHERE r.id=?', $rid); }
function room_changed($rid) { $r = room($rid); emit('ROOM_STATUS_CHANGED', ['room_id' => $rid, 'status' => $r['status'], 'participants' => $r['participants'], 'display' => display($r['status'], $r['participants'])]); }
function active_room($uid) { return val('SELECT room_id FROM room_participants WHERE user_id=? AND left_at IS NULL', $uid) ?: null; }
function member($rid, $uid) { return (bool)val('SELECT 1 FROM room_participants WHERE room_id=? AND user_id=?', $rid, $uid); }

<?php
function handle($action, $d, $area, $c) {
  $uid = $_SESSION['uid'] ?? 0; $name = $_SESSION['name'] ?? ''; $admin = $uid && $area === 'admin';
  $rid = (int)($d['room_id'] ?? 0);
  $onlyAdmin = fn() => need($admin, 'Hanya Admin yang boleh melakukan ini.');
  $onlyUser = fn() => need(!$admin, 'Hanya untuk peserta.');
  $access = fn() => need(room($rid) && ($admin || member($rid, $uid)), 'Anda bukan peserta room ini.');
  switch ($action) {
    case 'REGISTER': case 'LOGIN':
      $ip = $_SERVER['REMOTE_ADDR']; q('DELETE FROM attempts WHERE ts<?', time() - 60);
      // REGISTER berada dalam transaksi: percobaan gagal tidak tercatat, jadi batas efektif untuk login & registrasi sukses.
      need(val('SELECT COUNT(*) FROM attempts WHERE ip=?', $ip) < 20, 'Terlalu banyak percobaan. Coba lagi dalam 1 menit.');
      q('INSERT INTO attempts VALUES(?,?)', $ip, time());
      $u = (string)($d['username'] ?? ''); $p = (string)($d['password'] ?? '');
      if ($action === 'REGISTER') {
        $u = trim($u);
        need(preg_match('/^[^\x00-\x1f\x7f]{3,30}$/Du', $u), 'Username harus 3-30 karakter tanpa karakter kontrol.');
        need(strlen($p) >= 8 && mb_strlen($p) <= 100 && preg_match('/[a-z]/', $p) && preg_match('/[A-Z]/', $p) && preg_match('/[0-9]/', $p) && preg_match('/[^A-Za-z0-9]/', $p),
          'Password harus 8-100 karakter dengan huruf besar, huruf kecil, angka, dan karakter khusus.');
        $bal = money($d['balance'] ?? null); need($bal !== null && $bal !== '0', 'Saldo awal wajib diisi berupa angka bulat positif.');
        $l = mb_strtolower($u);
        need(!val('SELECT 1 FROM users WHERE uname_lower=?', $l) && $l !== 'admin', 'Username sudah dipakai.');
        q('INSERT INTO users(username,uname_lower,password_hash,bal) VALUES(?,?,?,?)', $u, $l, password_hash(prehash($p), PASSWORD_DEFAULT), $bal);
        tx((int)val('SELECT LAST_INSERT_ID()'), null, 'INITIAL', $bal, $bal, '0', 'Saldo awal saat registrasi');
        return ['Registrasi berhasil.', ['username' => $u, 'balance' => $bal]];
      }
      if ($area === 'admin' && !val('SELECT 1 FROM admin') && $u === 'admin' && strlen($c['admin_password']) >= 12)
        q("INSERT INTO admin(username,password_hash) VALUES('admin',?)", password_hash(prehash($c['admin_password']), PASSWORD_DEFAULT));
      $r = row('SELECT * FROM ' . ($area === 'admin' ? 'admin' : 'users') . ' WHERE BINARY username=?', $u);
      need($r && password_verify(prehash($p), $r['password_hash']), 'Username atau password salah.');
      session_regenerate_id(true); $_SESSION = ['uid' => (int)$r['id'], 'name' => $r['username'], 'csrf' => bin2hex(random_bytes(32))];
      if ($area === 'user') $_SESSION['force_password_change'] = (bool)$r['force_password_change'];
      $out = ['role' => $area, 'username' => $r['username'], 'csrf' => $_SESSION['csrf'], 'cursor' => (int)val('SELECT COALESCE(MAX(id),0) FROM events')];
      if ($area === 'user') $out += wallet($r['id']) + ['active_room' => active_room($r['id']), 'force_password_change' => (bool)$r['force_password_change']];
      return ['Login berhasil.', $out];

    case 'SUBMIT_ADMIN_REQUEST':
      need($area === 'user', 'Pengajuan Admin harus dibuat melalui halaman publik.');
      $u = trim((string)($d['username'] ?? '')); $p = (string)($d['password'] ?? '');
      need(preg_match('/^[^\x00-\x1f\x7f]{3,30}$/Du', $u), 'Username harus 3-30 karakter tanpa karakter kontrol.');
      need(strlen($p) >= 12 && mb_strlen($p) <= 100 && preg_match('/[a-z]/', $p) && preg_match('/[A-Z]/', $p) && preg_match('/[0-9]/', $p) && preg_match('/[^A-Za-z0-9]/', $p),
        'Password Admin harus 12-100 karakter dengan huruf besar, huruf kecil, angka, dan karakter khusus.');
      $l = mb_strtolower($u);
      need($l !== 'admin', 'Username ini digunakan oleh akun Admin sistem.');
      need(!val('SELECT 1 FROM users WHERE uname_lower=?', $l), 'Username sudah digunakan.');
      need(!val('SELECT 1 FROM admin WHERE LOWER(username)=?', $l), 'Username sudah digunakan.');
      need(!val("SELECT 1 FROM admin_requests WHERE uname_lower=? AND status='PENDING'", $l), 'Pengajuan dengan username ini sedang menunggu persetujuan.');
      q('INSERT INTO admin_requests(username,uname_lower,password_hash,status) VALUES(?,?,?,?)',
        $u, $l, password_hash(prehash($p), PASSWORD_DEFAULT), 'PENDING');
      return ['Pengajuan akun Admin dikirim dan menunggu persetujuan.', ['status' => 'PENDING', 'username' => $u]];

    case 'GET_ADMIN_REQUESTS':
      $onlyAdmin();
      return ['', ['requests' => all("SELECT id,username,status,created_at,reviewed_at FROM admin_requests ORDER BY created_at DESC")]];

    case 'REVIEW_ADMIN_REQUEST':
      $onlyAdmin();
      $requestId = (int)($d['request_id'] ?? 0);
      $decision = strtoupper((string)($d['decision'] ?? ''));
      need(in_array($decision, ['APPROVE','REJECT'], true), 'Keputusan tidak valid.');
      $request = row("SELECT * FROM admin_requests WHERE id=? AND status='PENDING'", $requestId);
      need($request, 'Pengajuan tidak ditemukan atau sudah diproses.');
      if ($decision === 'APPROVE') {
        need(!val('SELECT 1 FROM admin WHERE LOWER(username)=?', mb_strtolower($request['username'])), 'Username Admin sudah digunakan.');
        need(!val('SELECT 1 FROM users WHERE uname_lower=?', $request['uname_lower']), 'Username sudah digunakan oleh peserta.');
        q('INSERT INTO admin(username,password_hash) VALUES(?,?)', $request['username'], $request['password_hash']);
      }
      q("UPDATE admin_requests SET status=?,reviewed_at=UTC_TIMESTAMP(),reviewed_by=? WHERE id=?",
        $decision === 'APPROVE' ? 'APPROVED' : 'REJECTED', $uid, $requestId);
      return [$decision === 'APPROVE' ? 'Pengajuan Admin disetujui.' : 'Pengajuan Admin ditolak.', ['status' => $decision === 'APPROVE' ? 'APPROVED' : 'REJECTED']];

    case 'POLL':
      session_write_close(); $since = (int)($d['since'] ?? 0);
      if (!$admin) q('UPDATE users SET last_seen=? WHERE id=?', time(), $uid);
      if (random_int(1, 200) === 1) q('DELETE FROM events WHERE ts<?', time() - 86400);
      $mine = $admin ? null : active_room($uid);
      // Room selesai yang sudah ditinggalkan tidak lagi termasuk room aktif.
      $evs = $admin ? all('SELECT * FROM events WHERE id>? AND user_id IS NULL ORDER BY id LIMIT 200', $since)
        : all("SELECT * FROM events WHERE id>? AND (user_id=? OR (user_id IS NULL AND (room_id IS NULL OR room_id=?))) ORDER BY id LIMIT 200", $since, $uid, $mine ?? 0);
      $pres = all('SELECT p.room_id,u.username,u.last_seen>? AS online FROM room_participants p JOIN users u ON u.id=p.user_id WHERE p.left_at IS NULL' . ($admin ? '' : ' AND p.room_id=' . (int)$mine), time() - 25);
      return ['', ['cursor' => $evs ? (int)end($evs)['id'] : $since, 'presence' => $pres, 'running' => (bool)val("SELECT 1 FROM rooms WHERE status='RUNNING'"),
        'events' => array_map(fn($e) => ['type' => 'EVENT', 'event' => $e['event'], 'data' => json_decode($e['data'])], $evs)]];

    case 'GET_BALANCE': $onlyUser(); return ['', wallet($uid)];
    case 'CHANGE_PASSWORD':
      $onlyUser();
      $current = (string)($d['current_password'] ?? '');
      $new = (string)($d['new_password'] ?? '');
      $u = row('SELECT password_hash FROM users WHERE id=?', $uid);
      need($u && password_verify(prehash($current), $u['password_hash']), 'Password lama salah.');
      need(strlen($new) >= 8 && mb_strlen($new) <= 100 && preg_match('/[a-z]/', $new) && preg_match('/[A-Z]/', $new) && preg_match('/[0-9]/', $new) && preg_match('/[^A-Za-z0-9]/', $new),
        'Password baru harus 8-100 karakter dengan huruf besar, huruf kecil, angka, dan karakter khusus.');
      need(!password_verify(prehash($new), $u['password_hash']), 'Password baru harus berbeda dari password lama.');
      q('UPDATE users SET password_hash=?,force_password_change=0 WHERE id=?', password_hash(prehash($new), PASSWORD_DEFAULT), $uid);
      unset($_SESSION['force_password_change']);
      return ['Password berhasil diganti.', []];
    case 'CHANGE_ADMIN_PASSWORD':
      $onlyAdmin();
      $current = (string)($d['current_password'] ?? '');
      $new = (string)($d['new_password'] ?? '');
      $u = row('SELECT password_hash FROM admin WHERE id=?', $uid);
      need($u && password_verify(prehash($current), $u['password_hash']), 'Password lama salah.');
      need(strlen($new) >= 12 && mb_strlen($new) <= 100 && preg_match('/[a-z]/', $new) && preg_match('/[A-Z]/', $new) && preg_match('/[0-9]/', $new) && preg_match('/[^A-Za-z0-9]/', $new),
        'Password Admin baru harus 12-100 karakter dengan huruf besar, huruf kecil, angka, dan karakter khusus.');
      need(!password_verify(prehash($new), $u['password_hash']), 'Password baru harus berbeda dari password lama.');
      q('UPDATE admin SET password_hash=? WHERE id=?', password_hash(prehash($new), PASSWORD_DEFAULT), $uid);
      return ['Password Admin berhasil diganti.', []];
    case 'TOP_UP':
      $onlyUser(); $a = money($d['amount'] ?? null); need($a !== null && $a !== '0', 'Nominal tambah saldo harus berupa angka bulat positif.');
      $k = strtolower((string)($d['idempotency_key'] ?? ''));
      need(preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $k), 'Kunci transaksi tambah saldo tidak valid.');
      need(!active_room($uid), 'Tambah saldo terkunci. Tekan Keluar Room terlebih dahulu.');
      $old = row('SELECT * FROM balance_transactions WHERE user_id=? AND idempotency_key=?', $uid, $k);
      if ($old) need($old['amount'] === $a, 'Kunci transaksi sudah digunakan untuk nominal lain.');
      else { $w = wallet($uid); $new = bcadd($w['balance'], $a); need(strlen($new) <= 1000, 'Nominal terlalu besar.'); tx($uid, null, 'TOP_UP', $a, $new, $w['held'], 'Tambah saldo peserta', $k); }
      return [$old ? 'Permintaan tambah saldo sudah diproses.' : 'Saldo berhasil ditambahkan.', ['amount' => $a] + wallet($uid)];

    case 'GET_ROOMS':
      $rooms = all('SELECT r.id,r.name,r.status,(SELECT COUNT(*) FROM room_participants p WHERE p.room_id=r.id) AS participants,i.name AS item,i.start_price,i.bid_step,i.duration_sec,(i.photo_path IS NOT NULL) AS has_photo,
        EXISTS(SELECT 1 FROM room_participants m WHERE m.room_id=r.id AND m.user_id=? AND m.left_at IS NULL) AS joined FROM rooms r LEFT JOIN items i ON i.room_id=r.id ORDER BY r.id DESC', $admin ? 0 : $uid);
      foreach ($rooms as &$r) $r['display'] = display($r['status'], $r['participants']);
      return ['', ['rooms' => $rooms]];
    case 'CREATE_ROOM':
      $onlyAdmin(); $n = trim((string)($d['name'] ?? '')); need($n !== '' && mb_strlen($n) <= 60, 'Nama room wajib diisi (maks. 60 karakter).');
      q('INSERT INTO rooms(name) VALUES(?)', $n); $id = (int)val('SELECT LAST_INSERT_ID()'); room_changed($id);
      return ['Room dibuat.', ['room_id' => $id, 'name' => $n]];
    case 'ADD_ITEM':
      $onlyAdmin(); $n = trim((string)($d['name'] ?? '')); $desc = trim((string)($d['description'] ?? ''));
      $start = money($d['start_price'] ?? null); $step = money($d['bid_step'] ?? null); $dur = (int)($d['duration_sec'] ?? 0);
      need($n !== '' && mb_strlen($n) <= 100, 'Nama barang wajib diisi (maks. 100 karakter).'); need(mb_strlen($desc) <= 2000, 'Deskripsi maksimal 2000 karakter.');
      need($start !== null && $step !== null && $step !== '0', 'Harga awal/kelipatan tidak valid.');
      need(bccomp($start, '1000000000000000') <= 0 && bccomp($step, '1000000000000000') <= 0, 'Harga awal/kelipatan maksimal Rp1.000.000.000.000.000.');
      need($dur >= 30 && $dur <= 86400, 'Durasi lelang harus antara 30 detik dan 24 jam.');
      $r = room($rid); need($r, 'Room tidak ditemukan.'); need(in_array($r['status'], ['WAITING','READY']), 'Barang hanya bisa ditambahkan ke room yang belum dimulai.');
      need(!val('SELECT 1 FROM items WHERE room_id=?', $rid), 'Room ini sudah memiliki barang.');
      $file = null;
      if (!empty($d['photo_b64'])) {
        $raw = base64_decode((string)$d['photo_b64'], true); need($raw !== false && strlen($raw) <= 5242880, 'Foto tidak valid atau lebih dari 5 MB.');
        $info = @getimagesizefromstring($raw); $ext = ['image/png'=>'png','image/jpeg'=>'jpg','image/gif'=>'gif','image/webp'=>'webp'][$info['mime'] ?? ''] ?? null;
        need($ext, 'Format foto harus PNG, JPG, GIF, atau WEBP.'); $file = bin2hex(random_bytes(16)) . ".$ext";
        need(file_put_contents(__DIR__ . "/../uploads/$file", $raw) !== false, 'Foto gagal disimpan.');
      }
      q('INSERT INTO items(room_id,name,description,photo_path,start_price,bid_step,duration_sec) VALUES(?,?,?,?,?,?,?)', $rid, $n, $desc, $file, $start, $step, $dur);
      q("UPDATE rooms SET status='READY' WHERE id=?", $rid); room_changed($rid);
      return ['Barang berhasil ditambahkan.', ['room_id' => $rid]];
    case 'DELETE_ROOM':
      $onlyAdmin(); $r = room($rid); need($r, 'Room tidak ditemukan.'); need(in_array($r['status'], ['WAITING','READY']), 'Hanya room yang belum dimulai yang dapat dihapus.');
      $f = val('SELECT photo_path FROM items WHERE room_id=?', $rid);
      foreach (all('SELECT user_id FROM room_participants WHERE room_id=?', $rid) as $p) emit('ACTIVE_ROOM_CHANGED', ['room_id' => null], null, $p['user_id']);
      q('DELETE FROM rooms WHERE id=?', $rid); if ($f) @unlink(__DIR__ . '/../uploads/' . basename($f));
      emit('ROOM_STATUS_CHANGED', ['room_id' => $rid, 'deleted' => true]); return ['Room dihapus.', []];
    case 'GET_PHOTO':
      $access();
      $f = __DIR__ . '/../uploads/' . basename((string)val('SELECT photo_path FROM items WHERE room_id=?', $rid)); need(is_file($f), 'Foto tidak ada.');
      return ['', ['mime' => getimagesize($f)['mime'], 'photo_b64' => base64_encode(file_get_contents($f))]];

    case 'JOIN_ROOM':
      $onlyUser(); $r = room($rid); need($r, 'Room tidak ditemukan.'); need($r['status'] !== 'RUNNING', 'Lelang di room ini sudah berlangsung.'); need($r['status'] !== 'FINISHED', 'Lelang di room ini sudah selesai.');
      need(!member($rid, $uid), 'Anda sudah terdaftar di room ini.'); need(!active_room($uid), 'Anda masih terdaftar di room lain. Keluar dari room itu terlebih dahulu.');
      q('INSERT INTO room_participants(room_id,user_id) VALUES(?,?)', $rid, $uid); q('UPDATE users SET last_seen=? WHERE id=?', time(), $uid);
      emit('ACTIVE_ROOM_CHANGED', ['room_id' => $rid], null, $uid); emit('PARTICIPANT_JOINED', ['room_id' => $rid, 'username' => $name], $rid); room_changed($rid);
      return ["Anda berhasil bergabung ke {$r['name']}.", state($rid, false)];
    case 'LEAVE_ROOM':
      $onlyUser(); $r = room($rid); need($r && member($rid, $uid), 'Anda tidak terdaftar di room ini.'); need($r['status'] !== 'RUNNING', 'Lelang sedang berlangsung, tidak dapat keluar dari room.');
      if ($r['status'] === 'FINISHED') q('UPDATE room_participants SET left_at=COALESCE(left_at,UTC_TIMESTAMP()) WHERE room_id=? AND user_id=?', $rid, $uid);
      else { q('DELETE FROM room_participants WHERE room_id=? AND user_id=?', $rid, $uid); emit('PARTICIPANT_LEFT', ['room_id' => $rid, 'username' => $name], $rid); room_changed($rid); }
      emit('ACTIVE_ROOM_CHANGED', ['room_id' => null], null, $uid); return ['Anda keluar dari room.', []];
    case 'GET_ROOM_STATE': case 'GET_PARTICIPANTS': $access(); $s = state($rid, $admin); $s['count'] = count($s['participants']); return ['', $s];

    case 'START_AUCTION':
      $onlyAdmin(); $r = room($rid); need($r, 'Room tidak ditemukan.'); need($r['status'] !== 'RUNNING', 'Lelang sudah berlangsung.'); need($r['status'] !== 'FINISHED', 'Lelang sudah selesai.');
      $it = row('SELECT name,description,start_price,bid_step,duration_sec FROM items WHERE room_id=?', $rid);
      need($it, 'Room belum memiliki barang. Tambahkan barang terlebih dahulu.'); need($r['participants'] >= 1, 'Belum ada peserta yang bergabung.');
      q("UPDATE rooms SET status='RUNNING',started_at=UTC_TIMESTAMP(),end_epoch=? WHERE id=?", microtime(true) + $it['duration_sec'], $rid);
      emit('AUCTION_STARTED', ['room_id' => $rid, 'item' => $it, 'auction' => snapshot($rid, $it, 'RUNNING')], $rid); room_changed($rid);
      chat($rid, 'Server', 'system', "Lelang {$it['name']} dimulai. Harga awal " . rp($it['start_price']) . ', kelipatan ' . rp($it['bid_step']) . '.');
      return ['Lelang dimulai.', ['room_id' => $rid]];
    case 'PLACE_BID': $onlyUser(); return ['Penawaran diterima.', place_bid($uid, $name, $rid, $d['amount'] ?? null)];
    case 'END_AUCTION': case 'CANCEL_AUCTION':
      $onlyAdmin(); $x = $action === 'CANCEL_AUCTION'; $res = finish($rid, $x ? 'CANCEL' : 'ADMIN', $x);
      // Jika waktu baru saja habis, finalize_expired() sudah menutupnya sebagai TIMER.
      need($res, 'Lelang tidak sedang berlangsung (belum dimulai atau sudah selesai).'); return [$x ? 'Lelang dibatalkan.' : 'Lelang diakhiri.', $res];

    case 'SEND_MESSAGE':
      $t = trim((string)($d['message'] ?? '')); need($t !== '', 'Pesan tidak boleh kosong.'); need(mb_strlen($t) <= 500, 'Pesan maksimal 500 karakter.');
      $access(); need(room($rid)['status'] !== 'FINISHED', 'Lelang sudah selesai, chat ditutup.');
      return ['Pesan terkirim.', ['message' => chat($rid, $admin ? 'Admin' : $name, $admin ? 'admin' : 'user', $t)]];
    case 'GET_CHAT_HISTORY': $access(); return ['', ['messages' => array_reverse(all('SELECT id,room_id,sender,sender_role AS role,message,created_at FROM chat_messages WHERE room_id=? ORDER BY id DESC LIMIT 300', $rid))]];
    case 'GET_BID_HISTORY': $access(); return ['', ['bids' => all('SELECT b.id,u.username,b.amount,b.created_at FROM bids b JOIN users u ON u.id=b.user_id WHERE b.room_id=? ORDER BY b.id', $rid)]];
    case 'GET_BALANCE_HISTORY':
      return ['', ['transactions' => all('SELECT t.*,u.username,r.name AS room FROM balance_transactions t JOIN users u ON u.id=t.user_id LEFT JOIN rooms r ON r.id=t.room_id ' . ($admin ? '' : 'WHERE t.user_id=' . (int)$uid) . ' ORDER BY t.id DESC LIMIT 500')]];
    case 'GET_AUCTION_HISTORY':
      $me = $admin ? 0 : $uid;
      $rows = all('SELECT r.id,r.name,r.status,r.created_at,r.started_at,r.ended_at,i.name AS item,i.start_price,i.bid_step,(SELECT COUNT(*) FROM room_participants p WHERE p.room_id=r.id) AS participants,
        (SELECT COUNT(*) FROM bids b WHERE b.room_id=r.id) AS bid_count,a.outcome,a.reason,a.final_price,a.winner_id,w.username AS winner,(SELECT b.amount FROM bids b WHERE b.room_id=r.id AND b.user_id=? ORDER BY b.id DESC LIMIT 1) AS my_last_bid
        FROM rooms r ' . ($admin ? '' : 'JOIN room_participants m ON m.room_id=r.id AND m.user_id=' . (int)$uid) . ' LEFT JOIN items i ON i.room_id=r.id LEFT JOIN auction_results a ON a.room_id=r.id LEFT JOIN users w ON w.id=a.winner_id ORDER BY r.id DESC LIMIT 500', $me);
      foreach ($rows as &$r) { $r['display'] = display($r['status'], $r['participants']);
        $r['my_result'] = $r['status'] !== 'FINISHED' ? 'ONGOING' : ($r['outcome'] === 'WINNER' ? ($r['winner_id'] == $me ? 'WIN' : 'LOSE') : $r['outcome']); unset($r['winner_id']); }
      return ['', ['auctions' => $rows]];
    case 'GET_DASHBOARD':
      $onlyAdmin(); $n = fn($w) => (int)val("SELECT COUNT(*) FROM $w");
      $out = ['total_rooms' => $n('rooms'), 'waiting' => $n("rooms WHERE status='WAITING'"), 'running' => $n("rooms WHERE status='RUNNING'"), 'finished' => $n("rooms WHERE status='FINISHED'"),
        'total_items' => $n('items'), 'total_bids' => $n('bids'), 'online' => $n('users WHERE last_seen>' . (time() - 25)),
        'ready_full' => $n("rooms r WHERE status='READY' AND EXISTS(SELECT 1 FROM room_participants p WHERE p.room_id=r.id)")];
      $out['ready_empty'] = $n("rooms WHERE status='READY'") - $out['ready_full'];
      $out['recent'] = all('SELECT r.id,r.name,r.status,i.name AS item,(SELECT COUNT(*) FROM room_participants p WHERE p.room_id=r.id) AS participants FROM rooms r LEFT JOIN items i ON i.room_id=r.id ORDER BY r.id DESC LIMIT 5');
      foreach ($out['recent'] as &$r) $r['display'] = display($r['status'], $r['participants']);
      return ['', $out];
    case 'SHARE_ROOM':
      $onlyAdmin(); need(room($rid), 'Room tidak ditemukan.'); $op = $d['op'] ?? 'get';
      $s = row('SELECT * FROM room_shares WHERE room_id=?', $rid);
      if ($op === 'regenerate' || ($op === 'create' && (!$s || $s['revoked']))) q('REPLACE INTO room_shares(room_id,token) VALUES(?,?)', $rid, bin2hex(random_bytes(24)));
      if ($op === 'revoke') q('UPDATE room_shares SET revoked=1 WHERE room_id=?', $rid);
      $s = row('SELECT * FROM room_shares WHERE room_id=?', $rid);
      return ['', ['state' => !$s ? 'none' : ($s['revoked'] ? 'revoked' : 'active'), 'token' => $s && !$s['revoked'] ? $s['token'] : null]];
    case 'RESOLVE_SHARE':
      $r = row('SELECT r.id,r.name,r.status FROM room_shares s JOIN rooms r ON r.id=s.room_id WHERE s.token=? AND s.revoked=0', (string)($d['token'] ?? ''));
      need($r, 'Tautan room tidak valid atau sudah dicabut.'); return ['', $r];
  }
  throw new Fail('Aksi tidak dikenal.');
}
function state($rid, $admin) {
  $r = room($rid); $it = row('SELECT name,description,start_price,bid_step,duration_sec,(photo_path IS NOT NULL) AS has_photo FROM items WHERE room_id=?', $rid);
  $parts = array_map(function ($p) use ($admin) {
    $o = ['username' => $p['username'], 'online' => $p['last_seen'] > time() - 25, 'joined_at' => $p['joined_at']];
    if ($admin) $o += ['balance' => $p['bal'], 'available' => bcsub($p['bal'], $p['hold'])];
    return $o;
  }, all('SELECT u.*,p.joined_at FROM room_participants p JOIN users u ON u.id=p.user_id WHERE p.room_id=? ORDER BY p.joined_at', $rid));
  $res = row('SELECT a.outcome,a.reason,a.final_price,a.total_bids,a.ended_at,u.username AS winner FROM auction_results a LEFT JOIN users u ON u.id=a.winner_id WHERE a.room_id=?', $rid);
  return ['room' => ['id' => $rid, 'name' => $r['name'], 'status' => $r['status'], 'display' => display($r['status'], $r['participants'])], 'item' => $it, 'participants' => $parts, 'count' => count($parts),
    'auction' => snapshot($rid, $it, $r['status']), 'result' => $res];
}

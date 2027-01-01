<?php
function snapshot($rid, $item, $status) {
  $bids = all('SELECT b.id,u.username,b.amount,b.created_at FROM bids b JOIN users u ON u.id=b.user_id WHERE b.room_id=? ORDER BY b.id DESC LIMIT 30', $rid);
  $last = $bids[0] ?? null; $end = val('SELECT end_epoch FROM rooms WHERE id=?', $rid);
  $s = ['bid_count' => (int)val('SELECT COUNT(*) FROM bids WHERE room_id=?', $rid), 'highest' => $last['amount'] ?? null, 'highest_id' => $last['id'] ?? 0,
    'leader' => $last['username'] ?? null, 'remaining_ms' => $status === 'RUNNING' ? max(0, (int)(($end - microtime(true)) * 1000)) : 0, 'bids' => $bids];
  if ($item) $s['min_bid'] = bcadd((string)($last['amount'] ?? $item['start_price']), (string)$item['bid_step']);
  return $s;
}
function finish($rid, $reason, $cancel = false) {
  $r = room($rid); if (!$r || $r['status'] !== 'RUNNING') return null;
  $item = val('SELECT name FROM items WHERE room_id=?', $rid); $cnt = (int)val('SELECT COUNT(*) FROM bids WHERE room_id=?', $rid);
  $last = row('SELECT b.user_id,b.amount,u.username,u.bal,u.hold FROM bids b JOIN users u ON u.id=b.user_id WHERE b.room_id=? ORDER BY b.id DESC LIMIT 1', $rid);
  $outcome = $cancel ? 'CANCELLED' : 'NO_WINNER'; $winner = $price = $wid = null;
  if ($last) {
    $hold = bcsub($last['hold'], $last['amount']);
    if ($cancel) tx($last['user_id'], $rid, 'RELEASE', $last['amount'], $last['bal'], $hold, "Lelang {$r['name']} dibatalkan");
    else { tx($last['user_id'], $rid, 'CHARGE', $last['amount'], bcsub($last['bal'], $last['amount']), $hold, "Memenangkan $item di {$r['name']}");
      [$outcome, $winner, $price, $wid] = ['WINNER', $last['username'], $last['amount'], $last['user_id']]; }
  }
  q("UPDATE rooms SET status='FINISHED',ended_at=UTC_TIMESTAMP() WHERE id=?", $rid);
  q('INSERT INTO auction_results(room_id,outcome,reason,winner_id,final_price,total_bids) VALUES(?,?,?,?,?,?)', $rid, $outcome, $reason, $wid, $price, $cnt);
  $res = ['room_id' => $rid, 'room_name' => $r['name'], 'item_name' => $item, 'outcome' => $outcome, 'reason' => $reason, 'winner' => $winner, 'final_price' => $price, 'total_bids' => $cnt];
  emit('AUCTION_ENDED', $res, $rid); if ($winner) emit('AUCTION_WINNER', $res, $rid); room_changed($rid);
  chat($rid, 'Server', 'system', $cancel ? 'Lelang dibatalkan oleh Admin. Semua dana yang ditahan dilepaskan.' : ($winner ? "Lelang selesai. Pemenang: $winner dengan " . rp($price) . '.' : 'Lelang selesai tanpa pemenang (tidak ada penawaran).'));
  return $res;
}
function finalize_expired() { foreach (all("SELECT id FROM rooms WHERE status='RUNNING' AND end_epoch<=?", microtime(true)) as $r) finish((int)$r['id'], 'TIMER'); }
function place_bid($uid, $name, $rid, $amount) {
  $amount = money($amount); need($amount !== null && $amount !== '0', 'Nominal penawaran harus berupa angka bulat positif.');
  $r = room($rid); need($r, 'Room tidak ditemukan.'); need(member($rid, $uid), 'Anda bukan peserta room ini.');
  need($r['status'] !== 'FINISHED', 'Lelang sudah selesai.'); need($r['status'] === 'RUNNING', 'Lelang belum dimulai.');
  need(microtime(true) < $r['end_epoch'], 'Waktu lelang telah habis.');
  $it = row('SELECT start_price,bid_step FROM items WHERE room_id=?', $rid); [$start, $step] = [(string)$it['start_price'], (string)$it['bid_step']];
  $last = row('SELECT user_id,amount FROM bids WHERE room_id=? ORDER BY id DESC LIMIT 1', $rid);
  $min = bcadd($last['amount'] ?? $start, $step);
  need(!$last || bccomp($amount, $last['amount']) > 0, 'Penawaran harus lebih tinggi dari harga tertinggi saat ini (' . rp($last['amount'] ?? 0) . ').');
  need(bccomp($amount, $min) >= 0, 'Penawaran minimal ' . rp($min) . '.');
  need(bcmod(bcsub($amount, $start), $step) === '0', 'Nominal harus mengikuti kelipatan ' . rp($step) . ' dari harga awal ' . rp($start) . '.');
  $w = wallet($uid); $self = $last && $last['user_id'] == $uid; $extra = $self ? bcsub($amount, $last['amount']) : $amount;
  need(bccomp($w['available'], $extra) >= 0, 'Saldo tidak mencukupi. Dibutuhkan tambahan ' . rp($extra) . ', saldo tersedia ' . rp($w['available']) . '.');
  tx($uid, $rid, 'HOLD', $extra, $w['balance'], bcadd($w['held'], $extra), 'Penawaran ' . rp($amount) . " di {$r['name']}");
  if ($last && !$self) { $p = wallet($last['user_id']); tx($last['user_id'], $rid, 'RELEASE', $last['amount'], $p['balance'], bcsub($p['held'], $last['amount']), 'Dikalahkan penawar lain'); }
  q('INSERT INTO bids(room_id,user_id,amount) VALUES(?,?,?)', $rid, $uid, $amount); $id = (int)val('SELECT LAST_INSERT_ID()');
  emit('NEW_BID', ['room_id' => $rid, 'bid_id' => $id, 'username' => $name, 'amount' => $amount, 'min_bid' => bcadd($amount, $step), 'bid_count' => (int)val('SELECT COUNT(*) FROM bids WHERE room_id=?', $rid),
    'remaining_ms' => (int)(($r['end_epoch'] - microtime(true)) * 1000), 'created_at' => gmdate('Y-m-d H:i:s')], $rid);
  chat($rid, 'Server', 'system', "Penawaran $name diterima. Harga tertinggi sekarang " . rp($amount) . '.');
  return ['bid_id' => $id, 'amount' => $amount] + wallet($uid);
}

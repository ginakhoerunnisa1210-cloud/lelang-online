<?php // AUCTION_TEMP_PASSWORD='...' php tools/import_sqlite.php /path/auction.db
[$_, $src] = $argv + [null, null]; $pw = getenv('AUCTION_TEMP_PASSWORD');
if (!$src || !$pw) exit("Pakai: AUCTION_TEMP_PASSWORD='...' php tools/import_sqlite.php <auction.db>\n");
require __DIR__ . '/../htdocs/src/core.php'; $c = require __DIR__ . '/../htdocs/config.php';
$tmp = tempnam(sys_get_temp_dir(), 'db'); copy($src, $tmp); // sumber tidak disentuh
$s = new PDO("sqlite:$tmp"); $db = new PDO("mysql:host={$c['db_host']};dbname={$c['db_name']};charset=utf8mb4", $c['db_user'], $c['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$hash = password_hash(prehash($pw), PASSWORD_DEFAULT);
$map = [
 'users' => "SELECT id,username,lower(username) uname_lower,'' password_hash,bal,hold,1 force_password_change,created_at FROM users",
 'rooms' => 'SELECT id,name,status,created_at,started_at,ended_at,end_epoch FROM rooms',
 'items' => "SELECT id,room_id,name,description,replace(photo_path,'assets/uploads/','') photo_path,start_price,bid_step,duration_sec FROM items",
 'room_participants' => 'SELECT room_id,user_id,joined_at,left_at FROM room_participants',
 'bids' => 'SELECT id,room_id,user_id,amount_txt amount,created_at FROM bids',
 'chat_messages' => 'SELECT id,room_id,sender,sender_role,message,created_at FROM chat_messages WHERE room_id IN (SELECT id FROM rooms)',
 'balance_transactions' => 'SELECT id,user_id,room_id,kind,COALESCE(amount_txt,amount) amount,bal_after,hold_after,note,idempotency_key,created_at FROM balance_transactions',
 'auction_results' => 'SELECT room_id,outcome,reason,winner_id,final_price_txt final_price,total_bids,ended_at FROM auction_results',
 'room_shares' => 'SELECT room_id,token,revoked,created_at FROM room_shares'];
$db->beginTransaction();
foreach ($map as $t => $sql) { $n = 0;
  foreach ($s->query($sql, PDO::FETCH_ASSOC) as $r) { if ($t === 'users') $r['password_hash'] = $hash;
    $db->prepare("INSERT INTO $t(" . implode(',', array_keys($r)) . ') VALUES(' . implode(',', array_fill(0, count($r), '?')) . ')')->execute(array_values($r)); $n++; }
  echo "$t: $n\n"; }
$db->commit(); unlink($tmp);
echo "Selesai. Salin foto dari assets/uploads/ lama ke htdocs/uploads/.\n";

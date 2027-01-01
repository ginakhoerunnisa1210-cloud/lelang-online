# Uji end-to-end: php -S + MySQL KOSONG berisi schema.sql.  python3 tools/test.py http://127.0.0.1:8088
import sys, json, uuid, time, base64, os, secrets, urllib.request as U, http.cookiejar as J
from concurrent.futures import ThreadPoolExecutor as Pool
BASE = sys.argv[1]; fails = []
def client(admin=False, send_csrf=True):
    o = U.build_opener(U.HTTPCookieProcessor(J.CookieJar()))
    csrf = [""]
    def call(action, **d):
        headers = {"X-App": "1", "Content-Type": "application/json"}
        if send_csrf and csrf[0]: headers["X-CSRF-Token"] = csrf[0]
        r = U.Request(BASE + "/api.php" + ("?area=admin" if admin else ""), json.dumps({"action": action, "data": d}).encode(), headers)
        response = json.load(o.open(r))
        if action == "LOGIN" and response.get("status") == "SUCCESS":
            csrf[0] = response["data"].get("csrf", "")
        return response
    return call
def ok(name, cond):
    print(("PASS " if cond else "FAIL ") + name); cond or fails.append(name)
S = lambda r: r["status"] == "SUCCESS"
A, B, C, D = client(True), client(), client(), client()

TEST_ADMIN_OLD_PASSWORD = os.environ.get("AUCTION_TEST_ADMIN_PASSWORD")
if not TEST_ADMIN_OLD_PASSWORD:
    print("FAIL: AUCTION_TEST_ADMIN_PASSWORD wajib diisi agar cocok dengan ADMIN_PASSWORD server.")
    sys.exit(2)
TEST_ADMIN_NEW_PASSWORD = os.environ.get("AUCTION_TEST_ADMIN_NEW_PASSWORD") or (secrets.token_urlsafe(18) + "Aa1!")
TEST_USER_PASSWORD = os.environ.get("AUCTION_TEST_USER_PASSWORD") or (secrets.token_urlsafe(18) + "Aa1!")
TEST_USER_NEW_PASSWORD = os.environ.get("AUCTION_TEST_USER_NEW_PASSWORD") or (secrets.token_urlsafe(18) + "Aa1!")

pw = TEST_USER_PASSWORD

ok("login admin", S(A("LOGIN", username="admin", password=TEST_ADMIN_OLD_PASSWORD)))
ok("ganti password admin", S(A("CHANGE_ADMIN_PASSWORD", current_password=TEST_ADMIN_OLD_PASSWORD, new_password=TEST_ADMIN_NEW_PASSWORD)))
ok("login admin password baru", S(A("LOGIN", username="admin", password=TEST_ADMIN_NEW_PASSWORD)))
ok("password lemah ditolak", not S(B("REGISTER", username="budi", password="lemah", balance="1")))
big = "9" * 40
ok("registrasi, saldo bebas", S(B("REGISTER", username="budi", password=pw, balance="1000000")) and S(C("REGISTER", username="sari", password=pw, balance=big)))
ok("registrasi peserta ketiga", S(D("REGISTER", username="dina", password=pw, balance="100000")))
ok("login peserta ketiga", S(D("LOGIN", username="dina", password=pw)))
ok("username ganda ditolak", not S(C("REGISTER", username="BUDI", password=pw, balance="5")))
b = B("LOGIN", username="budi", password=pw); c = C("LOGIN", username="sari", password=pw); ok("login peserta", S(b) and S(c))
ok("password lama salah ditolak", not S(B("CHANGE_PASSWORD", current_password="Salah123!", new_password=TEST_USER_NEW_PASSWORD)))
ok("ganti password peserta", S(B("CHANGE_PASSWORD", current_password=pw, new_password=TEST_USER_NEW_PASSWORD)))
ok("login password baru", S(B("LOGIN", username="budi", password=TEST_USER_NEW_PASSWORD)))
no_csrf = client(False, False)
no_csrf("LOGIN", username="budi", password=TEST_USER_NEW_PASSWORD)
ok("proteksi CSRF", not S(no_csrf("TOP_UP", amount="1", idempotency_key=str(uuid.uuid4()))))
ok("peserta bukan admin", not S(B("CREATE_ROOM", name="x")))
rid = A("CREATE_ROOM", name="Uji")["data"]["room_id"]
png = "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=="
ok("tambah barang + foto", S(A("ADD_ITEM", room_id=rid, name="Jam", start_price=1000, bid_step=500, duration_sec=30, photo_b64=png)) and S(A("GET_PHOTO", room_id=rid)))
ok("peserta belum bergabung tidak boleh foto", not S(D("GET_PHOTO", room_id=rid)))
ok("mulai tanpa peserta ditolak", not S(A("START_AUCTION", room_id=rid)))
sh = A("SHARE_ROOM", room_id=rid, op="create")["data"]; ok("tautan undangan", B("RESOLVE_SHARE", token=sh["token"])["data"]["id"] == rid)
ok("join", S(B("JOIN_ROOM", room_id=rid)) and S(C("JOIN_ROOM", room_id=rid)))
up = lambda: B("TOP_UP", amount="5", idempotency_key=str(uuid.uuid4()))
ok("top-up terkunci di room", not S(up()))
ok("bid sebelum mulai ditolak", not S(B("PLACE_BID", room_id=rid, amount="1500")))
ok("mulai", S(A("START_AUCTION", room_id=rid)))
ok("bid sama dengan harga awal ditolak", not S(B("PLACE_BID", room_id=rid, amount="1000")))
ok("bid salah kelipatan ditolak", not S(B("PLACE_BID", room_id=rid, amount="1700")))
r = B("PLACE_BID", room_id=rid, amount="1500"); ok("bid + hold", r["data"]["held"] == "1500")
r = B("PLACE_BID", room_id=rid, amount="2500"); ok("naikkan sendiri: hanya selisih", r["data"]["held"] == "2500")
with Pool(8) as p: res = list(p.map(lambda i: (B if i % 2 else C)("PLACE_BID", room_id=rid, amount="5000"), range(8)))
ok("bid bersamaan: tepat satu diterima", sum(map(S, res)) == 1)
held = [x("GET_BALANCE")["data"]["held"] for x in (B, C)]; ok("hanya pemimpin ditahan", sorted(held) == ["0", "5000"])
ok("keluar saat berlangsung ditolak", not S(B("LEAVE_ROOM", room_id=rid)))
ok("chat", S(B("SEND_MESSAGE", room_id=rid, message="halo")))
ev = C("POLL", since=c["data"]["cursor"])["data"]["events"]; ok("polling menerima bid & chat", {"NEW_BID", "NEW_MESSAGE"} <= {e["event"] for e in ev})
ok("saldo orang lain tidak bocor", all("available" not in p for p in B("GET_ROOM_STATE", room_id=rid)["data"]["participants"]))
print("menunggu timer 30 detik..."); time.sleep(31)
ok("bid setelah waktu habis ditolak", not S(B("PLACE_BID", room_id=rid, amount="9000")))
st = B("GET_ROOM_STATE", room_id=rid)["data"]; ok("timer menentukan pemenang", st["room"]["status"] == "FINISHED" and st["result"]["final_price"] == "5000")
win = B if st["result"]["winner"] == "budi" else C; lose = C if win is B else B
ok("pemenang dipotong, hold nol", win("GET_BALANCE")["data"]["held"] == "0" and any(t["kind"] == "CHARGE" for t in win("GET_BALANCE_HISTORY")["data"]["transactions"]))
ok("saldo besar presisi", C("GET_BALANCE")["data"]["balance"] == (big if win is B else str(int(big) - 5000)))
ok("akhiri dua kali ditolak", not S(A("END_AUCTION", room_id=rid)))
ok("keluar lalu top-up", S(B("LEAVE_ROOM", room_id=rid)) and S(up()))
k = str(uuid.uuid4()); x = B("TOP_UP", amount="7", idempotency_key=k); y = B("TOP_UP", amount="7", idempotency_key=k); ok("top-up idempoten", x["data"]["balance"] == y["data"]["balance"])
r2 = A("CREATE_ROOM", name="Batal")["data"]["room_id"]; A("ADD_ITEM", room_id=r2, name="Tas", start_price=0, bid_step=1, duration_sec=60)
B("JOIN_ROOM", room_id=r2); A("START_AUCTION", room_id=r2); B("PLACE_BID", room_id=r2, amount="3")
ok("batalkan melepas hold", S(A("CANCEL_AUCTION", room_id=r2)) and B("GET_BALANCE")["data"]["held"] == "0")
ok("dashboard & riwayat", A("GET_DASHBOARD")["data"]["finished"] == 2 and len(B("GET_AUCTION_HISTORY")["data"]["auctions"]) == 2)
r3 = A("CREATE_ROOM", name="Hapus")["data"]["room_id"]; ok("hapus room", S(A("DELETE_ROOM", room_id=r3)))
print("GAGAL:" if fails else "SEMUA LULUS", fails or ""); sys.exit(bool(fails))

# Auction Room (PHP + MySQL)
Migrasi dari versi Python. Perlu PHP 8.1+ dengan pdo_mysql, bcmath, mbstring; MySQL/MariaDB InnoDB.

## Lokal
1. Buat database `auction`, impor `database/schema.sql`.
2. `ADMIN_PASSWORD='<password-admin-test>' DB_USER='<db-user>' DB_PASS='<db-password>' php -S 127.0.0.1:8088 -t htdocs`
3. Peserta: `/` · Admin: `/admin/` (username `admin`).

## InfinityFree
1. Panel: buat MySQL Database, lalu impor `database/schema.sql` lewat phpMyAdmin.
2. Salin `htdocs/config.example.php` menjadi `htdocs/config.php`, lalu isi (host, nama, user, password, admin_password) menggunakan kredensial MySQL InfinityFree. Jangan memakai kredensial lokal.
3. Unggah **isi** folder `htdocs` ke `htdocs` hosting (harus di root domain), termasuk `.htaccess`. Pastikan `uploads/` bisa ditulis.
4. Aktifkan SSL, login di `/admin/`, lalu kosongkan `admin_password`.
Jangan unggah `database/`, `tools/`, dokumentasi internal, atau file `.db`.
Lihat `DEPLOYMENT.md` untuk daftar publik/internal dan checklist pasca-hosting.

## Memindahkan data lama (opsional, dijalankan di komputer lokal)
Pada database lokal yang baru berisi schema: `AUCTION_TEMP_PASSWORD='<password-sementara>' php tools/import_sqlite.php /path/auction.db` (perlu pdo_sqlite).
Salin foto ke `htdocs/uploads/`, ekspor database, impor ke hosting (skema + data). Password lama (scrypt) tidak bisa dipindahkan:
semua peserta memakai password sementara dan dapat mengganti password dari menu Akun setelah login.

## Uji
`AUCTION_TEST_ADMIN_PASSWORD='<password-bootstrap-admin>' python3 tools/test.py http://127.0.0.1:8088` pada database kosong.

## Perbedaan dari versi lama
- Real-time memakai polling (2,5 detik saat lelang, 8 detik saat menunggu). Kuota 50.000 hit/hari: sekitar 34 jam-tab pada 2,5 detik.
- Tanpa cron: lelang yang habis waktunya ditutup pada request berikutnya; bid terlambat tetap ditolak.
- Saldo tanpa batas yang ditambahkan (maks. 1000 digit, seperti versi lama).
- Status offline muncul setelah sekitar 25 detik.

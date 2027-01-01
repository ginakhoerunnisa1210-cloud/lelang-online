# Deployment InfinityFree - Auction Room

Dokumen ini untuk operator deployment. Jangan unggah file ini ke public webroot.

## File publik wajib

Unggah **isi** folder `htdocs/` ke webroot domain (biasanya `htdocs/` hosting), bukan folder `htdocs/` itu sendiri sebagai satu direktori:

- `api.php`
- `bridge.js`
- `config.php`
- `index.html`
- `script.js`
- `style.css`
- `mobile.css`
- `admin/index.html`
- `admin/script.js`
- `admin/style.css`
- `src/core.php`
- `src/auction.php`
- `src/actions.php`
- `src/.htaccess`
- `uploads/.htaccess`
- `.htaccess`

Pastikan `uploads/` ada dan writable. Foto runtime dapat disimpan di sana.

## File yang tidak boleh diunggah ke public webroot

- `database/`
- `tools/`
- `DEPLOYMENT.md`
- `README.md`
- seluruh file `*.db`, `*.sqlite`, dan `*.sqlite3`
- `__pycache__/`
- hasil export database
- backup konfigurasi atau file yang berisi password

Folder `database/` dan `tools/` tidak diperlukan saat aplikasi sudah berjalan. Simpan di luar webroot atau pada komputer operator.

## Konfigurasi

Isi `config.php` dengan nilai panel MySQL InfinityFree:

```php
'db_host' => 'HOST_MYSQL_HOSTING',
'db_name' => 'NAMA_DATABASE_HOSTING',
'db_user' => 'USER_DATABASE_HOSTING',
'db_pass' => '<PASSWORD_DATABASE_HOSTING>',
'admin_password' => '<PASSWORD_BOOTSTRAP_ADMIN_MINIMAL_12_KARAKTER>',
```

Pada checkout baru, salin `config.example.php` menjadi `config.php` dan isi nilai
tersebut. Jangan meng-commit `config.php`.

Aturan:

- Jangan memakai `root`, `localhost`, atau kredensial database lokal pada hosting.
- Jangan commit atau mengirim konfigurasi berisi kredensial.
- `admin_password` hanya dipakai untuk bootstrap akun Admin.
- Setelah Admin berhasil masuk dan password diganti, kosongkan `admin_password` menjadi `''`.
- Jangan mengubah nama tabel atau endpoint API.

## Persyaratan hosting

Sebelum upload, pastikan:

- PHP 8.1 atau lebih baru.
- Ekstensi `pdo_mysql` aktif.
- Ekstensi `bcmath` aktif.
- Ekstensi `mbstring` aktif.
- MySQL/MariaDB InnoDB tersedia.
- HTTPS/SSL aktif.
- Apache `.htaccess` didukung atau konfigurasi server setara tersedia.
- Folder `uploads/` writable.

InfinityFree tidak boleh diasumsikan otomatis memenuhi versi/ekstensi ini. Verifikasi melalui panel hosting atau `phpinfo()` sementara yang kemudian dihapus.

## Instalasi database

1. Buat database MySQL baru melalui panel hosting.
2. Catat host, nama database, user, dan password.
3. Buka phpMyAdmin untuk database tersebut.
4. Pilih tab **Import**.
5. Impor `database/schema.sql`.
6. Pastikan semua tabel dibuat menggunakan InnoDB dan tidak ada error.
7. Jangan gunakan database pengujian lokal atau database project lama.
8. Jangan menghapus tabel `app_lock`; baris `(1)` harus ada.

Database hosting harus terpisah dari database pengujian lokal.

Untuk database hosting yang sudah berjalan dari versi sebelumnya, jangan mengimpor ulang
`schema.sql`. Jalankan hanya bagian perubahan aman pada `database/migration_audit.sql`,
yang sekarang menambahkan `users.force_password_change` dan tabel `admin_requests`.
Tabel `admin_requests` tidak mengubah atau mereset akun Admin maupun peserta yang sudah ada.

## Membuat Admin

1. Isi `admin_password` pada `config.php` dengan password bootstrap minimal 12 karakter.
2. Upload aplikasi dan konfigurasi.
3. Buka `https://domain/admin/`.
4. Login dengan username `admin` dan password bootstrap.
5. Gunakan fitur **Ganti Password** dan buat password final yang kuat.
6. Logout dan login kembali dengan password final.
7. Kosongkan `admin_password` pada `config.php` menjadi `''`.
8. Upload ulang hanya konfigurasi yang sudah dikosongkan.

Jika tabel Admin sudah berisi akun, password bootstrap tidak akan menggantinya.

## HTTPS

1. Aktifkan SSL melalui panel InfinityFree.
2. Tunggu sertifikat aktif.
3. Uji `https://domain/` dan `https://domain/admin/`.
4. Pastikan tidak ada redirect loop.
5. Pastikan session dan cookie tetap aktif setelah login.
6. Jika hosting menyediakan force HTTPS, aktifkan setelah aplikasi lulus pengujian HTTP/HTTPS dasar.

Cookie aplikasi menggunakan `httponly`, `SameSite=Lax`, dan `secure` otomatis saat request HTTPS.

## Proteksi file

`.htaccess` root memblokir akses langsung `config.php`, menonaktifkan directory listing, dan meneruskan URL `/room/...` ke `index.html`.

`src/.htaccess` memblokir seluruh akses public ke file PHP internal.

`uploads/.htaccess` memblokir akses direct listing/download; foto tetap dibaca oleh backend melalui `GET_PHOTO`.

Setelah upload, uji secara manual:

- `/config.php` harus ditolak.
- `/src/core.php` harus ditolak.
- `/uploads/` harus ditolak atau tidak menampilkan daftar file.
- `/room/<token>` harus membuka aplikasi.
- `/api.php` tidak boleh menampilkan kredensial atau source.

Jika hosting tidak menerapkan `.htaccess`, jangan deploy sampai konfigurasi server setara diterapkan.

## Checklist pasca-hosting

- [ ] PHP 8.1+.
- [ ] `pdo_mysql`, `bcmath`, dan `mbstring` aktif.
- [ ] Database terpisah berhasil dibuat.
- [ ] `schema.sql` berhasil diimpor.
- [ ] Kredensial hosting sudah diisi dan kredensial lokal tidak digunakan.
- [ ] `config.php` tidak dapat diakses publik.
- [ ] `src/` tidak dapat diakses publik.
- [ ] `uploads/` tidak menampilkan daftar file.
- [ ] HTTPS aktif dan tidak terjadi redirect loop.
- [ ] Login Admin berhasil.
- [ ] Password Admin diganti dan bootstrap dikosongkan.
- [ ] Registrasi peserta berhasil.
- [ ] Login peserta berhasil.
- [ ] Top-up, join/leave, chat, bid, timer, hasil, dan riwayat berhasil diuji.
- [ ] Bidding dari dua browser/akun benar-benar diuji.
- [ ] Akses foto oleh peserta room lain ditolak.
- [ ] Request mutasi tanpa CSRF ditolak.
- [ ] Tidak ada password, database host, database user, atau secret yang terlihat di halaman.
- [ ] Admin dan peserta dapat login kembali setelah browser ditutup dan dibuka.
- [ ] Tidak ada error PHP yang ditampilkan kepada pengguna.

## Status

Paket struktur dan konfigurasi deployment telah disiapkan. Belum ada deployment otomatis atau pengujian InfinityFree yang dilakukan; hasil hosting hanya dapat dinyatakan setelah checklist di atas dijalankan pada akun hosting aktual.

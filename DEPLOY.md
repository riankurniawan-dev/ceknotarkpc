# Panduan Deploy RK PhoneCare Service Status (Apache2 + MySQL + Cloudflare Tunnel)

Panduan ini disusun untuk men-deploy aplikasi **RK PhoneCare Service Status** ke server yang sudah memiliki **Apache2**, **PHP**, **MySQL/MariaDB**, dan **Cloudflare Tunnel (`cloudflared`)** yang sudah berjalan.

---

## 1. Prasyarat Server

Pastikan komponen berikut sudah aktif di server Anda:

- **PHP 8.1+** (direkomendasikan 8.2 / 8.3) dengan ekstensi:
  - `pdo_mysql`
  - `mbstring`
  - `iconv` (dibutuhkan untuk generator PDF A4 native)
  - `session`
- **Apache2** dengan modul `mod_rewrite` (wajib agar URL `/status`, `/admin`, `/kasir` berjalan bersih).
- **MySQL 8.0+ / MariaDB 10.4+**.
- **Cloudflare Tunnel (`cloudflared`)** yang sudah terpasang dan terhubung ke akun Cloudflare Anda.

Cek cepat di server Linux (Ubuntu/Debian):

```bash
php -v
php -m | grep -E "pdo_mysql|mbstring|iconv"
sudo a2enmod rewrite headers
sudo systemctl restart apache2
```

---

## 2. Upload File Project ke Server

Salin seluruh isi folder `ceknota` ke direktori web server Anda, misalnya `/var/www/ceknota`:

```bash
sudo mkdir -p /var/www/ceknota
# Upload file via scp / rsync / git ke /var/www/ceknota
```

Atur kepemilikan dan permission file agar aman dan bisa dibaca Apache2 (`www-data` di Ubuntu/Debian):

```bash
sudo chown -R www-data:www-data /var/www/ceknota
sudo find /var/www/ceknota -type d -exec chmod 755 {} \;
sudo find /var/www/ceknota -type f -exec chmod 644 {} \;
```

> **Catatan:** File `.htaccess` di root project sudah memblokir akses HTTP langsung ke file `.sql`, `.log`, `.ini`, dan `.md` (termasuk `DEPLOY.md` dan `database/schema.sql`).

---

## 3. Setup Database MySQL

1. Masuk ke MySQL:

   ```bash
   sudo mysql
   ```

2. Import skema dan data awal dari `database/schema.sql`:

   ```sql
   SOURCE /var/www/ceknota/database/schema.sql;
   ```

3. **Wajib untuk produksi:** Buat user MySQL khusus untuk aplikasi (jangan gunakan `root` tanpa password di server produksi):

   ```sql
   CREATE USER 'rkpc_user'@'127.0.0.1' IDENTIFIED BY 'GANTI_PASSWORD_KUAT_DISINI';
   GRANT SELECT, INSERT, UPDATE, DELETE ON rk_phonecare.* TO 'rkpc_user'@'127.0.0.1';
   FLUSH PRIVILEGES;
   EXIT;
   ```

---

## 4. Konfigurasi Database (`config/database.php`)

Aplikasi membaca kredensial database dari environment variable Apache (`RK_DB_*`) atau nilai default di `config/database.php`:

- `RK_DB_HOST` (default: `127.0.0.1`)
- `RK_DB_PORT` (default: `3306`)
- `RK_DB_NAME` (default: `rk_phonecare`)
- `RK_DB_USER` (default: `root`)
- `RK_DB_PASS` (default: kosong)

Anda punya **2 pilihan** (pilih salah satu):

- **Opsi A (Direkomendasikan):** Set via `SetEnv` langsung di file VirtualHost Apache2 (lihat Langkah 5), sehingga kode `config/database.php` tidak perlu diubah saat update.
- **Opsi B:** Edit langsung `config/database.php` pada baris `DB_USER` dan `DB_PASS`.

---

## 5. Konfigurasi VirtualHost Apache2

Buat konfigurasi VirtualHost baru untuk RK PhoneCare (misalnya untuk subdomain `status.domainanda.com` yang akan diarahkan oleh Cloudflare Tunnel).

Buat file `/etc/apache2/sites-available/rk-phonecare.conf`:

```apache
<VirtualHost *:80>
    ServerName status.domainanda.com

    DocumentRoot /var/www/ceknota

    <Directory /var/www/ceknota>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    # Kredensial Database Produksi
    SetEnv RK_DB_HOST 127.0.0.1
    SetEnv RK_DB_PORT 3306
    SetEnv RK_DB_NAME rk_phonecare
    SetEnv RK_DB_USER rkpc_user
    SetEnv RK_DB_PASS GANTI_PASSWORD_KUAT_DISINI

    # Header keamanan tambahan (jika mod_headers aktif)
    <IfModule mod_headers.c>
        Header always set X-Content-Type-Options "nosniff"
        Header always set X-Frame-Options "SAMEORIGIN"
        Header always set Referrer-Policy "strict-origin-when-cross-origin"
    </IfModule>

    ErrorLog ${APACHE_LOG_DIR}/rk-phonecare-error.log
    CustomLog ${APACHE_LOG_DIR}/rk-phonecare-access.log combined
</VirtualHost>
```

Aktifkan site dan uji konfigurasi Apache2:

```bash
sudo a2ensite rk-phonecare.conf
sudo apache2ctl configtest
sudo systemctl reload apache2
```

> **Jika Anda memakai subfolder di web yang sudah ada** (misal `webutama.com/ceknota`), letakkan folder di `/var/www/html/ceknota` (atau tambahkan `Alias /ceknota /var/www/ceknota` di VirtualHost yang sudah ada dengan `AllowOverride All`). Aplikasi sudah otomatis mendeteksi base path baik di root subdomain maupun di subfolder `/ceknota`.

---

## 6. Integrasi ke Cloudflare Tunnel Existing

Karena Cloudflare Tunnel sudah terpasang di server Anda, Anda cukup menambahkan **ingress rule** baru di file konfigurasi tunnel existing Anda (umumnya `/etc/cloudflared/config.yml` atau lokasi file `config.yml` / `config.xml` tunnel Anda).

### A. Tambahkan Rule Ingress di Config Tunnel

Buka file konfigurasi Cloudflare Tunnel Anda, lalu tambahkan blok `hostname: status.domainanda.com` **di atas** baris catch-all `- service: http_status:404`:

```yaml
tunnel: <UUID-TUNNEL-EXISTING-ANDA>
credentials-file: /etc/cloudflared/<UUID-TUNNEL-EXISTING-ANDA>.json

ingress:
  # --- Web existing Anda yang sudah ada sebelumnya ---
  - hostname: webutama.domainanda.com
    service: http://127.0.0.1:80

  # --- TAMBAHKAN ENTRY INI UNTUK RK PHONECARE ---
  - hostname: status.domainanda.com
    service: http://127.0.0.1:80
    originRequest:
      httpHostHeader: status.domainanda.com

  # Catch-all wajib berada paling bawah
  - service: http_status:404
```

> **Penting:**
> - Pastikan `httpHostHeader: status.domainanda.com` sesuai dengan `ServerName` di VirtualHost Apache2 agar Apache2 mengarah ke `/var/www/ceknota`, bukan ke web lain di port 80.
> - Jika Apache2 VirtualHost Anda dipasang di port lain (misal `:8080`), ubah `service: http://127.0.0.1:8080`.
> - Jika Anda memakai file config berformat lain (`config.xml` / panel Zero Trust Dashboard), intinya sama: arahkan Public Hostname `status.domainanda.com` ke `http://127.0.0.1:80` dengan HTTP Host Header `status.domainanda.com`.

### B. Tambahkan DNS Route di Cloudflare

Jalankan perintah berikut (ganti `<NAMA-TUNNEL>` dengan nama/UUID tunnel existing Anda):

```bash
cloudflared tunnel route dns <NAMA-TUNNEL> status.domainanda.com
```

*(Atau buat CNAME record manual di Dashboard Cloudflare: Type `CNAME`, Name `status`, Target `<UUID-TUNNEL>.cfargotunnel.com`, Proxy `Proxied` / awan oranye).*

### C. Validasi & Restart Cloudflare Tunnel

```bash
sudo cloudflared tunnel ingress validate
sudo systemctl restart cloudflared
sudo systemctl status cloudflared
```

---

## 7. Checklist Verifikasi & Keamanan Pasca-Deploy

Setelah tunnel aktif, buka browser dan cek semua endpoint berikut:

1. **Portal Pelanggan:**
   - `https://status.domainanda.com/` dan `https://status.domainanda.com/status`
   - Uji cek nota contoh: `RKPC-SM1001` (pastikan tampil status, estimasi biaya, DP `Rp 150.000`, sisa `Rp 300.000`, timeline, dan tombol WhatsApp).
2. **Portal Admin:**
   - `https://status.domainanda.com/admin/login.php`
   - Login default: `admin` / `admin123`.
   - **Segera ubah password admin** melalui menu **Pengaturan → Keamanan Akun Admin**.
   - Sesuaikan **Nama Toko**, **Nomor WhatsApp**, **Alamat**, dan **Jam Operasional** di menu **Pengaturan**.
   - Uji menu **Laporan → Cetak A4 / Export PDF / Export Excel**.
3. **Portal Kasir:**
   - `https://status.domainanda.com/kasir/login.php`
   - Login default: `kasir` / `kasir123`.
   - **Segera ubah password kasir** di tabel `users` (gunakan `password_hash()` PHP) jika dipakai di lingkungan produksi.
4. **Cek Proteksi File Sensitif:**
   - Buka `https://status.domainanda.com/database/schema.sql` dan `https://status.domainanda.com/DEPLOY.md` → harus mengembalikan **403 Forbidden**.
5. **Cek HTTPS Session Cookie:**
   - Aplikasi sudah membaca header `X-Forwarded-Proto: https` dari Cloudflare Tunnel di `includes/auth.php`, sehingga cookie session `rkpc_session` otomatis berflag `Secure` dan `HttpOnly` saat diakses melalui HTTPS Cloudflare.

---

## 8. Troubleshooting Cepat

- **URL `/status` atau `/admin` error 404:**
  Pastikan `mod_rewrite` aktif (`sudo a2enmod rewrite`) dan `AllowOverride All` sudah terpasang di `<Directory /var/www/ceknota>`.
- **Muncul pesan *"Sistem sedang dalam pemeliharaan"* (HTTP 503):**
  Cek error log Apache (`/var/log/apache2/rk-phonecare-error.log`) untuk melihat detail koneksi PDO MySQL (`RK_DB_HOST`, `RK_DB_USER`, `RK_DB_PASS`, `RK_DB_NAME`).
- **Cloudflare Tunnel mengarah ke web lain di server yang sama:**
  Pastikan `originRequest.httpHostHeader` di config tunnel sama persis dengan `ServerName` pada VirtualHost `rk-phonecare.conf`, dan pastikan `rk-phonecare.conf` sudah diaktifkan (`a2ensite`).
- **Halaman Admin atau Kasir terus kembali ke Login setelah submit:**
  Pastikan folder `session.save_path` PHP dapat ditulis oleh `www-data` dan jam sistem server sinkron.

---

## 9. Cara Update Aplikasi di Server yang Sudah Berjalan (Tanpa Hapus Data)

Jika server Anda **sudah ter-deploy sebelumnya** dan sudah memiliki data pelanggan/nota:

1. **Backup database terlebih dahulu (wajib):**

   ```bash
   mysqldump -u root -p rk_phonecare > ~/backup_rk_phonecare_$(date +%F).sql
   ```

2. **Upload file aplikasi terbaru ke server** (menimpa file PHP/CSS/JS/.htaccess, namun **jangan jalankan `schema.sql`** karena `schema.sql` berisi `DROP TABLE`!):
   - Jika memakai `rsync` dari laptop/PC ke server Linux (dan jika Anda mengedit `config/database.php` secara manual di server, kecualikan `config/database.php`):

     ```bash
     rsync -avz --exclude 'config/database.php' ./ceknota/ user@ip-server:/var/www/ceknota/
     ```

   - Jika kredensial database sudah dipasang via `SetEnv RK_DB_*` di VirtualHost Apache2, semua file boleh langsung ditimpa termasuk `config/database.php`.

3. **Jalankan migrasi database aman (`database/migrate_update.sql`):**
   Script ini menambahkan kolom/role yang diperlukan (`payment_method`, `paid_amount`, role `kasir`, dan akun default `kasir`), tabel inventori, serta kolom seri HP dan harga jual bila belum ada, tanpa menghapus nota atau data lama:

   ```bash
   sudo mysql < /var/www/ceknota/database/migrate_update.sql
   ```

4. **Pastikan permission tetap rapi:**

   ```bash
   sudo chown -R www-data:www-data /var/www/ceknota
   sudo systemctl reload apache2
   ```

5. **Hard-refresh browser (`Ctrl + Shift + R`)** saat membuka Admin/Kasir agar browser memuat versi terbaru `assets/css/admin.css`, `assets/css/style.css`, `assets/js/app.js`, dan `assets/js/device-catalog.js` (tidak pakai cache lama).

6. Setelah migrasi, buka menu **Admin → Inventori Stok** untuk menambahkan barang, harga jual, dan seri HP yang cocok. Cari dengan kata kunci seperti **Oppo A3s**, **TG**, atau **USB-C**. Jenis **Aksesori** cocok untuk tempered glass atau kabel; jenis **Komponen** untuk konektor micro, tombol 2 pin, dan sparepart teknis lainnya. Perubahan jumlah stok dicatat sebagai transaksi Masuk/Keluar dan stok tidak dapat dikurangi melebihi jumlah tersedia. Halaman ini untuk pencarian katalog; penjualan tidak otomatis mengurangi stok.


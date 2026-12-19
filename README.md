# Virtual MikroTik Lab (AIJ SMKN 1 Kemlagi)

Aplikasi web simulator praktikum **Administrasi Infrastruktur Jaringan (AIJ)** berbasis **CodeIgniter 4**, **MySQL**, dan **Bootstrap 5** dengan antarmuka **Winbox responsif**, **Topologi Jaringan Interaktif**, **Panel Mini PC Client**, **New Terminal (CLI)**, **Tools -> Ping**, serta **Dashboard Guru & Auto-Check Penilaian Otomatis**.

---

## Fitur Utama

- **Autentikasi & Role-Based Access**: Session authentication dengan filter route khusus `admin` (Guru) dan `siswa`. Setiap request memvalidasi status aktif akun (`status_aktif`) dan menyegarkan `role`/`class_id` langsung dari database, dilengkapi pembatasan percobaan login (anti brute-force). Register publik nonaktif secara default dan dapat diatur ON/OFF lewat menu Pengaturan Admin.
- **Manajemen Kelas & Akun Siswa**: Halaman `/admin/classes` (CRUD kelas beserta statistik siswa & jobsheet aktif) dan `/admin/students` (filter kelas, pencarian Nama/NIS/Username, tambah/edit manual, reset password satu klik ke NIS, nonaktifkan/aktifkan akun tanpa menghapus riwayat nilai, serta **Import Akun Massal CSV** + download template).
- **Topology Designer & Penugasan per Kelas**: Guru dapat merancang topologi jaringan (drag-and-drop node Cloud/NAT, Router, Switch, PC Client, Access Point & kabel awal) dengan mode `terhubung` / `rakit_sendiri`, mengatur rubrik Auto-Grading, serta menugaskan jobsheet ke kelas tertentu lengkap dengan **deadline** (enforced di sisi server).
- **Workspace Winbox Responsif**: Multi-window/tab panel untuk `Interfaces`, `IP -> Addresses`, `IP -> Pool`, `IP -> DHCP Server` (DHCP, Setup Wizard, Networks, Leases), `IP -> Routes`, `IP -> Firewall` (NAT & Filter Rules), `Queues` (Simple Queues), `System -> Identity`, `New Terminal (CLI)`, dan `Tools -> Ping`.
- **Topologi Jaringan Interaktif**: `[Cloud/NAT ISP] <-> [Router MikroTik] <-> [PC Client / Switch / AP]` tersinkronisasi dari `topologi_template_json` guru, dengan warna status kabel otomatis (abu-abu/kuning/hijau), zoom/pan responsif mobile, dan **Mini PC Client** (`DHCP Client` / `Static IP`, CMD `ipconfig` & `ping`).
- **REST / AJAX JSON API**: `GET /api/router/load/{lab_id}` & `POST /api/router/save/{lab_id}` dengan validasi MikroTik di backend & frontend serta proteksi akses pemilik config / penugasan kelas / admin.
- **Dashboard Guru & Pengaturan Branding**: Monitoring nilai per kelas, **Auto-Check Penilaian Otomatis** (rubrik 100 poin), **Read-Only Winbox View**, form catatan guru, **Export Rekap Nilai CSV/Excel**, serta **Pengaturan Sekolah & Ikon** (`/guru/settings`) untuk kustomisasi nama sekolah, ikon bawaan, atau upload logo (dengan validasi MIME & `is_image`).
- **Keamanan Production**: CSRF protection global (form `csrf_field()` & AJAX header `X-CSRF-TOKEN`), Query Builder / prepared statement pada seluruh query, sanitasi output `esc()` anti-XSS, dan `secureheaders` filter.

---

## Akun Demo (Hasil Seeder)

| Role | Username | Password | Keterangan |
| :--- | :--- | :--- | :--- |
| **Admin / Guru** | `guru` | `password123` | Kelola Jobsheet, Monitoring & Penilaian |
| **Siswa** | `siswa1` | `password123` | Kelas `XI TJKT 1` |

> **Penting:** Segera ganti password akun demo setelah deploy ke production.

---

## Persyaratan Server

- **PHP 8.1+** (disarankan PHP 8.2 / 8.3)
- Ekstensi PHP wajib: `intl`, `mbstring`, `mysqli`, `json`, `curl`, `xml`, `zip`, `openssl`
- **MySQL 5.7+ / 8.0+** atau **MariaDB 10.4+**
- **Composer 2.x**
- Web server **Apache 2.4 (`mod_rewrite` aktif)** atau **Nginx + PHP-FPM**

---

## Instalasi Lokal (Development / XAMPP)

```bash
# 1. Masuk ke folder project
cd "virtual mikrotik"

# 2. Install dependency PHP
composer install

# 3. Buat database MySQL `virtual_mikrotik_lab` dan jalankan migrasi + seeder
php spark db:create virtual_mikrotik_lab
php spark migrate --all
php spark db:seed DatabaseSeeder

# 4. Jalankan server pengembangan lokal
php spark serve --port 8080
```

Buka browser: `http://localhost:8080/login`

## Menjalankan Pengujian Otomatis (PHPUnit)

Pastikan database uji `virtual_mikrotik_lab_test` sudah dibuat (terpisah dari database development):

```bash
php spark db:create virtual_mikrotik_lab_test
php vendor/bin/phpunit --no-coverage --testdox
```

---

## Panduan Deployment Production

### Opsi A: Shared Hosting (cPanel)

1. **Upload Source Code**
   - Upload seluruh folder project (misalnya ke `/home/username/virtual_mikrotik/`, **di luar** `public_html` agar file `.env` dan `app/` tidak bisa diakses publik).
   - Arahkan **Document Root** domain/subdomain (via *Domains* / *Subdomains* di cPanel) ke folder `/home/username/virtual_mikrotik/public`.
   - *(Alternatif jika memakai `public_html` utama)*: pindahkan isi folder `public/` ke `public_html/`, lalu sesuaikan path `$pathsConfig` di `public_html/index.php` agar mengarah ke `../virtual_mikrotik/app/Config/Paths.php`.

2. **Buat Database MySQL**
   - Di cPanel buka **MySQL Databases**, buat database baru, buat user database dengan password kuat, lalu hubungkan user ke database dengan *All Privileges*.

3. **Konfigurasi `.env` Production**
   - Salin `.env.production.example` menjadi `.env`, lalu sesuaikan:
     ```ini
     CI_ENVIRONMENT = production
     app.baseURL = 'https://lab.smkn1kemlagi.sch.id/'
     app.forceGlobalSecureRequests = true
     database.default.hostname = localhost
     database.default.database = u123456_virtual_mikrotik
     database.default.username = u123456_dbuser
     database.default.password = PASSWORD_DB_KUAT
     cookie.secure = true
     logger.threshold = 3
     ```
   - Generate encryption key (via Terminal cPanel / SSH):
     ```bash
     php spark key:generate
     ```

4. **Jalankan Migrasi & Seeder**
   > Catatan: di CodeIgniter 4, perintah migrasi dan seeder dijalankan berurutan (`php spark migrate --all` lalu `php spark db:seed DatabaseSeeder`).
   ```bash
   cd ~/virtual_mikrotik
   php spark migrate --all
   php spark db:seed DatabaseSeeder
   ```

5. **Atur Permission Folder `writable/`**
   ```bash
   chmod -R 775 writable/
   ```
   Pastikan folder `writable/cache`, `writable/logs`, `writable/session`, dan `writable/uploads` dapat ditulis oleh PHP.

---

### Opsi B: VPS Debian 12 (Apache / Nginx + PHP 8.2 + MySQL/MariaDB)

#### 1. Install Paket Dasar & PHP 8.2
```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y php8.2 php8.2-cli php8.2-intl php8.2-mbstring php8.2-mysql \
  php8.2-curl php8.2-xml php8.2-zip mariadb-server git unzip composer
```

#### 2. Siapkan Database MySQL / MariaDB
```bash
sudo mysql -e "CREATE DATABASE virtual_mikrotik_lab CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;"
sudo mysql -e "CREATE USER 'vmt_user'@'localhost' IDENTIFIED BY 'GANTI_PASSWORD_KUAT';"
sudo mysql -e "GRANT ALL PRIVILEGES ON virtual_mikrotik_lab.* TO 'vmt_user'@'localhost';"
sudo mysql -e "FLUSH PRIVILEGES;"
```

#### 3. Deploy Aplikasi, Migrasi & Permission `writable/`
```bash
sudo mkdir -p /var/www/virtual-mikrotik
# Upload / git clone source code ke /var/www/virtual-mikrotik
cd /var/www/virtual-mikrotik

# Install dependency production (tanpa dev packages)
composer install --no-dev --optimize-autoloader

# Konfigurasi .env dari template production
cp .env.production.example .env
nano .env
php spark key:generate

# Jalankan migrasi & seeder
php spark migrate --all
php spark db:seed DatabaseSeeder

# Setting kepemilikan & permission folder writable/
sudo chown -R www-data:www-data /var/www/virtual-mikrotik/writable
sudo chmod -R 775 /var/www/virtual-mikrotik/writable
```

#### 4a. Konfigurasi VirtualHost Apache2 (jika memakai Apache)
```bash
sudo apt install -y apache2 libapache2-mod-php8.2
sudo a2enmod rewrite headers
```
Buat file `/etc/apache2/sites-available/virtual-mikrotik.conf`:
```apache
<VirtualHost *:80>
    ServerName lab.smkn1kemlagi.sch.id
    DocumentRoot /var/www/virtual-mikrotik/public

    <Directory /var/www/virtual-mikrotik/public>
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog ${APACHE_LOG_DIR}/vmt-error.log
    CustomLog ${APACHE_LOG_DIR}/vmt-access.log combined
</VirtualHost>
```
Aktifkan site:
```bash
sudo a2ensite virtual-mikrotik.conf
sudo systemctl reload apache2
```

#### 4b. Konfigurasi Server Block Nginx + PHP-FPM (jika memakai Nginx)
```bash
sudo apt install -y nginx php8.2-fpm
```
Buat file `/etc/nginx/sites-available/virtual-mikrotik`:
```nginx
server {
    listen 80;
    server_name lab.smkn1kemlagi.sch.id;
    root /var/www/virtual-mikrotik/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php$is_args$args;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    location ~ /\. {
        deny all;
    }
}
```
Aktifkan site:
```bash
sudo ln -s /etc/nginx/sites-available/virtual-mikrotik /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

#### 5. Aktifkan SSL / HTTPS (Let's Encrypt)
```bash
sudo apt install -y certbot python3-certbot-apache   # atau python3-certbot-nginx
sudo certbot --apache -d lab.smkn1kemlagi.sch.id     # atau --nginx
```

---

## Checklist Keamanan Sebelum Go-Live

- [ ] `CI_ENVIRONMENT = production` aktif di `.env` (`DBDebug` otomatis nonaktif).
- [ ] `app.forceGlobalSecureRequests = true` dan `cookie.secure = true` aktif saat memakai HTTPS.
- [ ] `encryption.key` sudah di-generate ulang dengan `php spark key:generate`.
- [ ] Folder `writable/` memiliki izin `775` milik `www-data` dan tidak bisa diakses langsung dari web.
- [ ] Password akun demo `guru` & `siswa1` sudah diganti.

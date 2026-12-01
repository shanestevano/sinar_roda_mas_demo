# Panduan Deploy Sinar Roda Mas ke Vercel (Database MySQL)

Proyek ini sudah dikonfigurasi agar dapat dijalankan di **Vercel** menggunakan runtime `vercel-php@0.8.0` (PHP 8.4) dan database **MySQL** eksternal.

---

## 1. Berkas Vercel yang Telah Disiapkan

1. [vercel.json](file:///d:/Kuliah/Antig/sinar_roda_mas_demo/vercel.json)
   - Mengatur runtime `vercel-php@0.8.0` untuk `api/index.php` serta routing aset statis (`public/build/*`, CSS/JS, favicon) dan request Laravel.
2. [api/index.php](file:///d:/Kuliah/Antig/sinar_roda_mas_demo/api/index.php)
   - Entry point serverless Vercel yang menyiapkan folder `/tmp` untuk cache/view terkompilasi dan meneruskan request ke `public/index.php`.
3. [bootstrap/app.php](file:///d:/Kuliah/Antig/sinar_roda_mas_demo/bootstrap/app.php)
   - Mengarahkan `storage_path()` ke `/tmp/storage` secara otomatis saat berjalan di Vercel.
4. [.vercelignore](file:///d:/Kuliah/Antig/sinar_roda_mas_demo/.vercelignore)
   - Mengabaikan folder berat (`vendor/`, `node_modules/`, database SQLite lokal) saat upload build ke Vercel.

---

## 2. Langkah 1: Siapkan Database MySQL Eksternal

Vercel tidak memiliki database MySQL bawaan, jadi Anda perlu menyambungkan database MySQL cloud yang bisa diakses publik, misalnya:
- **TiDB Cloud (Starter / Serverless)** — gratis, kompatibel penuh dengan MySQL.
- **Aiven for MySQL** — tersedia paket gratis.
- **MySQL Railway** yang sudah ada (ambil *Public Host*, *Port*, *Database*, *Username*, *Password* dari tab **Connect / Variables** di Railway).

Catat detail koneksi MySQL Anda:
- `DB_HOST`
- `DB_PORT` (biasanya `3306` atau `4000` untuk TiDB)
- `DB_DATABASE`
- `DB_USERNAME`
- `DB_PASSWORD`

---

## 3. Langkah 2: Import Proyek ke Vercel

1. Buka [Vercel Dashboard](https://vercel.com/dashboard) lalu klik **Add New...** $\rightarrow$ **Project**.
2. Pilih repositori GitHub `shanestevano/sinar_roda_mas_demo`.
3. Pada **Framework Preset**, biarkan **Other** (karena sudah diatur lewat `vercel.json`).
4. Buka bagian **Environment Variables** sebelum klik Deploy, lalu tambahkan variabel berikut:

| Key | Value | Keterangan |
| :--- | :--- | :--- |
| `APP_NAME` | `Sinar Roda Mas` | Nama aplikasi |
| `APP_ENV` | `production` | Mode production |
| `APP_DEBUG` | `false` | Nonaktifkan error detail di production |
| `APP_KEY` | `base64:PinlF/eAUiYM4ABUqpFIsOaZRcIMletkIQnNA+sEhgk=` | Kunci enkripsi Laravel |
| `APP_URL` | `https://<domain-vercel-anda>.vercel.app` | Sesuaikan setelah domain Vercel jadi |
| `DB_CONNECTION` | `mysql` | Driver database MySQL |
| `DB_HOST` | `<host-mysql-anda>` | Host MySQL eksternal |
| `DB_PORT` | `3306` | Port MySQL (atau `4000` untuk TiDB) |
| `DB_DATABASE` | `<nama-database>` | Nama database |
| `DB_USERNAME` | `<username-mysql>` | Username database |
| `DB_PASSWORD` | `<password-mysql>` | Password database |
| `MYSQL_ATTR_SSL_CA` | `/etc/ssl/certs/ca-certificates.crt` | *(Opsional)* Tambahkan hanya jika provider MySQL (seperti TiDB Cloud / Aiven) mewajibkan koneksi SSL |
| `SESSION_DRIVER` | `database` | Atau ubah ke `cookie` jika ingin lebih ringan |
| `CACHE_STORE` | `database` | Atau `array` |
| `LOG_CHANNEL` | `stderr` | Agar log error muncul di dashboard Vercel Logs |

5. Klik **Deploy** dan tunggu hingga proses build selesai.

---

## 4. Langkah 3: Jalankan Migrasi & Seeder Database (Sekali Saja)

Berbeda dengan Docker di Railway, Vercel tidak menjalankan `php artisan migrate` otomatis saat deploy. Jika database MySQL Anda masih kosong, jalankan migrasi & seeder dari terminal komputer Anda satu kali ke database MySQL tersebut:

```cmd
cd /d d:\Kuliah\Antig\sinar_roda_mas_demo
php artisan migrate --force --seed
```
*(Pastikan sementara isi `DB_CONNECTION=mysql` dan kredensial MySQL cloud Anda di `.env` lokal sebelum menjalankan perintah di atas, lalu kembalikan lagi jika perlu).*

> [!NOTE]
> Jika Anda menyambungkan ke **MySQL Railway yang sudah terisi tabel dan data**, Anda tidak perlu menjalankan migrasi lagi — tinggal masukkan kredensial `MYSQLHOST`, `MYSQLPORT`, `MYSQLDATABASE`, `MYSQLUSER`, `MYSQLPASSWORD` ke Environment Variables Vercel.

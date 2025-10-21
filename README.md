# EVERYDO.ID TECHNICAL DOCUMENTATION
**Version:** 1.0  
**Last Updated:** October 2025  
**Maintainer:** Ferdy Salsabilla - PT. RFT Digital Solution (EVERYDO Agency)  

## Dashboard Depan
<img width="2856" height="1590" alt="image" src="https://github.com/user-attachments/assets/ed54979d-5a34-4984-8586-f77be317859a" />

## Content Management System 
<img width="2879" height="1594" alt="image" src="https://github.com/user-attachments/assets/92e86bf6-5bf6-4f34-95bf-fb0534306441" />


## 1. OVERVIEW
Everydo adalah digital agency yang berfokus pada pengembangan website, aplikasi, dan branding digital.  
Website ini terdiri dari dua sistem utama:

1. **Public Website (everydo.id)**  
   Menampilkan layanan, portofolio, dan profil perusahaan.  

2. **Everydo CMS**  
   Digunakan untuk pengelolaan blog, artikel SEO, media, dan pengguna.  

## 2. TECH STACK

| Layer | Teknologi | Deskripsi |
|-------|------------|-----------|
| Frontend | HTML5, CSS3, JavaScript (ES6) | Tampilan responsif dan interaktif |
| Backend Framework | Laravel 10 | Framework utama untuk CMS dan routing website |
| Database | MySQL 8 | Penyimpanan data user, artikel, dan media |
| Template Engine | Blade | Digunakan pada seluruh view Laravel |
| API | RESTful (JSON) | Komunikasi antara frontend dan backend |
| Deployment | Apache (XAMPP / cPanel) | Server hosting utama |
| Version Control | Git (GitHub) | Manajemen versi dan kolaborasi tim |
| SEO Tools | Custom Meta Field dan Dynamic Sitemap | Mendukung performa SEO blog |
| Security | CSRF Protection, Validation Middleware | Menjaga keamanan form dan login |

## 3. SYSTEM ARCHITECTURE

Client (Browser)
|
| HTTP Request
v
Laravel Routes
|
| Middleware (Auth, SEO, Localization)
v
Controllers
|
| Business Logic
v
Models (Eloquent ORM)
|
| SQL Queries
v
MySQL Database

CMS dan frontend berada dalam satu proyek Laravel dengan dua namespace utama:  
- `App\Http\Controllers\Frontend`  
- `App\Http\Controllers\Admin`  

## 4. FOLDER STRUCTURE

```bash
everydo/
│
├── app/
│   ├── Console/
│   ├── Exceptions/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Frontend/
│   │   │   └── Admin/
│   │   ├── Middleware/
│   │   └── Requests/
│   ├── Models/
│   └── Providers/
│
├── bootstrap/
├── config/
├── database/
│   ├── migrations/
│   ├── seeders/
│
├── public/
│   ├── assets/
│   │   ├── css/
│   │   ├── js/
│   │   └── images/
│   └── uploads/
│
├── resources/
│   ├── views/
│   │   ├── frontend/
│   │   └── admin/
│   └── lang/
│
├── routes/
│   ├── web.php
│   ├── api.php
│
└── .env
````
## 5. DATABASE SCHEMA

### Tabel Utama
- **users**  
  id, name, email, password, role (admin, editor, author)

- **articles**  
  id, title, slug, content, author_id, status, published_at

- **categories**  
  id, name, slug

- **tags**  
  id, name

- **article_tag**  
  article_id, tag_id

- **media**  
  id, filename, alt_text, path

- **seo_settings**  
  id, meta_title, meta_description, slug

## 6. INSTALLATION GUIDE

### Prasyarat
- PHP 8.1 atau lebih tinggi  
- Composer  
- MySQL 8 atau lebih tinggi  
- Node.js (opsional untuk build aset frontend)  

### Langkah Instalasi
```bash
git clone https://github.com/everydoagency/everydo.git
cd everydo
composer install
cp .env.example .env
php artisan key:generate
````

Edit file `.env` sesuai konfigurasi lokal:

DB_DATABASE=everydo
DB_USERNAME=root
DB_PASSWORD=
```

Kemudian jalankan migrasi dan seeding:

```bash
php artisan migrate --seed
php artisan serve
```

## 7. CMS FEATURES

### Authentication

* Role-based access (Admin, Editor, Author)
* Middleware `auth` membatasi akses panel

### Article Management

* Buat, ubah, dan hapus artikel
* Status artikel (Draft atau Published)
* Slug otomatis dari judul
* Upload thumbnail dan pengisian meta SEO

### Category dan Tag Management

* Dinamis
* Relasi many-to-many antar artikel

### SEO Module

* Custom meta title dan description
* URL slug generator
* Dynamic sitemap.xml

### Media Manager

* Upload gambar dengan auto-resize
* Pengaturan alt text

### User Management

* CRUD user oleh admin
* Reset password dan update profil

## 8. FRONTEND WEBSITE STRUCTURE

### Halaman Utama (/)

Menampilkan hero section dengan teks “Where Creativity Meets Technology”, tombol “Get a Quote”, serta deskripsi singkat layanan Everydo.
Latar belakang menggunakan animasi berbasis CSS dan JavaScript.

### About Page (/about)

Menjelaskan visi, misi, dan filosofi kerja perusahaan.

### Services (/services)

Menampilkan daftar layanan seperti Website Development, UI/UX Design, Branding, dan Digital Marketing.
Setiap halaman memiliki CTA menuju form konsultasi.

### Portfolio (/portfolio)

Menampilkan hasil proyek yang telah dikerjakan beserta detail singkat.

### Blog (/blog)

Menampilkan artikel dari CMS berdasarkan status published dengan URL SEO friendly.

### Contact (/contact)

Berisi form kontak yang terhubung ke `ContactController` dan menyimpan data ke tabel contacts atau mengirim notifikasi email ke admin.

## 9. SECURITY

* CSRF token aktif pada setiap form
* Password hashing menggunakan bcrypt
* Laravel validation rule untuk setiap input
* Middleware `auth` dan `verified`
* HTTPS wajib digunakan pada mode production

## 10. DEPLOYMENT

### Hosting

* Menggunakan cPanel atau VPS
* Domain: [https://everydo.id](https://everydo.id)

### Langkah Deployment

1. Push kode ke GitHub branch utama
2. Pull kode di server
3. Jalankan perintah berikut:

   ```bash
   composer install --no-dev
   php artisan migrate --force
   php artisan optimize
   ```
4. Pastikan permission folder:

   ```bash
   chmod -R 775 storage bootstrap/cache
   ```

## 11. BACKUP AND MAINTENANCE

* Backup database otomatis setiap tiga hari
* Log system disimpan di `storage/logs/laravel.log`
* Cleanup task dijalankan melalui perintah `php artisan schedule:run`
* Media backup dilakukan secara mingguan dengan cronjob

## 12. FUTURE DEVELOPMENT ROADMAP

* API publik untuk artikel (integrasi dengan aplikasi mobile)
* Dashboard analitik lanjutan
* Dukungan multi-bahasa
* Modul rekomendasi konten berbasis AI

## 13. CREDITS

**Developed by:** Ferdy Salsabilla
**Location:** South Tangerang, Indonesia
**Website:** [https://everydo.id](https://everydo.id)

# IdeaVault

Aplikasi manajemen ide **Project, Konten, Produk, dan Riset** berbasis web lengkap dengan **Web Server (Apache + PHP 8.3)** dan **Database Server (MariaDB 11.4)** yang dikemas menggunakan **Docker & Docker Compose**.

## Fitur Utama
- **Dashboard KPI & Progress Bar**: Ringkasan total ide, tahap ide, proses, selesai, persentase penyelesaian, dan prioritas tinggi.
- **3 Mode Tampilan**:
  - **Kartu Grid**: Tampilan kartu modern dengan status, prioritas, kategori, tag, target tanggal, dan sematan favorit.
  - **Papan Kanban**: Drag-and-drop kartu langsung antar kolom (`Ide`, `Proses`, `Selesai`) yang otomatis tersimpan ke MariaDB.
  - **Tabel Ringkas**: Tampilan daftar cepat untuk pemindaian banyak ide sekaligus.
- **Pencarian, Filter & Urutkan**: Cari berdasarkan judul/deskripsi/tag, filter kategori, jenis, status, prioritas, dan urutkan secara instan.
- **Mode Terang & Gelap (Light/Dark Theme)** dengan penyimpanan preferensi di browser.
- **Ekspor Data**: Unduh seluruh ide ke format **JSON** atau **CSV (Excel)**.
- **Monitor Docker Stack**: Indikator live koneksi antara container Web Server (`app`) dan Database Server (`db`).

## Struktur Project
```text
ideavault/
├── Dockerfile           # Image Web Server PHP 8.3 + Apache
├── docker-compose.yml   # Orkestrasi Web Server (app) + Database Server (db)
├── .env.example         # Template variabel lingkungan
├── .dockerignore
├── .gitignore
└── src/
    ├── index.php        # Halaman utama & template UI
    ├── api.php          # REST/JSON API + Export JSON/CSV + Healthcheck
    ├── db.php           # Koneksi PDO MariaDB, migrasi skema & data contoh
    ├── style.css        # Desain responsif Light/Dark theme
    └── app.js           # Interaktivitas UI, Kanban drag-drop, modal & toast
```

## Menjalankan di Docker Desktop (Lokal)
1. Pastikan **Docker Desktop** sudah berjalan.
2. Salin `.env.example` menjadi `.env` (jika belum ada) dan sesuaikan `DOCKERHUB_USER` serta `DB_PASS`:
   ```bash
   cp .env.example .env
   ```
3. Jalankan container Web Server dan Database Server:
   ```bash
   docker compose up -d --build
   ```
4. Buka di browser: **http://localhost:8080**
5. Untuk menghentikan: `docker compose down` (data database tetap aman di volume `dbdata`; gunakan `docker compose down -v` hanya jika ingin menghapus database).

## Upload Image ke Docker Hub
1. Login ke Docker Hub:
   ```bash
   docker login
   ```
2. Build & push image aplikasi:
   ```bash
   docker compose build
   docker compose push app
   ```
   *(Opsional)* Tag juga sebagai `latest`:
   ```bash
   docker tag USERNAME/ideavault:1.0 USERNAME/ideavault:latest
   docker push USERNAME/ideavault:latest
   ```

## Menjalankan Langsung dari Docker Hub (Komputer Lain)
Cukup siapkan `docker-compose.yml` dan `.env` (isi `DOCKERHUB_USER` sesuai akun Docker Hub), lalu jalankan:
```bash
docker compose pull
docker compose up -d --no-build
```
Kemudian buka **http://localhost:8080** di browser.

## Upload Project ke GitHub
1. Buat repository baru bernama `ideavault` di GitHub.
2. Di folder `ideavault`, jalankan:
   ```bash
   git init
   git add .
   git commit -m "Initial commit: IdeaVault fullstack Docker web app"
   git branch -M main
   git remote add origin https://github.com/USERNAME/ideavault.git
   git push -u origin main
   ```

# Klinik Prestasi — Kelompok 7 KI-K2

Sistem Informasi Manajemen Karya & Peer Review untuk UKM Forces IPB. Dibangun dengan PHP 8.3 di atas Apache dan PostgreSQL 18, mencakup modul keamanan AAA (Authentication, Authorization, Accounting), enkripsi AES-256-GCM untuk data sensitif, dan transport HTTPS/TLS. Dijalankan lewat Docker Compose.

## Anggota Kelompok

| NIM | Nama |
|---|---|
| M0403241043 | Kemas Adirangga Nayar |
| M0403241061 | Mickhael Keith Richard Simangunsong |
| M0403241088 | Muhammad Ammar Rizky |
| M0403241133 | Aufa Rafli Sofwan Pasya |

Kelompok 7, Kelas KI-K2.

## Teknologi

Backend pakai PHP 8.3 dengan Apache. Database PostgreSQL 18. Enkripsi data at rest pakai AES-256-GCM lewat `openssl_encrypt`, hash password pakai bcrypt (`password_hash`/`password_verify`). Transport pakai HTTPS/TLS self-signed dengan Apache mod_ssl. Semua dijalankan lewat Docker Compose.

## Struktur Direktori

```
Kelompok7-KI-K2/
├── klinik_prestasi/
│   ├── config/
│   │   ├── db.php          ← Koneksi PostgreSQL (dari .env)
│   │   ├── env.php         ← Loader variabel lingkungan .env
│   │   ├── crypto.php      ← AES-256-GCM encryptData() / decryptData()
│   │   ├── auth.php        ← Session guard, hasRole(), wajibRole()
│   │   └── audit.php       ← catatAuditLog() → tabel audit_log
│   ├── login.php / logout.php
│   ├── index.php           ← Dashboard (adaptif per peran)
│   ├── mahasiswa/          ← CRUD pengguna (admin only)
│   ├── karya/              ← CRUD karya (admin + mahasiswa)
│   ├── peer_review/        ← Pengajuan & evaluasi review
│   ├── laporan_review/     ← Laporan review (admin + mentor)
│   ├── audit_log/          ← Dashboard log aktivitas (admin only)
│   ├── layout/             ← Header & Footer bersama
│   ├── klinikprestasi.sql  ← Skema & data awal
│   └── sql/
│       └── update_aaa.sql  ← Migrasi: kolom password, kontak TEXT, audit_log
├── certs/
│   ├── server.crt          ← Sertifikat TLS (di-commit)
│   └── server.key          ← Private key TLS (di-.gitignore, buat sendiri)
├── tests/
│   └── run_tests.sh        ← Test suite (16 test otomatis + benchmark)
├── .env.example            ← Template konfigurasi lingkungan
├── .env                    ← Konfigurasi lokal (di-.gitignore)
└── .gitignore
```

## Menjalankan Aplikasi

Cara paling gampang lewat Docker. Prasyaratnya cuma Docker Engine dan Docker Compose.

```bash
# 1. Clone repositori
git clone https://github.com/aufarafli/Kelompok7-KI-K2.git
cd Kelompok7-KI-K2

# 2. Salin dan isi konfigurasi lingkungan
cp .env.example .env
# Edit .env: isi DB_PASSWORD dan APP_ENCRYPTION_KEY (lihat bagian Key Management)

# 3. Buat sertifikat TLS self-signed (sekali saja)
openssl req -x509 -nodes -days 365 -newkey rsa:2048 \
  -keyout certs/server.key -out certs/server.crt \
  -subj "/C=ID/ST=Jawa Barat/L=Bogor/O=UKM Forces IPB/OU=Klinik Prestasi/CN=localhost" \
  -addext "subjectAltName=DNS:localhost,IP:127.0.0.1"

# 4. Jalankan stack Docker Compose
docker compose up -d --build

# 5. Akses aplikasi
#    HTTP  → http://localhost:8000
#    HTTPS → https://localhost:8443  (self-signed: abaikan peringatan browser)
```

Untuk menghentikan: `docker compose down`.

### Key Management

`APP_ENCRYPTION_KEY` adalah kunci AES-256-GCM 32 byte yang di-encode Base64. Kalau mau generate kunci baru:

```bash
php -r "echo base64_encode(random_bytes(32)) . PHP_EOL;"
```

Jangan commit file `.env` atau `certs/server.key` ke repositori. Keduanya sudah masuk `.gitignore`.

## Akun Demo

Password awal untuk semua akun: `password123`.

| ID User | Peran | Nama |
|---|---|---|
| `U006` / `A001` | Admin | Ferry Sanjaya |
| `U001` / `M001` | Mentor | Ani Susanti (Esai & KTI) |
| `U002` | Mahasiswa | Budi Cahyo |
| `U003` | Mahasiswa | Citra Dewi |
| `U004` | Mahasiswa (Nonaktif) | Dika Pratama — login diblokir |

## Implementasi Keamanan AAA

### Authentication

Login diverifikasi pakai `password_verify()` terhadap hash bcrypt (`$2y$`) di kolom `user_member.password`. Akun dengan `mahasiswa.status_mhs = 'Nonaktif'` ditolak saat login. Setiap login berhasil memanggil `session_regenerate_id(true)` untuk mencegah session fixation. Logout memanggil `session_destroy()` dan menghapus cookie.

Login berhasil dicatat di `audit_log` dengan aksi `LOGIN_SUCCESS`. Login gagal, termasuk karena akun Nonaktif, dicatat sebagai `LOGIN_FAILED`.

### Authorization

Hak akses per peran:

- **Admin** bisa akses dashboard, CRUD mahasiswa, CRUD karya, pengajuan peer review, laporan review, dan audit log.
- **Mentor** bisa akses dashboard, evaluasi peer review yang ditugaskan kepadanya, dan laporan review.
- **Mahasiswa** bisa akses dashboard, CRUD karya miliknya sendiri, dan pengajuan peer review.

Fungsi `wajibRole()` mengembalikan HTTP 403 dan mencatat `ACCESS_DENIED` ke `audit_log` kalau peran tidak sesuai. Untuk mencegah IDOR, mahasiswa hanya bisa lihat/ubah/hapus karya dan review miliknya sendiri — dicek lewat `id_user` di detail dan delete. Mentor hanya bisa lihat dan evaluasi review yang memang ditugaskan ke dia.

### Accounting

Setiap aksi penting tercatat otomatis di tabel `audit_log` PostgreSQL. Aksi yang dicatat: `LOGIN_SUCCESS`, `LOGIN_FAILED`, `LOGOUT`, `ACCESS_DENIED`, `CREATE_USER`, `UPDATE_USER`, `DELETE_USER`, `CREATE_KARYA`, `UPDATE_KARYA`, `DELETE_KARYA`, `CREATE_REVIEW`, `UPDATE_REVIEW`, `DELETE_REVIEW`, `REVIEW_SUBMIT`.

Kolom yang dicatat: `id_user`, `nama_user`, `role_user`, `aksi`, `modul`, `target_id`, `keterangan`, `ip_address` (dari `REMOTE_ADDR`), dan `waktu_kejadian` (pakai `NOW()` PostgreSQL, zona WIB via `SET TIME ZONE`).

## Enkripsi Data

### Data at Rest — AES-256-GCM

Kolom sensitif yang dienkripsi di database:

- `mahasiswa.kontak` — nomor telepon mahasiswa/mentor/admin
- `peer_review.hasil_review` — catatan evaluasi mentor

Format ciphertext: `ENC:v1:<Base64(IV_12B ‖ Tag_16B ‖ Ciphertext)>`. IV (nonce) 12 byte di-generate acak per enkripsi pakai `random_bytes(12)`. Authentication tag 16 byte menjamin integritas (authenticated encryption). Kunci 32 byte berasal dari `APP_ENCRYPTION_KEY` di `.env`.

### Password — Bcrypt

Password disimpan sebagai hash `$2y$...` (60 karakter) di `user_member.password`. Diverifikasi pakai `password_verify()`, tidak pernah disimpan plaintext.

### Data in Transit — HTTPS/TLS

Apache mod_ssl dengan sertifikat self-signed RSA-2048, berlaku 365 hari. Port `8443` untuk HTTPS dan `8000` untuk HTTP, keduanya tersedia lewat Docker.

## Pengujian

Test suite ada di `tests/run_tests.sh`:

```bash
bash tests/run_tests.sh
```

Hasil: 16 dari 16 test PASS.

### Functional & Security Tests

1. Akses `/index.php` tanpa login → redirect 302. PASS.
2. Akses `/laporan_review/index.php` tanpa login → redirect 302. PASS.
3. Login password salah → pesan error, bukan error PHP. PASS.
4. Login akun Nonaktif → ditolak. PASS.
5. Admin `U006` login → HTTP 302. PASS.
6. Admin melihat `/mahasiswa/` dengan nomor kontak terdekripsi. PASS.
7. Admin melihat `/audit_log/` dengan log `LOGIN_SUCCESS`. PASS.
8. Mahasiswa mengakses `/mahasiswa/` → ditolak. PASS.
9. Mahasiswa mengakses `/audit_log/` → ditolak. PASS.
10. Mahasiswa mengakses `/karya/` → diizinkan. PASS.
11. Mentor mengakses `/mahasiswa/` → ditolak. PASS.
12. Mentor melihat `hasil_review` terdekripsi di detail review. PASS.

### Database Crypto & Hash

13. Semua password di `user_member` tersimpan sebagai bcrypt (`$2y$`). PASS.
14. Semua `mahasiswa.kontak` tersimpan sebagai `ENC:v1:...`. PASS.
15. Semua `peer_review.hasil_review` tersimpan sebagai `ENC:v1:...`. PASS.
16. Percobaan akses tidak sah tercatat di `audit_log`. PASS.

## Benchmark Kinerja

Rata-rata 20 iterasi pada `localhost`:

| Metrik | Nilai |
|---|---|
| HTTP `/login.php` avg response | ~8.0 ms |
| HTTPS `/login.php` avg response | ~11.0 ms |
| TLS overhead | +~3.0 ms (~37%) |
| AES-256-GCM encrypt avg (100x) | 0.008 ms/operasi |
| AES-256-GCM decrypt avg (100x) | 0.001 ms/operasi |
| Overhead enkripsi AES | < 0.01 ms (tidak signifikan) |
| Bcrypt `password_hash` | ~42 ms |
| Bcrypt `password_verify` | ~42 ms |
| Overhead Bcrypt | ~42 ms (hanya saat login) |
| `web` container RAM | ~20 MiB |
| `db` container RAM | ~46 MiB |

## Menjalankan Skema Database dari Nol (Tanpa Docker)

```bash
# 1. Buat database
psql -U postgres -c "CREATE DATABASE klinikprestasi;"

# 2. Jalankan skema awal
psql -U postgres -d klinikprestasi -f klinik_prestasi/klinikprestasi.sql

# 3. Jalankan migrasi AAA
psql -U postgres -d klinikprestasi -f klinik_prestasi/sql/update_aaa.sql

# 4. Set password default untuk semua akun demo
psql -U postgres -d klinikprestasi -c \
  "UPDATE user_member SET password = '\$2y\$10\$LonjrGaR8dU7HN1p9B7tsuHiKDFVhPXHPliqKDN.vAkqz1Gi4yL3u';"
  # Hash di atas = password_hash('password123', PASSWORD_DEFAULT)
```

## Arsitektur Keamanan

Alur request: browser → Apache (HTTPS/TLS 8443) → PHP. Di PHP, tiga modul keamanan jalan berurutan: Authentication (`password_verify` bcrypt), Authorization (`hasRole`/`wajibRole`), lalu Accounting (`catatAuditLog`). Enkripsi at rest (`encryptData` AES-256-GCM) dipakai sebelum data sensitif ditulis ke PostgreSQL.

Di database, password tersimpan sebagai hash bcrypt `$2y$`, kolom `mahasiswa.kontak` dan `peer_review.hasil_review` tersimpan dalam format `ENC:v1:` AES-256-GCM, dan semua aksi terekam di tabel `audit_log`.

## Link Video Demo

Google Drive: https://drive.google.com/drive/folders/1yVPYeuoUzikAecj8V9ky17ySn_EoEbzt

Youtube: https://youtu.be/dKKo4jr2_Sk

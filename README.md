# Klinik Prestasi — Kelompok 7 KI-K2

> Sistem Informasi Manajemen Karya & Peer Review UKM Forces IPB dengan implementasi penuh modul keamanan **AAA (Authentication, Authorization, Accounting)**, enkripsi **AES-256-GCM** untuk data sensitif, dan transport **HTTPS/TLS**.

---

## Identitas Kelompok

| NIM | Nama |
|---|---|
| M0403241043 | Kemas Adirangga Nayar |
| M0403241061 | Mickhael Keith Richard Simangunsong |
| M0403241088 | Muhammad Ammar Rizky |
| M0403241133 | Aufa Rafli Sofwan Pasya |

**Kelompok:** 7 · **Kelas:** KI-K2

---

## Teknologi

| Layer | Stack |
|---|---|
| Backend | PHP 8.3 (Apache) |
| Database | PostgreSQL 18 |
| Enkripsi Data | AES-256-GCM via `openssl_encrypt` |
| Hash Password | Bcrypt (`password_hash` / `password_verify`) |
| Transport | HTTPS/TLS (self-signed, Apache mod_ssl) |
| Containerisasi | Docker Compose |

---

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

---

## Panduan Menjalankan Aplikasi (Docker — Direkomendasikan)

### Prasyarat
- Docker Engine & Docker Compose

### Langkah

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

# 4. Jalankan stack (pindah ke folder root docker-compose.yml)
cd ..
docker compose up -d --build

# 5. Akses aplikasi
#    HTTP  → http://localhost:8000
#    HTTPS → https://localhost:8443  (self-signed: abaikan peringatan browser)
```

Untuk menghentikan: `docker compose down`

### Key Management

`APP_ENCRYPTION_KEY` adalah kunci AES-256-GCM **32 byte** yang di-encode Base64. Generate kunci baru:

```bash
php -r "echo base64_encode(random_bytes(32)) . PHP_EOL;"
```

> [!CAUTION]
> Jangan pernah commit file `.env` atau `certs/server.key` ke repositori. Keduanya sudah diabaikan oleh `.gitignore`.

---

## Akun Demo (Password Awal: `password123`)

| ID User | Peran | Nama |
|---|---|---|
| `U006` / `A001` | **Admin** | Ferry Sanjaya |
| `U001` / `M001` | **Mentor** | Ani Susanti (Esai & KTI) |
| `U002` | **Mahasiswa** | Budi Cahyo |
| `U003` | **Mahasiswa** | Citra Dewi |
| `U004` | ~~Mahasiswa (Nonaktif)~~ | Dika Pratama — login diblokir |

---

## Implementasi Keamanan AAA

### 1. Authentication (`login.php`, `config/auth.php`)

| Mekanisme | Detail |
|---|---|
| Verifikasi kredensial | `password_verify()` terhadap bcrypt (`$2y$`) di `user_member.password` |
| Cek status akun | Login ditolak jika `mahasiswa.status_mhs = 'Nonaktif'` |
| Session fixation | `session_regenerate_id(true)` setiap login berhasil |
| Session destroy | `session_destroy()` + hapus cookie saat logout |
| Login gagal (Nonaktif) | Tercatat di `audit_log` dengan aksi `LOGIN_FAILED` |
| Login berhasil | Tercatat di `audit_log` dengan aksi `LOGIN_SUCCESS` |

### 2. Authorization (`config/auth.php`, semua modul)

| Halaman / Aksi | Admin | Mentor | Mahasiswa |
|---|:---:|:---:|:---:|
| Dashboard | ✅ | ✅ | ✅ |
| Mahasiswa CRUD | ✅ | ❌ | ❌ |
| Karya CRUD | ✅ | ❌ | ✅ (milik sendiri) |
| Peer Review pengajuan | ✅ | ❌ | ✅ |
| Peer Review evaluasi | ✅ | ✅ (ditugaskan) | ❌ |
| Laporan Review | ✅ | ✅ | ❌ |
| Audit Log | ✅ | ❌ | ❌ |

- **`wajibRole()`** mengembalikan HTTP 403 dan mencatat `ACCESS_DENIED` ke `audit_log` jika peran tidak sesuai.
- **Anti-IDOR:** Mahasiswa hanya dapat melihat/mengubah/menghapus karya dan review miliknya sendiri (pengecekan `id_user` di detail dan delete).
- **Mentor:** Hanya dapat melihat dan mengevaluasi review yang ditugaskan kepadanya.

### 3. Accounting (`config/audit.php`, `audit_log/`)

Setiap aksi penting tercatat otomatis di tabel `audit_log` PostgreSQL:

| Aksi | Modul | Dipicu oleh |
|---|---|---|
| `LOGIN_SUCCESS` | `AUTH` | `login.php` |
| `LOGIN_FAILED` | `AUTH` | `login.php` (password salah / nonaktif) |
| `LOGOUT` | `AUTH` | `logout.php` |
| `ACCESS_DENIED` | `AUTH` | `wajibRole()` |
| `CREATE_USER` | `MAHASISWA` | `mahasiswa/create.php` |
| `UPDATE_USER` | `MAHASISWA` | `mahasiswa/edit.php` |
| `DELETE_USER` | `MAHASISWA` | `mahasiswa/delete.php` |
| `CREATE_KARYA` | `KARYA` | `karya/create.php` |
| `UPDATE_KARYA` | `KARYA` | `karya/edit.php` |
| `DELETE_KARYA` | `KARYA` | `karya/delete.php` |
| `CREATE_REVIEW` | `PEER_REVIEW` | `peer_review/create.php` |
| `UPDATE_REVIEW` | `PEER_REVIEW` | `peer_review/edit.php`, `detail.php` |
| `DELETE_REVIEW` | `PEER_REVIEW` | `peer_review/delete.php` |
| `REVIEW_SUBMIT` | `PEER_REVIEW` | `peer_review/detail.php` (Mentor) |

Kolom yang dicatat: `id_user`, `nama_user`, `role_user`, `aksi`, `modul`, `target_id`, `keterangan`, `ip_address` (`REMOTE_ADDR`), `waktu_kejadian` (`NOW()` PostgreSQL, zona WIB via `SET TIME ZONE`).

---

## Enkripsi Data (Kriptografi)

### Data at Rest — AES-256-GCM (`config/crypto.php`)

Kolom sensitif yang dienkripsi di database:

| Tabel | Kolom | Keterangan |
|---|---|---|
| `mahasiswa` | `kontak` | Nomor telepon mahasiswa/mentor/admin |
| `peer_review` | `hasil_review` | Catatan evaluasi mentor |

**Format ciphertext:** `ENC:v1:<Base64(IV_12B ‖ Tag_16B ‖ Ciphertext)>`

- IV (nonce) 12 byte di-generate acak per enkripsi (`random_bytes(12)`)
- Authentication tag 16 byte menjamin integritas (authenticated encryption)
- Kunci 32 byte berasal dari `APP_ENCRYPTION_KEY` di `.env`

### Password — Bcrypt

- Disimpan sebagai `$2y$...` (60 karakter) di `user_member.password`
- Diverifikasi dengan `password_verify()`, tidak pernah disimpan plaintext

### Data in Transit — HTTPS/TLS

- Apache mod_ssl dengan sertifikat self-signed RSA-2048, 365 hari
- Port `8443` (HTTPS) dan `8000` (HTTP) tersedia via Docker

---

## Hasil Pengujian (16/16 PASS)

Jalankan test suite:

```bash
bash Kelompok7-KI-K2/tests/run_tests.sh
```

### Functional & Security Tests

| # | Skenario | Hasil |
|---|---|---|
| 1 | Akses `/index.php` tanpa login → redirect 302 | ✅ PASS |
| 2 | Akses `/laporan_review/index.php` tanpa login → redirect 302 | ✅ PASS |
| 3 | Login password salah → pesan error, bukan error PHP | ✅ PASS |
| 4 | Login akun Nonaktif → ditolak | ✅ PASS |
| 5 | Admin `U006` login → HTTP 302 | ✅ PASS |
| 6 | Admin melihat `/mahasiswa/` dengan nomor kontak terdekripsi | ✅ PASS |
| 7 | Admin melihat `/audit_log/` dengan log `LOGIN_SUCCESS` | ✅ PASS |
| 8 | Mahasiswa mengakses `/mahasiswa/` → ditolak | ✅ PASS |
| 9 | Mahasiswa mengakses `/audit_log/` → ditolak | ✅ PASS |
| 10 | Mahasiswa mengakses `/karya/` → diizinkan | ✅ PASS |
| 11 | Mentor mengakses `/mahasiswa/` → ditolak | ✅ PASS |
| 12 | Mentor melihat `hasil_review` terdekripsi di detail review | ✅ PASS |

### Database Crypto & Hash

| # | Pemeriksaan | Hasil |
|---|---|---|
| 13 | Semua password di `user_member` tersimpan sebagai bcrypt (`$2y$`) | ✅ PASS |
| 14 | Semua `mahasiswa.kontak` tersimpan sebagai `ENC:v1:...` | ✅ PASS |
| 15 | Semua `peer_review.hasil_review` tersimpan sebagai `ENC:v1:...` | ✅ PASS |
| 16 | Percobaan akses tidak sah tercatat di `audit_log` | ✅ PASS |

---

## Benchmark Kinerja

Pengukuran rata-rata 20 iterasi pada `localhost`:

| Metrik | Nilai |
|---|---|
| HTTP `/login.php` avg response | ~8.0 ms |
| HTTPS `/login.php` avg response | ~11.0 ms |
| **TLS overhead** | **+~3.0 ms (~37%)** |
| AES-256-GCM encrypt avg (100x) | 0.008 ms/operasi |
| AES-256-GCM decrypt avg (100x) | 0.001 ms/operasi |
| **Overhead enkripsi AES** | **< 0.01 ms (trascurable)** |
| Bcrypt `password_hash` | ~42 ms |
| Bcrypt `password_verify` | ~42 ms |
| **Overhead Bcrypt** | **~42 ms (hanya saat login)** |
| `web` container RAM | ~20 MiB |
| `db` container RAM | ~46 MiB |

> [!NOTE]
> Overhead TLS (+3 ms) dan Bcrypt (+42 ms saat login) merupakan trade-off yang wajar dan diterima untuk keamanan yang jauh lebih kuat dibanding tanpa enkripsi.

---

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

---

## Arsitektur Keamanan

```mermaid
flowchart TD
    Browser -->|HTTPS TLS 8443| Apache
    Apache --> PHP

    PHP -->|password_verify bcrypt| Auth[Authentication]
    PHP -->|hasRole wajibRole| Authz[Authorization]
    PHP -->|catatAuditLog| Acct[Accounting]
    PHP -->|encryptData AES-256-GCM| Crypto[Enkripsi at Rest]

    Auth --> DB[(PostgreSQL\nklinikprestasi)]
    Authz --> DB
    Acct --> DB
    Crypto --> DB

    DB -->|user_member.password| Hash["Bcrypt \$2y\$"]
    DB -->|mahasiswa.kontak| Enc["ENC:v1: AES-256-GCM"]
    DB -->|peer_review.hasil_review| Enc
    DB -->|audit_log| Log[Audit Trail]
```

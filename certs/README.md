# Sertifikat TLS / HTTPS (Self-Signed untuk Localhost)

Private key (`server.key`) **tidak** di-commit ke repository (diabaikan oleh `.gitignore`).
Untuk membuat sertifikat self-signed baru di lokal, jalankan:

```bash
openssl req -x509 -nodes -days 365 -newkey rsa:2048 \
  -keyout certs/server.key \
  -out certs/server.crt \
  -subj "/C=ID/ST=Jawa Barat/L=Bogor/O=UKM Forces IPB/OU=Klinik Prestasi/CN=localhost" \
  -addext "subjectAltName=DNS:localhost,IP:127.0.0.1"
```

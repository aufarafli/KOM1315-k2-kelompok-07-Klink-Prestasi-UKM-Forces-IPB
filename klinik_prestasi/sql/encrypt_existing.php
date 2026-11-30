<?php
/**
 * Idempotent migration script to encrypt any plaintext mahasiswa.kontak
 * and peer_review.hasil_review rows using AES-256-GCM (ENC:v1:).
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/crypto.php';

$res1 = pg_query($conn, "SELECT nim, kontak FROM public.mahasiswa");
if ($res1) {
    while ($r = pg_fetch_assoc($res1)) {
        if (!str_starts_with((string)$r['kontak'], 'ENC:v1:')) {
            pg_query_params(
                $conn,
                "UPDATE public.mahasiswa SET kontak = $1 WHERE nim = $2",
                [encryptData((string)$r['kontak']), $r['nim']]
            );
        }
    }
}

$res2 = pg_query($conn, "SELECT id_review, hasil_review FROM public.peer_review WHERE hasil_review IS NOT NULL AND hasil_review <> ''");
if ($res2) {
    while ($r = pg_fetch_assoc($res2)) {
        if (!str_starts_with((string)$r['hasil_review'], 'ENC:v1:')) {
            pg_query_params(
                $conn,
                "UPDATE public.peer_review SET hasil_review = $1 WHERE id_review = $2",
                [encryptData((string)$r['hasil_review']), $r['id_review']]
            );
        }
    }
}

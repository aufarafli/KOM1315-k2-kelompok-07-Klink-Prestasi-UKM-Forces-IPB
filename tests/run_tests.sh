#!/usr/bin/env bash
set -euo pipefail

BASE_HTTPS="https://localhost:8443"
BASE_HTTP="http://localhost:8000"
COMPOSE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PASS=0
FAIL=0

check() {
    local name="$1"
    local cond="$2"
    if eval "$cond"; then
        echo "[PASS] $name"
        PASS=$((PASS + 1))
    else
        echo "[FAIL] $name"
        FAIL=$((FAIL + 1))
    fi
}

echo "=== 1. FUNCTIONAL & SECURITY TESTS (HTTPS) ==="

# 1. Unauthenticated redirect
CODE=$(curl -sk -o /dev/null -w "%{http_code}" "$BASE_HTTPS/index.php")
check "Unauthenticated /index.php returns 302" "[ '$CODE' = '302' ]"

CODE=$(curl -sk -o /dev/null -w "%{http_code}" "$BASE_HTTPS/laporan_review/index.php")
check "Unauthenticated /laporan_review/index.php returns 302" "[ '$CODE' = '302' ]"

# 2. Wrong password & Inactive account
BODY=$(curl -sk -X POST -d "login_id=U006&password=wrongpass" "$BASE_HTTPS/login.php")
check "Wrong password rejected" "echo \"\$BODY\" | grep -q 'NIM / ID User atau Password salah'"

BODY=$(curl -sk -X POST -d "login_id=U004&password=password123" "$BASE_HTTPS/login.php")
check "Inactive user U004 blocked" "echo \"\$BODY\" | grep -q 'Nonaktif'"

# 3. Admin login + RBAC + decrypted UI
COOKIE_ADM=$(mktemp)
CODE=$(curl -sk -c "$COOKIE_ADM" -o /dev/null -w "%{http_code}" -X POST -d "login_id=U006&password=password123" "$BASE_HTTPS/login.php")
check "Admin U006 login succeeds (302)" "[ '$CODE' = '302' ]"

MHS_PAGE=$(curl -sk -b "$COOKIE_ADM" "$BASE_HTTPS/mahasiswa/index.php")
check "Admin can view /mahasiswa/index.php with decrypted kontak" "echo \"\$MHS_PAGE\" | grep -q '081211110001'"

AUDIT_PAGE=$(curl -sk -b "$COOKIE_ADM" "$BASE_HTTPS/audit_log/index.php")
check "Admin can view /audit_log/index.php" "echo \"\$AUDIT_PAGE\" | grep -q 'LOGIN_SUCCESS'"

# 4. Mahasiswa RBAC
COOKIE_MHS=$(mktemp)
curl -sk -c "$COOKIE_MHS" -o /dev/null -X POST -d "login_id=U002&password=password123" "$BASE_HTTPS/login.php"
BODY=$(curl -sk -b "$COOKIE_MHS" "$BASE_HTTPS/mahasiswa/index.php")
check "Mahasiswa denied on /mahasiswa/index.php" "echo \"\$BODY\" | grep -q 'Akses Ditolak'"

BODY=$(curl -sk -b "$COOKIE_MHS" "$BASE_HTTPS/audit_log/index.php")
check "Mahasiswa denied on /audit_log/index.php" "echo \"\$BODY\" | grep -q 'Akses Ditolak'"

CODE=$(curl -sk -b "$COOKIE_MHS" -o /dev/null -w "%{http_code}" "$BASE_HTTPS/karya/index.php")
check "Mahasiswa allowed on /karya/index.php (200)" "[ '$CODE' = '200' ]"

# 5. Mentor RBAC + decrypted hasil_review
COOKIE_MNT=$(mktemp)
curl -sk -c "$COOKIE_MNT" -o /dev/null -X POST -d "login_id=U001&password=password123" "$BASE_HTTPS/login.php"
BODY=$(curl -sk -b "$COOKIE_MNT" "$BASE_HTTPS/mahasiswa/index.php")
check "Mentor denied on /mahasiswa/index.php" "echo \"\$BODY\" | grep -q 'Akses Ditolak'"

DET_PAGE=$(curl -sk -b "$COOKIE_MNT" "$BASE_HTTPS/peer_review/detail.php?id=R001")
check "Mentor sees decrypted hasil_review on R001" "echo \"\$DET_PAGE\" | grep -q 'Revisi minor pada bab 2'"

rm -f "$COOKIE_ADM" "$COOKIE_MHS" "$COOKIE_MNT"

echo ""
echo "=== 2. DATABASE CRYPTO & HASH VERIFICATION ==="
cd "$COMPOSE_DIR"
NON_BCRYPT=$(docker compose exec -T db psql -U postgres -d klinikprestasi -tAc "SELECT COUNT(*) FROM user_member WHERE password NOT LIKE '\$2y\$%';")
check "All user_member passwords stored as bcrypt (\$2y\$)" "[ '$NON_BCRYPT' = '0' ]"

NON_ENC_KONTAK=$(docker compose exec -T db psql -U postgres -d klinikprestasi -tAc "SELECT COUNT(*) FROM mahasiswa WHERE kontak NOT LIKE 'ENC:v1:%';")
check "All mahasiswa.kontak stored as AES-256-GCM (ENC:v1:)" "[ '$NON_ENC_KONTAK' = '0' ]"

NON_ENC_HASIL=$(docker compose exec -T db psql -U postgres -d klinikprestasi -tAc "SELECT COUNT(*) FROM peer_review WHERE hasil_review IS NOT NULL AND hasil_review <> '' AND hasil_review NOT LIKE 'ENC:v1:%';")
check "All non-empty peer_review.hasil_review stored as AES-256-GCM" "[ '$NON_ENC_HASIL' = '0' ]"

ACCESS_DENIED_CNT=$(docker compose exec -T db psql -U postgres -d klinikprestasi -tAc "SELECT COUNT(*) FROM audit_log WHERE aksi = 'ACCESS_DENIED';")
check "Unauthorized access attempts logged in audit_log" "[ '$ACCESS_DENIED_CNT' -ge 1 ]"

echo ""
echo "=== 3. PERFORMANCE BENCHMARK (20 ITERATIONS AVG) ==="
HTTP_AVG=$(for i in $(seq 1 20); do curl -s -o /dev/null -w "%{time_total}\n" "$BASE_HTTP/login.php"; done | awk '{s+=$1} END {printf "%.4f", s/NR}')
HTTPS_AVG=$(for i in $(seq 1 20); do curl -sk -o /dev/null -w "%{time_total}\n" "$BASE_HTTPS/login.php"; done | awk '{s+=$1} END {printf "%.4f", s/NR}')
echo "HTTP  /login.php avg response time : ${HTTP_AVG}s"
echo "HTTPS /login.php avg response time : ${HTTPS_AVG}s"

docker compose exec -T web php -r '
require "/var/www/html/config/crypto.php";
$plain = "081211110001";
$t0 = hrtime(true);
for ($i = 0; $i < 100; $i++) { $enc = encryptData($plain); }
$t1 = hrtime(true);
for ($i = 0; $i < 100; $i++) { $dec = decryptData($enc); }
$t2 = hrtime(true);
$t3 = hrtime(true);
$hash = password_hash("password123", PASSWORD_DEFAULT);
$t4 = hrtime(true);
password_verify("password123", $hash);
$t5 = hrtime(true);
printf("AES-256-GCM encrypt avg (100x) : %.4f ms | size: %d B -> %d B\n", ($t1-$t0)/1e6/100, strlen($plain), strlen($enc));
printf("AES-256-GCM decrypt avg (100x) : %.4f ms\n", ($t2-$t1)/1e6/100);
printf("Bcrypt password_hash           : %.2f ms | size: %d B -> %d B\n", ($t4-$t3)/1e6, strlen("password123"), strlen($hash));
printf("Bcrypt password_verify         : %.2f ms\n", ($t5-$t4)/1e6);
'

echo ""
echo "=== 4. CONTAINER RESOURCE USAGE ==="
docker stats --no-stream --format "table {{.Name}}\t{{.CPUPerc}}\t{{.MemUsage}}" $(docker compose ps -q)

echo ""
echo "Summary: PASS=$PASS, FAIL=$FAIL"
exit $FAIL

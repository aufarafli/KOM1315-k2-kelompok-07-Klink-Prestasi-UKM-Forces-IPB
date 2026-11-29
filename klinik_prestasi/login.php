<?php
session_start();
include 'config/db.php';
require_once __DIR__ . '/config/audit.php';

if (isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login_id = trim($_POST['login_id'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    if ($login_id !== '' && $password !== '') {
        $query = "
            SELECT 
                U.id_user, 
                U.nim, 
                U.password, 
                M.nama, 
                M.status_mhs,
                A.id_admin,
                A.jabatan,
                MT.id_mentor,
                MT.status_mentor
            FROM user_member U
            JOIN mahasiswa M ON U.nim = M.nim
            LEFT JOIN admin A ON U.id_user = A.id_user
            LEFT JOIN mentor MT ON U.id_user = MT.id_user
            WHERE UPPER(U.id_user) = UPPER($1) OR UPPER(U.nim) = UPPER($1)
            LIMIT 1
        ";

        $result = pg_query_params($conn, $query, array($login_id));
        $user = $result ? pg_fetch_assoc($result) : false;

        if ($user && password_verify($password, (string)$user['password'])) {
            if (trim((string)$user['status_mhs']) !== 'Aktif') {
                $error = "Akun Anda berstatus Nonaktif. Hubungi Admin Klinik Prestasi.";
                catatAuditLog(
                    $conn,
                    'LOGIN_FAILED',
                    'AUTH',
                    trim((string)$user['id_user']),
                    'Percobaan login pada akun Nonaktif (' . $login_id . ')',
                    trim((string)$user['id_user']),
                    (string)$user['nama'],
                    'guest'
                );
            } else {
                session_regenerate_id(true);

                $role = 'mahasiswa';
                $role_id = (string)$user['id_user'];

                if (!empty($user['id_admin'])) {
                    $role = 'admin';
                    $role_id = (string)$user['id_admin'];
                } elseif (!empty($user['id_mentor']) && trim((string)$user['status_mentor']) === 'Aktif') {
                    $role = 'mentor';
                    $role_id = (string)$user['id_mentor'];
                }

                $_SESSION['user_id'] = trim((string)$user['id_user']);
                $_SESSION['nim']     = trim((string)$user['nim']);
                $_SESSION['nama']    = (string)$user['nama'];
                $_SESSION['role']    = $role;
                $_SESSION['role_id'] = trim($role_id);

                catatAuditLog(
                    $conn,
                    'LOGIN_SUCCESS',
                    'AUTH',
                    $_SESSION['user_id'],
                    'Berhasil masuk ke sistem sebagai ' . $role
                );

                header("Location: index.php");
                exit;
            }
        } else {
            $error = "NIM / ID User atau Password salah!";
            catatAuditLog(
                $conn,
                'LOGIN_FAILED',
                'AUTH',
                $login_id,
                'Kredensial salah untuk input: ' . $login_id,
                null,
                $login_id,
                'guest'
            );
        }
    } else {
        $error = "Harap isi NIM/ID User dan Password!";
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — Klinik Prestasi UKM Forces IPB</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 100%);
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            position: relative;
            overflow-x: hidden;
            overflow-y: auto;
        }
        .wave-bg {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            min-height: 100%;
            z-index: 0;
            pointer-events: none;
            overflow: hidden;
            will-change: transform;
        }
        .login-card {
            position: relative;
            z-index: 1;
            background: #ffffff;
            width: 100%;
            max-width: 420px;
            padding: 36px 32px;
            border-radius: 14px;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.25);
        }
        .badge-kp {
            display: inline-block;
            background: #eff6ff;
            color: #2563eb;
            font-weight: 700;
            font-size: 12px;
            padding: 4px 10px;
            border-radius: 6px;
            margin-bottom: 12px;
        }
        h1 { font-size: 22px; margin: 0 0 6px 0; color: #0f172a; }
        p.subtitle { font-size: 14px; color: #64748b; margin: 0 0 24px 0; }
        label { display: block; font-size: 13px; font-weight: 600; color: #0f172a; margin-bottom: 6px; }
        input {
            width: 100%;
            padding: 11px 14px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 14px;
            margin-bottom: 16px;
            font-family: inherit;
            background: #ffffff;
        }
        input:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
        }
        button {
            width: 100%;
            padding: 12px;
            background: #2563eb;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.15s;
        }
        button:hover { background: #1d4ed8; }
        .alert-error {
            background: #fef2f2;
            color: #dc2626;
            border: 1px solid #fecaca;
            padding: 10px 14px;
            border-radius: 8px;
            font-size: 13px;
            margin-bottom: 18px;
        }
    </style>
</head>
<body>
    <svg id="waveBg" class="wave-bg" viewBox="0 0 1440 900" preserveAspectRatio="xMidYMid slice" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <defs>
            <linearGradient id="progressiveStroke" x1="0%" y1="100%" x2="100%" y2="0%">
                <stop offset="0%" stop-color="#ffffff" stop-opacity="0.34" />
                <stop offset="55%" stop-color="#ffffff" stop-opacity="0.14" />
                <stop offset="100%" stop-color="#ffffff" stop-opacity="0.04" />
            </linearGradient>
        </defs>

        <path d="M -120 930 C 220 810, 520 1050, 920 880 C 1180 770, 1340 830, 1560 750"
              fill="none" stroke="url(#progressiveStroke)" stroke-width="11.5" stroke-linecap="round" />
        <path d="M -120 855 C 240 735, 540 975, 940 805 C 1200 695, 1340 755, 1560 675"
              fill="none" stroke="url(#progressiveStroke)" stroke-width="10" stroke-linecap="round" />
        <path d="M -120 780 C 260 660, 560 900, 960 730 C 1220 620, 1340 680, 1560 600"
              fill="none" stroke="url(#progressiveStroke)" stroke-width="8.5" stroke-linecap="round" />
        <path d="M -120 705 C 280 585, 580 825, 980 655 C 1240 545, 1340 605, 1560 525"
              fill="none" stroke="url(#progressiveStroke)" stroke-width="7.2" stroke-linecap="round" />
        <path d="M -120 630 C 300 510, 600 750, 1000 580 C 1260 470, 1340 530, 1560 450"
              fill="none" stroke="url(#progressiveStroke)" stroke-width="6" stroke-linecap="round" />
        <path d="M -120 555 C 320 435, 620 675, 1020 505 C 1280 395, 1340 455, 1560 375"
              fill="none" stroke="url(#progressiveStroke)" stroke-width="4.9" stroke-linecap="round" />
        <path d="M -120 480 C 340 360, 640 600, 1040 430 C 1300 320, 1340 380, 1560 300"
              fill="none" stroke="url(#progressiveStroke)" stroke-width="3.9" stroke-linecap="round" />
        <path d="M -120 405 C 360 285, 660 525, 1060 355 C 1320 245, 1340 305, 1560 225"
              fill="none" stroke="url(#progressiveStroke)" stroke-width="3" stroke-linecap="round" />
        <path d="M -120 330 C 380 210, 680 450, 1080 280 C 1340 170, 1360 230, 1560 150"
              fill="none" stroke="url(#progressiveStroke)" stroke-width="2.2" stroke-linecap="round" />
        <path d="M -120 255 C 400 135, 700 375, 1100 205 C 1360 95, 1380 155, 1560 75"
              fill="none" stroke="url(#progressiveStroke)" stroke-width="1.6" stroke-linecap="round" />
        <path d="M -120 180 C 420 60, 720 300, 1120 130 C 1380 20, 1400 80, 1560 0"
              fill="none" stroke="url(#progressiveStroke)" stroke-width="1.15" stroke-linecap="round" />
        <path d="M -120 105 C 440 -15, 740 225, 1140 55 C 1400 -55, 1420 5, 1560 -75"
              fill="none" stroke="url(#progressiveStroke)" stroke-width="0.85" stroke-linecap="round" />
        <path d="M -120 30 C 460 -90, 760 150, 1160 -20 C 1420 -130, 1440 -70, 1560 -150"
              fill="none" stroke="url(#progressiveStroke)" stroke-width="0.65" stroke-linecap="round" />
    </svg>

    <div class="login-card">
        <span class="badge-kp">UKM FORCES IPB</span>
        <h1>Masuk ke Klinik Prestasi</h1>
        <p class="subtitle">Silakan masuk menggunakan NIM atau ID User Anda.</p>

        <?php if (!empty($error)): ?>
            <div class="alert-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form action="" method="POST" autocomplete="off">
            <label for="login_id">NIM atau ID User</label>
            <input type="text" id="login_id" name="login_id" required placeholder="Contoh: U001" autocomplete="off" autofocus>

            <label for="password">Password</label>
            <input type="password" id="password" name="password" required placeholder="Masukkan password" autocomplete="new-password">

            <button type="submit">Masuk ke Sistem</button>
        </form>
    </div>

    <script>
        (function () {
            const wave = document.getElementById('waveBg');
            if (!wave) return;

            let ticking = false;
            function updateWaveScroll() {
                const y = window.scrollY || window.pageYOffset || 0;
                wave.style.transform = `translate3d(0, ${y * 0.25}px, 0)`;
                ticking = false;
            }

            window.addEventListener('scroll', function () {
                if (!ticking) {
                    window.requestAnimationFrame(updateWaveScroll);
                    ticking = true;
                }
            }, { passive: true });
        })();
    </script>
</body>
</html>
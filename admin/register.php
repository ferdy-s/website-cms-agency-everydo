<?php
// admin/register.php
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../core/helpers.php';
require_once __DIR__ . '/../core/auth.php'; // memastikan session_start()

// ---------- CSRF token ----------
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf'];

// ---------- Init ----------
$errors = [];
$old = ['name' => '', 'email' => ''];

// ---------- Handle POST ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF check
    if (!isset($_POST['csrf']) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        $errors[] = 'Sesi kedaluwarsa. Muat ulang halaman dan coba lagi.';
    }

    // Inputs
    $name  = trim($_POST['name']  ?? '');
    $email = trim($_POST['email'] ?? '');
    $pass  = (string)($_POST['password'] ?? '');
    $pass2 = (string)($_POST['password_confirm'] ?? '');

    $old['name']  = $name;
    $old['email'] = $email;

    // Validasi
    if ($name === '' || mb_strlen($name) < 3 || mb_strlen($name) > 120) {
        $errors[] = 'Nama harus 3–120 karakter.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 160) {
        $errors[] = 'Email tidak valid.';
    }
    if (strlen($pass) < 8) {
        $errors[] = 'Password minimal 8 karakter.';
    }
    if (!hash_equals($pass, $pass2)) {
        $errors[] = 'Konfirmasi password tidak sama.';
    }

    // Cek email unik
    if (!$errors) {
        $stmt = $koneksi->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        if ($stmt->get_result()->fetch_assoc()) {
            $errors[] = 'Email sudah terdaftar.';
        }
        $stmt->close();
    }

    // Insert
    if (!$errors) {
        $hash = password_hash($pass, PASSWORD_BCRYPT, ['cost' => 10]);
        $role = 'author'; // Registrasi publik -> author
        $stmt = $koneksi->prepare(
            "INSERT INTO users (name, email, password_hash, role, created_at)
             VALUES (?, ?, ?, ?, NOW())"
        );
        $stmt->bind_param('ssss', $name, $email, $hash, $role);
        if ($stmt->execute()) {
            // Auto-login
            $_SESSION['uid']  = $stmt->insert_id;
            $_SESSION['name'] = $name;
            $_SESSION['role'] = $role;
            header('Location: /admin/posts.php');
            exit;
        } else {
            $errors[] = 'Gagal menyimpan pengguna. Coba lagi.';
        }
        $stmt->close();
    }
}
?>
<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Register — Everydo CMS</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="../assets/icons/favicon.svg">
    <link rel="alternate icon" href="../assets/icons/favicon.png">

    <!-- Assets -->
    <link rel="stylesheet" href="../assets/css/plugins/bootstrap.min.css">
    <link rel="stylesheet" href="../admin/style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        :root {
            --gold-1: #e6c36b;
            --gold-3: #b9973d;
            --border: #e6e9f1;
            --bg: #f7f8fb;
            --radius: 16px;
        }

        /* ===== Stage (kanvas) dgn animasi high-tech emas/putih ===== */
        .stage {
            position: relative;
            min-height: 100dvh;
            display: grid;
            place-items: center;
            padding: clamp(16px, 4vw, 32px);
            background: var(--bg);
            overflow: hidden;
            isolation: isolate;
        }

        .orb,
        .orb2,
        .halo,
        .sheen {
            position: absolute;
            pointer-events: none;
            filter: saturate(115%);
        }

        .orb {
            width: 64vmin;
            height: 64vmin;
            border-radius: 50%;
            background: radial-gradient(closest-side, rgba(230, 195, 107, .30), rgba(230, 195, 107, 0) 70%);
            top: -10%;
            left: -8%;
            animation: float1 18s ease-in-out infinite;
        }

        .orb2 {
            width: 78vmin;
            height: 78vmin;
            border-radius: 50%;
            background: radial-gradient(closest-side, rgba(230, 195, 107, .18), rgba(230, 195, 107, 0) 72%);
            top: -20%;
            right: -12%;
            animation: float2 22s ease-in-out infinite;
        }

        .halo {
            inset: -28% -8% auto -8%;
            height: 60%;
            background:
                radial-gradient(120% 80% at 20% -20%, rgba(230, 195, 107, .16), transparent 60%),
                radial-gradient(120% 80% at 120% 120%, rgba(230, 195, 107, .12), transparent 60%);
            animation: drift 26s linear infinite;
        }

        .sheen {
            inset: auto -30% -18% -30%;
            height: 52%;
            background: radial-gradient(120% 80% at 50% 0%, rgba(255, 255, 255, .9), rgba(255, 255, 255, 0) 60%);
            mix-blend-mode: overlay;
            opacity: .5;
            animation: shimmer 20s linear infinite;
        }

        @keyframes float1 {

            0%,
            100% {
                transform: translate(-10%, -6%) scale(1)
            }

            50% {
                transform: translate(8%, 6%) scale(1.05)
            }
        }

        @keyframes float2 {

            0%,
            100% {
                transform: translate(8%, -4%) scale(1)
            }

            50% {
                transform: translate(-4%, 8%) scale(1.03)
            }
        }

        @keyframes drift {
            0% {
                transform: translateX(0)
            }

            100% {
                transform: translateX(-6%)
            }
        }

        @keyframes shimmer {
            0% {
                transform: translateY(0)
            }

            100% {
                transform: translateY(-6%)
            }
        }

        @media (prefers-reduced-motion:reduce) {

            .orb,
            .orb2,
            .halo,
            .sheen {
                animation: none
            }
        }

        /* ===== Card registrasi ===== */
        .reg-card {
            position: relative;
            z-index: 1;
            width: min(640px, 96vw);
            border-radius: 24px;
            background: rgba(255, 255, 255, .86);
            backdrop-filter: blur(10px) saturate(115%);
            border: 1px solid var(--border);
            box-shadow: 0 30px 60px rgba(16, 24, 40, .18), 0 0 0 1px rgba(185, 151, 61, .18) inset;
            overflow: hidden;
        }

        .reg-head {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 16px 18px;
            background: linear-gradient(180deg, #fff, #fbfbfd);
            border-bottom: 1px solid var(--border);
        }

        .brand-mini {
            width: 54px;
            height: 54px;
            border-radius: 16px;
            display: grid;
            place-items: center;
            font-weight: 900;
            color: #10131a;
            background: linear-gradient(135deg, var(--gold-1), var(--gold-3));
            box-shadow: 0 10px 24px rgba(185, 151, 61, .28);
        }

        .reg-body {
            padding: 18px;
        }

        .form-label {
            font-weight: 700;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--gold-1), var(--gold-3));
            color: #10131a;
            border: 0;
            font-weight: 800;
            letter-spacing: .2px;
            box-shadow: 0 8px 22px rgba(185, 151, 61, .28);
        }

        .btn-primary:hover {
            filter: brightness(1.06);
        }

        .btn-outline-secondary {
            background: #fff;
        }

        .hover-rise:active {
            transform: translateY(1px);
        }

        .cs-link {
            color: var(--gold-3);
            text-decoration: none;
        }

        .cs-link:hover {
            color: var(--gold-1);
        }

        .footer-note {
            color: #6b7280;
            font-size: .92rem;
            margin-top: 10px;
        }

        /* Inputs */
        .form-control {
            height: 46px;
        }

        /* Responsive tweak */
        @media (max-width:520px) {
            .brand-mini {
                width: 48px;
                height: 48px;
                border-radius: 14px
            }

            .reg-head {
                padding: 14px
            }

            .reg-body {
                padding: 14px
            }

            h3 {
                font-size: 1.35rem
            }
        }
    </style>
</head>

<body>

    <div class="stage">
        <!-- animated background layers -->
        <div class="orb"></div>
        <div class="orb2"></div>
        <div class="halo"></div>
        <div class="sheen"></div>

        <!-- card -->
        <div class="reg-card">
            <div class="reg-head">
                <div class="brand-mini">ED</div>
                <div>
                    <h3 class="m-0" style="font-weight:900;letter-spacing:.2px;color:#1f2937">Everydo CMS</h3>
                    <small class="text-muted">Buat akun baru</small>
                </div>
            </div>

            <div class="reg-body">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger mb-3">
                        <?php foreach ($errors as $e): ?>
                            <div>• <?= esc($e) ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <form method="post" novalidate>
                    <input type="hidden" name="csrf" value="<?= esc($csrf) ?>">

                    <div class="mb-3">
                        <label class="form-label">Nama Lengkap</label>
                        <input type="text" name="name" class="form-control" maxlength="120" required
                            value="<?= esc($old['name']) ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" maxlength="160" required
                            value="<?= esc($old['email']) ?>">
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" class="form-control" minlength="8" required autocomplete="new-password">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Konfirmasi Password</label>
                            <input type="password" name="password_confirm" class="form-control" minlength="8" required autocomplete="new-password">
                        </div>
                    </div>

                    <hr class="hr">

                    <button class="btn btn-primary w-100 py-2 hover-rise" type="submit">
                        Buat Akun
                    </button>

                    <div class="d-flex justify-content-between align-items-center mt-3">
                        <a class="cs-link d-inline-flex align-items-center gap-1" href="../admin/login.php">
                            <i class="bi bi-arrow-left"></i><span>Kembali ke Login</span>
                        </a>
                        <span class="text-muted small">Akun baru dibuat sebagai <strong>author</strong></span>
                    </div>
                </form>
            </div>
        </div>
    </div>

</body>

</html>
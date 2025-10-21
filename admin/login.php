<?php
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../core/auth.php';
require_once __DIR__ . '/../core/helpers.php';

$err = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';

    $stmt = $koneksi->prepare("SELECT id, name, password_hash, role FROM users WHERE email = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($u = $res->fetch_assoc()) {
            if (password_verify($pass, $u['password_hash'])) {
                // set session
                $_SESSION['uid']  = (int)$u['id'];
                $_SESSION['name'] = $u['name'];
                $_SESSION['role'] = $u['role'];

                // redirect berdasar role
                if ($u['role'] === 'admin') {
                    header('Location: ../admin/index.php');
                } else {
                    // editor/author (atau role lain) masuk ke posts
                    header('Location: ../admin/posts.php');
                }
                exit;
            }
        }
        $err = "Email atau password salah.";
    } else {
        $err = "Terjadi masalah koneksi. Coba lagi.";
    }
}
?>

<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8" />
    <title>Everydo CMS — Login</title>
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="../assets/icons/favicon.svg">
    <link rel="alternate icon" href="../assets/icons/favicon.png">

    <link rel="stylesheet" href="../assets/css/plugins/bootstrap.min.css" />
    <link rel="stylesheet" href="../admin/style.css" />
    <style>
        /* ====== LAYOUT & RESPONSIVE ====== */
        :root {
            --gold-1: #e6c36b;
            --gold-3: #b9973d;
            --border: #e6e9f1;
            --bg: #f7f8fb;
            --radius: 16px;
        }

        .auth-stage {
            position: relative;
            min-height: 100dvh;
            display: grid;
            place-items: center;
            padding: clamp(16px, 4vw, 32px);
            overflow: hidden;
            background: var(--bg);
            isolation: isolate;
            /* biar blur tidak tumpang tindih */
        }

        /* Orbs/gradients yang bergerak lembut (emas-putih saja) */
        .orb,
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
            animation: float1 18s ease-in-out infinite;
        }

        .orb--2 {
            width: 80vmin;
            height: 80vmin;
            background: radial-gradient(closest-side, rgba(230, 195, 107, .18), rgba(230, 195, 107, 0) 72%);
            animation: float2 22s ease-in-out infinite;
        }

        .halo {
            inset: -30% -10% auto -10%;
            height: 60%;
            background:
                radial-gradient(120% 80% at 20% -20%, rgba(230, 195, 107, .16), transparent 60%),
                radial-gradient(120% 80% at 120% 120%, rgba(230, 195, 107, .12), transparent 60%);
            animation: drift 26s linear infinite;
        }

        .sheen {
            inset: auto -30% -20% -30%;
            height: 50%;
            background:
                radial-gradient(120% 80% at 50% 0%, rgba(255, 255, 255, .9), rgba(255, 255, 255, 0) 60%);
            mix-blend-mode: overlay;
            opacity: .5;
            animation: shimmer 20s linear infinite;
        }

        @keyframes float1 {

            0%,
            100% {
                transform: translate(-10%, -8%) scale(1);
            }

            50% {
                transform: translate(8%, 6%) scale(1.06);
            }
        }

        @keyframes float2 {

            0%,
            100% {
                transform: translate(60%, -30%) scale(1);
            }

            50% {
                transform: translate(52%, -18%) scale(1.03);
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

        /* ====== LOGIN CARD ====== */
        .login-card {
            position: relative;
            z-index: 1;
            width: min(560px, 94vw);
            border-radius: 24px;
            background: rgba(255, 255, 255, .85);
            backdrop-filter: blur(10px) saturate(115%);
            border: 1px solid var(--border);
            box-shadow:
                0 30px 60px rgba(16, 24, 40, .18),
                0 0 0 1px rgba(185, 151, 61, .18) inset;
            overflow: hidden;
        }

        .login-head {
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

        .login-body {
            padding: 18px;
        }

        .login-body .form-label {
            font-weight: 700;
        }

        .gold-link {
            color: var(--gold-3);
            text-decoration: none;
        }

        .gold-link:hover {
            color: var(--gold-1);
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

        /* input look */
        .form-control {
            height: 46px;
        }

        .footer-note {
            color: #6b7280;
            font-size: .92rem;
            margin-top: 10px;
        }

        /* ====== MOBILE TWEAKS ====== */
        @media (max-width: 520px) {
            .login-card {
                border-radius: 20px;
            }

            .login-head {
                padding: 14px;
            }

            .login-body {
                padding: 14px;
            }

            .brand-mini {
                width: 48px;
                height: 48px;
                border-radius: 14px;
            }

            h3 {
                font-size: 1.35rem;
            }
        }

        /* ====== REDUCED MOTION ====== */
        @media (prefers-reduced-motion: reduce) {

            .orb,
            .orb--2,
            .halo,
            .sheen {
                animation: none;
            }
        }
    </style>
</head>

<body>

    <div class="auth-stage">
        <!-- background layers -->
        <div class="orb" style="top:-8%; left:-10%;"></div>
        <div class="orb orb--2" style="top:-20%; right:-15%;"></div>
        <div class="halo"></div>
        <div class="sheen"></div>

        <!-- login card -->
        <div class="login-card">
            <div class="login-head" style="justify-content: center;">
                <div class="brand-mini">ED</div>
                <div>
                    <h3 class="m-0" style="font-weight:900;letter-spacing:.2px;color:#1f2937">Everydo CMS</h3>
                    <small class="text-muted">Sign in to continue</small>
                </div>
            </div>

            <div class="login-body">
                <?php if (!empty($err)): ?>
                    <div class="alert alert-danger mb-3"><?= esc($err) ?></div>
                <?php endif; ?>

                <form method="post" class="needs-validation" novalidate autocomplete="on">
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input class="form-control" name="email" type="email"
                            value="<?= esc($email ?? '') ?>" required autocomplete="email" inputmode="email">
                        <div class="invalid-feedback">Masukkan email yang valid.</div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label d-flex justify-content-between align-items-center">
                            <span>Password</span>
                            <a class="gold-link" style="font-size:.9rem" href="#">Lupa password?</a>
                        </label>
                        <input class="form-control" name="password" type="password" required autocomplete="current-password">
                        <div class="invalid-feedback">Password wajib diisi.</div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 mt-3 hover-rise">Masuk</button>
                    <a href="register.php" class="btn btn-outline-secondary w-100 mt-2 hover-rise">Daftar</a>

                    <div class="footer-note" style="text-align: center;">Tips : Gunakan akun admin untuk mengelola dan author untuk membuat artikel yang sudah kamu buat di seeding SQL.</div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Validasi bootstrap ringan
        (() => {
            const forms = document.querySelectorAll('.needs-validation');
            for (const f of forms) {
                f.addEventListener('submit', e => {
                    if (!f.checkValidity()) {
                        e.preventDefault();
                        e.stopPropagation();
                    }
                    f.classList.add('was-validated');
                });
            }
        })();
    </script>
</body>

</html>
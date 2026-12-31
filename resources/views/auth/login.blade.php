<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Login - Apotek Intan Farma</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <style>
        body {
            background: linear-gradient(135deg, #087f5b, #20c997);
            min-height: 100vh;
            min-height: 100dvh;
            padding: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: Arial, sans-serif;
        }

        .login-card {
            background: white;
            width: 100%;
            max-width: 420px;
            padding: 40px;
            border-radius: 18px;
            box-shadow: 0 10px 40px rgba(0,0,0,.15);
        }

        .logo {
            width: 75px;
            height: 75px;
            background: #d3f9d8;
            color: #087f5b;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            font-size: 35px;
            margin: auto;
        }
        @media (max-width: 575.98px) {
            .login-card { padding: 26px 20px; border-radius: 16px; }
            .login-card .form-control { font-size: 16px; min-height: 46px; }
            .login-card .btn { min-height: 46px; }
        }
    </style>
</head>

<body>

<div class="login-card">

    <div class="logo">
        <i class="bi bi-capsule-pill"></i>
    </div>

    <h3 class="text-center mt-3 fw-bold text-success">
        Apotek Intan Farma
    </h3>

    <p class="text-center text-muted">
        Sistem Informasi Manajemen Apotek
    </p>

    @if($errors->any())
        <div class="alert alert-danger">
            {{ $errors->first() }}
        </div>
    @endif

    <form action="{{ route('login.authenticate') }}" method="POST">
        @csrf

        <div class="mb-3">
            <label class="form-label" for="loginEmail">Email</label>
            <input type="email" id="loginEmail"
                   name="email"
                   class="form-control form-control-lg"
                   placeholder="Masukkan email"
                   value="{{ old('email') }}"
                   autocomplete="username" required>
        </div>

        <div class="mb-3">
            <label class="form-label" for="loginPassword">Password</label>
            <div class="input-group">
                <input type="password" id="loginPassword" name="password"
                       class="form-control form-control-lg" autocomplete="current-password"
                       placeholder="Masukkan password" required>
                <button type="button" id="togglePassword" class="btn btn-outline-secondary"
                        aria-label="Tampilkan password" aria-pressed="false">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        <button type="submit" class="btn btn-success btn-lg w-100">
            <i class="bi bi-box-arrow-in-right"></i>
            Login
        </button>
    </form>

    <p class="text-center text-muted mt-4 mb-0">
        &copy; {{ date('Y') }} Apotek Intan Farma
    </p>

</div>

<script>
    document.getElementById('togglePassword').addEventListener('click', function () {
        const password = document.getElementById('loginPassword');
        const visible = password.type === 'password';
        password.type = visible ? 'text' : 'password';
        this.setAttribute('aria-pressed', String(visible));
        this.setAttribute('aria-label', visible ? 'Sembunyikan password' : 'Tampilkan password');
        this.querySelector('i').className = visible ? 'bi bi-eye-slash' : 'bi bi-eye';
    });
</script>
</body>
</html>
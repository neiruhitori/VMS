<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Aktivasi akun VMS</title>
</head>
<body style="font-family:Segoe UI, sans-serif; background:#f1f5f9; color:#0f172a; display:grid; min-height:100vh; place-items:center; margin:0;">
    <main style="background:white; border:1px solid #e2e8f0; border-radius:16px; max-width:480px; width:calc(100% - 32px); box-sizing:border-box; padding:32px; text-align:left;">
        <h1 style="margin-top:0;">Aktivasi akun VMS</h1>
        <p>Halo <strong>{{ $user->name }}</strong> (&#64;{{ $user->username }}). Pilih password yang akan digunakan setelah akun diaktifkan.</p>
        <form method="post" action="{{ $verificationUrl }}">
            <label style="display:block; margin:16px 0;">
                <input type="radio" name="password_choice" value="keep" checked>
                Tetap gunakan password yang diberikan administrator
            </label>
            <label style="display:block; margin:16px 0;">
                <input type="radio" name="password_choice" value="change">
                Ganti password
            </label>
            <div id="password-fields" hidden>
                <label for="password" style="display:block; margin:12px 0 4px;">Password baru</label>
                <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" style="width:100%; box-sizing:border-box; padding:10px; border:1px solid #cbd5e1; border-radius:6px;">
                <label for="password-confirmation" style="display:block; margin:12px 0 4px;">Konfirmasi password baru</label>
                <input id="password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" style="width:100%; box-sizing:border-box; padding:10px; border:1px solid #cbd5e1; border-radius:6px;">
            </div>
            <button type="submit" style="width:100%; margin-top:20px; padding:12px; border:0; border-radius:6px; background:#2563eb; color:white; font-size:1rem; font-weight:600; cursor:pointer;">Aktifkan akun</button>
        </form>
        <script>
            const passwordFields = document.getElementById('password-fields');
            const passwordInputs = passwordFields.querySelectorAll('input');
            document.querySelectorAll('input[name="password_choice"]').forEach((choice) => {
                choice.addEventListener('change', () => {
                    const changingPassword = choice.checked && choice.value === 'change';
                    passwordFields.hidden = !changingPassword;
                    passwordInputs.forEach((input) => {
                        input.required = changingPassword;
                    });
                });
            });
        </script>
    </main>
</body>
</html>

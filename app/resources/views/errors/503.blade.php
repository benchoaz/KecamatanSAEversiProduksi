<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Layanan Tidak Tersedia (503)</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #f8fafc; color: #0f172a; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 1.5rem; }
        .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 1rem; padding: 2rem; max-width: 480px; text-align: center; box-shadow: 0 4px 12px rgba(15, 23, 42, 0.06); }
        h1 { font-size: 1.25rem; margin: 0 0 0.75rem; }
        p { color: #475569; font-size: 0.95rem; line-height: 1.5; margin: 0 0 1.5rem; }
        a { display: inline-block; background: #0f766e; color: #fff; text-decoration: none; padding: 0.625rem 1.25rem; border-radius: 0.5rem; font-weight: 600; font-size: 0.9rem; }
        a:hover { background: #115e59; }
    </style>
</head>
<body>
    <div class="card">
        <h1>Layanan Sementara Tidak Aktif</h1>
        <p>{{ $message ?? 'Modul ini tidak tersedia pada deployment saat ini.' }}</p>
        <a href="{{ url('/') }}">Kembali ke Beranda</a>
    </div>
</body>
</html>

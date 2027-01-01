<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Wajib Ganti Password - {{ appProfile()->app_name }}</title>
    @if(appProfile()->logo_path)
        <link rel="icon" href="{{ asset('storage/' . appProfile()->logo_path) }}" type="image/png">
    @endif

    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        body {
            font-family: 'Poppins', sans-serif;
        }
    </style>
</head>

<body class="bg-slate-50 min-h-screen flex items-center justify-center p-4">
    <main class="w-full max-w-md bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
        <div class="px-6 py-5 border-b border-slate-100 flex items-center gap-3">
            @if(appProfile()->logo_path)
                <img src="{{ asset('storage/' . appProfile()->logo_path) }}" alt="Logo" class="h-10 w-10 object-contain shrink-0">
            @else
                <div class="h-10 w-10 rounded-xl bg-teal-600 text-white flex items-center justify-center shrink-0">
                    <i class="fas fa-shield-halved"></i>
                </div>
            @endif
            <div class="min-w-0">
                <div class="text-sm font-semibold text-slate-900 truncate">{{ appProfile()->app_name }}</div>
                <div class="text-xs text-slate-500 truncate">{{ appProfile()->full_region_name }}</div>
            </div>
        </div>

        <div class="p-6">
            <div class="flex items-start gap-3 p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-sm mb-5">
                <i class="fas fa-lock mt-0.5 text-amber-600 shrink-0"></i>
                <div>
                    <div class="font-semibold mb-0.5">Pembaruan Password Diperlukan</div>
                    <p class="text-xs text-amber-800 leading-relaxed">
                        Halo <strong>{{ $user->nama_lengkap }}</strong>, demi keamanan akun silakan ganti password sementara Anda sebelum mengakses dashboard.
                    </p>
                </div>
            </div>

            @if(session('warning'))
                <div class="mb-4 px-3.5 py-2.5 rounded-lg bg-amber-50 border border-amber-200 text-xs text-amber-800">
                    {{ session('warning') }}
                </div>
            @endif

            <form action="{{ route('password.force-change.update') }}" method="POST" class="space-y-4" autocomplete="off">
                @csrf
                @method('PUT')

                <div>
                    <label for="current_password" class="block text-xs font-semibold text-slate-700 mb-1.5">Password Sementara Saat Ini</label>
                    <div class="relative">
                        <input type="password" id="current_password" name="current_password" required autocomplete="current-password"
                            class="w-full px-3.5 py-2.5 pr-10 text-sm rounded-lg border @error('current_password') border-red-400 @else border-slate-300 @enderror focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-teal-500"
                            placeholder="Masukkan password sementara">
                        <button type="button" onclick="togglePwd('current_password', this)" aria-label="Tampilkan password"
                            class="absolute inset-y-0 right-0 px-3 text-slate-400 hover:text-slate-600">
                            <i class="fas fa-eye text-xs"></i>
                        </button>
                    </div>
                    @error('current_password')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password" class="block text-xs font-semibold text-slate-700 mb-1.5">Password Baru</label>
                    <div class="relative">
                        <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password"
                            class="w-full px-3.5 py-2.5 pr-10 text-sm rounded-lg border @error('password') border-red-400 @else border-slate-300 @enderror focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-teal-500"
                            placeholder="Minimal 8 karakter">
                        <button type="button" onclick="togglePwd('password', this)" aria-label="Tampilkan password"
                            class="absolute inset-y-0 right-0 px-3 text-slate-400 hover:text-slate-600">
                            <i class="fas fa-eye text-xs"></i>
                        </button>
                    </div>
                    @error('password')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password_confirmation" class="block text-xs font-semibold text-slate-700 mb-1.5">Konfirmasi Password Baru</label>
                    <div class="relative">
                        <input type="password" id="password_confirmation" name="password_confirmation" required minlength="8" autocomplete="new-password"
                            class="w-full px-3.5 py-2.5 pr-10 text-sm rounded-lg border border-slate-300 focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-teal-500"
                            placeholder="Ulangi password baru">
                        <button type="button" onclick="togglePwd('password_confirmation', this)" aria-label="Tampilkan password"
                            class="absolute inset-y-0 right-0 px-3 text-slate-400 hover:text-slate-600">
                            <i class="fas fa-eye text-xs"></i>
                        </button>
                    </div>
                </div>

                <button type="submit"
                    class="w-full py-2.5 px-4 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold transition-colors flex items-center justify-center gap-2">
                    <i class="fas fa-check text-xs"></i>
                    <span>Simpan Password Baru</span>
                </button>
            </form>

            <div class="mt-5 pt-4 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
                <span>Login sebagai <strong class="text-slate-700">{{ $user->username }}</strong></span>
                <form action="{{ route('logout') }}" method="POST">
                    @csrf
                    <button type="submit" class="text-red-600 hover:text-red-700 font-medium">
                        <i class="fas fa-right-from-bracket mr-1"></i>Keluar
                    </button>
                </form>
            </div>
        </div>
    </main>

    <script>
        function togglePwd(id, btn) {
            const input = document.getElementById(id);
            const icon = btn.querySelector('i');
            if (!input || !icon) return;
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            icon.classList.toggle('fa-eye', !show);
            icon.classList.toggle('fa-eye-slash', show);
        }
    </script>
</body>

</html>

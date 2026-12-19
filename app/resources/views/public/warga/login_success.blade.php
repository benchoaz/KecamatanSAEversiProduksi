<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Link Terkirim - Beniwijaya.id</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Plus Jakarta Sans', 'sans-serif'],
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
    </style>
</head>

<body class="bg-slate-50 min-h-screen flex items-center justify-center relative overflow-hidden">
    <div class="fixed inset-0 z-0 pointer-events-none">
        <div class="absolute top-1/2 left-1/2 w-[800px] h-[800px] bg-teal-400/20 rounded-full blur-[100px] -translate-x-1/2 -translate-y-1/2 animate-pulse"></div>
    </div>

    <div class="w-full max-w-md p-6 relative z-10 text-center">
        <!-- Status Icon (static, no infinite spinner) -->
        <div class="w-24 h-24 bg-white rounded-full shadow-[0_0_40px_rgba(20,184,166,0.25)] mx-auto flex items-center justify-center mb-6 relative border-4 border-teal-100">
            <i class="fas fa-check-circle text-5xl text-teal-500 drop-shadow-md"></i>
        </div>

        <h1 class="text-3xl font-black text-slate-800 mb-3 tracking-tight">Link Terkirim!</h1>
        <p class="text-slate-500 font-medium text-sm leading-relaxed mb-6 px-4">
            Tautan akses pribadi sudah dikirim ke WhatsApp Anda. Silakan cek pesan masuk untuk langsung masuk ke dashboard.
        </p>

        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-100 flex items-start gap-4 text-left mb-4">
            <div class="mt-1 w-8 h-8 rounded-full bg-blue-50 flex items-center justify-center flex-shrink-0">
                <i class="fas fa-info-circle text-blue-500 text-sm"></i>
            </div>
            <div>
                <h3 class="font-bold text-sm text-slate-800 mb-1">Sudah Terdaftar?</h3>
                <p class="text-xs text-slate-500 leading-relaxed">Cek pesan masuk WhatsApp Anda dan ketuk tautan aman tersebut untuk masuk otomatis tanpa kata sandi atau PIN.</p>
            </div>
        </div>

        <div class="bg-white p-5 rounded-2xl shadow-sm border border-amber-100 text-left mb-8">
            <h3 class="font-bold text-sm text-slate-800 mb-1 flex items-center gap-2">
                <i class="fas fa-store text-amber-500"></i> Belum Menerima Pesan?
            </h3>
            <p class="text-xs text-slate-500 leading-relaxed mb-4">
                Jika pesan tidak masuk dalam 1–2 menit, pastikan nomor sudah benar atau daftarkan usaha/jasa Anda terlebih dahulu.
            </p>
            <div class="grid grid-cols-2 gap-3">
                <a href="{{ route('umkm_rakyat.create') }}"
                   class="text-[11px] bg-blue-600 text-white px-3 py-2.5 rounded-xl font-bold hover:bg-blue-700 transition-colors text-center flex items-center justify-center gap-1.5">
                    <i class="fas fa-plus-circle"></i> Buka Toko UMKM
                </a>
                <a href="{{ route('economy.create') }}"
                   class="text-[11px] bg-indigo-50 border border-indigo-200 text-indigo-700 px-3 py-2.5 rounded-xl font-bold hover:bg-indigo-100 transition-colors text-center flex items-center justify-center gap-1.5">
                    <i class="fas fa-briefcase"></i> Daftar Jasa
                </a>
            </div>
        </div>

        <div class="flex items-center justify-center gap-6">
            <a href="{{ route('portal_warga.login') }}" class="font-bold text-slate-500 hover:text-blue-600 text-sm flex items-center gap-2 transition-colors">
                <i class="fas fa-redo text-xs"></i> Coba Nomor Lain
            </a>
            <a href="{{ route('landing') }}" class="font-bold text-slate-400 hover:text-slate-600 text-sm flex items-center gap-2 transition-colors">
                <i class="fas fa-arrow-left"></i> Beranda
            </a>
        </div>
    </div>
</body>
</html>

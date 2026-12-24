@auth
<form id="sessionAutoLogoutForm" action="{{ route('logout') }}" method="POST" style="display:none;">
    @csrf
</form>

<div id="sessionTimeoutModal"
     role="alertdialog"
     aria-modal="true"
     aria-labelledby="sessionTimeoutTitle"
     aria-describedby="sessionTimeoutDesc"
     class="hidden"
     style="position:fixed;inset:0;z-index:100005;background:rgba(15,23,42,0.6);display:none;align-items:center;justify-content:center;padding:16px;">
    <div style="background:#ffffff;color:#0f172a;border:2px solid #047857;border-radius:16px;max-width:420px;width:100%;padding:24px;box-shadow:0 20px 45px rgba(0,0,0,0.3);">
        <h2 id="sessionTimeoutTitle" style="margin:0 0 8px 0;font-size:18px;font-weight:800;color:#0f172a;">
            Sesi Login Akan Berakhir
        </h2>
        <p id="sessionTimeoutDesc" style="margin:0 0 16px 0;font-size:14px;line-height:1.5;color:#334155;">
            Demi keamanan, akun Anda akan keluar otomatis karena tidak ada aktivitas dalam
            <strong id="sessionTimeoutCountdown" aria-live="polite" style="color:#b91c1c;">2:00</strong>.
        </p>
        <div style="display:flex;gap:10px;justify-content:flex-end;flex-wrap:wrap;">
            <button type="button" id="sessionLogoutNowBtn"
                    style="min-height:44px;padding:0 16px;border-radius:10px;border:1px solid #cbd5e1;background:#ffffff;color:#b91c1c;font-weight:700;cursor:pointer;">
                Keluar Sekarang
            </button>
            <button type="button" id="sessionStayBtn"
                    style="min-height:44px;padding:0 18px;border-radius:10px;border:none;background:#047857;color:#ffffff;font-weight:700;cursor:pointer;">
                Lanjutkan Sesi
            </button>
        </div>
    </div>
</div>

<script>
    window.__SESSION_TIMEOUT__ = {
        lifetimeMinutes: {{ (int) config('session.lifetime', 60) }},
        logoutUrl: @json(route('logout')),
        loginUrl: @json(route('login')),
    };
</script>
<script src="{{ asset('js/session-timeout.js') }}?v=20261224" defer></script>
@endauth

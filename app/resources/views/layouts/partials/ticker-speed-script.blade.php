@once
    <script>
        (function () {
            const SPEED_PX_PER_SEC = @json(\App\Models\Announcement::TICKER_SPEED_PX_PER_SEC);
            const SPEED_LABELS = @json(\App\Models\Announcement::TICKER_SPEED_SHORT_LABELS);
            const SPEED_ORDER = ['slow', 'normal', 'fast'];

            function calibrateTicker(track) {
                if (!track) return;
                const wrap = track.parentElement;
                const groups = track.querySelectorAll('.ticker-group');
                if (groups.length < 2) return;

                groups.forEach(function (g) {
                    g.style.minWidth = '';
                });

                const wrapWidth = wrap ? wrap.clientWidth : 0;
                const firstWidth = groups[0].offsetWidth;
                if (wrapWidth > 0 && firstWidth < wrapWidth) {
                    groups.forEach(function (g) {
                        g.style.minWidth = wrapWidth + 'px';
                    });
                }

                const speedKey = SPEED_PX_PER_SEC[track.dataset.tickerSpeed] ? track.dataset.tickerSpeed : 'slow';
                const pxPerSec = SPEED_PX_PER_SEC[speedKey];
                const halfWidth = track.scrollWidth / 2;
                if (halfWidth > 0) {
                    const duration = Math.max(8, halfWidth / pxPerSec);
                    const durationStr = duration.toFixed(2) + 's';
                    track.style.setProperty('--ticker-duration', durationStr);
                    track.style.animationDuration = durationStr;
                }
            }

            function calibrateAllTickers() {
                document.querySelectorAll('.js-announcement-ticker').forEach(calibrateTicker);
            }

            window.besukCycleTickerSpeed = function (btn) {
                if (!btn) return;
                let track = null;
                if (btn.dataset.target) {
                    track = document.querySelector(btn.dataset.target);
                }
                if (!track) {
                    const container = btn.closest('.js-ticker-container');
                    track = container ? container.querySelector('.js-announcement-ticker') : null;
                }
                if (!track) return;

                const current = SPEED_ORDER.indexOf(track.dataset.tickerSpeed);
                const next = SPEED_ORDER[(current + 1) % SPEED_ORDER.length];
                track.dataset.tickerSpeed = next;
                calibrateTicker(track);

                const labelText = SPEED_LABELS[next] || next;
                const labelEl = btn.querySelector('.js-ticker-speed-label');
                if (labelEl) {
                    labelEl.textContent = labelText;
                } else {
                    btn.textContent = labelText;
                }
                btn.setAttribute('aria-label', 'Kecepatan teks berjalan: ' + labelText + '. Klik untuk mengganti kecepatan.');
            };

            let resizeTimer = null;
            window.addEventListener('resize', function () {
                clearTimeout(resizeTimer);
                resizeTimer = setTimeout(calibrateAllTickers, 150);
            });

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', calibrateAllTickers);
            } else {
                calibrateAllTickers();
            }
            window.addEventListener('load', calibrateAllTickers);
        })();
    </script>
@endonce

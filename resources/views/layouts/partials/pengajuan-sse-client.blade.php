@auth
@php
    $user = auth()->user();
    $canStreamPengajuan = $user && (
        $user->can('gomsn.pengajuan.approve_atasan') ||
        $user->can('gomsn.pengajuan.approve_finance') ||
        $user->hasRole(['atasan', 'atasan_noc', 'atasan_teknik', 'atasan_umum', 'manager_teknisi', 'finance', 'super_admin', 'admin'])
    );
    $isAtasanRole = $user && (
        $user->can('gomsn.pengajuan.approve_atasan') ||
        $user->hasRole(['atasan', 'atasan_noc', 'atasan_teknik', 'atasan_umum', 'manager_teknisi', 'super_admin', 'admin'])
    );
    $isFinanceRole = $user && (
        $user->can('gomsn.pengajuan.approve_finance') ||
        $user->hasRole(['finance', 'super_admin'])
    );
@endphp
@if ($canStreamPengajuan)
<script>
    (function() {
        if (!window.EventSource) return;

        const isUserAtasan = {{ $isAtasanRole ? 'true' : 'false' }};
        const isUserFinance = {{ $isFinanceRole ? 'true' : 'false' }};

        let es = null;
        let reconnectTimer = null;

        function updateBadge(elId, count) {
            if (count === undefined || count === null) return;
            const el = document.getElementById(elId);
            if (el) {
                const numericCount = parseInt(count, 10);
                // Only update innerText if it's not a tiny dot indicator
                if (!el.classList.contains('w-2.5') && !el.classList.contains('w-2')) {
                    el.innerText = count;
                }
                if (numericCount > 0) {
                    el.classList.remove('hidden');
                } else {
                    el.classList.add('hidden');
                }
            }
        }

        function initSSE() {
            if (es) {
                try { es.close(); } catch(e) {}
                es = null;
            }

            try {
                es = new EventSource("{{ route('gomsn.pengajuan.live-stream') }}");

                es.addEventListener('sync', function(e) {
                    try {
                        const data = JSON.parse(e.data);
                        updateBadge('nav-badge-atasan-pengajuan', data.badge_atasan);
                        updateBadge('nav-badge-finance-pengajuan', data.badge_finance);

                        if (isUserAtasan) {
                            updateBadge('mobile-nav-badge-pengajuan', data.badge_atasan);
                        } else if (isUserFinance) {
                            updateBadge('mobile-nav-badge-pengajuan', data.badge_finance);
                        }
                    } catch(err) {}
                });

                es.addEventListener('pengajuan_atasan', function(e) {
                    try {
                        const data = JSON.parse(e.data);
                        updateBadge('nav-badge-atasan-pengajuan', data.badge_atasan);
                        if (isUserAtasan) {
                            updateBadge('mobile-nav-badge-pengajuan', data.badge_atasan);
                        }
                        
                        // Dispatch custom event for views to update table/cards without refresh
                        window.dispatchEvent(new CustomEvent('live-pengajuan-atasan', { detail: data }));
                    } catch(err) {}
                });

                es.addEventListener('pengajuan_finance', function(e) {
                    try {
                        const data = JSON.parse(e.data);
                        updateBadge('nav-badge-finance-pengajuan', data.badge_finance);
                        if (!isUserAtasan && isUserFinance) {
                            updateBadge('mobile-nav-badge-pengajuan', data.badge_finance);
                        }
                        
                        // Dispatch custom event for views to update table/cards without refresh
                        window.dispatchEvent(new CustomEvent('live-pengajuan-finance', { detail: data }));
                    } catch(err) {}
                });

                es.onerror = function() {
                    try { es.close(); } catch(e) {}
                    es = null;
                    clearTimeout(reconnectTimer);
                    reconnectTimer = setTimeout(initSSE, 3500);
                };
            } catch(e) {
                clearTimeout(reconnectTimer);
                reconnectTimer = setTimeout(initSSE, 5000);
            }
        }

        if (document.readyState === 'complete' || document.readyState === 'interactive') {
            initSSE();
        } else {
            document.addEventListener('DOMContentLoaded', initSSE);
        }
    })();
</script>
@endif
@endauth

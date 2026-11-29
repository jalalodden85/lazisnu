<!-- Notification Bell Dropdown (Google Chrome Real-time Alert) -->
<li class="nav-item dropdown notifications-menu mr-2" id="chrome-notification-dropdown">
    <a class="nav-link text-white position-relative" data-toggle="dropdown" href="#" aria-expanded="false" title="Pusat Notifikasi">
        <i class="far fa-bell fa-lg"></i>
        <span class="badge badge-warning navbar-badge font-weight-bold" id="chrome-notif-badge" style="display: none; font-size: 0.65rem; top: 4px; right: 4px;">0</span>
    </a>
    <div class="dropdown-menu dropdown-menu-lg dropdown-menu-right shadow-lg p-0" style="min-width: 330px; max-width: 380px; border-radius: 8px; overflow: hidden;">
        <!-- Header -->
        <div class="dropdown-header bg-success text-white py-2 px-3 d-flex justify-content-between align-items-center">
            <span class="font-weight-bold" id="chrome-notif-header">
                <i class="fas fa-bell mr-1"></i> <span id="chrome-notif-count-text">0 Notifikasi Baru</span>
            </span>
            <button type="button" id="btn-mark-all-read" class="btn btn-xs btn-outline-light" style="display: none;" title="Tandai semua telah dibaca">
                <i class="fas fa-check-double mr-1"></i> Baca Semua
            </button>
        </div>

        <!-- Permission Request Banner (if Chrome permission not yet granted) -->
        <div id="chrome-permission-banner" class="bg-light p-2 border-bottom text-center" style="display: none;">
            <p class="small text-muted mb-1">
                <i class="fab fa-chrome text-primary mr-1"></i> Aktifkan notifikasi desktop Google Chrome untuk menerima alert donasi & setoran seketika.
            </p>
            <button type="button" id="btn-request-chrome-permission" class="btn btn-xs btn-primary font-weight-bold">
                <i class="fas fa-shield-alt mr-1"></i> Izinkan Notifikasi Chrome
            </button>
        </div>

        <!-- Notification List Container -->
        <div id="chrome-notif-list" style="max-height: 320px; overflow-y: auto;">
            <div class="p-3 text-center text-muted small" id="chrome-notif-empty">
                <i class="fas fa-check-circle text-success mb-2 d-block fa-2x"></i>
                Tidak ada notifikasi baru saat ini.
            </div>
        </div>

        <!-- Footer Actions -->
        <div class="dropdown-divider m-0"></div>
        <div class="p-2 bg-light d-flex justify-content-between align-items-center">
            <button type="button" id="btn-test-notification" class="btn btn-xs btn-outline-secondary" title="Kirim notifikasi uji coba ke browser Chrome">
                <i class="fas fa-vial mr-1"></i> Tes Chrome Alert
            </button>
            <span class="small text-muted" id="chrome-permission-status">
                <i class="fab fa-chrome mr-1"></i> <span class="badge badge-secondary" id="chrome-status-badge">Memeriksa...</span>
            </span>
        </div>
    </div>
</li>

<script>
(function() {
    const unreadUrl = "{{ route('notifications.unread-realtime') }}";
    const markAllUrl = "{{ route('notifications.mark-all-read') }}";
    const testNotifUrl = "{{ route('notifications.send-test') }}";
    const csrfToken = "{{ csrf_token() }}";
    const lazisnuIcon = "{{ asset('logo_lazisnu_lmg.png') }}";

    // Cache seen notification IDs to prevent repeating Chrome OS popups across tabs & reloads
    const STORAGE_KEY = 'koinnu_chrome_notifs_seen';
    function getSeenIds() {
        try {
            return JSON.parse(localStorage.getItem(STORAGE_KEY) || '[]');
        } catch(e) {
            return [];
        }
    }
    function saveSeenId(id) {
        try {
            const seen = getSeenIds();
            if (!seen.includes(id)) {
                seen.push(id);
                // Keep max 100 recent IDs
                if (seen.length > 100) seen.shift();
                localStorage.setItem(STORAGE_KEY, JSON.stringify(seen));
            }
        } catch(e) {}
    }

    // Audio Chime Generator using standard Web Audio API (Zero external mp3 dependency)
    function playNotificationChime() {
        try {
            const AudioContext = window.AudioContext || window.webkitAudioContext;
            if (!AudioContext) return;
            const ctx = new AudioContext();
            
            const now = ctx.currentTime;
            // Tone 1: 587.33 Hz (D5)
            const osc1 = ctx.createOscillator();
            const gain1 = ctx.createGain();
            osc1.type = 'sine';
            osc1.frequency.setValueAtTime(587.33, now);
            gain1.gain.setValueAtTime(0.15, now);
            gain1.gain.exponentialRampToValueAtTime(0.001, now + 0.25);
            osc1.connect(gain1);
            gain1.connect(ctx.destination);
            osc1.start(now);
            osc1.stop(now + 0.25);

            // Tone 2: 880 Hz (A5)
            const osc2 = ctx.createOscillator();
            const gain2 = ctx.createGain();
            osc2.type = 'sine';
            osc2.frequency.setValueAtTime(880, now + 0.12);
            gain2.gain.setValueAtTime(0.2, now + 0.12);
            gain2.gain.exponentialRampToValueAtTime(0.001, now + 0.45);
            osc2.connect(gain2);
            gain2.connect(ctx.destination);
            osc2.start(now + 0.12);
            osc2.stop(now + 0.45);
        } catch (err) {
            // Audio context might be restricted before first user interaction
        }
    }

    // Update permission status badges
    function updatePermissionUI() {
        const statusBadge = document.getElementById('chrome-status-badge');
        const permBanner = document.getElementById('chrome-permission-banner');
        if (!('Notification' in window)) {
            if (statusBadge) {
                statusBadge.className = 'badge badge-danger';
                statusBadge.textContent = 'Tidak Didukung';
            }
            if (permBanner) permBanner.style.display = 'none';
            return;
        }

        if (Notification.permission === 'granted') {
            if (statusBadge) {
                statusBadge.className = 'badge badge-success';
                statusBadge.textContent = 'Aktif';
            }
            if (permBanner) permBanner.style.display = 'none';
        } else if (Notification.permission === 'denied') {
            if (statusBadge) {
                statusBadge.className = 'badge badge-danger';
                statusBadge.textContent = 'Diblokir';
            }
            if (permBanner) {
                permBanner.style.display = 'block';
                permBanner.innerHTML = '<span class="text-danger small"><i class="fas fa-exclamation-triangle mr-1"></i> Notifikasi diblokir di setelan Chrome browser Anda.</span>';
            }
        } else {
            if (statusBadge) {
                statusBadge.className = 'badge badge-warning';
                statusBadge.textContent = 'Belum Aktif';
            }
            if (permBanner) permBanner.style.display = 'block';
        }
    }

    // Request Chrome Notification Permission
    function requestChromePermission() {
        if (!('Notification' in window)) {
            alert('Browser ini tidak mendukung HTML5 Web Notifications.');
            return;
        }

        Notification.requestPermission().then(function(permission) {
            updatePermissionUI();
            if (permission === 'granted') {
                showNativeChromeNotification({
                    id: 'welcome-' + Date.now(),
                    title: '🟢 Notifikasi Google Chrome Aktif!',
                    message: 'Anda akan menerima pemberitahuan setiap ada Donasi Online atau Setoran Koin yang masuk.',
                    url: '{{ route("dashboard") }}',
                    open_url: '{{ route("dashboard") }}',
                    icon: lazisnuIcon
                }, false);
            }
        });
    }

    // Trigger Desktop Google Chrome Notification
    function showNativeChromeNotification(item, playSound = true) {
        if (!('Notification' in window) || Notification.permission !== 'granted') {
            return;
        }

        try {
            const options = {
                body: item.message,
                icon: item.icon || lazisnuIcon,
                badge: lazisnuIcon,
                tag: 'koinnu-' + item.id,
                requireInteraction: false
            };

            const notif = new Notification(item.title, options);
            if (playSound) {
                playNotificationChime();
            }

            notif.onclick = function(e) {
                e.preventDefault();
                window.focus();
                if (item.open_url) {
                    window.location.href = item.open_url;
                }
                notif.close();
            };
        } catch(e) {
            console.warn('Gagal menampilkan notifikasi Chrome:', e);
        }
    }

    // Render list in dropdown
    function renderNotifications(data) {
        const badge = document.getElementById('chrome-notif-badge');
        const countText = document.getElementById('chrome-notif-count-text');
        const listContainer = document.getElementById('chrome-notif-list');
        const markAllBtn = document.getElementById('btn-mark-all-read');

        const count = data.unread_count || 0;
        const items = data.notifications || [];

        if (count > 0) {
            badge.textContent = count > 99 ? '99+' : count;
            badge.style.display = 'inline-block';
            countText.textContent = count + ' Notifikasi Baru';
            if (markAllBtn) markAllBtn.style.display = 'inline-block';
        } else {
            badge.style.display = 'none';
            countText.textContent = '0 Notifikasi Baru';
            if (markAllBtn) markAllBtn.style.display = 'none';
        }

        if (items.length === 0) {
            listContainer.innerHTML = `
                <div class="p-3 text-center text-muted small" id="chrome-notif-empty">
                    <i class="fas fa-check-circle text-success mb-2 d-block fa-2x"></i>
                    Tidak ada notifikasi baru saat ini.
                </div>
            `;
            return;
        }

        let html = '';
        const seenIds = getSeenIds();
        let hasNewUnseen = false;

        items.forEach(function(item) {
            const isSetoran = item.type === 'koin_setoran';
            const iconClass = isSetoran ? 'fa-coins text-warning' : 'fa-hand-holding-heart text-info';
            const bgClass = isSetoran ? 'bg-light' : 'bg-light';

            html += `
                <a href="${item.open_url}" class="dropdown-item d-flex align-items-start py-2 px-3 border-bottom ${bgClass}" style="white-space: normal;">
                    <div class="mr-3 mt-1">
                        <span class="btn btn-sm btn-light rounded-circle shadow-sm" style="width: 32px; height: 32px; padding: 4px;">
                            <i class="fas ${iconClass}"></i>
                        </span>
                    </div>
                    <div class="flex-grow-1">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="font-weight-bold text-dark small">${item.title}</span>
                            <span class="text-muted" style="font-size: 0.7rem;"><i class="far fa-clock mr-1"></i>${item.created_at}</span>
                        </div>
                        <p class="text-secondary small mb-0 line-clamp-2" style="font-size: 0.78rem; line-height: 1.25;">
                            ${item.message}
                        </p>
                    </div>
                </a>
            `;

            // If this item hasn't been shown as a Chrome native notification yet, fire it!
            if (!seenIds.includes(item.id)) {
                hasNewUnseen = true;
                saveSeenId(item.id);
                showNativeChromeNotification(item, true);
            }
        });

        listContainer.innerHTML = html;
    }

    // Fetch realtime unread notifications
    let isFetching = false;
    function fetchUnreadNotifications() {
        if (isFetching) return;
        isFetching = true;

        fetch(unreadUrl, {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(res => res.json())
        .then(data => {
            if (data && data.success) {
                renderNotifications(data);
            }
        })
        .catch(err => {
            console.debug('Polling notifikasi dijeda sementara:', err);
        })
        .finally(() => {
            isFetching = false;
        });
    }

    // Bind event listeners
    document.addEventListener('DOMContentLoaded', function() {
        updatePermissionUI();

        // 1. Initial fetch on load
        fetchUnreadNotifications();

        // 2. Poll every 15 seconds
        setInterval(fetchUnreadNotifications, 15000);

        // 3. Permission request button
        const btnRequest = document.getElementById('btn-request-chrome-permission');
        if (btnRequest) {
            btnRequest.addEventListener('click', function(e) {
                e.preventDefault();
                requestChromePermission();
            });
        }

        // 4. Mark all as read button
        const btnMarkAll = document.getElementById('btn-mark-all-read');
        if (btnMarkAll) {
            btnMarkAll.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();

                fetch(markAllUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                })
                .then(res => res.json())
                .then(data => {
                    if (data && data.success) {
                        fetchUnreadNotifications();
                    }
                })
                .catch(err => console.error(err));
            });
        }

        // 5. Test notification button
        const btnTest = document.getElementById('btn-test-notification');
        if (btnTest) {
            btnTest.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();

                // If permission is not granted yet, request it first
                if ('Notification' in window && Notification.permission !== 'granted') {
                    Notification.requestPermission().then(function(perm) {
                        updatePermissionUI();
                        if (perm === 'granted') {
                            triggerSendTest();
                        } else {
                            alert('Silakan izinkan notifikasi di browser Google Chrome Anda terlebih dahulu.');
                        }
                    });
                    return;
                }

                triggerSendTest();
            });
        }

        function triggerSendTest() {
            btnTest.disabled = true;
            btnTest.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Mengirim...';

            fetch(testNotifUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(res => res.json())
            .then(data => {
                btnTest.disabled = false;
                btnTest.innerHTML = '<i class="fas fa-vial mr-1"></i> Tes Chrome Alert';
                if (data && data.success) {
                    fetchUnreadNotifications();
                }
            })
            .catch(err => {
                btnTest.disabled = false;
                btnTest.innerHTML = '<i class="fas fa-vial mr-1"></i> Tes Chrome Alert';
                console.error(err);
            });
        }
    });
})();
</script>

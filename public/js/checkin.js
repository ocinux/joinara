// MVP-6 owner check-in: camera scan via native BarcodeDetector, idempotent POST, manual fallback, 10s polling.
(function () {
    var cfg = window.checkinConfig;
    var video = document.getElementById('camera');
    var toggle = document.getElementById('camera-toggle');
    var hint = document.getElementById('camera-hint');
    var cameraError = document.getElementById('camera-error');
    var panel = document.getElementById('result-panel');
    var scanAgain = document.getElementById('scan-again');
    var retryButton = document.getElementById('retry-checkin');
    var searchInput = document.getElementById('guest-search');

    var stream = null;
    var detector = null;
    var loop = null;
    var lastScan = null;
    var pending = false;

    var TITLES = { created: 'Hadir tercatat', already: 'Sudah tercatat hadir', unknown: 'QR tidak dikenali', failed: 'Gagal mengirim' };
    var ICONS = { created: '\u2713', already: '\u21BB', unknown: '\u2715', failed: '\u2715' };

    function setConnection() {
        var badge = document.getElementById('connection-badge');
        var text = document.getElementById('connection-text');
        var online = navigator.onLine;
        badge.className = 'conn-badge ' + (online ? 'conn-online' : 'conn-offline');
        text.textContent = online ? 'Online' : 'Koneksi lemah';
    }

    function showPanel(kind, message) {
        panel.className = 'result-panel result-' + kind;
        panel.textContent = '';
        var heading = document.createElement('h3');
        heading.textContent = (ICONS[kind] ? ICONS[kind] + ' ' : '') + TITLES[kind];
        panel.appendChild(heading);
        if (message) {
            var p = document.createElement('p');
            p.textContent = message;
            panel.appendChild(p);
        }
        scanAgain.hidden = kind !== 'created' && kind !== 'already';
        retryButton.hidden = kind !== 'failed';
    }

    function stopCamera() {
        if (loop) { cancelAnimationFrame(loop); loop = null; }
        if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
        video.srcObject = null;
        toggle.textContent = 'Mulai Scan';
        toggle.classList.remove('outline');
    }

    function cameraUnavailable(message) {
        cameraError.textContent = message;
        cameraError.hidden = false;
        if (searchInput) searchInput.focus();
    }

    async function startCamera() {
        if (!('BarcodeDetector' in window)) {
            cameraUnavailable('Perangkat ini tidak mendukung scan QR. Gunakan pencarian nama di bawah.');
            return;
        }
        cameraError.hidden = true;
        toggle.disabled = true;
        toggle.textContent = 'Meminta izin kamera...';

        try {
            stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
            video.srcObject = stream;
            await video.play();
            detector = new window.BarcodeDetector({ formats: ['qr_code'] });
            toggle.disabled = false;
            toggle.textContent = 'Jeda';
            toggle.classList.add('outline');
            hint.textContent = 'Arahkan kamera ke QR undangan tamu.';
            loop = requestAnimationFrame(tick);
        } catch (error) {
            toggle.disabled = false;
            stopCamera();
            cameraUnavailable(error && error.name === 'NotAllowedError'
                ? 'Izin kamera ditolak. Gunakan pencarian nama di bawah.'
                : 'Kamera tidak bisa diakses. Gunakan pencarian nama di bawah.');
        }
    }

    async function tick() {
        if (!stream || pending) return;
        try {
            var found = await detector.detect(video);
            if (found.length && found[0].rawValue) {
                await submit({ code: found[0].rawValue, method: 'qr' });
                return;
            }
        } catch (error) {
            // Frame not ready yet; keep scanning.
        }
        loop = requestAnimationFrame(tick);
    }

    async function submit(payload) {
        if (pending) return false;
        pending = true;
        lastScan = payload;
        panel.className = 'result-panel result-pending';
        panel.textContent = 'Memproses...';

        var controller = new AbortController();
        var timer = setTimeout(function () { controller.abort(); }, cfg.timeoutMs);

        try {
            var response = await fetch(cfg.endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': cfg.csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(payload),
                signal: controller.signal
            });
            clearTimeout(timer);

            if (response.status === 404) {
                showPanel('unknown', 'QR tidak dikenali. Coba cari nama manual di bawah.');
                if (searchInput) searchInput.focus();
                return false;
            }
            if (!response.ok) throw new Error('HTTP ' + response.status);

            var data = await response.json();
            if (data.status === 'already') {
                showPanel('already', data.guest + ' sudah check-in pukul ' + data.time + '. Tidak ada perubahan.');
            } else {
                showPanel('created', data.guest + ', pukul ' + data.time + '.');
            }
            updateLive(data);
            return true;
        } catch (error) {
            clearTimeout(timer);
            showPanel('failed', 'Jaringan lambat atau terputus. Coba lagi.');
            return false;
        } finally {
            pending = false;
            setConnection();
        }
    }

    function updateLive(data) {
        if (typeof data.attended === 'number') {
            document.getElementById('attended-counter').textContent =
                'Hadir: ' + data.attended + ' dari ' + data.total + ' tamu';
        }
        if (!Array.isArray(data.recent)) return;
        var list = document.getElementById('attended-recent');
        list.textContent = '';
        if (!data.recent.length) {
            var empty = document.createElement('li');
            empty.className = 'checkin-note';
            empty.textContent = 'Belum ada tamu yang check-in.';
            list.appendChild(empty);
            return;
        }
        data.recent.forEach(function (entry) {
            var li = document.createElement('li');
            var time = document.createElement('time');
            time.textContent = entry.time;
            li.appendChild(time);
            li.appendChild(document.createTextNode(' ' + entry.name));
            list.appendChild(li);
        });
    }

    toggle.addEventListener('click', function () {
        if (stream) { stopCamera(); hint.textContent = 'Scan dijeda.'; } else { startCamera(); }
    });

    scanAgain.addEventListener('click', function () {
        panel.className = 'result-panel';
        panel.textContent = 'Siap scan. Arahkan kamera ke QR undangan tamu.';
        scanAgain.hidden = true;
        retryButton.hidden = true;
        lastScan = null;
        if (!stream) { startCamera(); } else if (!loop) { loop = requestAnimationFrame(tick); }
    });

    retryButton.addEventListener('click', function () {
        if (lastScan) submit(lastScan);
    });

    document.addEventListener('click', function (event) {
        var button = event.target.closest('.js-checkin');
        if (!button) return;
        button.disabled = true;
        button.textContent = 'Memproses...';
        submit({ guest_id: Number(button.dataset.guestId), method: 'manual' }).then(function (ok) {
            if (!ok) { button.disabled = false; button.textContent = 'Tandai Hadir'; return; }
            var badge = document.createElement('span');
            badge.className = 'badge-present';
            badge.textContent = 'Sudah hadir';
            button.replaceWith(badge);
        });
    });

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') stopCamera();
    });
    window.addEventListener('pagehide', stopCamera);
    window.addEventListener('online', setConnection);
    window.addEventListener('offline', setConnection);

    setConnection();
    setInterval(function () {
        if (document.visibilityState !== 'visible' || !navigator.onLine) return;
        fetch(cfg.statusUrl, { headers: { 'Accept': 'application/json' } })
            .then(function (response) { return response.ok ? response.json() : null; })
            .then(function (data) { if (data) updateLive(data); })
            .catch(function () { /* keep last known data */ });
    }, cfg.pollMs);
})();
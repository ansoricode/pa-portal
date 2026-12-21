(() => {
    const codeInput = document.getElementById('checkin_code');
    const startButton = document.getElementById('start-queue-scanner');
    const stopButton = document.getElementById('stop-queue-scanner');
    const scanner = document.getElementById('queue-scanner');
    const video = document.getElementById('queue-scanner-video');
    const status = document.getElementById('queue-scanner-status');
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d', {willReadFrequently: true});
    let stream = null;
    let timer = null;
    let session = 0;

    function applyScannedQueueCode() {
        const fragment = location.hash.slice(1);
        if (/^[A-Za-z0-9]{48}$/.test(fragment)) {
            codeInput.value = fragment;
            history.replaceState(null, '', location.pathname + location.search);
            codeInput.focus();
        }
    }

    function stopScanner() {
        session++;
        clearTimeout(timer);
        if (stream) {
            stream.getTracks().forEach(track => track.stop());
            stream = null;
        }
        video.srcObject = null;
        scanner.hidden = true;
        startButton.disabled = false;
    }

    function extractCode(value) {
        if (/^[A-Za-z0-9]{48}$/.test(value)) {
            return value;
        }

        try {
            const url = new URL(value);
            const path = location.pathname.replace(/\/$/, '');
            const code = url.hash.slice(1);
            if (['http:', 'https:'].includes(url.protocol)
                && url.pathname.replace(/\/$/, '') === path
                && /^[A-Za-z0-9]{48}$/.test(code)) {
                return code;
            }
        } catch (error) {
            if (!(error instanceof TypeError)) {
                throw error;
            }
        }
        return null;
    }

    function scanFrame() {
        if (!stream) {
            return;
        }
        try {
            if (video.readyState >= 2 && video.videoWidth && video.videoHeight) {
                const scale = Math.min(1, 960 / video.videoWidth);
                canvas.width = Math.round(video.videoWidth * scale);
                canvas.height = Math.round(video.videoHeight * scale);
                context.drawImage(video, 0, 0, canvas.width, canvas.height);
                const image = context.getImageData(0, 0, canvas.width, canvas.height);
                const result = jsQR(image.data, image.width, image.height);
                if (result) {
                    const code = extractCode(result.data);
                    if (code) {
                        stopScanner();
                        codeInput.value = code;
                        status.textContent = 'QR terbaca. Tekan Check-in hari ini untuk melanjutkan.';
                        codeInput.focus();
                        return;
                    }
                    status.textContent = 'QR ini bukan bukti antrean yang valid. Arahkan kamera ke QR pada bukti pendaftaran.';
                }
            }
            timer = setTimeout(scanFrame, 150);
        } catch (error) {
            stopScanner();
            status.textContent = 'Pemindaian gagal. Coba lagi atau masukkan kode secara manual.';
            console.error('Pemindaian QR gagal:', error);
        }
    }

    startButton.addEventListener('click', async () => {
        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            status.textContent = 'Kamera memerlukan koneksi HTTPS dan browser yang mendukungnya. Masukkan kode secara manual.';
            return;
        }
        if (typeof jsQR !== 'function' || !context) {
            status.textContent = 'Pemindai QR tidak tersedia. Muat ulang halaman atau masukkan kode secara manual.';
            return;
        }
        const currentSession = ++session;
        startButton.disabled = true;
        scanner.hidden = false;
        status.textContent = 'Meminta izin kamera. Izinkan akses kamera pada browser.';
        try {
            const camera = await navigator.mediaDevices.getUserMedia({video: {facingMode: {ideal: 'environment'}}, audio: false});
            if (currentSession !== session) {
                camera.getTracks().forEach(track => track.stop());
                return;
            }
            stream = camera;
            video.srcObject = stream;
            await video.play();
            if (currentSession !== session) {
                return;
            }
            status.textContent = 'Kamera aktif. Arahkan ke QR pada bukti pendaftaran.';
            scanFrame();
        } catch (error) {
            if (currentSession !== session) {
                return;
            }
            stopScanner();
            status.textContent = error.name === 'NotAllowedError'
                ? 'Izin kamera ditolak. Izinkan kamera di browser atau masukkan kode secara manual.'
                : 'Kamera tidak dapat dibuka. Periksa perangkat dan izin kamera, atau masukkan kode secara manual.';
        }
    });

    stopButton.addEventListener('click', () => {
        stopScanner();
        status.textContent = 'Kamera ditutup. Kode dapat dimasukkan secara manual.';
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && !scanner.hidden) {
            stopScanner();
            status.textContent = 'Kamera ditutup karena halaman tidak aktif. Buka kembali pemindai untuk melanjutkan.';
        }
    });
    window.addEventListener('pagehide', stopScanner);
    window.addEventListener('hashchange', applyScannedQueueCode);
    applyScannedQueueCode();
})();

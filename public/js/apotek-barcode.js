/* Single-scan camera mode, with manual/USB input available on every browser. */
(function () {
    'use strict';
    const open = document.getElementById('openBarcodeCamera');
    const close = document.getElementById('closeBarcodeCamera');
    const panel = document.getElementById('barcodeCameraPanel');
    const video = document.getElementById('barcodeVideo');
    const status = document.getElementById('barcodeStatus');
    if (!open || !close || !panel || !video || !status) return;

    let stream = null;
    let generation = 0;
    let timer = null;
    function stop() {
        generation++;
        clearTimeout(timer);
        if (stream) stream.getTracks().forEach(track => track.stop());
        stream = null;
        video.srcObject = null;
        panel.hidden = true;
        open.disabled = false;
    }

    open.addEventListener('click', async () => {
        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia || !('BarcodeDetector' in window)) {
            status.textContent = 'Kamera barcode tidak didukung browser ini. Gunakan kode manual atau scanner USB/Bluetooth.';
            return;
        }
        stop();
        const current = generation;
        open.disabled = true;
        panel.hidden = false;
        status.textContent = 'Meminta izin kamera…';
        try {
            const supported = await window.BarcodeDetector.getSupportedFormats();
            if (current !== generation) return;
            const formats = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'qr_code']
                .filter(format => supported.includes(format));
            if (!formats.length) throw new Error('Unsupported formats');
            const detector = new window.BarcodeDetector({formats});
            const acquired = await navigator.mediaDevices.getUserMedia({audio: false, video: {facingMode: {ideal: 'environment'}}});
            if (current !== generation) { acquired.getTracks().forEach(track => track.stop()); return; }
            stream = acquired;
            video.srcObject = stream;
            await video.play();
            if (current !== generation) return;
            status.textContent = 'Arahkan kamera ke barcode. Kamera berhenti setelah satu pemindaian.';
            async function detect() {
                if (current !== generation) return;
                try {
                    const results = await detector.detect(video);
                    if (current !== generation) return;
                    const found = results.find(result => result.rawValue);
                    if (found) {
                        stop();
                        video.dispatchEvent(new CustomEvent('barcode-detected', {detail: found.rawValue}));
                        return;
                    }
                    timer = setTimeout(detect, 200);
                } catch {
                    if (current === generation) {
                        stop();
                        status.textContent = 'Pemindaian kamera gagal. Gunakan kode manual atau scanner.';
                    }
                }
            }
            detect();
        } catch {
            if (current === generation) {
                stop();
                status.textContent = 'Kamera tidak dapat digunakan. Periksa izin kamera atau gunakan scanner manual.';
            }
        }
    });
    close.addEventListener('click', () => {
        stop();
        status.textContent = 'Kamera ditutup.';
    });
    window.addEventListener('pagehide', stop);
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && !panel.hidden) stop();
    });
}());

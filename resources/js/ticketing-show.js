// Extracted from ticketing/show.blade.php
const CFG = window.__TICKET_SHOW_CONFIG__ || {};
function onTicketingShowReady(fn) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', fn);
    } else {
        queueMicrotask(fn);
    }
}
function jointClosureModal() {
    return {
        namaClosure: '',
        jenisClosure: 'DOME',
        penempatanFisik: 'POLE',
        lat: '',
        lng: '',
        isGpsLoading: false,
        gpsStatus: '',
        gpsError: '',
        gpsAddress: '',
        gpsAccuracy: null,
        isNewCut: false,
        kapasitasAsal: 24,
        jumlahTubeAsal: 2,
        kapasitasJumper: 24,
        jumlahTubeJumper: 2,
        activeTubeAsal: 1,
        activeTubeJumper: 1,
        colors: [
            { num: 1, name: 'Biru', hex: '#3b82f6' },
            { num: 2, name: 'Oranye', hex: '#f97316' },
            { num: 3, name: 'Hijau', hex: '#22c55e' },
            { num: 4, name: 'Cokelat', hex: '#a16207' },
            { num: 5, name: 'Abu-abu', hex: '#94a3b8' },
            { num: 6, name: 'Putih', hex: '#f8fafc', isWhite: true },
            { num: 7, name: 'Merah', hex: '#ef4444' },
            { num: 8, name: 'Hitam', hex: '#0f172a', isBlack: true },
            { num: 9, name: 'Kuning', hex: '#eab308' },
            { num: 10, name: 'Ungu', hex: '#a855f7' },
            { num: 11, name: 'Pink', hex: '#ec4899' },
            { num: 12, name: 'Toska', hex: '#06b6d4' }
        ],
        matrix: [
            {
                tube_asal: 'Tube 1',
                core_asal: 1,
                core_asal_label: 'Core 1 (Biru)',
                tube_jumper: 'Tube 1',
                core_jumper: 1,
                core_jumper_label: 'Core 1 (Biru)',
                status: 'TERHUBUNG',
                loss: 0.02
            }
        ],

        init() {
            window.addEventListener('jc-modal-opened', () => {
                if (!this.lat || !this.lng) {
                    this.getGps(false, false);
                }
            });
        },

        getGps(openMapAfter = false, showAlertOnError = true) {
            this.isGpsLoading = true;
            this.gpsStatus = 'Mendeteksi koordinat GPS...';
            this.gpsError = '';

            const applyCoords = (pos, source) => {
                const latNum = pos.coords.latitude;
                const lngNum = pos.coords.longitude;
                const acc = Math.round(pos.coords.accuracy || 10);
                this.lat = latNum.toFixed(6);
                this.lng = lngNum.toFixed(6);
                this.gpsAccuracy = acc;
                this.isGpsLoading = false;
                this.gpsStatus = `✓ Terdeteksi via ${source} (Akurasi ~${acc}m)`;
                this.fetchAddress(latNum, lngNum);
                if (openMapAfter) {
                    window.open(`https://www.google.com/maps?q=${this.lat},${this.lng}`, '_blank');
                }
            };

            if (!navigator.geolocation) {
                // Fallback langsung ke Jaringan IP jika browser tidak mendukung geolocation / konteks HTTP
                this.fetchFromIpFallback(openMapAfter, showAlertOnError);
                return;
            }

            // 1. Coba High Accuracy (GPS Satelit)
            navigator.geolocation.getCurrentPosition(
                (pos) => applyCoords(pos, 'GPS'),
                (err) => {
                    console.warn('GPS satelit tidak terkunci/timeout, mencoba via jaringan/Wi-Fi...', err);
                    // 2. Fallback ke Network / Wi-Fi
                    navigator.geolocation.getCurrentPosition(
                        (fallbackPos) => applyCoords(fallbackPos, 'Jaringan/Wi-Fi'),
                        (fallbackErr) => {
                            console.warn('Network location gagal, fallback ke IP Geolocation...', fallbackErr);
                            // 3. Fallback ke IP Geolocation (pasti dapat lokasi)
                            this.fetchFromIpFallback(openMapAfter, showAlertOnError);
                        },
                        { enableHighAccuracy: false, timeout: 8000, maximumAge: 300000 }
                    );
                },
                { enableHighAccuracy: true, timeout: 5000, maximumAge: 60000 }
            );
        },

        async fetchFromIpFallback(openMapAfter = false, showAlertOnError = true) {
            this.gpsStatus = 'Mendeteksi via Jaringan IP...';
            try {
                const res = await fetch('https://ipwho.is/');
                if (res.ok) {
                    const data = await res.json();
                    if (data && data.success && data.latitude && data.longitude) {
                        this.lat = Number(data.latitude).toFixed(6);
                        this.lng = Number(data.longitude).toFixed(6);
                        this.gpsAccuracy = 1000;
                        this.isGpsLoading = false;
                        this.gpsStatus = '✓ Terdeteksi via Jaringan IP (' + (data.city || 'Regional') + ')';
                        this.gpsAddress = [data.city, data.region, data.country].filter(Boolean).join(', ');
                        if (openMapAfter) {
                            window.open(`https://www.google.com/maps?q=${this.lat},${this.lng}`, '_blank');
                        }
                        return;
                    }
                }
            } catch (e) {
                console.warn('IP fallback ipwho.is failed:', e);
            }

            try {
                const res2 = await fetch('https://api.bigdatacloud.net/data/reverse-geocode-client?localityLanguage=id');
                if (res2.ok) {
                    const d = await res2.json();
                    if (d && d.latitude && d.longitude) {
                        this.lat = Number(d.latitude).toFixed(6);
                        this.lng = Number(d.longitude).toFixed(6);
                        this.gpsAccuracy = 1500;
                        this.isGpsLoading = false;
                        this.gpsStatus = '✓ Terdeteksi via Jaringan IP (' + (d.city || d.locality || 'Regional') + ')';
                        this.gpsAddress = [d.locality, d.city, d.principalSubdivision].filter(Boolean).join(', ');
                        if (openMapAfter) {
                            window.open(`https://www.google.com/maps?q=${this.lat},${this.lng}`, '_blank');
                        }
                        return;
                    }
                }
            } catch (e2) {
                console.warn('IP fallback BigDataCloud failed:', e2);
            }

            this.isGpsLoading = false;
            this.gpsError = 'Gagal mendeteksi lokasi otomatis. Silakan periksa izin lokasi browser atau masukkan koordinat secara manual.';
            this.gpsStatus = '';
            if (showAlertOnError) alert(this.gpsError);
        },

        async fetchAddress(lat, lng) {
            try {
                const res = await fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lng}&zoom=18&addressdetails=1`);
                if (res.ok) {
                    const data = await res.json();
                    if (data && data.display_name) {
                        this.gpsAddress = data.display_name;
                        return;
                    }
                }
            } catch (e) {}

            try {
                const res2 = await fetch(`https://api.bigdatacloud.net/data/reverse-geocode-client?latitude=${lat}&longitude=${lng}&localityLanguage=id`);
                if (res2.ok) {
                    const d = await res2.json();
                    const parts = [d.locality, d.city, d.principalSubdivision].filter(Boolean);
                    if (parts.length) {
                        this.gpsAddress = parts.join(', ');
                    }
                }
            } catch (e) {}
        },

        openMap() {
            if (this.lat && this.lng) {
                window.open(`https://www.google.com/maps?q=${this.lat},${this.lng}`, '_blank');
            } else {
                this.getGps(true, true);
            }
        },

        getColor(num) {
            return this.colors.find(c => c.num === Number(num)) || { num: num, name: 'Core ' + num, hex: '#94a3b8' };
        },

        isConnected(tubeNum, coreNum, isJumper = false) {
            const tubeStr = 'Tube ' + tubeNum;
            if (!isJumper) {
                return this.matrix.some(m => m.tube_asal === tubeStr && Number(m.core_asal) === Number(coreNum));
            } else {
                return this.matrix.some(m => (m.tube_jumper || m.tube_tujuan) === tubeStr && Number(m.core_jumper || m.core_tujuan) === Number(coreNum));
            }
        },

        togglePort(coreNum) {
            const tubeAsalStr = 'Tube ' + this.activeTubeAsal;
            const existingIdx = this.matrix.findIndex(m => m.tube_asal === tubeAsalStr && Number(m.core_asal) === Number(coreNum));
            if (existingIdx >= 0) {
                this.matrix.splice(existingIdx, 1);
            } else {
                const color = this.getColor(coreNum);
                this.matrix.push({
                    tube_asal: tubeAsalStr,
                    core_asal: Number(coreNum),
                    core_asal_label: `Core ${coreNum} (${color.name})`,
                    tube_jumper: 'Tube ' + this.activeTubeJumper,
                    core_jumper: Number(coreNum),
                    core_jumper_label: `Core ${coreNum} (${color.name})`,
                    status: 'TERHUBUNG',
                    loss: 0.02
                });
            }
        },

        connectAll1to1() {
            const tubeAsalStr = 'Tube ' + this.activeTubeAsal;
            const tubeJumperStr = 'Tube ' + this.activeTubeJumper;
            for (let i = 1; i <= 12; i++) {
                const existingIdx = this.matrix.findIndex(m => m.tube_asal === tubeAsalStr && Number(m.core_asal) === i);
                const color = this.getColor(i);
                if (existingIdx >= 0) {
                    this.matrix[existingIdx].tube_jumper = tubeJumperStr;
                    this.matrix[existingIdx].core_jumper = i;
                    this.matrix[existingIdx].core_jumper_label = `Core ${i} (${color.name})`;
                } else {
                    this.matrix.push({
                        tube_asal: tubeAsalStr,
                        core_asal: i,
                        core_asal_label: `Core ${i} (${color.name})`,
                        tube_jumper: tubeJumperStr,
                        core_jumper: i,
                        core_jumper_label: `Core ${i} (${color.name})`,
                        status: 'TERHUBUNG',
                        loss: 0.02
                    });
                }
            }
        },

        swapTubes() {
            const temp = this.activeTubeAsal;
            this.activeTubeAsal = this.activeTubeJumper;
            this.activeTubeJumper = temp;
        },

        resetConnections() {
            if (confirm('Reset seluruh daftar sambungan core?')) {
                this.matrix = [];
            }
        },

        removeRow(index) {
            this.matrix.splice(index, 1);
        },

        addManualRow() {
            const nextCore = (this.matrix.length % 12) + 1;
            const color = this.getColor(nextCore);
            this.matrix.push({
                tube_asal: 'Tube ' + this.activeTubeAsal,
                core_asal: nextCore,
                core_asal_label: `Core ${nextCore} (${color.name})`,
                tube_jumper: 'Tube ' + this.activeTubeJumper,
                core_jumper: nextCore,
                core_jumper_label: `Core ${nextCore} (${color.name})`,
                status: 'TERHUBUNG',
                loss: 0.02
            });
        }
    };
}

function coreManeuverModal() {
    return {
        titikLokasi: '',
        tipeLokasi: 'CLOSURE LAPANGAN (JC)',
        statusAlokasi: 'SESUDAH',
        sifatManuver: 'SEMENTARA',
        titikNormalisasi: '',
        statusCoreAset: 'TERPAKAI (TRAFFIC AKTIF)',
        keterangan: '',
        kapasitasAsal: 24,
        jumlahTubeAsal: 2,
        kapasitasTujuan: 24,
        jumlahTubeTujuan: 2,
        activeTubeAsal: 1,
        activeTubeTujuan: 1,
        selectedSource: null,
        colors: [
            { num: 1, name: 'Biru', hex: '#3b82f6' },
            { num: 2, name: 'Oranye', hex: '#f97316' },
            { num: 3, name: 'Hijau', hex: '#22c55e' },
            { num: 4, name: 'Cokelat', hex: '#a16207' },
            { num: 5, name: 'Abu-abu', hex: '#94a3b8' },
            { num: 6, name: 'Putih', hex: '#f8fafc', isWhite: true },
            { num: 7, name: 'Merah', hex: '#ef4444' },
            { num: 8, name: 'Hitam', hex: '#0f172a', isBlack: true },
            { num: 9, name: 'Kuning', hex: '#eab308' },
            { num: 10, name: 'Ungu', hex: '#a855f7' },
            { num: 11, name: 'Pink', hex: '#ec4899' },
            { num: 12, name: 'Toska', hex: '#06b6d4' }
        ],
        connections: [
            {
                tube_asal: 'Tube 1',
                core_asal: 1,
                core_asal_name: 'Biru',
                tube_tujuan: 'Tube 1',
                core_tujuan: 1,
                core_tujuan_name: 'Biru'
            }
        ],

        getColor(num) {
            return this.colors.find(c => c.num === Number(num)) || { num: num, name: 'Core ' + num, hex: '#94a3b8' };
        },

        isSourceConnected(tubeNum, coreNum) {
            const tubeStr = 'Tube ' + tubeNum;
            return this.connections.some(c => c.tube_asal === tubeStr && Number(c.core_asal) === Number(coreNum));
        },

        isTargetConnected(tubeNum, coreNum) {
            const tubeStr = 'Tube ' + tubeNum;
            return this.connections.some(c => c.tube_tujuan === tubeStr && Number(c.core_tujuan) === Number(coreNum));
        },

        selectSourcePort(coreNum) {
            if (this.selectedSource && this.selectedSource.tube === this.activeTubeAsal && this.selectedSource.core === coreNum) {
                this.selectedSource = null;
            } else {
                this.selectedSource = { tube: this.activeTubeAsal, core: coreNum };
            }
        },

        selectTargetPort(coreNum) {
            if (!this.selectedSource) {
                this.selectedSource = { tube: this.activeTubeAsal, core: coreNum };
                return;
            }
            const sTubeStr = 'Tube ' + this.selectedSource.tube;
            const tTubeStr = 'Tube ' + this.activeTubeTujuan;
            const sCore = this.selectedSource.core;
            const tCore = coreNum;
            const sColor = this.getColor(sCore);
            const tColor = this.getColor(tCore);

            const existingIdx = this.connections.findIndex(c => c.tube_asal === sTubeStr && Number(c.core_asal) === Number(sCore));
            if (existingIdx >= 0) {
                this.connections[existingIdx] = {
                    tube_asal: sTubeStr,
                    core_asal: sCore,
                    core_asal_name: sColor.name,
                    tube_tujuan: tTubeStr,
                    core_tujuan: tCore,
                    core_tujuan_name: tColor.name
                };
            } else {
                this.connections.push({
                    tube_asal: sTubeStr,
                    core_asal: sCore,
                    core_asal_name: sColor.name,
                    tube_tujuan: tTubeStr,
                    core_tujuan: tCore,
                    core_tujuan_name: tColor.name
                });
            }
            this.selectedSource = null;
        },

        connectAll1to1() {
            const sTubeStr = 'Tube ' + this.activeTubeAsal;
            const tTubeStr = 'Tube ' + this.activeTubeTujuan;
            for (let i = 1; i <= 12; i++) {
                const sColor = this.getColor(i);
                const tColor = this.getColor(i);
                const existingIdx = this.connections.findIndex(c => c.tube_asal === sTubeStr && Number(c.core_asal) === i);
                if (existingIdx >= 0) {
                    this.connections[existingIdx].tube_tujuan = tTubeStr;
                    this.connections[existingIdx].core_tujuan = i;
                    this.connections[existingIdx].core_tujuan_name = tColor.name;
                } else {
                    this.connections.push({
                        tube_asal: sTubeStr,
                        core_asal: i,
                        core_asal_name: sColor.name,
                        tube_tujuan: tTubeStr,
                        core_tujuan: i,
                        core_tujuan_name: tColor.name
                    });
                }
            }
        },

        swapTubes() {
            const temp = this.activeTubeAsal;
            this.activeTubeAsal = this.activeTubeTujuan;
            this.activeTubeTujuan = temp;
        },

        resetConnections() {
            if (confirm('Reset seluruh daftar manuver core?')) {
                this.connections = [];
                this.selectedSource = null;
            }
        },

        removeConnection(index) {
            this.connections.splice(index, 1);
        },

        get primaryCoreAsal() {
            if (this.connections.length > 0) return this.connections[0].core_asal;
            return 1;
        },

        get primaryCoreTujuan() {
            if (this.connections.length > 0) return this.connections[0].core_tujuan;
            return 1;
        },

        get summaryCoreDialihkan() {
            if (this.connections.length === 0) return 'Belum ada core yang disambungkan';
            return this.connections.map(c => `T${String(c.tube_asal).replace('Tube ', '')}C${c.core_asal} ➔ T${String(c.tube_tujuan).replace('Tube ', '')}C${c.core_tujuan}`).join(', ');
        }
    };
}
window.jointClosureModal = jointClosureModal;
window.coreManeuverModal = coreManeuverModal;

// Copy WA Ticket Format to Clipboard
function copyTextToClipboard(textToCopy, toastTitle, toastText) {
    const notifySuccess = () => {
        if (window.Swal) {
            Swal.fire({
                icon: 'success',
                title: toastTitle,
                text: toastText,
                timer: 2500,
                showConfirmButton: false,
                toast: true,
                position: 'top-end'
            });
        } else {
            alert(toastText);
        }
    };

    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(textToCopy).then(notifySuccess).catch(() => {
            fallbackCopyWa(textToCopy, notifySuccess);
        });
    } else {
        fallbackCopyWa(textToCopy, notifySuccess);
    }
}

function copyWaTicketFormat() {
    const rawTemplate = CFG.waFormatText;
    const currentUrl = window.location.href.split('?')[0].split('#')[0] + '?source=pwa';
    copyTextToClipboard(rawTemplate + currentUrl, 'Format WA Disalin!', 'Format laporan open tiket berhasil disalin ke clipboard.');
}

function copyWaClosingFormat() {
    const rawTemplate = CFG.waClosingText;
    const currentUrl = window.location.href.split('?')[0].split('#')[0] + '?source=pwa';
    copyTextToClipboard(rawTemplate + currentUrl, 'Format Closing WA Disalin!', 'Format laporan closing tiket berhasil disalin untuk dikirim ke grup WA.');
}

function fallbackCopyWa(text, callback) {
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.left = '-9999px';
    ta.style.top = '-9999px';
    document.body.appendChild(ta);
    ta.focus();
    ta.select();
    try {
        document.execCommand('copy');
        if (typeof callback === 'function') callback();
    } catch (e) {
        alert('Gagal menyalin format WA.');
    }
    document.body.removeChild(ta);
}

// Image Lightbox Modal with Direct Download & Interactive Zoom
let currentLightboxZoom = 1;

function openImageLightbox(url, title = 'Dokumentasi Foto') {
    const modal = document.getElementById('image-lightbox-modal');
    const img = document.getElementById('lightbox-image');
    const titleEl = document.getElementById('lightbox-title');

    if (!modal || !img) return;

    // Teleport modal to document.body so it covers 100% of screen including sidebar & sticky headers
    if (modal.parentElement !== document.body) {
        document.body.appendChild(modal);
    }

    resetLightboxZoom();
    img.src = url;
    if (titleEl) {
        titleEl.innerText = title;
    }

    modal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}

function adjustLightboxZoom(delta) {
    currentLightboxZoom = Math.min(3, Math.max(0.5, Math.round((currentLightboxZoom + delta) * 100) / 100));
    applyLightboxZoom();
}

function resetLightboxZoom() {
    currentLightboxZoom = 1;
    applyLightboxZoom();
}

function toggleDoubleClickZoom(e) {
    if (e) e.stopPropagation();
    currentLightboxZoom = currentLightboxZoom > 1 ? 1 : 1.75;
    applyLightboxZoom();
}

function applyLightboxZoom() {
    const img = document.getElementById('lightbox-image');
    const label = document.getElementById('lightbox-zoom-label');
    if (img) {
        img.style.transform = `scale(${currentLightboxZoom})`;
        img.style.cursor = currentLightboxZoom > 1 ? 'zoom-out' : 'zoom-in';
    }
    if (label) {
        label.innerText = Math.round(currentLightboxZoom * 100) + '%';
    }
}

function closeImageLightbox(e) {
    if (e && e.target && e.target.id === 'lightbox-image') return;
    const modal = document.getElementById('image-lightbox-modal');
    if (modal) {
        modal.classList.add('hidden');
        const img = document.getElementById('lightbox-image');
        if (img) {
            img.src = '';
            img.style.transform = 'scale(1)';
        }
    }
    // Restore body scroll unless chat is in fullscreen mode
    const chatCard = document.querySelector('.ticket-chat-card');
    if (!chatCard || !chatCard.classList.contains('is-chat-fullscreen')) {
        document.body.style.overflow = '';
    }
}

async function downloadLightboxImage(e) {
    if (e) {
        e.preventDefault();
        e.stopPropagation();
    }
    const img = document.getElementById('lightbox-image');
    if (!img || !img.src) return;

    try {
        const response = await fetch(img.src);
        const blob = await response.blob();
        const blobUrl = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = blobUrl;
        let filename = (img.src.split('/').pop() || 'foto-tiket.jpg').split('?')[0];
        if (!filename.includes('.')) filename += '.jpg';
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        setTimeout(() => URL.revokeObjectURL(blobUrl), 1000);
    } catch (err) {
        const a = document.createElement('a');
        a.href = img.src;
        a.target = '_blank';
        a.download = 'foto-tiket.jpg';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
    }
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        const modal = document.getElementById('image-lightbox-modal');
        if (modal && !modal.classList.contains('hidden')) {
            closeImageLightbox();
            return;
        }
        const chatCard = document.querySelector('.ticket-chat-card');
        if (chatCard && chatCard.classList.contains('is-chat-fullscreen')) {
            toggleChatFullscreen();
            return;
        }
        closeMessageInfo();
        closeMessageEdit();
        closeAllMessageMenus();
    }
});

// =========================================================================
// WHATSAPP MESSAGE 3-DOTS ACTION MENU & HELPERS (Matching Image 1 & 2)
// =========================================================================

function showChatToast(text, icon = '✓') {
    const toast = document.getElementById('chat-toast');
    const toastText = document.getElementById('chat-toast-text');
    const toastIcon = document.getElementById('chat-toast-icon');
    if (!toast || !toastText) return;

    toastText.innerText = text;
    if (toastIcon) toastIcon.innerText = icon;
    toast.classList.remove('hidden');

    clearTimeout(window.__chatToastTimeout);
    window.__chatToastTimeout = setTimeout(() => {
        toast.classList.add('hidden');
    }, 2500);
}

// WhatsApp Dynamic Date Divider ensure helper
function ensureChatDateDivider(targetDateStr) {
    const stream = document.getElementById('chat-stream-container');
    if (!stream) return;

    const now = new Date();
    const todayKey = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
    let dateKey = todayKey;
    if (targetDateStr && typeof targetDateStr === 'string' && targetDateStr.length >= 10 && targetDateStr.includes('-')) {
        dateKey = targetDateStr.substring(0, 10);
    }

    const allDividers = stream.querySelectorAll('.chat-date-divider');
    const lastDivider = allDividers.length > 0 ? allDividers[allDividers.length - 1] : null;

    if (!lastDivider || lastDivider.dataset.date !== dateKey) {
        let label = 'Hari Ini';
        if (dateKey !== todayKey) {
            const yesterday = new Date();
            yesterday.setDate(yesterday.getDate() - 1);
            const yestKey = `${yesterday.getFullYear()}-${String(yesterday.getMonth() + 1).padStart(2, '0')}-${String(yesterday.getDate()).padStart(2, '0')}`;
            if (dateKey === yestKey) {
                label = 'Kemarin';
            } else {
                try {
                    const parts = dateKey.split('-');
                    const d = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
                    label = d.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
                } catch (e) {
                    label = dateKey;
                }
            }
        }

        const div = document.createElement('div');
        div.className = 'flex justify-center my-2.5 py-0.5 pointer-events-none chat-date-divider';
        div.dataset.date = dateKey;
        div.innerHTML = `
            <span class="px-3 py-1 rounded-xl text-[10.5px] font-semibold bg-white/95 text-slate-600 shadow-[0_1px_3px_rgba(0,0,0,0.08)] border border-slate-200/70 backdrop-blur-xs flex items-center gap-1.5 pointer-events-auto">
                <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                <span>${label}</span>
            </span>
        `;
        stream.appendChild(div);
    }
}

function toggleMessageMenu(id, e) {
    if (e) {
        e.preventDefault();
        e.stopPropagation();
    }
    const targetDropdown = document.getElementById('msg-dropdown-' + id);
    const wasOpen = targetDropdown && !targetDropdown.classList.contains('hidden');

    // Close all open dropdowns
    closeAllMessageMenus();

    if (!wasOpen && targetDropdown) {
        // Explicitly force opening upwards above the 3-dots
        targetDropdown.style.bottom = 'calc(100% + 6px)';
        targetDropdown.style.top = 'auto';
        targetDropdown.style.right = '0px';
        targetDropdown.style.left = 'auto';
        targetDropdown.classList.remove('hidden');
    }
}

function closeAllMessageMenus() {
    document.querySelectorAll('.msg-action-dropdown').forEach(d => d.classList.add('hidden'));
}

// Close dropdown if clicked outside
document.addEventListener('click', function(e) {
    if (!e.target.closest('.msg-action-dropdown') && !e.target.closest('button[onclick*="toggleMessageMenu"]')) {
        closeAllMessageMenus();
    }
});

// 1. Salin (Copy Text)
function copyMessageText(id) {
    closeAllMessageMenus();
    const bubble = document.getElementById('chron-bubble-' + id);
    if (!bubble) return;

    let textToCopy = bubble.dataset.message || '';
    if (!textToCopy && bubble.dataset.lat && bubble.dataset.lng) {
        textToCopy = `https://maps.google.com/?q=${bubble.dataset.lat},${bubble.dataset.lng}`;
    } else if (!textToCopy && bubble.dataset.photo) {
        textToCopy = bubble.dataset.photo;
    }

    if (!textToCopy) {
        textToCopy = 'Update koordinasi lapangan';
    }

    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(textToCopy).then(() => {
            showChatToast('Pesan berhasil disalin ke clipboard', '📋');
        }).catch(() => {
            fallbackCopyText(textToCopy);
        });
    } else {
        fallbackCopyText(textToCopy);
    }
}

function fallbackCopyText(text) {
    const textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.style.position = 'fixed';
    textarea.style.opacity = '0';
    document.body.appendChild(textarea);
    textarea.select();
    try {
        document.execCommand('copy');
        showChatToast('Pesan berhasil disalin ke clipboard', '📋');
    } catch (e) {
        alert('Gagal menyalin: ' + text);
    }
    document.body.removeChild(textarea);
}

// 2. Info Pesan
function renderMessageInfoReaders(readers, readLabel) {
    const listEl = document.getElementById('info-msg-readers-list');
    const countEl = document.getElementById('info-msg-readers-count');
    if (!listEl) return;

    const items = Array.isArray(readers) ? readers : [];
    if (countEl) {
        if (items.length > 0) {
            countEl.textContent = items.length;
            countEl.classList.remove('hidden');
        } else {
            countEl.classList.add('hidden');
        }
    }

    if (items.length === 0) {
        const isAlreadyRead = readLabel && readLabel !== 'Belum dibaca' && readLabel !== '-';
        listEl.innerHTML = isAlreadyRead
            ? '<div class="text-[11px] text-slate-500 italic">Sudah dibaca (detail pembaca belum tercatat).</div>'
            : '<div class="text-[11px] text-slate-400 italic">Belum ada yang melihat pesan ini.</div>';
        return;
    }

    listEl.innerHTML = items.map(r => `
        <div class="flex items-center justify-between gap-2 py-1.5 px-2 rounded-xl bg-white border border-slate-100">
            <div class="flex items-center gap-2 min-w-0">
                <div class="w-6 h-6 rounded-full bg-teal-100 text-teal-700 font-bold text-[10px] flex items-center justify-center shrink-0">
                    ${escapeChatHtml(r.initials || 'U')}
                </div>
                <div class="min-w-0">
                    <div class="text-[11px] font-bold text-slate-800 truncate">${escapeChatHtml(r.name || 'User')}</div>
                    <div class="text-[10px] font-semibold text-teal-700 truncate">${escapeChatHtml(r.badge || 'Petugas')}</div>
                </div>
            </div>
            <div class="text-[10px] font-mono text-emerald-600 font-semibold shrink-0 text-right">
                ${escapeChatHtml(r.read_at || '-')}
            </div>
        </div>
    `).join('');
}

function openMessageInfo(id) {
    closeAllMessageMenus();
    const bubble = document.getElementById('chron-bubble-' + id);
    if (!bubble) return;

    const modal = document.getElementById('modal-msg-info');
    if (!modal) return;

    document.getElementById('info-msg-sender').innerText = bubble.dataset.sender || 'User';
    document.getElementById('info-msg-role').innerText = bubble.dataset.role || 'Petugas';
    document.getElementById('info-msg-content').innerText = bubble.dataset.message || '(Hanya lampiran media/lokasi)';
    document.getElementById('info-msg-sent-time').innerText = bubble.dataset.time || '-';
    const readLabel = bubble.dataset.read || 'Belum dibaca';
    document.getElementById('info-msg-read-time').innerText = readLabel;

    let cachedReaders = [];
    try {
        cachedReaders = bubble.dataset.readBy ? JSON.parse(bubble.dataset.readBy) : [];
    } catch (e) {
        cachedReaders = [];
    }
    renderMessageInfoReaders(cachedReaders, readLabel);

    const attachBox = document.getElementById('info-msg-attachment-box');
    const attachText = document.getElementById('info-msg-attachment-text');
    let attachments = [];
    if (bubble.dataset.lat && bubble.dataset.lng) attachments.push(`📍 Titik Lokasi (${Number(bubble.dataset.lat).toFixed(6)}, ${Number(bubble.dataset.lng).toFixed(6)})`);
    if (bubble.dataset.photo) attachments.push('📷 Foto Lampiran');
    if (attachments.length > 0 && attachBox && attachText) {
        attachText.innerText = attachments.join(' • ');
        attachBox.classList.remove('hidden');
    } else if (attachBox) {
        attachBox.classList.add('hidden');
    }

    modal.classList.remove('hidden');

    fetch(`/tickets/chronologies/${id}/reads`, {
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        }
    })
    .then(r => r.ok ? r.json() : null)
    .then(data => {
        if (!data || !data.success) return;
        const freshReadLabel = data.read_at_label || readLabel;
        document.getElementById('info-msg-read-time').innerText = freshReadLabel;
        bubble.dataset.read = freshReadLabel;
        bubble.dataset.readBy = JSON.stringify(data.readers || []);
        renderMessageInfoReaders(data.readers || [], freshReadLabel);
    })
    .catch(() => {});
}

function closeMessageInfo() {
    const modal = document.getElementById('modal-msg-info');
    if (modal) modal.classList.add('hidden');
}

// 3. Simpan ke Dokumentasi
function saveToDocumentation(id) {
    closeAllMessageMenus();
    const bubble = document.getElementById('chron-bubble-' + id);
    if (!bubble) return;

    if (bubble.dataset.photo) {
        showChatToast('Tersimpan di arsip dokumentasi tiket', '📁');
        const a = document.createElement('a');
        a.href = bubble.dataset.photo;
        a.download = `dokumentasi-tiket-${id}.jpg`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
    } else {
        showChatToast('Catatan disimpan ke arsip tiket', '📁');
    }
}

// 4. Balas (Reply to message)
function replyToMessage(id) {
    closeAllMessageMenus();
    const bubble = document.getElementById('chron-bubble-' + id);
    const input = document.getElementById('quick-chat-input');
    const preview = document.getElementById('chat-reply-preview');
    const replySender = document.getElementById('reply-to-sender');
    const replyText = document.getElementById('reply-to-text');
    const replyIdInput = document.getElementById('chron_reply_to_id');
    const replySenderInput = document.getElementById('chron_reply_sender');
    const replySnippetInput = document.getElementById('chron_reply_snippet');

    if (!bubble) return;

    const displaySender = bubble.dataset.sender || 'User';
    const realSender = bubble.dataset.realSender || displaySender;
    let msg = bubble.dataset.message || '';
    if (!msg) {
        msg = bubble.dataset.lat ? '📍 Titik Lokasi Lapangan' : (bubble.dataset.photo ? '📷 Lampiran Foto' : 'Pesan');
    }
    // Clean any prior reply tag from snippet
    if (msg.startsWith('[Balas @')) {
        const parts = msg.split(']: ');
        if (parts.length > 1) {
            msg = parts.slice(1).join(']: ');
        }
    }

    if (replyIdInput) replyIdInput.value = id;
    if (replySenderInput) replySenderInput.value = realSender;
    if (replySnippetInput) replySnippetInput.value = msg;

    if (replySender) replySender.innerText = displaySender;
    if (replyText) replyText.innerText = msg;
    if (preview) preview.classList.remove('hidden');

    if (input) {
        input.focus();
        // Clean input if it was prepended with old tag
        if (input.value.startsWith('[Balas @')) {
            input.value = '';
        }
    }
}

function cancelReply() {
    const preview = document.getElementById('chat-reply-preview');
    const replyIdInput = document.getElementById('chron_reply_to_id');
    const replySenderInput = document.getElementById('chron_reply_sender');
    const replySnippetInput = document.getElementById('chron_reply_snippet');
    if (preview) preview.classList.add('hidden');
    if (replyIdInput) replyIdInput.value = '';
    if (replySenderInput) replySenderInput.value = '';
    if (replySnippetInput) replySnippetInput.value = '';
}

function scrollToChronology(id) {
    const target = document.getElementById('chron-row-' + id) || document.getElementById('chron-bubble-' + id);
    if (!target) return;
    target.scrollIntoView({ behavior: 'smooth', block: 'center' });
    const bubble = document.getElementById('chron-bubble-' + id);
    if (bubble) {
        bubble.classList.add('ring-2', 'ring-blue-400');
        setTimeout(() => bubble.classList.remove('ring-2', 'ring-blue-400'), 1500);
    }
}

// 5. Edit Pesan
function editMessage(id) {
    closeAllMessageMenus();
    const bubble = document.getElementById('chron-bubble-' + id);
    if (!bubble) return;

    const modal = document.getElementById('modal-msg-edit');
    const idInput = document.getElementById('edit-msg-id');
    const textarea = document.getElementById('edit-msg-textarea');

    if (!modal || !idInput || !textarea) return;

    idInput.value = id;
    textarea.value = bubble.dataset.message || '';
    modal.classList.remove('hidden');
    setTimeout(() => textarea.focus(), 50);
}

function closeMessageEdit() {
    const modal = document.getElementById('modal-msg-edit');
    if (modal) modal.classList.add('hidden');
}

async function submitEditMessage(e) {
    e.preventDefault();
    const id = document.getElementById('edit-msg-id')?.value;
    const textarea = document.getElementById('edit-msg-textarea');
    const saveBtn = document.getElementById('btn-save-edit-msg');
    const csrf = document.querySelector('input[name="_token"]')?.value || CFG.csrfToken;

    if (!id || !textarea) return;
    const newMsg = textarea.value.trim();
    if (!newMsg) return;

    if (saveBtn) {
        saveBtn.disabled = true;
        saveBtn.innerText = 'Menyimpan...';
    }

    try {
        const res = await fetch(`/tickets/chronologies/${id}`, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'Accept': 'application/json'
            },
            body: JSON.stringify({ message: newMsg })
        });

        const data = await res.json();
        if (res.ok && data.success) {
            const textEl = document.getElementById('chron-text-' + id);
            const bubble = document.getElementById('chron-bubble-' + id);
            if (textEl) textEl.innerText = newMsg;
            if (bubble) bubble.dataset.message = newMsg;

            closeMessageEdit();
            showChatToast('Pesan berhasil diedit', '✏️');
        } else {
            alert(data.message || 'Gagal mengedit pesan');
        }
    } catch (err) {
        alert('Terjadi kesalahan saat mengedit pesan: ' + err.message);
    } finally {
        if (saveBtn) {
            saveBtn.disabled = false;
            saveBtn.innerText = 'Simpan Perubahan';
        }
    }
}

// 6. Hapus Pesan
async function deleteMessage(id) {
    closeAllMessageMenus();
    if (!confirm('Apakah Anda yakin ingin menghapus pesan ini dari koordinasi tiket?')) return;

    const csrf = document.querySelector('input[name="_token"]')?.value || CFG.csrfToken;
    const row = document.getElementById('chron-row-' + id);

    try {
        const res = await fetch(`/tickets/chronologies/${id}`, {
            method: 'DELETE',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'Accept': 'application/json'
            }
        });

        const data = await res.json();
        if (res.ok && data.success) {
            if (row) {
                row.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
                row.style.opacity = '0';
                row.style.transform = 'scale(0.9)';
                setTimeout(() => row.remove(), 300);
            }
            showChatToast('Pesan berhasil dihapus', '🗑️');
        } else {
            alert(data.message || 'Gagal menghapus pesan');
        }
    } catch (err) {
        alert('Terjadi kesalahan saat menghapus pesan: ' + err.message);
    }
}

function switchTab(tabId, scrollToTab = false) {
    document.querySelectorAll('.tab-pane').forEach(el => el.classList.add('hidden'));
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.style.background = 'transparent';
        btn.classList.remove('text-white', 'font-bold');
        btn.classList.add('text-slate-600');
    });

    const activePane = document.getElementById(tabId);
    if (activePane) {
        activePane.classList.remove('hidden');
    }
    const activeBtn = document.getElementById('btn-' + tabId);
    if (activeBtn) {
        activeBtn.style.background = 'linear-gradient(90deg, #18C4C4 0%, #0D9488 100%)';
        activeBtn.classList.remove('text-slate-600');
        activeBtn.classList.add('text-white', 'font-bold');
    }
    if (scrollToTab && (activeBtn || activePane)) {
        const target = activeBtn || activePane;
        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    if (tabId === 'tab-chronology') {
        if (typeof adjustChatHeight === 'function') {
            adjustChatHeight();
        }
        const chatBox = document.getElementById('chat-stream-box');
        if (chatBox) {
            chatBox.scrollTop = chatBox.scrollHeight;
        }
    }
}

function getDivisionBadgeStyle(divisionOrRole) {
    const raw = String(divisionOrRole || '').toLowerCase().trim();
    if (raw.includes('teknik') || raw.includes('teknisi') || raw.includes('field')) {
        return { bg: '#FFEDD5', text: '#C2410C', border: '#FED7AA' };
    }
    if (raw.includes('it') || raw.includes('sistem') || raw.includes('system') || raw.includes('dev') || raw.includes('programmer')) {
        return { bg: '#EEF2FF', text: '#4338CA', border: '#C7D2FE' };
    }
    if (raw.includes('noc')) {
        return { bg: '#E0F2FE', text: '#0369A1', border: '#BAE6FD' };
    }
    if (raw.includes('finance') || raw.includes('keuangan') || raw.includes('akuntansi') || raw.includes('kasir')) {
        return { bg: '#ECFDF5', text: '#047857', border: '#A7F3D0' };
    }
    if (raw.includes('hrd') || raw.includes('human') || raw.includes('personalia') || raw.includes('hc')) {
        return { bg: '#FFE4E6', text: '#BE123C', border: '#FECDD3' };
    }
    if (raw.includes('operasional') || raw.includes('ops')) {
        return { bg: '#CCFBF1', text: '#0F766E', border: '#99F6E4' };
    }
    if (raw.includes('direksi') || raw.includes('executive') || raw.includes('direktur') || raw.includes('general manager') || raw.includes('gm')) {
        return { bg: '#F3E8FF', text: '#6B21A8', border: '#E9D5FF' };
    }
    if (raw.includes('dispatch')) {
        return { bg: '#FEF3C7', text: '#B45309', border: '#FDE68A' };
    }
    return { bg: '#F1F5F9', text: '#475569', border: '#E2E8F0' };
}

let isChatSubmitting = false;

async function handleChatFormSubmit(e) {
    if (e) {
        if (typeof e.preventDefault === 'function') e.preventDefault();
        if (typeof e.stopPropagation === 'function') e.stopPropagation();
    }

    if (isChatSubmitting) {
        return false;
    }

    if (typeof stopVoiceRecognition === 'function') {
        stopVoiceRecognition();
    }

    const form = document.getElementById('quick-chat-form');
    if (!form) return false;
    const input = document.getElementById('quick-chat-input');
    const msg = input ? input.value.trim() : '';
    const lat = document.getElementById('chron_lat')?.value;
    const lng = document.getElementById('chron_lng')?.value;
    const mediaInput = document.getElementById('input_upload_media');
    const videoInput = document.getElementById('input_record_video');
    const hasMedia = (mediaInput && mediaInput.files && mediaInput.files.length > 0) ||
                     (videoInput && videoInput.files && videoInput.files.length > 0);

    // If nothing entered or attached, do not submit
    if (!msg && !lat && !hasMedia) {
        return false;
    }

    isChatSubmitting = true;

    const authUserBadge = CFG.authUserBadge;
    const authAvatarUrl = CFG.authAvatarUrl;
    const authInitials = CFG.authInitials;

    const replyId = document.getElementById('chron_reply_to_id')?.value;
    const replySender = document.getElementById('chron_reply_sender')?.value;
    const replySnippet = document.getElementById('chron_reply_snippet')?.value;

    const submitBtn = document.getElementById('btn-quick-chat-submit');
    if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.classList.add('opacity-75', 'cursor-not-allowed');
    }

    // Capture form values into FormData BEFORE resetting inputs!
    const formData = new FormData(form);
    if (typeof closeMentionPicker === 'function') {
        closeMentionPicker();
    }
    const mentionHidden = document.getElementById('chron_mentioned_user_ids');
    if (mentionHidden) mentionHidden.value = '';
    if (typeof selectedMentionUserIds !== 'undefined' && selectedMentionUserIds instanceof Set) {
        selectedMentionUserIds.clear();
    }

    // Kosongkan input field seketika saat pesan dikirim agar tidak ada sisa teks (termasuk dari VN/suara)
    if (input) {
        input.value = '';
        input.dispatchEvent(new Event('input', { bubbles: true }));
    }
    voiceInitialText = '';
    clearAttachedGps();
    clearAttachedPhoto();
    cancelReply();

    // Append optimistic message bubble with pending CLOCK icon (🕒)
    const stream = document.getElementById('chat-stream-container') || document.getElementById('chat-stream-box');
    const scrollBox = document.getElementById('chat-stream-box');
    const tempRowId = 'temp-row-' + Date.now();
    let localMediaPreviewUrl = null;

    if (stream) {
        const now = new Date();
        const hours = String(now.getHours()).padStart(2, '0');
        const minutes = String(now.getMinutes()).padStart(2, '0');
        const timeStr = `${hours}:${minutes} WIB`;

        const bubble = document.createElement('div');
        bubble.className = 'flex justify-end items-start gap-1.5 sm:gap-2 my-1 group/bubble relative animate-message-in';
        bubble.id = tempRowId;
        bubble.dataset.pending = 'true';
        bubble.dataset.clientMsg = msg;
        
        let mediaNotice = '';
        const attachedPhotoFile = (mediaInput && mediaInput.files && mediaInput.files[0]) || null;
        const attachedVideoFile = (videoInput && videoInput.files && videoInput.files[0]) || null;

        if (attachedPhotoFile && attachedPhotoFile.type && attachedPhotoFile.type.startsWith('image/')) {
            try {
                localMediaPreviewUrl = URL.createObjectURL(attachedPhotoFile);
            } catch (e) {}

            mediaNotice = `
                <div class="chat-media-preview-container pt-0.5">
                    <div style="width: 190px; max-width: 100%; border-radius: 10px; overflow: hidden; border: 1px solid #E2E8F0; display: block;"
                         class="block group relative shadow-2xs bg-slate-100 text-left">
                        <img src="${localMediaPreviewUrl}"
                             alt="Bukti Foto"
                             style="width: 100%; height: 118px; object-fit: cover; display: block;">
                        <div class="upload-badge absolute bottom-1.5 right-1.5 bg-black/65 backdrop-blur-xs text-white text-[9.5px] font-semibold px-2 py-0.5 rounded-full flex items-center gap-1 shadow-xs">
                            <svg class="w-3 h-3 animate-spin text-teal-300" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                            <span>Mengunggah...</span>
                        </div>
                    </div>
                </div>
            `;
        } else if (hasMedia) {
            mediaNotice = `<div class="chat-media-preview-container p-1.5 rounded-lg bg-sky-100/70 text-sky-800 text-[10.5px] font-semibold flex items-center gap-1.5">
                <svg class="w-3.5 h-3.5 text-sky-600 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" stroke-width="3" stroke-dasharray="32" stroke-dashoffset="12"/></svg>
                <span>Mengunggah berkas media...</span>
            </div>`;
        }

        let locNotice = '';
        if (lat && lng) {
            locNotice = `<div class="p-1.5 rounded-lg bg-rose-50 border border-rose-100 text-rose-700 text-[10.5px] font-semibold flex items-center gap-1.5">
                <svg class="w-3.5 h-3.5 text-rose-500" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M5.05 4.05a7 7 0 119.9 9.9L10 18.9l-4.95-4.95a7 7 0 010-9.9zM10 11a2 2 0 100-4 2 2 0 000 4z" clip-rule="evenodd"/></svg>
                <span>Lokasi: ${Number(lat).toFixed(6)}, ${Number(lng).toFixed(6)}</span>
            </div>`;
        }

        let replyBox = '';
        if (replySender) {
            replyBox = `
                <div style="background-color: rgba(13, 148, 136, 0.09); border-left: 3.5px solid #0D9488; border-radius: 7px;"
                     class="px-2.5 py-1.5 mb-1 select-none overflow-hidden text-left ${replyId ? 'cursor-pointer hover:brightness-95' : ''} transition group/quote"
                     ${replyId ? `onclick="scrollToChronology(${replyId})" title="Klik untuk menuju pesan asli"` : ''}>
                    <div class="font-bold text-[10.5px] leading-tight truncate" style="color: #0F766E;">
                        ${escapeChatHtml(replySender)}
                    </div>
                    ${replySnippet ? `<p class="text-slate-600 text-[10.5px] line-clamp-2 mt-0.5 leading-snug break-words">${escapeChatHtml(replySnippet)}</p>` : ''}
                </div>
            `;
        }

        const selfAvatarHtml = `
            <div class="w-7 h-7 sm:w-8 sm:h-8 rounded-full overflow-hidden shrink-0 border border-teal-200/80 shadow-2xs flex items-center justify-center bg-gradient-to-br from-teal-500 to-teal-700 text-white select-none mt-0.5"
                 title="Anda">
                ${authAvatarUrl ? `<img src="${authAvatarUrl}" alt="Anda" class="w-full h-full object-cover" onerror="this.remove()">` : `<span class="text-[10px] sm:text-[11px] font-bold text-white">${authInitials}</span>`}
            </div>
        `;

        const selfBadgeStyle = getDivisionBadgeStyle(authUserBadge);

        bubble.innerHTML = `
            <div style="background-color: #EAF4FE; border: 1px solid #CFE4FC; box-shadow: 0 1px 2px rgba(0,0,0,0.05); max-width: min(80%, 380px); min-width: 140px;"
                 class="rounded-xl rounded-tr-xs px-2.5 py-1.5 sm:px-3 sm:py-2 text-xs space-y-1 relative new-chat-highlight-self">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-1.5 min-w-0">
                        <span class="font-bold text-[11px] text-teal-950 truncate">Anda</span>
                        <span style="background-color: ${selfBadgeStyle.bg}; color: ${selfBadgeStyle.text}; border: 1px solid ${selfBadgeStyle.border};" class="px-1.5 py-0.5 rounded-full text-[8.5px] font-bold tracking-wide shrink-0 leading-none shadow-2xs">
                            ${escapeChatHtml(authUserBadge)}
                        </span>
                    </div>
                    <div class="relative shrink-0 msg-menu-container">
                        <button type="button"
                                class="w-6 h-6 rounded-md text-slate-500 hover:text-slate-800 hover:bg-black/5 flex items-center justify-center transition cursor-pointer"
                                title="Pilihan pesan">
                            <svg class="w-4 h-4 text-slate-600 hover:text-slate-900" fill="currentColor" viewBox="0 0 20 20">
                                <path d="M10 6a2 2 0 110-4 2 2 0 010 4zM10 12a2 2 0 110-4 2 2 0 010 4zM10 18a2 2 0 110-4 2 2 0 010 4z"/>
                            </svg>
                        </button>
                    </div>
                </div>
                ${replyBox}
                ${msg ? `<p class="text-slate-800 leading-snug whitespace-pre-line text-[11.5px] font-normal">${formatChatMessageHtml(msg)}</p>` : ''}
                ${mediaNotice}
                ${locNotice}
                <div class="flex justify-end items-center gap-1 text-[9.5px] text-slate-400 font-mono pt-0.5 select-none leading-none">
                    <span>${timeStr}</span>
                    <span class="status-indicator inline-flex items-center text-slate-400 ml-0.5" title="Mengirim...">
                        <svg class="w-3 h-3 text-slate-400 shrink-0 animate-pulse" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <circle cx="12" cy="12" r="10"/><path stroke-linecap="round" d="M12 6v6l4 2"/>
                        </svg>
                    </span>
                </div>
            </div>
            ${selfAvatarHtml}
        `;
        ensureChatDateDivider();
        stream.appendChild(bubble);
        if (scrollBox) {
            scrollBox.scrollTop = scrollBox.scrollHeight;
        }
    }

    try {
        const res = await fetch(form.action, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
            },
            body: formData,
        });

        if (!res.ok) {
            const errData = await res.json().catch(() => ({}));
            const errMsg = errData.message || (res.status === 403 ? 'Anda tidak memiliki hak akses untuk mengirim pesan pada tiket ini (AC-05: Khusus teknisi tim penanganan / PIC).' : (res.status === 419 ? 'Sesi login telah kedaluwarsa, silakan muat ulang halaman.' : `Gagal mengirim pesan (HTTP ${res.status})`));
            throw new Error(errMsg);
        }

        const data = await res.json();
        const chron = data.chronology;

        if (chron && chron.id) {
            highestChronologyId = Math.max(highestChronologyId, chron.id);
        }

        dismissOverdueAlert();

        // Transition pending clock icon -> double grey checkmark (Terkirim) like WhatsApp
        const tempBubbleRow = document.getElementById(tempRowId);
        const existingRealRow = chron && chron.id ? document.getElementById('chron-row-' + chron.id) : null;

        if (existingRealRow && tempBubbleRow && tempBubbleRow !== existingRealRow) {
            // Live stream / SSE or polling already rendered the real message! Remove the optimistic placeholder to prevent duplicate
            tempBubbleRow.remove();
        } else if (tempBubbleRow && chron) {
            tempBubbleRow.id = 'chron-row-' + chron.id;
            tempBubbleRow.removeAttribute('data-pending');
            const bubbleBox = tempBubbleRow.firstElementChild;
            if (bubbleBox) {
                bubbleBox.id = 'chron-bubble-' + chron.id;
                bubbleBox.dataset.id = chron.id;
                bubbleBox.dataset.sender = 'Anda';
                bubbleBox.dataset.realSender = CFG.authUserName;
                bubbleBox.dataset.role = data.sender_badge || authUserBadge;
                bubbleBox.dataset.message = msg || (chron.message || '');
                bubbleBox.dataset.time = (chron.created_at || '') + ' WIB';
                bubbleBox.dataset.read = 'Belum dibaca';
                bubbleBox.dataset.readBy = '[]';
                bubbleBox.dataset.lat = chron.latitude || '';
                bubbleBox.dataset.lng = chron.longitude || '';
                const finalPhotoUrl = data.photo_url || (chron.photo_path ? `/storage/${chron.photo_path}` : (localMediaPreviewUrl || ''));
                bubbleBox.dataset.photo = finalPhotoUrl;
                bubbleBox.dataset.category = chron.category || 'LAIN';

                // Langsung update container media: hilangkan spinner loading dan jadikan foto permanen interaktif
                const mediaContainer = bubbleBox.querySelector('.chat-media-preview-container');
                if (mediaContainer) {
                    if (finalPhotoUrl) {
                        const isPdfFile = finalPhotoUrl.toLowerCase().endsWith('.pdf') || (chron.photo_path && chron.photo_path.toLowerCase().endsWith('.pdf'));
                        if (isPdfFile) {
                            mediaContainer.innerHTML = `
                                <a href="${finalPhotoUrl}" target="_blank" rel="noopener noreferrer"
                                   style="width: 210px; max-width: 100%; border-radius: 10px; border: 1px solid #E2E8F0;"
                                   class="flex items-center gap-2.5 p-2 bg-rose-50/70 hover:bg-rose-100/80 border-rose-200 text-rose-800 transition rounded-xl group shadow-2xs">
                                    <div class="w-8 h-8 rounded-lg bg-rose-500 text-white flex items-center justify-center shrink-0 shadow-xs">
                                        <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                                        </svg>
                                    </div>
                                    <div class="truncate flex-1">
                                        <span class="block text-xs font-bold text-slate-800 truncate">${chron.photo_path ? chron.photo_path.split('/').pop() : 'Dokumen.pdf'}</span>
                                        <span class="block text-[10px] text-rose-600 font-semibold group-hover:underline">Buka PDF &nearr;</span>
                                    </div>
                                </a>
                            `;
                        } else {
                            mediaContainer.innerHTML = `
                                <button type="button"
                                        onclick="openImageLightbox('${finalPhotoUrl}', 'Foto Dokumentasi - Anda')"
                                        style="width: 190px; max-width: 100%; border-radius: 10px; overflow: hidden; border: 1px solid #E2E8F0; display: block;"
                                        class="block group relative shadow-2xs bg-slate-100 cursor-pointer text-left">
                                    <img src="${finalPhotoUrl}"
                                         alt="Bukti Foto"
                                         loading="lazy"
                                         style="width: 100%; height: 118px; object-fit: cover; display: block;"
                                         class="group-hover:scale-105 transition duration-200">
                                    <div class="absolute inset-0 bg-slate-900/35 opacity-0 group-hover:opacity-100 transition flex items-center justify-center text-white font-bold text-[11px] gap-1 backdrop-blur-[1px]">
                                        <svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0zM10 7v3m0 0v3m0-3h3m-3 0H7"/></svg>
                                        <span>Perbesar &rarr;</span>
                                    </div>
                                </button>
                            `;
                        }
                    } else if (data.video_url) {
                        mediaContainer.innerHTML = `
                            <div class="pt-0.5" style="width: 220px; max-width: 100%;">
                                <video controls class="rounded-xl border border-slate-200 w-full" style="max-height: 160px;">
                                    <source src="${data.video_url}" type="video/mp4">
                                </video>
                            </div>
                        `;
                    } else {
                        mediaContainer.remove();
                    }
                }

                const statusSpan = bubbleBox.querySelector('.status-indicator');
                if (statusSpan) {
                    statusSpan.title = 'Terkirim';
                    statusSpan.className = 'status-indicator inline-flex items-center text-slate-400 ml-0.5';
                    statusSpan.innerHTML = `
                        <svg class="w-3.5 h-3 text-slate-400" viewBox="0 0 16 11" fill="none">
                            <path d="M11 1.5L4.5 8L1.5 5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M14.5 1.5L8 8L6.5 6.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    `;
                }

                // Populate 3-Dots dropdown menu with real message ID
                const menuContainer = bubbleBox.querySelector('.msg-menu-container');
                if (menuContainer) {
                    menuContainer.innerHTML = `
                        <button type="button"
                                onclick="toggleMessageMenu(${chron.id}, event)"
                                class="w-6 h-6 rounded-md text-slate-500 hover:text-slate-800 hover:bg-black/5 flex items-center justify-center transition cursor-pointer active:scale-95"
                                title="Pilihan pesan">
                            <svg class="w-4 h-4 text-slate-600 hover:text-slate-900" fill="currentColor" viewBox="0 0 20 20">
                                <path d="M10 6a2 2 0 110-4 2 2 0 010 4zM10 12a2 2 0 110-4 2 2 0 010 4zM10 18a2 2 0 110-4 2 2 0 010 4z"/>
                            </svg>
                        </button>
                        <div id="msg-dropdown-${chron.id}"
                             style="bottom: calc(100% + 6px); top: auto; right: 0;"
                             class="msg-action-dropdown hidden absolute right-0 w-52 sm:w-56 rounded-2xl bg-white backdrop-blur-md shadow-[0_12px_36px_rgba(15,23,42,0.16)] p-1.5 z-50 select-none divide-y divide-slate-100 border-0">
                            <div class="space-y-0.5 pb-1">
                                <button type="button" onclick="copyMessageText(${chron.id})" class="group/item w-full flex items-center gap-2.5 px-2.5 py-2 rounded-xl text-[12.5px] font-semibold text-slate-700 hover:bg-teal-50/70 hover:text-teal-900 transition-all duration-150 cursor-pointer text-left">
                                    <span class="w-7 h-7 rounded-lg bg-sky-50 text-sky-600 flex items-center justify-center shrink-0 group-hover/item:scale-105 transition-transform">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3"/></svg>
                                    </span>
                                    <span>Salin</span>
                                </button>
                                <button type="button" onclick="openMessageInfo(${chron.id})" class="group/item w-full flex items-center gap-2.5 px-2.5 py-2 rounded-xl text-[12.5px] font-semibold text-slate-700 hover:bg-teal-50/70 hover:text-teal-900 transition-all duration-150 cursor-pointer text-left">
                                    <span class="w-7 h-7 rounded-lg bg-cyan-50 text-cyan-600 flex items-center justify-center shrink-0 group-hover/item:scale-105 transition-transform">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path stroke-linecap="round" d="M12 16v-4m0-4h.01"/></svg>
                                    </span>
                                    <span>Info Pesan</span>
                                </button>
                                <button type="button" onclick="saveToDocumentation(${chron.id})" class="group/item w-full flex items-center gap-2.5 px-2.5 py-2 rounded-xl text-[12.5px] font-semibold text-slate-700 hover:bg-teal-50/70 hover:text-teal-900 transition-all duration-150 cursor-pointer text-left">
                                    <span class="w-7 h-7 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0 group-hover/item:scale-105 transition-transform">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 13h6m-3-3v6m-9 1V7a2 2 0 012-2h6l2 2h6a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2z"/></svg>
                                    </span>
                                    <span class="truncate">Simpan Dokumentasi</span>
                                </button>
                                <button type="button" onclick="replyToMessage(${chron.id})" class="group/item w-full flex items-center gap-2.5 px-2.5 py-2 rounded-xl text-[12.5px] font-semibold text-slate-700 hover:bg-teal-50/70 hover:text-teal-900 transition-all duration-150 cursor-pointer text-left">
                                    <span class="w-7 h-7 rounded-lg bg-teal-50 text-teal-600 flex items-center justify-center shrink-0 group-hover/item:scale-105 transition-transform">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10h10a5 5 0 015 5v2m-15-7l4-4m-4 4l4 4"/></svg>
                                    </span>
                                    <span>Balas</span>
                                </button>
                                <button type="button" onclick="editMessage(${chron.id})" class="group/item w-full flex items-center gap-2.5 px-2.5 py-2 rounded-xl text-[12.5px] font-semibold text-slate-700 hover:bg-amber-50/70 hover:text-amber-900 transition-all duration-150 cursor-pointer text-left">
                                    <span class="w-7 h-7 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center shrink-0 group-hover/item:scale-105 transition-transform">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                    </span>
                                    <span>Edit Pesan</span>
                                </button>
                            </div>
                            <div class="pt-1">
                                <button type="button" onclick="deleteMessage(${chron.id})" class="group/item w-full flex items-center gap-2.5 px-2.5 py-2 rounded-xl text-[12.5px] font-semibold text-rose-600 hover:bg-rose-50 hover:text-rose-700 transition-all duration-150 cursor-pointer text-left">
                                    <span class="w-7 h-7 rounded-lg bg-rose-50 text-rose-600 flex items-center justify-center shrink-0 group-hover/item:scale-105 transition-transform">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                    </span>
                                    <span>Hapus Pesan</span>
                                </button>
                            </div>
                        </div>
                    `;
                }
            }
        }
        if (scrollBox) {
            scrollBox.scrollTop = scrollBox.scrollHeight;
        }
    } catch (err) {
        console.error('Chat submit error:', err);
        const tempBubbleRow = document.getElementById(tempRowId);
        if (tempBubbleRow) {
            const statusSpan = tempBubbleRow.querySelector('.status-indicator');
            if (statusSpan) {
                statusSpan.title = 'Gagal terkirim: ' + err.message;
                statusSpan.className = 'status-indicator inline-flex items-center text-rose-500 ml-0.5 font-bold cursor-pointer';
                statusSpan.onclick = () => alert('Pesan tidak dapat terkirim:\n' + err.message);
                statusSpan.innerHTML = `⚠️`;
            }
        }
        // Tampilkan notifikasi error agar user langsung tahu penyebabnya
        alert(err.message || 'Gagal mengirim pesan');
    } finally {
        isChatSubmitting = false;
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.classList.remove('opacity-75', 'cursor-not-allowed');
        }
        if (input && window.innerWidth >= 768) {
            input.focus();
        }
    }
}

const SALUTE_EMOJI_SVG = `<svg class="emoji-salute-svg" viewBox="0 0 36 36" aria-label="🫡"><circle cx="17" cy="18" r="15" fill="#FFCC4D"/><ellipse cx="11.5" cy="16.5" rx="2.1" ry="2.8" fill="#664500"/><ellipse cx="21.5" cy="16.5" rx="2.1" ry="2.8" fill="#664500"/><path d="M12.5 24.5h8" stroke="#664500" stroke-width="2.3" stroke-linecap="round"/><path d="M9.5 11.8c1.2-.8 2.8-.8 4 0" stroke="#664500" stroke-width="1.8" stroke-linecap="round" fill="none"/><path d="M18.5 10.5l10.2-2.2c1.4-.3 2.7.5 3.1 1.8l1.8 6c.4 1.3-.3 2.7-1.6 3.2l-3.8 1.4c-1.1.4-2.3-.2-2.7-1.3l-1.1-3.3-5.6 1.2c-1.2.3-2.4-.5-2.6-1.7-.3-1.2.5-2.4 1.7-2.7l.6-.4z" fill="#F4900C"/><path d="M18.2 10.8l9.5-2c1.1-.2 2.1.4 2.4 1.4l.4 1.4-11.8 2.5c-.9.2-1.8-.4-2-1.3-.2-.9.4-1.8 1.5-2z" fill="#FFAC33"/></svg>`;

function escapeChatHtml(text) {
    const p = document.createElement('p');
    p.textContent = text;
    return p.innerHTML;
}

const MENTION_USERS_LIST = CFG.mentionUsers;
const selectedMentionUserIds = new Set();
let mentionFilteredUsers = [];
let mentionActiveIndex = 0;
let mentionTriggerStart = -1;

function formatChatMessageHtml(text) {
    let html = escapeChatHtml(text).replace(/🫡/g, SALUTE_EMOJI_SVG);
    if (Array.isArray(MENTION_USERS_LIST) && MENTION_USERS_LIST.length > 0) {
        const sortedNames = MENTION_USERS_LIST
            .map(u => String(u.name || '').trim())
            .filter(Boolean)
            .sort((a, b) => b.length - a.length);
        if (sortedNames.length > 0) {
            const escapedNames = sortedNames.map(n => escapeChatHtml(n).replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
            const regex = new RegExp('(^|\\s)(@(?:' + escapedNames.join('|') + '))(?=\\s|$|[.,!?:;])', 'gi');
            html = html.replace(regex, '$1<span class="inline-block font-bold text-sky-700 bg-sky-50 border border-sky-200/80 px-1 rounded">$2</span>');
        }
    }
    return html;
}

function syncQuickChatHighlight() {
    const inputEl = document.getElementById('quick-chat-input');
    const highlightEl = document.getElementById('quick-chat-highlight');
    if (!inputEl || !highlightEl) return;

    const val = inputEl.value || '';
    if (!val) {
        highlightEl.innerHTML = '';
        highlightEl.scrollLeft = 0;
        return;
    }

    let html = escapeChatHtml(val);
    if (Array.isArray(MENTION_USERS_LIST) && MENTION_USERS_LIST.length > 0) {
        const sortedNames = MENTION_USERS_LIST
            .map(u => String(u.name || '').trim())
            .filter(Boolean)
            .sort((a, b) => b.length - a.length);
        if (sortedNames.length > 0) {
            const escapedNames = sortedNames.map(n => escapeChatHtml(n).replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
            const regex = new RegExp('(^|\\s)(@(?:' + escapedNames.join('|') + '))(?=\\s|$|[.,!?:;])', 'gi');
            html = html.replace(regex, '$1<span style="color: #0284C7; background-color: rgba(224, 242, 254, 0.85); border-radius: 3px;">$2</span>');
        }
    }
    highlightEl.innerHTML = html;
    highlightEl.scrollLeft = inputEl.scrollLeft;
}

function getMentionInitials(name) {
    const parts = String(name || 'U').trim().split(/\s+/);
    if (parts.length === 1) return parts[0].substring(0, 2).toUpperCase();
    return (parts[0][0] + parts[1][0]).toUpperCase();
}

function renderMentionPicker() {
    const popup = document.getElementById('mention-picker-popup');
    if (!popup) return;
    if (mentionFilteredUsers.length === 0) {
        popup.classList.add('hidden');
        popup.innerHTML = '';
        return;
    }
    popup.innerHTML = `<div class="px-3.5 py-2 bg-slate-50/90 text-[10px] font-extrabold uppercase tracking-wider text-slate-500 sticky top-0 border-b border-slate-100">Tag Pihak Terkait</div>` + mentionFilteredUsers.map((u, i) => {
        const activeCls = i === mentionActiveIndex ? 'bg-teal-50 text-teal-900' : 'hover:bg-slate-50 text-slate-800';
        return `<button type="button" onclick="selectMentionUser(${u.id})" class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 transition cursor-pointer ${activeCls}">
            <span class="w-7 h-7 rounded-full bg-teal-600/15 text-[#0D9488] font-bold text-[10px] flex items-center justify-center shrink-0">${escapeChatHtml(getMentionInitials(u.name))}</span>
            <div class="min-w-0 flex-1">
                <span class="block text-xs font-bold truncate leading-tight">${escapeChatHtml(u.name)}</span>
                <span class="block text-[10px] text-slate-400 truncate mt-0.5">${escapeChatHtml(u.division || 'Staff')}${u.code ? ' &bull; ' + escapeChatHtml(u.code) : ''}</span>
            </div>
        </button>`;
    }).join('');
    popup.classList.remove('hidden');
}

function closeMentionPicker() {
    const popup = document.getElementById('mention-picker-popup');
    if (popup) {
        popup.classList.add('hidden');
        popup.innerHTML = '';
    }
    mentionFilteredUsers = [];
    mentionActiveIndex = 0;
    mentionTriggerStart = -1;
}

function handleMentionInput(inputEl) {
    if (!inputEl) return;
    syncQuickChatHighlight();
    const val = inputEl.value || '';
    const cursor = typeof inputEl.selectionStart === 'number' ? inputEl.selectionStart : val.length;
    const beforeCursor = val.slice(0, cursor);
    const match = beforeCursor.match(/(?:^|\s)@([^\s@]{0,40})$/);
    if (!match) {
        closeMentionPicker();
        return;
    }
    const query = (match[1] || '').toLowerCase();
    mentionTriggerStart = beforeCursor.lastIndexOf('@');
    mentionFilteredUsers = MENTION_USERS_LIST.filter(u =>
        (u.name || '').toLowerCase().includes(query) ||
        (u.division || '').toLowerCase().includes(query) ||
        (u.code || '').toLowerCase().includes(query)
    ).slice(0, 12);
    mentionActiveIndex = 0;
    renderMentionPicker();
}

function handleMentionKeydown(e) {
    const popup = document.getElementById('mention-picker-popup');
    if (!popup || popup.classList.contains('hidden') || mentionFilteredUsers.length === 0) {
        return false;
    }
    if (e.key === 'ArrowDown') {
        e.preventDefault();
        mentionActiveIndex = (mentionActiveIndex + 1) % mentionFilteredUsers.length;
        renderMentionPicker();
        return true;
    }
    if (e.key === 'ArrowUp') {
        e.preventDefault();
        mentionActiveIndex = (mentionActiveIndex - 1 + mentionFilteredUsers.length) % mentionFilteredUsers.length;
        renderMentionPicker();
        return true;
    }
    if (e.key === 'Enter' || e.key === 'Tab') {
        e.preventDefault();
        const chosen = mentionFilteredUsers[mentionActiveIndex];
        if (chosen) selectMentionUser(chosen.id);
        return true;
    }
    if (e.key === 'Escape') {
        e.preventDefault();
        closeMentionPicker();
        return true;
    }
    return false;
}

function selectMentionUser(userId) {
    const user = MENTION_USERS_LIST.find(u => Number(u.id) === Number(userId));
    const inputEl = document.getElementById('quick-chat-input');
    if (!user || !inputEl) return;

    const val = inputEl.value || '';
    const cursor = typeof inputEl.selectionStart === 'number' ? inputEl.selectionStart : val.length;
    const startIdx = mentionTriggerStart >= 0 ? mentionTriggerStart : cursor;
    const inserted = '@' + user.name + ' ';
    inputEl.value = val.slice(0, startIdx) + inserted + val.slice(cursor);
    const newPos = startIdx + inserted.length;
    inputEl.focus();
    if (typeof inputEl.setSelectionRange === 'function') {
        inputEl.setSelectionRange(newPos, newPos);
    }

    selectedMentionUserIds.add(Number(user.id));
    const hidden = document.getElementById('chron_mentioned_user_ids');
    if (hidden) {
        hidden.value = Array.from(selectedMentionUserIds).join(',');
    }
    syncQuickChatHighlight();
    closeMentionPicker();
}

document.addEventListener('click', function(ev) {
    const popup = document.getElementById('mention-picker-popup');
    const inputEl = document.getElementById('quick-chat-input');
    if (popup && !popup.classList.contains('hidden') && !popup.contains(ev.target) && ev.target !== inputEl) {
        closeMentionPicker();
    }
});

let quickReplyAnimFrame = null;

function syncChatScrollDuringQuickReplyAnim(durationMs = 310) {
    const scrollBox = document.getElementById('chat-stream-box');
    if (!scrollBox) return;
    if (quickReplyAnimFrame) {
        cancelAnimationFrame(quickReplyAnimFrame);
    }
    const start = performance.now();
    function step(now) {
        scrollBox.scrollTop = scrollBox.scrollHeight;
        if (now - start < durationMs) {
            quickReplyAnimFrame = requestAnimationFrame(step);
        } else {
            scrollBox.scrollTop = scrollBox.scrollHeight;
            quickReplyAnimFrame = null;
        }
    }
    quickReplyAnimFrame = requestAnimationFrame(step);
}

function toggleQuickReplyPanel(e) {
    if (e) {
        e.preventDefault();
        e.stopPropagation();
    }
    const card = document.getElementById('quick-reply-card');
    const chevron = document.getElementById('quick-reply-chevron');
    if (!card) return;
    const isCollapsed = card.classList.contains('is-collapsed');

    if (isCollapsed) {
        card.classList.remove('is-collapsed');
        card.classList.add('is-expanded');
        if (chevron) chevron.style.transform = 'rotate(180deg)';
        syncChatScrollDuringQuickReplyAnim(310);
    } else {
        closeQuickReplyPanel();
    }
}

function closeQuickReplyPanel() {
    const card = document.getElementById('quick-reply-card');
    const chevron = document.getElementById('quick-reply-chevron');
    const wasExpanded = card && card.classList.contains('is-expanded');

    if (card) {
        card.classList.remove('is-expanded');
        card.classList.add('is-collapsed');
    }
    if (chevron) chevron.style.transform = 'rotate(0deg)';

    if (wasExpanded) {
        syncChatScrollDuringQuickReplyAnim(310);
    }
}

document.addEventListener('click', function(event) {
    const card = document.getElementById('quick-reply-card');
    if (card && card.classList.contains('is-expanded') && !card.contains(event.target)) {
        closeQuickReplyPanel();
    }
});

// Sinkronisasi posisi kanan Pesan Cepat agar menempel ke ujung kanan area chat
function syncQuickReplyAlignment() {
    const dock = document.getElementById('quick-reply-dock');
    if (!dock) return;
    const basePad = window.innerWidth >= 640 ? 12 : 8;
    dock.style.paddingRight = basePad + 'px';
}

onTicketingShowReady(() => {
    syncQuickReplyAlignment();
    window.addEventListener('resize', syncQuickReplyAlignment);
    if (window.ResizeObserver) {
        const sbEl = document.getElementById('chat-stream-box');
        const scEl = document.getElementById('chat-stream-container');
        const ro = new ResizeObserver(() => syncQuickReplyAlignment());
        if (sbEl) ro.observe(sbEl);
        if (scEl) ro.observe(scEl);
    }

    // Sinkronisasi Pesan Cepat Kustom dari LocalStorage jika pengguna baru saja mengubahnya di Pengaturan
    (function syncCustomQuickRepliesFromStorage() {
        try {
            const uid = CFG.authUserId;
            const raw = localStorage.getItem('gomsn_quick_replies_user_' + uid);
            if (!raw) return;
            const list = JSON.parse(raw);
            const body = document.getElementById('quick-reply-body');
            if (!body || !Array.isArray(list) || list.length === 0) return;
            body.innerHTML = '';
            list.forEach(item => {
                let text = typeof item === 'string' ? item.trim() : String((item && item.text) || '').trim();
                if (text === 'Investigasi titik & pengukuran OTDR') {
                    text = 'Siap laksanakan 🫡';
                }
                const cat = (typeof item === 'object' && item && item.category) ? String(item.category) : 'LAIN';
                if (!text) return;
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'qr-item-btn';
                btn.onclick = () => setQuickChip(text, cat);
                btn.innerHTML = `
                    <svg class="w-4 h-4 text-slate-400 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10c0 3.866-3.582 7-8 7a8.841 8.841 0 01-4.083-.98L2 17l1.338-3.123C2.493 12.767 2 11.434 2 10c0-3.866 3.582-7 8-7s8 3.134 8 7zM6 8h8v1.5H6V8zm0 3h5.5v1.5H6V11z" clip-rule="evenodd"/></svg>
                    <span>${formatChatMessageHtml(text)}</span>
                `;
                body.appendChild(btn);
            });
        } catch (e) {}
    })();
});

function setQuickChip(text, category) {
    const input = document.getElementById('quick-chat-input');
    const catInput = document.getElementById('chron_category');
    if (input) {
        input.value = text;
        input.focus();
    }
    if (catInput) {
        catInput.value = category || 'LAIN';
    }
    closeQuickReplyPanel();
}

function updateAttachmentLabel(fileInput) {
    const label = document.getElementById('attachment-name');
    if (!label) return;
    if (fileInput.files && fileInput.files.length > 0) {
        label.innerText = '📎 ' + fileInput.files[0].name;
    } else {
        label.innerText = '';
    }
}

// Fast client-side image compression for mobile uploads (< 400KB payload)
async function compressImageIfNeeded(file, maxDimension = 1600, quality = 0.82) {
    if (!file || !file.type || !file.type.startsWith('image/') || file.type === 'image/gif') {
        return file;
    }
    // Jika ukuran file sudah di bawah 450 KB, tidak perlu kompres lagi
    if (file.size <= 450 * 1024) {
        return file;
    }

    return new Promise((resolve) => {
        const reader = new FileReader();
        reader.onload = function(e) {
            const img = new Image();
            img.onload = function() {
                let width = img.width;
                let height = img.height;
                if (width > maxDimension || height > maxDimension) {
                    if (width > height) {
                        height = Math.round((height * maxDimension) / width);
                        width = maxDimension;
                    } else {
                        width = Math.round((width * maxDimension) / height);
                        height = maxDimension;
                    }
                }

                const canvas = document.createElement('canvas');
                canvas.width = width;
                canvas.height = height;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(img, 0, 0, width, height);

                canvas.toBlob(
                    (blob) => {
                        if (blob && blob.size < file.size) {
                            const cleanName = file.name.replace(/\.[^/.]+$/, "") + ".jpg";
                            const compressedFile = new File([blob], cleanName, {
                                type: 'image/jpeg',
                                lastModified: Date.now()
                            });
                            console.log(`[Photo Optimizer] Compressed: ${(file.size/1024).toFixed(0)}KB -> ${(compressedFile.size/1024).toFixed(0)}KB`);
                            resolve(compressedFile);
                        } else {
                            resolve(file);
                        }
                    },
                    'image/jpeg',
                    quality
                );
            };
            img.onerror = () => resolve(file);
            img.src = e.target.result;
        };
        reader.onerror = () => resolve(file);
        reader.readAsDataURL(file);
    });
}

// Handlers for WhatsApp-style attachment menu options
async function handleFileChosen(input, typeName) {
    const label = document.getElementById('attachment-name');
    const photoChip = document.getElementById('photo-attached-preview');
    const photoText = document.getElementById('photo-preview-text');
    const mediaInput = document.getElementById('input_upload_media');

    if (input.files && input.files.length > 0) {
        let file = input.files[0];
        const isPdf = file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf');

        if (file.type && file.type.startsWith('image/')) {
            if (label) label.innerText = '⚙️ Mengoptimalkan foto...';
            if (photoText) photoText.innerText = '⚙️ Mengompres foto...';
            if (photoChip) photoChip.classList.remove('hidden');
            file = await compressImageIfNeeded(file);
        }

        // Transfer compressed file into the actual form input
        const dt = new DataTransfer();
        dt.items.add(file);
        if (mediaInput) {
            mediaInput.files = dt.files;
        }

        const sizeKb = Math.round(file.size / 1024);
        if (label) label.innerText = (isPdf ? '📄 Dokumen PDF' : '📎 ' + typeName) + ' (' + sizeKb + ' KB)';
        if (photoText) photoText.innerText = (isPdf ? '📄 PDF: ' : '📷 ' + typeName + ': ') + file.name + ' (' + sizeKb + ' KB)';
        if (photoChip) photoChip.classList.remove('hidden');
    }
}

function clearAttachedPhoto() {
    const mediaInput = document.getElementById('input_upload_media');
    const videoInput = document.getElementById('input_record_video');
    const plainInput = document.getElementById('input_camera_plain');
    const gpsRawInput = document.getElementById('input_camera_gps_raw');
    const photoChip = document.getElementById('photo-attached-preview');
    const photoText = document.getElementById('photo-preview-text');
    const label = document.getElementById('attachment-name');

    if (mediaInput) mediaInput.value = '';
    if (videoInput) videoInput.value = '';
    if (plainInput) plainInput.value = '';
    if (gpsRawInput) gpsRawInput.value = '';
    if (photoChip) photoChip.classList.add('hidden');
    if (photoText) photoText.innerText = '';
    if (label && !label.innerText.includes('GPS')) label.innerText = '';
}

let currentGpsAddressLines = [];

// Reverse geocoding helper using Nominatim + BigDataCloud fallback
async function fetchGpsAddress(lat, lng) {
    if (!lat || !lng) return;
    try {
        const res = await fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lng}&zoom=18&addressdetails=1`);
        if (res.ok) {
            const data = await res.json();
            const a = data.address || {};
            const road = a.road || a.street || a.pedestrian || a.residential || '';
            const sub = a.suburb || a.village || a.neighbourhood || a.quarter || '';
            const city = a.city || a.town || a.municipality || a.county || '';
            const state = a.state || '';
            const lines = [];
            if (road) lines.push(road);
            if (sub) lines.push(sub);
            if (city) lines.push(city);
            if (state) lines.push(state);
            if (lines.length > 0) {
                currentGpsAddressLines = lines;
                return;
            }
        }
    } catch (e) {}

    try {
        const res2 = await fetch(`https://api.bigdatacloud.net/data/reverse-geocode-client?latitude=${lat}&longitude=${lng}&localityLanguage=id`);
        if (res2.ok) {
            const d = await res2.json();
            const sub = d.locality || '';
            const city = d.city ? (d.city.includes('Kota') ? d.city : 'Kota ' + d.city) : '';
            const state = d.principalSubdivision || 'Jawa Barat';
            const lines = [];
            if (sub) lines.push(sub);
            if (city) lines.push(city);
            if (state) lines.push(state);
            if (lines.length > 0) {
                currentGpsAddressLines = lines;
                return;
            }
        }
    } catch (e) {}

    currentGpsAddressLines = ['Kota Bandung', 'Jawa Barat'];
}

function captureCameraWithGps() {
    // 1. Ambil GPS secara otomatis dan prefetch alamat
    if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                const lat = pos.coords.latitude;
                const lng = pos.coords.longitude;
                const acc = Math.min(9999, Math.max(0, Math.round((pos.coords.accuracy || 10) * 100) / 100));

                const latInput = document.getElementById('chron_lat');
                const lngInput = document.getElementById('chron_lng');
                const accInput = document.getElementById('chron_acc');
                if (latInput) latInput.value = lat;
                if (lngInput) lngInput.value = lng;
                if (accInput) accInput.value = acc;

                fetchGpsAddress(lat, lng);
            },
            () => {},
            { enableHighAccuracy: true, timeout: 8000 }
        );
    }
    // 2. Buka kamera
    const rawInput = document.getElementById('input_camera_gps_raw');
    if (rawInput) rawInput.click();
}

// Draw top-right GPS constellation / network icon matching user reference photo
function drawWatermarkNetworkIcon(ctx, rightX, topY, size) {
    ctx.save();
    const cx = rightX - size / 2;
    const cy = topY + size / 2;
    const radius = size * 0.14;

    const n1x = cx - size * 0.12;
    const n1y = cy - size * 0.22;
    const n2x = cx - size * 0.32;
    const n2y = cy + size * 0.32;
    const n3x = cx + size * 0.34;
    const n3y = cy - size * 0.02;

    ctx.shadowColor = 'rgba(0, 0, 0, 0.4)';
    ctx.shadowBlur = 6;
    ctx.shadowOffsetX = 0;
    ctx.shadowOffsetY = 2;

    // Connecting cyan lines
    ctx.strokeStyle = '#0EA5E9';
    ctx.lineWidth = Math.max(3, size * 0.08);
    ctx.beginPath();
    ctx.moveTo(n2x, n2y);
    ctx.lineTo(n1x, n1y);
    ctx.lineTo(n3x, n3y);
    ctx.stroke();

    // Draw nodes
    [ [n1x, n1y, '#0284C7'], [n2x, n2y, '#0369A1'], [n3x, n3y, '#38BDF8'] ].forEach(([nx, ny, col]) => {
        ctx.beginPath();
        ctx.arc(nx, ny, radius, 0, Math.PI * 2);
        ctx.fillStyle = col;
        ctx.fill();
        ctx.strokeStyle = '#FFFFFF';
        ctx.lineWidth = Math.max(2, size * 0.04);
        ctx.stroke();
    });

    ctx.restore();
}

function processGpsWatermark(fileInput) {
    if (!fileInput.files || fileInput.files.length === 0) return;
    const file = fileInput.files[0];
    const reader = new FileReader();

    const label = document.getElementById('attachment-name');
    const photoChip = document.getElementById('photo-attached-preview');
    const photoText = document.getElementById('photo-preview-text');
    if (label) label.innerText = '📸 Memproses Watermark GPS...';
    if (photoText) photoText.innerText = '📸 Menyiapkan Watermark GPS...';
    if (photoChip) photoChip.classList.remove('hidden');

    reader.onload = function(e) {
        const img = new Image();
        img.onload = async function() {
            // Skala foto jika lebih besar dari 1600px agar upload di HP sangat cepat (< 350 KB)
            let targetWidth = img.width;
            let targetHeight = img.height;
            const maxDim = 1600;
            if (targetWidth > maxDim || targetHeight > maxDim) {
                if (targetWidth > targetHeight) {
                    targetHeight = Math.round((targetHeight * maxDim) / targetWidth);
                    targetWidth = maxDim;
                } else {
                    targetWidth = Math.round((targetWidth * maxDim) / targetHeight);
                    targetHeight = maxDim;
                }
            }

            const canvas = document.createElement('canvas');
            canvas.width = targetWidth;
            canvas.height = targetHeight;
            const ctx = canvas.getContext('2d');

            // 1. Draw original photo scaled
            ctx.drawImage(img, 0, 0, targetWidth, targetHeight);

            // 2. Coordinates & Date (Matching User Reference Image)
            const latVal = parseFloat(document.getElementById('chron_lat')?.value);
            const lngVal = parseFloat(document.getElementById('chron_lng')?.value);
            const hasCoords = !isNaN(latVal) && !isNaN(lngVal);

            const d = new Date();
            const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
            const pad = n => String(n).padStart(2, '0');
            const dateStr = `${months[d.getMonth()]} ${d.getDate()}, ${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;

            let coordStr = '';
            if (hasCoords) {
                const latDir = latVal < 0 ? 'S' : 'N';
                const lngDir = lngVal < 0 ? 'W' : 'E';
                coordStr = `${Math.abs(latVal).toFixed(5)}${latDir} ${Math.abs(lngVal).toFixed(5)}${lngDir}`;
            }

            // Ensure address is fetched if coords are available
            if (hasCoords && currentGpsAddressLines.length === 0) {
                await fetchGpsAddress(latVal, lngVal);
            }
            const addressLines = currentGpsAddressLines.length > 0 ? currentGpsAddressLines : ['Kota Bandung', 'Jawa Barat'];

            // 3. Watermark Text Configuration (Right-aligned, bottom-right corner)
            const fontSize = Math.max(18, Math.round(targetWidth * 0.032));
            const lineHeight = Math.round(fontSize * 1.4);
            const marginX = Math.round(targetWidth * 0.045);
            const marginY = Math.round(targetHeight * 0.045);

            ctx.font = '700 ' + fontSize + 'px -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif';
            ctx.textAlign = 'right';
            ctx.textBaseline = 'alphabetic';

            const lines = [dateStr];
            if (coordStr) lines.push(coordStr);
            addressLines.forEach(l => lines.push(l));

            const totalHeight = (lines.length - 1) * lineHeight;
            const startY = targetHeight - marginY - totalHeight;

            lines.forEach((line, idx) => {
                const lineY = startY + (idx * lineHeight);
                ctx.save();
                ctx.shadowColor = 'rgba(0, 0, 0, 0.85)';
                ctx.shadowBlur = Math.round(fontSize * 0.35);
                ctx.shadowOffsetX = 0;
                ctx.shadowOffsetY = Math.round(fontSize * 0.1);

                ctx.strokeStyle = 'rgba(0, 0, 0, 0.9)';
                ctx.lineWidth = Math.max(3, Math.round(fontSize * 0.18));
                ctx.lineJoin = 'round';
                ctx.strokeText(line, targetWidth - marginX, lineY);

                // Crisp pure white text
                ctx.fillStyle = '#FFFFFF';
                ctx.fillText(line, targetWidth - marginX, lineY);
                ctx.restore();
            });

// 4. Draw Official MSN Logo on top-right (Base64 embedded for instant, zero-CORS rendering with natural aspect ratio)
            const logoWidth = Math.max(90, Math.round(targetWidth * 0.13));
            const logoImg = new Image();
            logoImg.onload = function() {
                const aspect = (logoImg.naturalHeight || 399) / (logoImg.naturalWidth || 489);
                const logoHeight = Math.round(logoWidth * aspect);
                const logoX = targetWidth - marginX - logoWidth;
                const logoY = marginY;

                ctx.save();
                ctx.shadowColor = 'rgba(0, 0, 0, 0.45)';
                ctx.shadowBlur = Math.round(logoWidth * 0.06);
                ctx.shadowOffsetX = 0;
                ctx.shadowOffsetY = Math.round(logoWidth * 0.02);
                ctx.drawImage(logoImg, logoX, logoY, logoWidth, logoHeight);
                ctx.restore();
                finalizeWatermarkedCanvas();
            };
            logoImg.onerror = function() {
                // Fallback to stylized network icon if image load fails
                drawWatermarkNetworkIcon(ctx, targetWidth - marginX, marginY, logoWidth);
                finalizeWatermarkedCanvas();
            };
            const logoBase64 = CFG.msnLogoUrl;
            logoImg.src = logoBase64 || CFG.msnLogoUrl;

            function finalizeWatermarkedCanvas() {
                // 5. Convert canvas to Blob & assign to input (0.84 quality for lightweight super-fast upload)
                canvas.toBlob(function(blob) {
                    const cleanName = file.name.replace(/\.[^/.]+$/, "") + ".jpg";
                    const watermarkedFile = new File([blob], 'GPS_' + cleanName, { type: 'image/jpeg' });
                    const dataTransfer = new DataTransfer();
                    dataTransfer.items.add(watermarkedFile);
                    const mediaInput = document.getElementById('input_upload_media');
                    if (mediaInput) {
                        mediaInput.files = dataTransfer.files;
                    }
                    const sizeKb = Math.round(blob.size / 1024);
                    const label = document.getElementById('attachment-name');
                    if (label) label.innerText = '📸 Watermark GPS Siap (' + sizeKb + ' KB)';

                    const photoChip = document.getElementById('photo-attached-preview');
                    const photoText = document.getElementById('photo-preview-text');
                    if (photoText) photoText.innerText = '📸 Watermark GPS: ' + cleanName + ' (' + sizeKb + ' KB)';
                    if (photoChip) photoChip.classList.remove('hidden');
                }, 'image/jpeg', 0.84);
            }
        };
        img.src = e.target.result;
    };
    reader.readAsDataURL(file);
}

function shareMyCurrentLocation() {
    const input = document.getElementById('quick-chat-input');
    const label = document.getElementById('attachment-name');
    const preview = document.getElementById('gps-attached-preview');
    const previewText = document.getElementById('gps-preview-text');

    if (!navigator.geolocation) {
        alert('Browser Anda tidak mendukung Geolocation.');
        return;
    }
    if (previewText) previewText.innerText = 'Mengambil koordinat GPS...';
    if (preview) preview.classList.remove('hidden');
    navigator.geolocation.getCurrentPosition(
        (pos) => {
            const lat = pos.coords.latitude;
            const lng = pos.coords.longitude;
            // Clamp accuracy so it never exceeds database decimal(6,2)
            const rawAcc = pos.coords.accuracy || 10;
            const acc = Math.min(9999, Math.max(0, Math.round(rawAcc * 100) / 100));

            const latInput = document.getElementById('chron_lat');
            const lngInput = document.getElementById('chron_lng');
            const accInput = document.getElementById('chron_acc');
            if (latInput) latInput.value = lat;
            if (lngInput) lngInput.value = lng;
            if (accInput) accInput.value = acc;

            if (previewText) {
                previewText.innerText = `GPS: ${lat.toFixed(6)}, ${lng.toFixed(6)}`;
            }
            if (preview) {
                preview.classList.remove('hidden');
            }
            if (label) label.innerText = '';

            if (input) {
                input.focus();
            }
        },
        (err) => {
            alert('Gagal mengambil lokasi GPS: ' + err.message);
            if (label) label.innerText = '';
        },
        { enableHighAccuracy: true, timeout: 10000 }
    );
}

function clearAttachedGps() {
    const lat = document.getElementById('chron_lat');
    const lng = document.getElementById('chron_lng');
    const acc = document.getElementById('chron_acc');
    const preview = document.getElementById('gps-attached-preview');
    const previewText = document.getElementById('gps-preview-text');
    const label = document.getElementById('attachment-name');

    if (lat) lat.value = '';
    if (lng) lng.value = '';
    if (acc) acc.value = '';
    if (preview) preview.classList.add('hidden');
    if (previewText) previewText.innerText = '';
    if (label && label.innerText.includes('GPS')) label.innerText = '';
}

// =========================================================================
// VOICE-TO-TEXT SPEECH RECOGNITION (Input Suara Jadi Teks)
// =========================================================================
let speechRecognizer = null;
let isRecordingVoice = false;
let voiceInitialText = '';

function scrollChatInputToEnd(inputEl) {
    if (!inputEl) inputEl = document.getElementById('quick-chat-input');
    if (!inputEl) return;
    try {
        const len = inputEl.value.length;
        inputEl.setSelectionRange(len, len);
    } catch (e) {}
    inputEl.scrollLeft = inputEl.scrollWidth;
    setTimeout(() => {
        if (inputEl) {
            inputEl.scrollLeft = inputEl.scrollWidth;
            try {
                const len = inputEl.value.length;
                inputEl.setSelectionRange(len, len);
            } catch (e) {}
        }
    }, 15);
}

function toggleVoiceRecognition() {
    const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!SpeechRecognition) {
        if (window.Swal) {
            Swal.fire({
                icon: 'warning',
                title: 'Browser Tidak Mendukung',
                text: 'Browser Anda belum mendukung fitur Voice-to-Text (Speech Recognition). Silakan gunakan Google Chrome atau browser berbasis Chromium.',
                confirmButtonColor: '#155E63'
            });
        } else {
            alert('Browser Anda belum mendukung fitur Voice-to-Text. Silakan gunakan Google Chrome.');
        }
        return;
    }

    if (isRecordingVoice) {
        stopVoiceRecognition();
    } else {
        startVoiceRecognition();
    }
}

function startVoiceRecognition() {
    const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!SpeechRecognition) return;

    if (speechRecognizer) {
        try { speechRecognizer.abort(); } catch (e) {}
        speechRecognizer = null;
    }

    try {
        speechRecognizer = new SpeechRecognition();
        speechRecognizer.lang = 'id-ID'; // Bahasa Indonesia
        speechRecognizer.interimResults = true; // Real-time responsif instan saat berbicara
        speechRecognizer.continuous = true; // Terus mendengarkan tanpa putus saat jeda napas
        speechRecognizer.maxAlternatives = 1;

        const micBtn = document.getElementById('btn-voice-to-text');
        const micNormal = document.getElementById('mic-icon-normal');
        const micPulse = document.getElementById('mic-pulse-indicator');
        const micDot = document.getElementById('mic-dot-indicator');
        const chatInput = document.getElementById('quick-chat-input');

        voiceInitialText = (chatInput ? chatInput.value : '');

        // Umpan balik visual instan tanpa delay
        isRecordingVoice = true;
        if (micBtn) {
            micBtn.classList.remove('text-slate-600', 'bg-white');
            micBtn.classList.add('bg-rose-50', 'text-rose-600', 'border-rose-300', 'is-recording');
        }
        if (micNormal) {
            micNormal.classList.remove('text-slate-600');
            micNormal.classList.add('text-rose-600', 'animate-pulse');
        }
        if (micPulse) micPulse.classList.remove('hidden');
        if (micDot) micDot.classList.remove('hidden');

        if (chatInput) {
            chatInput.placeholder = '🎙️ Mendengarkan... Bicara sekarang (otomatis tertulis)';
            chatInput.focus();
        }

        speechRecognizer.onstart = function() {
            isRecordingVoice = true;
        };

        speechRecognizer.onresult = function(event) {
            if (!isRecordingVoice) return;
            let finalAccumulated = '';
            let interimAccumulated = '';

            for (let i = 0; i < event.results.length; ++i) {
                const res = event.results[i];
                if (res.isFinal) {
                    finalAccumulated += res[0].transcript + ' ';
                } else {
                    interimAccumulated += res[0].transcript;
                }
            }

            if (!isRecordingVoice) return;

            const currentSpoken = (finalAccumulated + interimAccumulated).trim();
            if (chatInput && isRecordingVoice) {
                const prefix = voiceInitialText.trim() ? voiceInitialText.trim() + ' ' : '';
                chatInput.value = prefix + currentSpoken;
                chatInput.dispatchEvent(new Event('input', { bubbles: true }));

                // Geser scroll input ke posisi paling kanan agar kata terbaru yang diucapkan selalu terlihat
                scrollChatInputToEnd(chatInput);
            }
        };

        speechRecognizer.onerror = function(event) {
            console.warn('[Voice-to-Text] Error:', event.error);
            if (event.error === 'no-speech') {
                return; // User belum bicara, jangan dihentikan
            }
            stopVoiceRecognition();
            if (event.error === 'not-allowed' || event.error === 'permission-denied') {
                if (window.Swal) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Akses Mikrofon Belum Diizinkan',
                        html: `<div class="text-left text-xs leading-relaxed space-y-2.5">
                            <p>Izin mikrofon belum aktif atau diblokir oleh browser / Windows.</p>
                            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 space-y-1.5 mt-2">
                                <p class="font-bold text-slate-900">Langkah Membuka Izin:</p>
                                <ol class="list-decimal pl-4 space-y-1 text-[11px]">
                                    <li>Klik ikon pengaturan/gembok di sebelah kiri address bar (URL) &rarr; ubah <b>Microphone</b> menjadi <b>Allow / Izinkan</b>.</li>
                                    <li>Buka <b>Windows Settings (Win+I)</b> &rarr; <b>Privacy &amp; Security</b> &rarr; <b>Microphone</b> &rarr; Pastikan <b>Microphone access</b> dan <b>Let desktop apps access your microphone</b> aktif (ON).</li>
                                </ol>
                            </div>
                        </div>`,
                        confirmButtonColor: '#155E63'
                    });
                } else {
                    alert('Akses mikrofon diblokir. Pastikan mikrofon diizinkan di browser dan Windows Privacy Settings.');
                }
            } else if (event.error === 'network') {
                if (window.Swal) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Koneksi Suara Terputus',
                        text: 'Layanan Speech Recognition memerlukan koneksi internet aktif ke server Google.',
                        confirmButtonColor: '#155E63'
                    });
                }
            }
        };

        speechRecognizer.onend = function() {
            stopVoiceRecognition();
        };

        speechRecognizer.start();
    } catch (err) {
        console.error('[Voice-to-Text] Failed to start:', err);
        stopVoiceRecognition();
    }
}

function stopVoiceRecognition() {
    isRecordingVoice = false;
    voiceInitialText = '';
    if (speechRecognizer) {
        try {
            speechRecognizer.onresult = null;
            speechRecognizer.onerror = null;
            speechRecognizer.onend = null;
            speechRecognizer.abort();
        } catch (e) {}
        speechRecognizer = null;
    }

    const micBtn = document.getElementById('btn-voice-to-text');
    const micNormal = document.getElementById('mic-icon-normal');
    const micPulse = document.getElementById('mic-pulse-indicator');
    const micDot = document.getElementById('mic-dot-indicator');
    const chatInput = document.getElementById('quick-chat-input');

    if (micBtn) {
        micBtn.classList.remove('bg-rose-50', 'text-rose-600', 'border-rose-300', 'is-recording');
        micBtn.classList.add('text-slate-600', 'bg-white');
    }
    if (micNormal) {
        micNormal.classList.remove('text-rose-600', 'animate-pulse');
        micNormal.classList.add('text-slate-600');
    }
    if (micPulse) micPulse.classList.add('hidden');
    if (micDot) micDot.classList.add('hidden');

    if (chatInput && chatInput.placeholder.includes('Mendengarkan')) {
        chatInput.placeholder = 'Ketik update koordinasi...';
    }
}

// Attachment Dropup Menu Controls
function toggleAttachmentMenu(e) {
    if (e) {
        e.preventDefault();
        e.stopPropagation();
    }
    const menu = document.getElementById('dropdown-attachment-menu');
    if (!menu) return;
    menu.classList.toggle('hidden');
}

function closeAttachmentMenu() {
    const menu = document.getElementById('dropdown-attachment-menu');
    if (menu) menu.classList.add('hidden');
}

// Close attachment menu if clicked outside
document.addEventListener('click', function(e) {
    const menu = document.getElementById('dropdown-attachment-menu');
    const btn = document.getElementById('btn-attachment-toggle');
    if (!menu || menu.classList.contains('hidden')) return;
    if (btn && btn.contains(e.target)) return;
    if (!menu.contains(e.target)) {
        menu.classList.add('hidden');
    }
});

function openResumeModal() {
    const m = document.getElementById('modal-resume');
    if (m) m.classList.remove('hidden');
}
function closeResumeModal() {
    const m = document.getElementById('modal-resume');
    if (m) m.classList.add('hidden');
}
function toggleResumeForm() {
    openResumeModal();
}
function resumeFormModal(initialMembers) {
    return {
        teamMembers: Array.isArray(initialMembers) && initialMembers.length > 0 ? [...initialMembers] : ['Ricky'],
        addMember() {
            this.teamMembers.push('');
            this.$nextTick(() => {
                const inputs = this.$el.querySelectorAll('input[name="team_members[]"]');
                if (inputs.length > 0) {
                    inputs[inputs.length - 1].focus();
                }
            });
        },
        removeMember(idx) {
            if (this.teamMembers.length > 1) {
                this.teamMembers.splice(idx, 1);
            } else {
                this.teamMembers[0] = '';
            }
        }
    };
}
window.resumeFormModal = resumeFormModal;

// Modal triggers
function openDispatchModal() { document.getElementById('modal-dispatch').classList.remove('hidden'); }
function closeDispatchModal() { document.getElementById('modal-dispatch').classList.add('hidden'); }
function openStopClockModal() { document.getElementById('modal-stopclock').classList.remove('hidden'); }
function closeStopClockModal() { document.getElementById('modal-stopclock').classList.add('hidden'); }
function openJcModal() { 
    document.getElementById('modal-jc').classList.remove('hidden'); 
    window.dispatchEvent(new CustomEvent('jc-modal-opened'));
}
function closeJcModal() { document.getElementById('modal-jc').classList.add('hidden'); }
function openManeuverModal() { document.getElementById('modal-maneuver').classList.remove('hidden'); }
function closeManeuverModal() { document.getElementById('modal-maneuver').classList.add('hidden'); }
function openVerifyCloseModal() { document.getElementById('modal-verify-close').classList.remove('hidden'); }
function closeVerifyCloseModal() { document.getElementById('modal-verify-close').classList.add('hidden'); }
function openCancelModal() { document.getElementById('modal-cancel')?.classList.remove('hidden'); }
function closeCancelModal() { document.getElementById('modal-cancel')?.classList.add('hidden'); }
function openEditTicketModal() { document.getElementById('modal-edit-ticket')?.classList.remove('hidden'); }
function closeEditTicketModal() { document.getElementById('modal-edit-ticket')?.classList.add('hidden'); }
function openReopenModal() { document.getElementById('modal-reopen')?.classList.remove('hidden'); }
function closeReopenModal() { document.getElementById('modal-reopen')?.classList.add('hidden'); }

// Live HTML5 Geolocation helper
function getLiveGpsCoordinates() {
    const label = document.getElementById('gps_label');
    const preview = document.getElementById('gps-attached-preview');
    const previewText = document.getElementById('gps-preview-text');
    if (label) label.innerText = 'Mencari...';

    const applyLiveCoords = (lat, lng, acc, src) => {
        const accVal = Math.min(9999, Math.max(0, Math.round(acc * 100) / 100));
        const latInput = document.getElementById('chron_lat');
        const lngInput = document.getElementById('chron_lng');
        const accInput = document.getElementById('chron_acc');
        if (latInput) latInput.value = lat;
        if (lngInput) lngInput.value = lng;
        if (accInput) accInput.value = accVal;
        if (label) label.innerText = `✓ ${Number(lat).toFixed(3)}, ${Number(lng).toFixed(3)}`;
        if (previewText) previewText.innerText = `GPS: ${Number(lat).toFixed(6)}, ${Number(lng).toFixed(6)} (${src})`;
        if (preview) preview.classList.remove('hidden');
        const btn = document.getElementById('gps_action_btn');
        if (btn) {
            btn.classList.add('bg-emerald-500/30', 'text-emerald-200', 'border-emerald-400/40');
        }
    };

    const fallbackIp = () => {
        fetch('https://ipwho.is/').then(r=>r.json()).then(d => {
            if (d && d.success && d.latitude) {
                applyLiveCoords(d.latitude, d.longitude, 1000, 'IP');
            } else {
                alert('Gagal mendeteksi lokasi GPS atau Jaringan.');
                if (label) label.innerText = 'GPS';
            }
        }).catch(() => {
            alert('Gagal mendeteksi lokasi.');
            if (label) label.innerText = 'GPS';
        });
    };

    if (!navigator.geolocation) {
        fallbackIp();
        return;
    }

    navigator.geolocation.getCurrentPosition(
        (pos) => applyLiveCoords(pos.coords.latitude, pos.coords.longitude, pos.coords.accuracy || 10, 'GPS Satelit'),
        () => {
            navigator.geolocation.getCurrentPosition(
                (fallbackPos) => applyLiveCoords(fallbackPos.coords.latitude, fallbackPos.coords.longitude, fallbackPos.coords.accuracy || 50, 'Jaringan/Wi-Fi'),
                () => fallbackIp(),
                { enableHighAccuracy: false, timeout: 8000 }
            );
        },
        { enableHighAccuracy: true, timeout: 5000 }
    );
}

// Toggle Chat Fullscreen Mode (Zoom Full Size) with Smooth In-Place Transition
let isChatFullscreenTransitioning = false;
let savedChatScrollY = null;

function toggleChatFullscreen() {
    if (isChatFullscreenTransitioning) return;

    const chatCard = document.getElementById('ticket-chat-container') || document.querySelector('.ticket-chat-card');
    if (!chatCard) return;

    const expandIcon = document.getElementById('icon-fs-expand');
    const minimizeIcon = document.getElementById('icon-fs-minimize');
    const fsLabel = document.getElementById('fs_label');
    const backdrop = document.getElementById('chat-fs-backdrop');
    const placeholder = document.getElementById('chat-fs-placeholder');

    const willBeFullscreen = !chatCard.classList.contains('is-chat-fullscreen');

    if (willBeFullscreen) {
        isChatFullscreenTransitioning = true;

        // 1. Simpan posisi scroll vertikal chat sebelum fullscreen & pasang placeholder
        const offset = window.innerWidth < 768 ? 65 : 80;
        const currentRect = chatCard.getBoundingClientRect();
        const currentScroll = window.scrollY || window.pageYOffset || document.documentElement.scrollTop;
        savedChatScrollY = Math.max(0, currentRect.top + currentScroll - offset);

        if (placeholder) {
            placeholder.style.height = (chatCard.offsetHeight || 500) + 'px';
            placeholder.style.width = '100%';
            placeholder.classList.remove('hidden');
        }

        // 2. Tampilkan backdrop dengan smooth fade-in
        if (backdrop) {
            backdrop.classList.remove('hidden');
            requestAnimationFrame(() => {
                backdrop.classList.add('is-visible');
            });
        }

        // 3. Masuk ke mode fullscreen
        chatCard.classList.remove('chat-fs-exiting', 'chat-fs-settling');
        chatCard.classList.add('is-chat-fullscreen', 'chat-fs-entering');
        chatCard.style.height = '100dvh';
        document.body.style.overflow = 'hidden';

        // 4. Update button UI
        if (expandIcon) expandIcon.classList.add('hidden');
        if (minimizeIcon) {
            minimizeIcon.classList.remove('hidden');
            minimizeIcon.classList.add('rotate-90');
            requestAnimationFrame(() => minimizeIcon.classList.remove('rotate-90'));
        }
        if (fsLabel) fsLabel.innerText = 'Kecilkan';

        // 5. Bersihkan class animasi masuk
        setTimeout(() => {
            chatCard.classList.remove('chat-fs-entering');
            isChatFullscreenTransitioning = false;
        }, 280);
    } else {
        isChatFullscreenTransitioning = true;

        // 1. Kunci posisi scroll halaman agar sudah langsung berada di posisi chat (tidak ke atas)
        if (typeof savedChatScrollY === 'number' && savedChatScrollY >= 0) {
            window.scrollTo({ top: savedChatScrollY, behavior: 'instant' });
        }

        // 2. Animasi fade-out backdrop
        if (backdrop) {
            backdrop.classList.remove('is-visible');
        }

        // 3. Animasi keluar halus
        chatCard.classList.remove('chat-fs-entering');
        chatCard.classList.add('chat-fs-exiting');

        // 4. Update button UI
        if (expandIcon) {
            expandIcon.classList.remove('hidden');
            expandIcon.classList.add('scale-75');
            requestAnimationFrame(() => expandIcon.classList.remove('scale-75'));
        }
        if (minimizeIcon) minimizeIcon.classList.add('hidden');
        if (fsLabel) fsLabel.innerText = 'Full Size';

        // 5. Selesai animasi keluar: langsung berada di posisi chat tanpa scroll dari atas ke bawah
        setTimeout(() => {
            if (placeholder) {
                placeholder.classList.add('hidden');
            }

            chatCard.classList.remove('is-chat-fullscreen', 'chat-fs-exiting');
            if (backdrop) backdrop.classList.add('hidden');
            document.body.style.overflow = '';
            adjustChatHeight();

            // Settle halus pada posisi container
            chatCard.classList.add('chat-fs-settling');
            setTimeout(() => {
                chatCard.classList.remove('chat-fs-settling');
            }, 200);

            // Kunci viewport secara instan di posisi chatCard (tidak meloncat ke atas baru ke bawah)
            if (typeof savedChatScrollY === 'number' && savedChatScrollY >= 0) {
                window.scrollTo({ top: savedChatScrollY, behavior: 'instant' });
            } else {
                chatCard.scrollIntoView({ behavior: 'instant', block: 'start' });
            }

            isChatFullscreenTransitioning = false;
        }, 220);
    }

    const chatBox = document.getElementById('chat-stream-box');
    if (chatBox) {
        requestAnimationFrame(() => {
            chatBox.scrollTop = chatBox.scrollHeight;
        });
    }
}

// Responsive dynamic height calculation for all devices
function adjustChatHeight() {
    requestAnimationFrame(() => {
        const chatCard = document.querySelector('.ticket-chat-card');
        if (!chatCard) return;

        // Skip recalculation if in fullscreen zoom mode
        if (chatCard.classList.contains('is-chat-fullscreen')) {
            chatCard.style.height = '100dvh';
            return;
        }

        const isDesktop = window.innerWidth >= 768;
        // On mobile, use window.innerHeight to prevent jarring height shrink/expand when soft keyboard opens/closes
        const windowHeight = isDesktop 
            ? (window.visualViewport ? window.visualViewport.height : window.innerHeight)
            : window.innerHeight;

        let topOffset = 0;
        let bottomOffset = 0;

        if (isDesktop) {
            // Desktop: sticky header (h-16 / ~53px at 82% zoom) + clean clearance
            const header = document.querySelector('header');
            const headerHeight = header ? header.getBoundingClientRect().height : 54;

            // Extra top clearance (+16px) so card top is never clipped under header shadow
            topOffset = headerHeight + 16;
            bottomOffset = 24; 
        } else {
            // Mobile: fixed top header + fixed bottom navbar + safe margin
            const mobHeader = document.querySelector('.md\\:hidden.fixed.top-0');
            const topHeaderHeight = mobHeader ? mobHeader.getBoundingClientRect().height : 48;

            const mobNav = document.querySelector('.md\\:hidden.fixed.bottom-3 nav') || 
                           document.querySelector('.md\\:hidden.fixed.bottom-3');
            const bottomNavHeight = mobNav ? mobNav.getBoundingClientRect().height + 14 : 72;

            topOffset = topHeaderHeight + 14; // Memberi ruang ekstra agar tidak tertutup header mobile
            bottomOffset = bottomNavHeight + 4;
        }

        const calculatedHeight = Math.max(380, Math.floor(windowHeight - topOffset - bottomOffset));
        chatCard.style.height = calculatedHeight + 'px';
    });
}

// Attach listeners for all devices, dynamic viewport changes, and orientation
window.addEventListener('resize', adjustChatHeight);
if (window.visualViewport) {
    window.visualViewport.addEventListener('resize', adjustChatHeight);
}
window.addEventListener('orientationchange', adjustChatHeight);

// Auto scroll chat to bottom and adjust height on load
onTicketingShowReady(() => {
    adjustChatHeight();
    const chatBox = document.getElementById('chat-stream-box');
    if (chatBox) {
        chatBox.scrollTop = chatBox.scrollHeight;
        chatBox.addEventListener('scroll', handleChatScrollPosition, { passive: true });
    }
    initLiveChatSSE();
});

function isChatNearBottom(scrollBox, threshold = 60) {
    if (!scrollBox) return true;
    const distance = scrollBox.scrollHeight - scrollBox.scrollTop - scrollBox.clientHeight;
    return distance <= threshold;
}

function handleChatScrollPosition() {
    const scrollBox = document.getElementById('chat-stream-box');
    const btn = document.getElementById('btn-scroll-to-bottom');
    const newBadge = document.getElementById('new-msg-badge');
    if (!scrollBox || !btn) return;

    if (isChatNearBottom(scrollBox, 60)) {
        btn.style.display = 'none';
        if (newBadge) newBadge.classList.add('hidden');
    } else {
        btn.style.display = 'inline-flex';
    }
}

function scrollToLatestChat() {
    const scrollBox = document.getElementById('chat-stream-box');
    const btn = document.getElementById('btn-scroll-to-bottom');
    const newBadge = document.getElementById('new-msg-badge');
    if (scrollBox) {
        scrollBox.scrollTo({
            top: scrollBox.scrollHeight,
            behavior: 'smooth'
        });
    }
    if (btn) {
        btn.style.display = 'none';
    }
    if (newBadge) {
        newBadge.classList.add('hidden');
    }
}

// Real-Time Chat Synchronization via Laravel Reverb (WebSocket) with Smart Polling Fallback
const CURRENT_AUTH_USER_ID = CFG.authUserId;
const REVERB_ENABLED = CFG.reverbEnabled;
const REVERB_KEY = CFG.reverbKey;
var highestChronologyId = CFG.highestChronologyId;
let currentTicketStateHash = CFG.ticketStateHash || '';
let pollTimer = null;
let liveStateTimer = null;
let isRefreshingLiveSections = false;
let echoConnected = false;

function startFallbackPolling() {
    if (echoConnected || pollTimer) return;
    pollTimer = setInterval(() => {
        if (!document.hidden && !echoConnected) {
            pollLatestMessages();
        }
    }, 5000);
}

function startLiveTicketSyncTimer() {
    if (!liveStateTimer) {
        // Periodic safety sync for ticket metadata/KPIs/relative times even when WebSocket is active
        liveStateTimer = setInterval(() => {
            if (!document.hidden) {
                pollLatestMessages();
            }
        }, 20000);
    }
    // Live 1-minute ticker for active running MTTR display
    setInterval(() => {
        const mttrEl = document.getElementById('live-mttr-elapsed');
        if (!mttrEl || mttrEl.dataset.mttrRunning !== '1') return;
        const nextMins = (parseInt(mttrEl.dataset.mttrMinutes || '0', 10) || 0) + 1;
        mttrEl.dataset.mttrMinutes = String(nextMins);
        const h = Math.floor(nextMins / 60);
        const m = nextMins % 60;
        mttrEl.textContent = 'Berjalan (' + (h > 0 ? `${h}j ${m}m` : `${m}m`) + ')';
    }, 60000);
}

async function refreshLiveTicketSections() {
    if (isRefreshingLiveSections) return;
    isRefreshingLiveSections = true;
    try {
        const res = await fetch(window.location.href, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' },
            cache: 'no-store'
        });
        if (!res.ok) return;
        const html = await res.text();
        const doc = new DOMParser().parseFromString(html, 'text/html');

        // Preserve active tab ID before swapping tabs header
        const activeTabPane = document.querySelector('.tab-pane:not(.hidden)');
        const activeTabId = activeTabPane ? activeTabPane.id : 'tab-chronology';

        const sectionIds = [
            'live-ticket-banner',
            'live-ticket-kpis',
            'live-ticket-stepper',
            'live-ticket-readiness',
            'live-ticket-tabs-header'
        ];

        sectionIds.forEach((id) => {
            const currentEl = document.getElementById(id);
            const nextEl = doc.getElementById(id);
            if (!currentEl || !nextEl) return;

            // Do not clobber banner if user currently has Menu Aksi dropdown open
            if (id === 'live-ticket-banner') {
                const openMenu = currentEl.querySelector('[x-show="open"]');
                if (openMenu && openMenu.style.display !== 'none') return;
            }

            currentEl.innerHTML = nextEl.innerHTML;
            if (window.Alpine && typeof window.Alpine.initTree === 'function') {
                try {
                    window.Alpine.initTree(currentEl);
                } catch (e) {}
            }
        });

        if (typeof window.switchTab === 'function' && activeTabId) {
            window.switchTab(activeTabId);
        }

        // Sync chat footer lock/unlock only when Stop Clock active state changes
        const currentFooter = document.getElementById('live-chat-footer');
        const nextFooter = doc.getElementById('live-chat-footer');
        if (currentFooter && nextFooter && currentFooter.dataset.stopclockActive !== nextFooter.dataset.stopclockActive) {
            currentFooter.dataset.stopclockActive = nextFooter.dataset.stopclockActive;
            currentFooter.innerHTML = nextFooter.innerHTML;
            const qrDock = document.getElementById('quick-reply-dock');
            if (qrDock) {
                qrDock.style.display = nextFooter.dataset.stopclockActive === '1' ? 'none' : '';
            }
        }
    } catch (e) {
        // Silent fail on background refresh
    } finally {
        isRefreshingLiveSections = false;
    }
}

function stopFallbackPolling() {
    if (pollTimer) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
}

function initLiveChatSSE() {
    let echoInstance = null;
    if (REVERB_ENABLED && typeof window.initGomsnEcho === 'function') {
        try {
            echoInstance = window.initGomsnEcho({ key: REVERB_KEY });
        } catch (e) {
            echoInstance = null;
        }
    }

    if (echoInstance && typeof echoInstance.private === 'function') {
        try {
            const pusherConn = echoInstance.connector?.pusher?.connection;
            if (pusherConn) {
                if (pusherConn.state === 'connected') {
                    echoConnected = true;
                    stopFallbackPolling();
                }
                pusherConn.bind('connected', () => {
                    echoConnected = true;
                    stopFallbackPolling();
                    pollLatestMessages();
                });
                pusherConn.bind('disconnected', () => {
                    echoConnected = false;
                    startFallbackPolling();
                });
                pusherConn.bind('unavailable', () => {
                    echoConnected = false;
                    startFallbackPolling();
                });
                pusherConn.bind('failed', () => {
                    echoConnected = false;
                    startFallbackPolling();
                });
            }

            echoInstance.private('ticket.' + CFG.tiketId)
                .listen('.chronology.created', (data) => {
                    if (!data || !data.id) return;
                    if (Number(data.user_id) === CURRENT_AUTH_USER_ID) {
                        pollLatestMessages();
                        return;
                    }
                    handleIncomingLivePayload(data);
                    pollLatestMessages();
                })
                .listen('.chronology.read', (data) => {
                    if (!data || !data.max_read_id) return;
                    if (Number(data.reader_id) === CURRENT_AUTH_USER_ID) return;
                    updateReadReceiptsUpTo(data.max_read_id);
                })
                .listen('.ticket.updated', (data) => {
                    if (data && data.state_hash) {
                        currentTicketStateHash = data.state_hash;
                    }
                    refreshLiveTicketSections();
                });

            // Start safety polling only until WebSocket confirms connected
            if (!echoConnected) {
                startFallbackPolling();
            }
        } catch (e) {
            echoConnected = false;
            startFallbackPolling();
        }
    } else {
        startFallbackPolling();
    }

    startLiveTicketSyncTimer();

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            pollLatestMessages();
        }
    });
}

async function pollLatestMessages() {
    try {
        const url = CFG.pollUrl + '?last_id=' + highestChronologyId;
        const res = await fetch(url, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        });
        if (res.ok) {
            const data = await res.json();
            if (data.messages && data.messages.length > 0) {
                data.messages.forEach(msg => {
                    handleIncomingLivePayload(msg);
                });
            }

            // Real-time update read receipts (double blue checkmarks) for self messages read by others
            if (data.max_read_self_id && data.max_read_self_id > 0) {
                updateReadReceiptsUpTo(data.max_read_self_id);
            }

            if (data.ticket_state_hash && data.ticket_state_hash !== currentTicketStateHash) {
                currentTicketStateHash = data.ticket_state_hash;
                refreshLiveTicketSections();
            }
        }
    } catch (e) {
        // Silent fail on background poll
    }
}

function updateReadReceiptsUpTo(maxReadId) {
    const bubbles = document.querySelectorAll('[id^="chron-bubble-"]');
    bubbles.forEach(bubble => {
        const msgId = parseInt(bubble.dataset.id, 10);
        const sender = bubble.dataset.sender;
        if (sender === 'Anda' && msgId <= maxReadId) {
            bubble.dataset.read = 'Sudah dibaca';
            const statusSpan = bubble.querySelector('.status-indicator');
            if (statusSpan && statusSpan.dataset.status !== 'read') {
                statusSpan.dataset.status = 'read';
                statusSpan.title = 'Dibaca';
                statusSpan.className = 'status-indicator inline-flex items-center text-[#53bdeb] ml-0.5';
                statusSpan.innerHTML = `
                    <svg class="w-3.5 h-3 text-[#53bdeb]" viewBox="0 0 16 11" fill="none">
                        <path d="M11 1.5L4.5 8L1.5 5" stroke="#53bdeb" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M14.5 1.5L8 8L6.5 6.5" stroke="#53bdeb" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                `;
            }
        }
    });
}

function dismissOverdueAlert() {
    const alertBox = document.getElementById('overdue-interval-alert');
    if (alertBox) {
        alertBox.style.opacity = '0';
        alertBox.style.transform = 'translateY(-8px)';
        setTimeout(() => {
            alertBox.remove();
        }, 300);
    }
}

function handleIncomingLivePayload(data) {
    if (!data || !data.id) return;
    highestChronologyId = Math.max(highestChronologyId, data.id);
    dismissOverdueAlert();

    // 1. If message already rendered (e.g. self optimistic message already resolved or ID exists), ignore
    if (document.getElementById('chron-row-' + data.id)) {
        return;
    }

    // 2. If this is a message from the current user (is_self), check if there is an in-flight optimistic bubble
    if (data.is_self) {
        const stream = document.getElementById('chat-stream-container') || document.getElementById('chat-stream-box');
        if (stream) {
            // Find pending optimistic bubble
            const pendingBubble = stream.querySelector('[data-pending="true"]');
            if (pendingBubble) {
                // Remove the optimistic placeholder so renderIncomingLiveMessage renders the final message without duplication
                pendingBubble.remove();
            }
        }
    }

    renderIncomingLiveMessage(data);
}

function buildChronologyRowElement(data, animate = true) {
    const row = document.createElement('div');
    const animClass = animate ? (data.is_self ? 'animate-message-in' : 'animate-message-in-left') : '';
    row.className = `flex ${data.is_self ? 'justify-end' : 'justify-start'} items-start gap-1.5 sm:gap-2 my-1 group/bubble relative ${animClass}`;
    row.id = 'chron-row-' + data.id;

    const avatarHtml = data.sender_avatar
        ? `<img src="${data.sender_avatar}" alt="${escapeChatHtml(data.sender_name)}" class="w-full h-full object-cover" onerror="this.remove()">`
        : `<span class="text-[10px] sm:text-[11px] font-bold ${data.is_self ? 'text-white' : 'text-slate-700'}">${escapeChatHtml(data.sender_initials || 'U')}</span>`;

    const avatarBox = `
        <div class="w-7 h-7 sm:w-8 sm:h-8 rounded-full overflow-hidden shrink-0 border ${data.is_self ? 'border-teal-200/80 bg-gradient-to-br from-teal-500 to-teal-700 text-white' : 'border-slate-200/90 bg-gradient-to-br from-slate-100 to-slate-200 text-slate-700'} shadow-2xs flex items-center justify-center select-none mt-0.5"
             title="${escapeChatHtml(data.sender_name)}">
            ${avatarHtml}
        </div>
    `;

    let resolvedReplySender = data.reply_sender || null;
    let resolvedReplySnippet = data.reply_snippet || null;
    let resolvedCleanMessage = data.message || '';

    // Fallback parsing jika pesan masuk masih berformat [Balas @Sender | Snippet]: Pesan
    if (!resolvedReplySender && resolvedCleanMessage) {
        const replyMatch = resolvedCleanMessage.match(/^\[Balas @([^\]\|]+)(?:\s*\|\s*([^\]]+))?\]:\s*([\s\S]*)$/);
        if (replyMatch) {
            resolvedReplySender = replyMatch[1].trim();
            resolvedReplySnippet = replyMatch[2] ? replyMatch[2].trim() : null;
            resolvedCleanMessage = replyMatch[3].trim();
        }
    } else if (resolvedCleanMessage) {
        const nestedMatch = resolvedCleanMessage.match(/^\[Balas @[^\]]+\]:\s*([\s\S]*)$/);
        if (nestedMatch) {
            resolvedCleanMessage = nestedMatch[1].trim();
        }
    }

    let replyBox = '';
    if (resolvedReplySender) {
        const quoteBg = data.is_self ? 'rgba(13, 148, 136, 0.09)' : '#F1F5F9';
        replyBox = `
            <div style="background-color: ${quoteBg}; border-left: 3.5px solid #0D9488; border-radius: 7px;"
                 class="px-2.5 py-1.5 mb-1 select-none overflow-hidden text-left ${data.reply_to_id ? 'cursor-pointer hover:brightness-95' : ''} transition group/quote"
                 ${data.reply_to_id ? `onclick="scrollToChronology(${data.reply_to_id})" title="Klik untuk menuju pesan asli"` : ''}>
                <div class="font-bold text-[10.5px] leading-tight truncate" style="color: #0F766E;">
                    ${escapeChatHtml(resolvedReplySender)}
                </div>
                ${resolvedReplySnippet ? `<p class="text-slate-600 text-[10.5px] line-clamp-2 mt-0.5 leading-snug break-words">${escapeChatHtml(resolvedReplySnippet)}</p>` : ''}
            </div>
        `;
    }

    let photoBox = '';
    if (data.photo_url) {
        photoBox = `
            <div class="pt-0.5">
                <button type="button"
                        onclick="openImageLightbox('${data.photo_url}', 'Foto Dokumentasi - ${escapeChatHtml(data.sender_name)}')"
                        style="width: 190px; max-width: 100%; border-radius: 10px; overflow: hidden; border: 1px solid #E2E8F0; display: block;"
                        class="block group relative shadow-2xs bg-slate-100 cursor-pointer text-left">
                    <img src="${data.photo_url}"
                         alt="Bukti Foto"
                         loading="lazy"
                         style="width: 100%; height: 118px; object-fit: cover; display: block;"
                         class="group-hover:scale-105 transition duration-200">
                    <div class="absolute inset-0 bg-slate-900/35 opacity-0 group-hover:opacity-100 transition flex items-center justify-center text-white font-bold text-[11px] gap-1 backdrop-blur-[1px]">
                        <svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0zM10 7v3m0 0v3m0-3h3m-3 0H7"/></svg>
                        <span>Perbesar &rarr;</span>
                    </div>
                </button>
            </div>
        `;
    }

    let videoBox = '';
    if (data.video_url) {
        videoBox = `
            <div class="pt-0.5">
                <video controls
                       style="width: 210px; max-width: 100%; height: 128px; border-radius: 10px; border: 1px solid #E2E8F0; display: block;"
                       class="shadow-2xs">
                    <source src="${data.video_url}" type="video/mp4">
                    Browser Anda tidak mendukung pemutaran video.
                </video>
            </div>
        `;
    }

    let locBox = '';
    if (data.latitude && data.longitude) {
        locBox = `
            <a href="https://maps.google.com/?q=${data.latitude},${data.longitude}" target="_blank"
               title="Buka titik koordinat di Google Maps"
               style="background-color: #FFFFFF; border: 1px solid #E2E8F0; box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);"
               class="block p-1.5 rounded-lg hover:border-rose-300 hover:shadow-xs transition-all group mt-0.5">
                <div class="flex items-center gap-2">
                    <div style="background-color: #FEE2E2; border: 1px solid #FECDD3;"
                         class="w-7 h-7 rounded-lg flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                        <svg class="w-3.5 h-3.5 text-rose-600" viewBox="0 0 24 24" fill="currentColor">
                            <path fill-rule="evenodd" d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5a2.5 2.5 0 110-5 2.5 2.5 0 010 5z" clip-rule="evenodd"/>
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="font-bold text-[11px] text-slate-800 group-hover:text-rose-600 transition-colors leading-tight">Lokasi Titik Lapangan</div>
                        <div class="text-[9.5px] font-mono text-slate-500 mt-0.5 truncate tracking-tight">${Number(data.latitude).toFixed(6)}, ${Number(data.longitude).toFixed(6)}</div>
                    </div>
                </div>
            </a>
        `;
    }

    const highlightClass = data.is_self ? 'new-chat-highlight-self' : 'new-chat-highlight-incoming';
    const liveBadgeStyle = getDivisionBadgeStyle(data.sender_badge);

    const bubbleBox = `
        <div id="chron-bubble-${data.id}"
             data-id="${data.id}"
             data-sender="${escapeChatHtml(data.sender_name)}"
             data-real-sender="${escapeChatHtml(data.real_sender_name || data.sender_name)}"
             data-role="${escapeChatHtml(data.sender_badge)}"
             data-message="${escapeChatHtml(resolvedCleanMessage)}"
             data-time="${escapeChatHtml(data.date_str || '')}"
             data-read="${data.is_read ? 'Sudah dibaca' : 'Belum dibaca'}"
             data-read-by="${escapeChatHtml(JSON.stringify(data.read_by || []))}"
             data-lat="${data.latitude || ''}"
             data-lng="${data.longitude || ''}"
             data-photo="${data.photo_url || ''}"
             data-category="${escapeChatHtml(data.category || 'LAIN')}"
             style="${data.is_self ? 'background-color: #EAF4FE; border: 1px solid #CFE4FC;' : 'background-color: #FFFFFF; border: 1px solid #E2E8F0;'} box-shadow: 0 1px 2px rgba(0,0,0,0.05); max-width: min(80%, 380px); min-width: 140px;"
             class="rounded-xl px-2.5 py-1.5 sm:px-3 sm:py-2 text-xs space-y-1 ${data.is_self ? 'rounded-tr-xs' : 'rounded-tl-xs'} relative ${highlightClass}">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-1.5 min-w-0">
                    <span class="font-bold text-[11px] ${data.is_self ? 'text-teal-950' : 'text-slate-800'} truncate">
                        ${escapeChatHtml(data.sender_name || 'User')}
                    </span>
                    <span style="background-color: ${liveBadgeStyle.bg}; color: ${liveBadgeStyle.text}; border: 1px solid ${liveBadgeStyle.border};"
                          class="px-1.5 py-0.5 rounded-full text-[8.5px] font-bold tracking-wide shrink-0 leading-none shadow-2xs">
                        ${escapeChatHtml((data.sender_badge || 'Petugas').replace(/_/g, ' '))}
                    </span>
                </div>

                <div class="relative shrink-0">
                    <button type="button"
                            onclick="toggleMessageMenu(${data.id}, event)"
                            class="w-6 h-6 rounded-md text-slate-500 hover:text-slate-800 hover:bg-black/5 flex items-center justify-center transition cursor-pointer active:scale-95"
                            title="Pilihan pesan">
                        <svg class="w-4 h-4 text-slate-600 hover:text-slate-900" fill="currentColor" viewBox="0 0 20 20">
                            <path d="M10 6a2 2 0 110-4 2 2 0 010 4zM10 12a2 2 0 110-4 2 2 0 010 4zM10 18a2 2 0 110-4 2 2 0 010 4z"/>
                        </svg>
                    </button>

                    <div id="msg-dropdown-${data.id}"
                         style="bottom: calc(100% + 6px); top: auto; right: 0;"
                         class="msg-action-dropdown hidden absolute right-0 w-52 sm:w-56 rounded-2xl bg-white backdrop-blur-md shadow-[0_12px_36px_rgba(15,23,42,0.16)] p-1.5 z-50 select-none divide-y divide-slate-100 border-0">
                        <div class="space-y-0.5 pb-1">
                            <button type="button" onclick="copyMessageText(${data.id})" class="group/item w-full flex items-center gap-2.5 px-2.5 py-2 rounded-xl text-[12.5px] font-semibold text-slate-700 hover:bg-teal-50/70 hover:text-teal-900 transition-all duration-150 cursor-pointer text-left">
                                <span class="w-7 h-7 rounded-lg bg-sky-50 text-sky-600 flex items-center justify-center shrink-0 group-hover/item:scale-105 transition-transform">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3"/></svg>
                                </span>
                                <span>Salin</span>
                            </button>
                            <button type="button" onclick="openMessageInfo(${data.id})" class="group/item w-full flex items-center gap-2.5 px-2.5 py-2 rounded-xl text-[12.5px] font-semibold text-slate-700 hover:bg-teal-50/70 hover:text-teal-900 transition-all duration-150 cursor-pointer text-left">
                                <span class="w-7 h-7 rounded-lg bg-cyan-50 text-cyan-600 flex items-center justify-center shrink-0 group-hover/item:scale-105 transition-transform">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path stroke-linecap="round" d="M12 16v-4m0-4h.01"/></svg>
                                </span>
                                <span>Info Pesan</span>
                            </button>
                            <button type="button" onclick="saveToDocumentation(${data.id})" class="group/item w-full flex items-center gap-2.5 px-2.5 py-2 rounded-xl text-[12.5px] font-semibold text-slate-700 hover:bg-teal-50/70 hover:text-teal-900 transition-all duration-150 cursor-pointer text-left">
                                <span class="w-7 h-7 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0 group-hover/item:scale-105 transition-transform">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 13h6m-3-3v6m-9 1V7a2 2 0 012-2h6l2 2h6a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2z"/></svg>
                                </span>
                                <span class="truncate">Simpan Dokumentasi</span>
                            </button>
                            <button type="button" onclick="replyToMessage(${data.id})" class="group/item w-full flex items-center gap-2.5 px-2.5 py-2 rounded-xl text-[12.5px] font-semibold text-slate-700 hover:bg-teal-50/70 hover:text-teal-900 transition-all duration-150 cursor-pointer text-left">
                                <span class="w-7 h-7 rounded-lg bg-teal-50 text-teal-600 flex items-center justify-center shrink-0 group-hover/item:scale-105 transition-transform">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10h10a5 5 0 015 5v2m-15-7l4-4m-4 4l4 4"/></svg>
                                </span>
                                <span>Balas</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            ${replyBox}
            ${resolvedCleanMessage ? `<p id="chron-text-${data.id}" class="text-slate-800 leading-snug whitespace-pre-line text-[11.5px] font-normal">${formatChatMessageHtml(resolvedCleanMessage)}</p>` : ''}
            ${photoBox}
            ${videoBox}
            ${locBox}

            <div class="flex justify-end items-center gap-1 text-[9.5px] text-slate-400 font-mono pt-0.5 select-none leading-none">
                <span>${escapeChatHtml(data.time_str || '')}</span>
                ${data.is_self ? `
                    <span title="${data.is_read ? 'Dibaca' : 'Terkirim'}"
                          class="status-indicator inline-flex items-center ${data.is_read ? 'text-[#53bdeb]' : 'text-slate-400'} ml-0.5"
                          data-status="${data.is_read ? 'read' : 'sent'}">
                        <svg class="w-3.5 h-3 ${data.is_read ? 'text-[#53bdeb]' : 'text-slate-400'}" viewBox="0 0 16 11" fill="none">
                            <path d="M11 1.5L4.5 8L1.5 5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M14.5 1.5L8 8L6.5 6.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </span>
                ` : ''}
            </div>
        </div>
    `;

    row.innerHTML = data.is_self ? (bubbleBox + avatarBox) : (avatarBox + bubbleBox);
    return row;
}

let oldestChronologyId = Number(CFG.oldestChronologyId || 0);
let isLoadingOlderChronologies = false;

async function loadOlderChronologies() {
    if (isLoadingOlderChronologies || !CFG.olderUrl || !oldestChronologyId) return;
    const btn = document.getElementById('btn-load-older-chronologies');
    const wrap = document.getElementById('load-older-chronologies-wrap');
    const stream = document.getElementById('chat-stream-container') || document.getElementById('chat-stream-box');
    const scrollBox = document.getElementById('chat-stream-box');
    if (!stream) return;

    isLoadingOlderChronologies = true;
    const originalHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span>Memuat pesan...</span>';
    }

    try {
        const res = await fetch(`${CFG.olderUrl}?before_id=${oldestChronologyId}`, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        });
        if (!res.ok) throw new Error('Failed to load older messages');
        const data = await res.json();
        const messages = Array.isArray(data.messages) ? data.messages : [];

        const prevScrollHeight = scrollBox ? scrollBox.scrollHeight : 0;
        const prevScrollTop = scrollBox ? scrollBox.scrollTop : 0;

        if (messages.length > 0) {
            const frag = document.createDocumentFragment();
            messages.forEach((msg) => {
                if (!document.getElementById('chron-row-' + msg.id)) {
                    frag.appendChild(buildChronologyRowElement(msg, false));
                }
            });
            if (wrap && wrap.parentNode === stream) {
                wrap.after(frag);
            } else {
                stream.prepend(frag);
            }
            if (scrollBox) {
                scrollBox.scrollTop = prevScrollTop + (scrollBox.scrollHeight - prevScrollHeight);
            }
        }

        if (data.oldest_id && Number(data.oldest_id) > 0) {
            oldestChronologyId = Number(data.oldest_id);
        }
        if (!data.has_more && wrap) {
            wrap.remove();
        }
    } catch (e) {
        if (typeof showChatToast === 'function') {
            showChatToast('Gagal memuat pesan lama', '⚠️');
        }
    } finally {
        isLoadingOlderChronologies = false;
        if (btn && document.body.contains(btn)) {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        }
    }
}

function renderIncomingLiveMessage(data) {
    const stream = document.getElementById('chat-stream-container') || document.getElementById('chat-stream-box');
    const scrollBox = document.getElementById('chat-stream-box');
    if (!stream) return;

    const emptyNotice = stream.querySelector('.py-6');
    if (emptyNotice && emptyNotice.innerText.includes('Belum ada update koordinasi')) {
        emptyNotice.remove();
    }

    const row = buildChronologyRowElement(data, true);

    const wasNearBottom = isChatNearBottom(scrollBox, 80);
    ensureChatDateDivider(data.created_at || null);
    stream.appendChild(row);

    // Auto scroll down smoothly when user is already near bottom or sent the message themselves
    if (scrollBox) {
        if (wasNearBottom || data.is_self) {
            scrollBox.scrollTop = scrollBox.scrollHeight;
        } else {
            const btn = document.getElementById('btn-scroll-to-bottom');
            const newBadge = document.getElementById('new-msg-badge');
            if (btn) {
                btn.style.display = 'inline-flex';
            }
            if (newBadge) {
                newBadge.classList.remove('hidden');
            }
        }
    }
}

// Expose handlers globally for inline Blade event attributes
Object.assign(window, {
    adjustChatHeight,
    adjustLightboxZoom,
    applyLightboxZoom,
    cancelReply,
    captureCameraWithGps,
    clearAttachedGps,
    clearAttachedPhoto,
    closeAllMessageMenus,
    closeAttachmentMenu,
    closeCancelModal,
    closeDispatchModal,
    closeEditTicketModal,
    closeImageLightbox,
    closeJcModal,
    closeManeuverModal,
    closeMentionPicker,
    closeMessageEdit,
    closeMessageInfo,
    closeQuickReplyPanel,
    closeReopenModal,
    closeResumeModal,
    closeStopClockModal,
    closeVerifyCloseModal,
    compressImageIfNeeded,
    copyMessageText,
    copyTextToClipboard,
    copyWaClosingFormat,
    copyWaTicketFormat,
    coreManeuverModal,
    deleteMessage,
    dismissOverdueAlert,
    downloadLightboxImage,
    drawWatermarkNetworkIcon,
    editMessage,
    ensureChatDateDivider,
    escapeChatHtml,
    fallbackCopyText,
    fallbackCopyWa,
    fetchGpsAddress,
    formatChatMessageHtml,
    getDivisionBadgeStyle,
    getLiveGpsCoordinates,
    getMentionInitials,
    handleChatFormSubmit,
    handleChatScrollPosition,
    handleFileChosen,
    handleIncomingLivePayload,
    handleMentionInput,
    handleMentionKeydown,
    initLiveChatSSE,
    isChatNearBottom,
    jointClosureModal,
    loadOlderChronologies,
    openCancelModal,
    openDispatchModal,
    openEditTicketModal,
    openImageLightbox,
    openJcModal,
    openManeuverModal,
    openMessageInfo,
    openReopenModal,
    openResumeModal,
    openStopClockModal,
    openVerifyCloseModal,
    pollLatestMessages,
    processGpsWatermark,
    renderIncomingLiveMessage,
    renderMentionPicker,
    renderMessageInfoReaders,
    replyToMessage,
    resetLightboxZoom,
    resumeFormModal,
    saveToDocumentation,
    scrollChatInputToEnd,
    scrollToChronology,
    scrollToLatestChat,
    selectMentionUser,
    setQuickChip,
    shareMyCurrentLocation,
    showChatToast,
    startFallbackPolling,
    startVoiceRecognition,
    stopFallbackPolling,
    stopVoiceRecognition,
    submitEditMessage,
    switchTab,
    syncChatScrollDuringQuickReplyAnim,
    syncQuickChatHighlight,
    syncQuickReplyAlignment,
    toggleAttachmentMenu,
    toggleChatFullscreen,
    toggleDoubleClickZoom,
    toggleMessageMenu,
    toggleQuickReplyPanel,
    toggleResumeForm,
    toggleVoiceRecognition,
    updateAttachmentLabel,
    updateReadReceiptsUpTo
});

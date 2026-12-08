/**
 * Absensi Camera & Geolocation Module (SRS FR-01 & FR-02)
 *
 * Features:
 * - FR-01: Front camera ('user') shows mirrored live preview (scaleX(-1)) for natural UX,
 *   while captured canvas/photo is ALWAYS saved in normal (non-mirrored) orientation.
 *   Rear camera ('environment') is neither mirrored in preview nor in captured output.
 * - FR-02: High-accuracy GPS acquisition (enableHighAccuracy: true) with clear status feedback,
 *   specific error messages, retry capability, and strict guard preventing submission when
 *   coordinates are missing/null.
 */

class AbsensiCamera {
    constructor(options = {}) {
        this.videoElement = document.getElementById(
            options.videoId || "camera-preview",
        );
        this.canvasElement = document.getElementById(
            options.canvasId || "camera-canvas",
        );
        this.photoInput = document.getElementById(
            options.photoInputId || "foto_base64",
        );
        this.latInput = document.getElementById(
            options.latInputId || "latitude",
        );
        this.lngInput = document.getElementById(
            options.lngInputId || "longitude",
        );
        this.accuracyInput = document.getElementById(
            options.accuracyInputId || "accuracy",
        );
        this.statusElement = document.getElementById(
            options.statusId || "camera-status",
        );
        this.gpsStatusElement = document.getElementById(
            options.gpsStatusId || "gps-status",
        );
        this.gpsLatElement = document.getElementById(
            options.gpsLatId || "gps-lat",
        );
        this.gpsLngElement = document.getElementById(
            options.gpsLngId || "gps-lng",
        );
        this.gpsAccuracyElement = document.getElementById(
            options.gpsAccuracyId || "gps-accuracy",
        );
        this.captureBtn = document.getElementById(
            options.captureBtnId || "btn-capture",
        );
        this.switchCameraBtn = document.getElementById(
            options.switchCameraBtnId || "btn-switch-camera",
        );
        this.retakeBtn = document.getElementById(
            options.retakeBtnId || "btn-retake",
        );
        this.confirmBtn = document.getElementById(
            options.confirmBtnId || "btn-confirm",
        );
        this.fileUpload = document.getElementById(
            options.fileUploadId || "file-upload",
        );
        this.fileUploadContainer = document.getElementById(
            options.fileUploadContainerId || "file-upload-container",
        );
        this.photoPreview = document.getElementById(
            options.photoPreviewId || "photo-preview",
        );

        this.stream = null;
        this.capturedImage = null;
        this.currentPosition = null;
        this.isSubmitting = false;
        this.facingMode = options.facingMode || "user"; // 'user' (front) or 'environment' (rear)
        this.isFrontCamera = this.facingMode !== "environment";
        this.watermarkData = options.watermarkData || {};
        this.onComplete = options.onComplete || null;
        this.onLocationUpdate = options.onLocationUpdate || null;
        this.mode = options.mode || "checkin"; // 'checkin' or 'checkout'
        this.confirmDefaultLabel = this.confirmBtn
            ? this.confirmBtn.innerHTML
            : "";

        this._bindEvents();
        this.init();
    }

    _bindEvents() {
        if (this.captureBtn) {
            this.captureBtn.addEventListener("click", () => this.capturePhoto());
        }
        if (this.switchCameraBtn) {
            this.switchCameraBtn.addEventListener("click", () =>
                this.switchCamera(),
            );
        }
        if (this.retakeBtn) {
            this.retakeBtn.addEventListener("click", () => this.retakePhoto());
        }
        if (this.confirmBtn) {
            this.confirmBtn.addEventListener("click", () =>
                this.confirmAndSubmit(),
            );
        }
    }

    async init() {
        // Start GPS lookup and camera stream concurrently so UI feels responsive
        const gpsPromise = this.getLocation().catch(() => {});

        try {
            await this.startCamera();
        } catch (error) {
            this.showStatus(
                error.message || "Kamera tidak tersedia. Gunakan unggah foto.",
                "warning",
            );
            if (this.fileUpload) {
                this.fileUpload.style.display = "block";
            }
            if (this.fileUploadContainer) {
                this.fileUploadContainer.style.display = "block";
            }
        }

        await gpsPromise;
    }

    /**
     * Acquire GPS coordinates: try high-accuracy first (enableHighAccuracy: true),
     * then automatically fall back to network/standard accuracy if indoor/timeout occurs
     * (never bypassing permission denied).
     */
    getLocation() {
        this._updateGpsUi("searching", "Mencari lokasi...");

        return new Promise((resolve, reject) => {
            if (typeof navigator === "undefined" || !navigator.geolocation) {
                const msg =
                    "Browser perangkat ini tidak mendukung fitur Geolocation (GPS).";
                this._updateGpsUi("error", msg);
                reject(new Error(msg));
                return;
            }

            const onSuccess = (position, usedFallback = false) => {
                const lat = position.coords.latitude;
                const lng = position.coords.longitude;
                const accuracy = position.coords.accuracy;

                this.currentPosition = {
                    latitude: lat,
                    longitude: lng,
                    accuracy: accuracy,
                };

                if (this.latInput) this.latInput.value = String(lat);
                if (this.lngInput) this.lngInput.value = String(lng);
                if (this.accuracyInput) {
                    this.accuracyInput.value =
                        accuracy !== null && accuracy !== undefined
                            ? String(accuracy)
                            : "";
                }

                this._updateGpsUi(
                    "locked",
                    usedFallback
                        ? "Lokasi terkunci (akurasi standar)"
                        : "Lokasi terkunci",
                    {
                        latitude: lat,
                        longitude: lng,
                        accuracy: accuracy,
                    },
                );

                if (typeof this.onLocationUpdate === "function") {
                    this.onLocationUpdate(this.currentPosition);
                }

                this._syncConfirmButtonState();
                resolve(this.currentPosition);
            };

            const onFinalError = (error) => {
                this.currentPosition = null;
                if (this.latInput) this.latInput.value = "";
                if (this.lngInput) this.lngInput.value = "";
                if (this.accuracyInput) this.accuracyInput.value = "";

                let message = "Gagal mendapatkan lokasi GPS.";
                if (error.code === 1) {
                    message =
                        "Izin akses lokasi ditolak. Aktifkan izin lokasi di browser lalu klik Coba Lagi GPS.";
                } else if (error.code === 2) {
                    message =
                        "Sinyal GPS tidak tersedia. Pastikan layanan lokasi perangkat Anda aktif.";
                } else if (error.code === 3) {
                    message =
                        "Waktu pencarian lokasi habis (timeout). Pindah ke area terbuka lalu klik Coba Lagi GPS.";
                }

                this._updateGpsUi("error", message);
                this._syncConfirmButtonState();
                reject(new Error(message));
            };

            navigator.geolocation.getCurrentPosition(
                (position) => onSuccess(position, false),
                (error) => {
                    // Only attempt standard/network fallback when device unavailable/timeout (not permission denied)
                    if (error.code === 2 || error.code === 3) {
                        this._updateGpsUi(
                            "searching",
                            "Mencari lokasi alternatif...",
                        );
                        navigator.geolocation.getCurrentPosition(
                            (pos) => onSuccess(pos, true),
                            onFinalError,
                            {
                                enableHighAccuracy: false,
                                timeout: 10000,
                                maximumAge: 60000,
                            },
                        );
                        return;
                    }

                    onFinalError(error);
                },
                {
                    enableHighAccuracy: true,
                    timeout: 12000,
                    maximumAge: 15000,
                },
            );
        });
    }

    _updateGpsUi(state, message, coords = null) {
        if (this.gpsStatusElement) {
            this.gpsStatusElement.textContent = message;
            if (state === "locked") {
                this.gpsStatusElement.className =
                    "inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-bold text-emerald-800";
            } else if (state === "searching") {
                this.gpsStatusElement.className =
                    "inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-bold text-amber-800";
            } else {
                this.gpsStatusElement.className =
                    "inline-flex items-center gap-1.5 rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-bold text-red-800";
            }
        }

        if (coords) {
            if (this.gpsLatElement) {
                this.gpsLatElement.textContent = Number(
                    coords.latitude,
                ).toFixed(6);
            }
            if (this.gpsLngElement) {
                this.gpsLngElement.textContent = Number(
                    coords.longitude,
                ).toFixed(6);
            }
            if (this.gpsAccuracyElement) {
                this.gpsAccuracyElement.textContent =
                    coords.accuracy !== null && coords.accuracy !== undefined
                        ? `±${Math.round(Number(coords.accuracy))} m`
                        : "-";
            }
        } else if (state === "error") {
            if (this.gpsLatElement) this.gpsLatElement.textContent = "-";
            if (this.gpsLngElement) this.gpsLngElement.textContent = "-";
            if (this.gpsAccuracyElement)
                this.gpsAccuracyElement.textContent = "-";
        }
    }

    hasValidCoordinates() {
        if (
            this.currentPosition &&
            typeof this.currentPosition.latitude === "number" &&
            !Number.isNaN(this.currentPosition.latitude) &&
            typeof this.currentPosition.longitude === "number" &&
            !Number.isNaN(this.currentPosition.longitude)
        ) {
            return true;
        }

        const latVal = this.latInput ? this.latInput.value.trim() : "";
        const lngVal = this.lngInput ? this.lngInput.value.trim() : "";

        return (
            latVal !== "" &&
            lngVal !== "" &&
            !Number.isNaN(Number(latVal)) &&
            !Number.isNaN(Number(lngVal))
        );
    }

    _syncConfirmButtonState() {
        if (!this.confirmBtn || this.isSubmitting) return;

        if (this.capturedImage) {
            const gpsReady = this.hasValidCoordinates();
            this.confirmBtn.disabled = !gpsReady;
            this.confirmBtn.title = gpsReady
                ? ""
                : "Menunggu lokasi GPS terkunci sebelum mengirim presensi";
        }
    }

    async switchCamera() {
        this.facingMode =
            this.facingMode === "environment" ? "user" : "environment";
        try {
            await this.startCamera();
        } catch (error) {
            // Revert to previous mode if target camera is unavailable on desktop/laptop
            this.facingMode =
                this.facingMode === "environment" ? "user" : "environment";
            this.showStatus(
                "Kamera alternatif tidak tersedia pada perangkat ini.",
                "warning",
            );
            await this.startCamera().catch(() => {});
        }
    }

    async startCamera() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            throw new Error("Browser ini tidak mendukung akses kamera langsung.");
        }

        try {
            this.stopCamera();

            this.stream = await navigator.mediaDevices.getUserMedia({
                video: {
                    facingMode: { ideal: this.facingMode },
                    width: { ideal: 720 },
                    height: { ideal: 540 },
                },
                audio: false,
            });

            // Detect actual camera facing mode from media track settings
            const videoTrack = this.stream.getVideoTracks()[0];
            const trackSettings =
                videoTrack && typeof videoTrack.getSettings === "function"
                    ? videoTrack.getSettings()
                    : {};
            const activeFacing = trackSettings.facingMode || this.facingMode;
            this.isFrontCamera = activeFacing !== "environment";

            if (this.videoElement) {
                this.videoElement.srcObject = this.stream;
                this.videoElement.muted = true;
                // FR-01: Mirror ONLY front camera live preview; rear camera stays normal
                this.videoElement.style.transform = this.isFrontCamera
                    ? "scaleX(-1)"
                    : "none";
                this.videoElement.style.display = "block";
                await this.videoElement.play().catch(() => {});
            }

            if (this.photoPreview) {
                this.photoPreview.style.transform = "none";
                this.photoPreview.style.display = "none";
            }

            if (this.captureBtn) this.captureBtn.style.display = "inline-flex";
            if (this.switchCameraBtn)
                this.switchCameraBtn.style.display = "inline-flex";
            if (this.canvasElement) this.canvasElement.style.display = "none";
            if (this.fileUpload) this.fileUpload.style.display = "none";
            if (this.fileUploadContainer)
                this.fileUploadContainer.style.display = "none";
        } catch (error) {
            if (error.name === "NotAllowedError") {
                throw new Error(
                    "Izin kamera ditolak. Silakan izinkan akses kamera pada browser.",
                );
            } else if (error.name === "NotFoundError") {
                throw new Error("Kamera tidak ditemukan pada perangkat.");
            } else {
                throw new Error("Gagal mengakses kamera: " + error.message);
            }
        }
    }

    /**
     * FR-01: Draw video frame onto canvas using identity matrix (1, 0, 0, 1, 0, 0)
     * so captured photo is ALWAYS stored in normal orientation (never mirrored/inverted),
     * regardless of whether front camera preview used CSS scaleX(-1) or rear camera was selected.
     */
    capturePhoto() {
        if (!this.videoElement || !this.canvasElement) return;

        const context = this.canvasElement.getContext("2d");
        const rawWidth = this.videoElement.videoWidth;
        const rawHeight = this.videoElement.videoHeight;

        if (rawWidth === 0 || rawHeight === 0) {
            this.showStatus("Kamera belum siap. Silakan coba lagi.", "error");
            return;
        }

        const maxDim = 1280;
        const scale = Math.min(1, maxDim / Math.max(rawWidth, rawHeight));
        const width = Math.max(1, Math.round(rawWidth * scale));
        const height = Math.max(1, Math.round(rawHeight * scale));

        this.canvasElement.width = width;
        this.canvasElement.height = height;

        // Explicitly reset any canvas transform so output image is strictly non-mirrored
        context.save();
        context.setTransform(1, 0, 0, 1, 0, 0);
        context.drawImage(this.videoElement, 0, 0, width, height);
        context.restore();

        // Add watermark in normal readable orientation
        this.addWatermark(context, width, height);

        // Stop camera stream
        this.stopCamera();

        // Store captured image (JPEG compression)
        this.capturedImage = this.canvasElement.toDataURL("image/jpeg", 0.75);

        // Show non-mirrored preview of the captured image
        if (this.photoPreview) {
            this.photoPreview.style.transform = "none";
            this.photoPreview.src = this.capturedImage;
            this.photoPreview.style.display = "block";
        }

        // Set base64 to hidden input
        if (this.photoInput) {
            this.photoInput.value = this.capturedImage;
        }

        // Update UI controls
        if (this.videoElement) this.videoElement.style.display = "none";
        if (this.captureBtn) this.captureBtn.style.display = "none";
        if (this.switchCameraBtn) this.switchCameraBtn.style.display = "none";
        if (this.retakeBtn) this.retakeBtn.style.display = "inline-flex";
        if (this.confirmBtn) {
            this.confirmBtn.style.display = "inline-flex";
            this._syncConfirmButtonState();
        }

        if (!this.hasValidCoordinates()) {
            this.showStatus(
                "Foto diambil. Menunggu lokasi GPS terkunci sebelum dapat dikirim...",
                "warning",
            );
            this.getLocation().catch(() => {});
        } else if (this.statusElement) {
            this.statusElement.style.display = "none";
        }
    }

    addWatermark(context, width, height) {
        const data = this.watermarkData;
        const hasCoords = this.hasValidCoordinates();
        const boxHeight = hasCoords ? 130 : 110;

        // Semi-transparent overlay at bottom
        context.fillStyle = "rgba(0, 0, 0, 0.6)";
        context.fillRect(0, height - boxHeight, width, boxHeight);

        // Watermark text
        context.fillStyle = "white";
        context.font = `bold ${Math.max(13, width * 0.023)}px Arial, sans-serif`;
        context.textAlign = "left";
        context.textBaseline = "bottom";

        const now = new Date();
        const dateStr = now.toLocaleDateString("id-ID", {
            weekday: "long",
            year: "numeric",
            month: "long",
            day: "numeric",
            timeZone: "Asia/Jakarta",
        });
        const timeStr = now.toLocaleTimeString("id-ID", {
            hour: "2-digit",
            minute: "2-digit",
            second: "2-digit",
            timeZone: "Asia/Jakarta",
        });

        const lineHeight = Math.max(18, width * 0.027);
        let y = height - boxHeight + lineHeight + 6;

        // Line 1: Student name
        if (data.nama_siswa) {
            context.fillText(`Siswa: ${data.nama_siswa}`, 15, y);
            y += lineHeight;
        }

        // Line 2: DUDI name
        if (data.nama_dudi) {
            context.fillText(`DUDI: ${data.nama_dudi}`, 15, y);
            y += lineHeight;
        }

        // Line 3: Date & Time
        context.fillText(`Tanggal: ${dateStr} | Jam: ${timeStr}`, 15, y);
        y += lineHeight;

        // Line 4: GPS Coordinates (if locked)
        if (hasCoords) {
            const lat = Number(
                this.currentPosition?.latitude ?? this.latInput?.value ?? 0,
            ).toFixed(6);
            const lng = Number(
                this.currentPosition?.longitude ?? this.lngInput?.value ?? 0,
            ).toFixed(6);
            const accRaw =
                this.currentPosition?.accuracy ?? this.accuracyInput?.value;
            const accText =
                accRaw !== null && accRaw !== undefined && accRaw !== ""
                    ? ` (±${Math.round(Number(accRaw))}m)`
                    : "";
            context.fillText(`GPS: ${lat}, ${lng}${accText}`, 15, y);
        }

        // Type indicator (Check In/Out)
        context.fillStyle = this.mode === "checkin" ? "#4CAF50" : "#FF9800";
        context.font = `bold ${Math.max(16, width * 0.03)}px Arial, sans-serif`;
        context.textAlign = "right";
        context.fillText(
            this.mode === "checkin" ? "CHECK IN" : "CHECK OUT",
            width - 15,
            height - boxHeight + lineHeight + 8,
        );
    }

    confirmAndSubmit() {
        if (this.isSubmitting) return;

        if (typeof navigator !== "undefined" && navigator.onLine === false) {
            this.showStatus(
                "Koneksi internet terputus. Periksa jaringan Anda lalu coba kirim lagi.",
                "error",
            );
            return;
        }

        // FR-02: Prevent attendance submission when GPS coordinates are empty/null
        if (!this.hasValidCoordinates()) {
            this.showStatus(
                "Lokasi GPS belum terkunci. Pastikan GPS aktif dan klik 'Coba Lagi GPS' sebelum mengirim presensi.",
                "error",
            );
            this.getLocation().catch(() => {});
            return;
        }

        const lat =
            this.currentPosition?.latitude ??
            Number(this.latInput?.value ?? NaN);
        const lng =
            this.currentPosition?.longitude ??
            Number(this.lngInput?.value ?? NaN);
        const acc =
            this.currentPosition?.accuracy ??
            (this.accuracyInput?.value ? Number(this.accuracyInput.value) : null);

        this.isSubmitting = true;

        if (this.confirmBtn) {
            this.confirmBtn.disabled = true;
            this.confirmBtn.textContent = "Mengirim...";
        }
        if (this.retakeBtn) this.retakeBtn.style.display = "none";

        this.stopCamera();

        if (typeof this.onComplete === "function") {
            try {
                const outcome = this.onComplete({
                    foto_base64: this.capturedImage,
                    latitude: lat,
                    longitude: lng,
                    accuracy: acc,
                });
                if (outcome === false) {
                    this.resetSubmitState();
                }
            } catch (err) {
                this.resetSubmitState();
                this.showStatus(
                    err?.message || "Gagal mengirim presensi. Silakan coba lagi.",
                    "error",
                );
            }
        }
    }

    resetSubmitState() {
        this.isSubmitting = false;
        if (this.confirmBtn) {
            if (this.confirmDefaultLabel) {
                this.confirmBtn.innerHTML = this.confirmDefaultLabel;
            }
            this._syncConfirmButtonState();
        }
        if (this.retakeBtn && this.capturedImage) {
            this.retakeBtn.style.display = "inline-flex";
        }
    }

    retakePhoto() {
        this.capturedImage = null;
        if (this.photoInput) this.photoInput.value = "";
        if (this.photoPreview) this.photoPreview.style.display = "none";
        if (this.confirmBtn) {
            this.confirmBtn.style.display = "none";
            if (this.confirmDefaultLabel) {
                this.confirmBtn.innerHTML = this.confirmDefaultLabel;
            }
        }
        if (this.retakeBtn) this.retakeBtn.style.display = "none";
        if (this.statusElement) this.statusElement.style.display = "none";

        // Restart camera
        this.startCamera().catch((err) => {
            this.showStatus(
                "Gagal memulai ulang kamera: " + err.message,
                "error",
            );
        });
    }

    stopCamera() {
        if (this.stream) {
            this.stream.getTracks().forEach((track) => track.stop());
            this.stream = null;
        }

        if (this.videoElement) {
            this.videoElement.srcObject = null;
        }
    }

    showStatus(message, type = "info") {
        if (this.statusElement) {
            this.statusElement.textContent = message;
            this.statusElement.className = `mt-2 text-sm p-2.5 rounded-xl font-medium ${
                type === "error"
                    ? "bg-red-100 text-red-700"
                    : type === "warning"
                      ? "bg-amber-100 text-amber-800"
                      : type === "success"
                        ? "bg-emerald-100 text-emerald-700"
                        : "bg-blue-100 text-blue-700"
            }`;
            this.statusElement.style.display = "block";
        }
    }

    destroy() {
        this.stopCamera();
        this.isSubmitting = false;
        if (this.videoElement) {
            this.videoElement.srcObject = null;
            this.videoElement.style.transform = "none";
        }
    }
}

// Export for use in Blade
window.AbsensiCamera = AbsensiCamera;

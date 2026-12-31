/**
 * Raju IPTV Manager - Live Channel Preview Player (HLS.js + Native HLS Fallback)
 */
(function () {
    'use strict';

    const video = document.getElementById('iptvVideo');
    if (!video) return;

    const streamUrl = video.getAttribute('data-stream-url') || '';
    const channelId = parseInt(video.getAttribute('data-channel-id') || '0', 10);

    const loadingOverlay = document.getElementById('playerLoading');
    const errorOverlay = document.getElementById('playerError');
    const errorTitle = document.getElementById('playerErrorTitle');
    const errorDetail = document.getElementById('playerErrorDetail');
    const statusBadge = document.getElementById('playerLiveBadge');
    const playbackBadge = document.getElementById('playbackVerifiedBadge');

    const btnPlayPause = document.getElementById('btnPlayPause');
    const btnMute = document.getElementById('btnMute');
    const volumeRange = document.getElementById('volumeRange');
    const btnFullscreen = document.getElementById('btnFullscreen');
    const btnRetry = document.getElementById('btnRetry');
    const btnRetryBar = document.getElementById('btnRetryBar');

    let hls = null;
    let verifiedReported = false;

    function showLoading() {
        if (loadingOverlay) loadingOverlay.classList.remove('d-none');
        if (errorOverlay) errorOverlay.classList.add('d-none');
        setLiveBadge('Connecting...', 'badge-soft-warning');
    }

    function hideOverlays() {
        if (loadingOverlay) loadingOverlay.classList.add('d-none');
        if (errorOverlay) errorOverlay.classList.add('d-none');
    }

    function showError(title, detail) {
        if (loadingOverlay) loadingOverlay.classList.add('d-none');
        if (errorOverlay) errorOverlay.classList.remove('d-none');
        if (errorTitle) errorTitle.textContent = title;
        if (errorDetail) errorDetail.textContent = detail;
        setLiveBadge('Playback Error', 'badge-soft-danger');
    }

    function setLiveBadge(text, cls) {
        if (!statusBadge) return;
        statusBadge.className = 'badge ' + cls;
        statusBadge.textContent = text;
    }

    function destroyPlayer() {
        if (hls) {
            hls.destroy();
            hls = null;
        }
        video.pause();
        video.removeAttribute('src');
        video.load();
    }

    function reportPlaybackVerified() {
        if (verifiedReported || !channelId || !window.RajuIPTV) return;
        verifiedReported = true;
        window.RajuIPTV.postJSON('/api/channels.php', {
            action: 'mark_playback_verified',
            channel_id: channelId,
            verified: 1,
        }).then((res) => {
            if (res.status === 'success' && playbackBadge) {
                playbackBadge.className = 'badge badge-soft-success';
                playbackBadge.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i>Playback Verified';
            }
        }).catch(() => {});
    }

    function initPlayer() {
        destroyPlayer();
        if (!streamUrl) {
            showError('No Stream URL', 'This channel does not have a stream URL configured.');
            return;
        }

        showLoading();
        const isHlsUrl = /\.m3u8(\?.*)?$/i.test(streamUrl) || streamUrl.toLowerCase().includes('m3u8');

        if (window.Hls && Hls.isSupported() && (isHlsUrl || !video.canPlayType('video/mp4'))) {
            hls = new Hls({
                enableWorker: true,
                lowLatencyMode: true,
                manifestLoadingTimeOut: 12000,
                levelLoadingTimeOut: 12000,
                fragLoadingTimeOut: 15000,
            });

            hls.loadSource(streamUrl);
            hls.attachMedia(video);

            hls.on(Hls.Events.MANIFEST_PARSED, () => {
                video.play().catch(() => {
                    // Autoplay blocked by browser; hide spinner so user can click play
                    hideOverlays();
                    setLiveBadge('Ready (Click Play)', 'badge-soft-info');
                });
            });

            hls.on(Hls.Events.ERROR, (event, data) => {
                if (!data.fatal) return;
                let title = 'Stream Playback Failed';
                let detail = 'Unable to play this stream.';

                if (data.type === Hls.ErrorTypes.NETWORK_ERROR) {
                    const code = data.response ? data.response.code : 0;
                    title = code ? `Network / HTTP ${code} Error` : 'Network or CORS Error';
                    detail = code
                        ? `The stream server returned HTTP ${code}. The stream may be offline, geo-restricted, or require custom headers/authentication.`
                        : 'Could not fetch the stream manifest. This may be caused by an offline server, invalid URL, mixed-content (HTTP on HTTPS), or missing CORS headers.';
                } else if (data.type === Hls.ErrorTypes.MEDIA_ERROR) {
                    title = 'Media / Codec Error';
                    detail = 'The stream loaded, but the browser could not decode its audio/video codec. Attempting recovery failed.';
                    hls.recoverMediaError();
                } else {
                    detail = `Fatal player error (${data.details || 'unknown'}).`;
                }

                destroyPlayer();
                showError(title, detail);
            });
        } else if (video.canPlayType('application/vnd.apple.mpegurl') || !isHlsUrl) {
            // Native HLS (Safari/iOS) or direct video stream
            video.src = streamUrl;
            video.play().catch(() => {
                hideOverlays();
                setLiveBadge('Ready (Click Play)', 'badge-soft-info');
            });
        } else {
            showError('Browser Not Supported', 'Your browser does not support HLS.js or native HLS playback.');
        }
    }

    // Video events
    video.addEventListener('playing', () => {
        hideOverlays();
        setLiveBadge('Playing', 'badge-soft-success');
        if (btnPlayPause) btnPlayPause.innerHTML = '<i class="bi bi-pause-fill"></i>';
        reportPlaybackVerified();
    });

    video.addEventListener('pause', () => {
        if (btnPlayPause) btnPlayPause.innerHTML = '<i class="bi bi-play-fill"></i>';
    });

    video.addEventListener('waiting', () => {
        if (loadingOverlay && errorOverlay && errorOverlay.classList.contains('d-none')) {
            loadingOverlay.classList.remove('d-none');
        }
    });

    video.addEventListener('error', () => {
        if (!hls) {
            showError('Playback Error', 'The browser could not load or decode this stream URL. It may be offline, incompatible, or blocked by CORS.');
        }
    });

    // Custom controls
    if (btnPlayPause) {
        btnPlayPause.addEventListener('click', () => {
            if (video.paused) {
                video.play().catch(() => {});
            } else {
                video.pause();
            }
        });
    }

    if (btnMute) {
        btnMute.addEventListener('click', () => {
            video.muted = !video.muted;
            btnMute.innerHTML = video.muted ? '<i class="bi bi-volume-mute-fill"></i>' : '<i class="bi bi-volume-up-fill"></i>';
        });
    }

    if (volumeRange) {
        volumeRange.addEventListener('input', () => {
            video.volume = parseFloat(volumeRange.value);
            video.muted = video.volume === 0;
            if (btnMute) {
                btnMute.innerHTML = video.muted ? '<i class="bi bi-volume-mute-fill"></i>' : '<i class="bi bi-volume-up-fill"></i>';
            }
        });
    }

    if (btnFullscreen) {
        btnFullscreen.addEventListener('click', () => {
            const wrapper = document.getElementById('playerWrapper') || video;
            if (document.fullscreenElement) {
                document.exitFullscreen().catch(() => {});
            } else if (wrapper.requestFullscreen) {
                wrapper.requestFullscreen().catch(() => {});
            } else if (video.webkitEnterFullscreen) {
                video.webkitEnterFullscreen();
            }
        });
    }

    if (btnRetry) btnRetry.addEventListener('click', initPlayer);
    if (btnRetryBar) btnRetryBar.addEventListener('click', initPlayer);

    initPlayer();
})();

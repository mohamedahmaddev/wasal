/* Voice and video calls in the browser.
 *
 * The media never touches our server: two browsers connect straight to each
 * other (or through the free TURN relay when a direct path is impossible) and
 * the server only passes the ring, the answer and the ICE candidates along.
 * Everything here degrades quietly: no socket, no microphone or an old browser
 * leaves the rest of the site exactly as it was.
 */
(function () {
    'use strict';

    const meId = window.wasalMeId;
    if (! meId) return;

    const T = Object.assign({
        incomingAudio: 'مكالمة صوتية واردة',
        incomingVideo: 'مكالمة فيديو واردة',
        calling: 'بيتصل...',
        connecting: 'بيوصل...',
        reconnecting: 'بيحاول يرجع الاتصال...',
        inCall: 'المكالمة شغالة',
        ended: 'المكالمة خلصت',
        declined: 'رفض المكالمة',
        missed: 'محدش رد',
        failed: 'المكالمة اتعطلت',
        accept: 'رد',
        decline: 'ارفض',
        hangup: 'اقفل',
        mute: 'كتم الصوت',
        unmute: 'شغّل الصوت',
        camOff: 'اقفل الكاميرا',
        camOn: 'شغّل الكاميرا',
        speaker: 'السماعة',
        flipCam: 'اقلب الكاميرا',
        camFail: 'مقدرتش أشغّل الكاميرا',
        denied: 'المتصفح منع المايك أو الكاميرا. دوس على القفل جنب الرابط وافتح الإذن وجرب تاني',
        insecure: 'المكالمات محتاجة صفحة آمنة (https). افتح الموقع من متصفح عادي',
        inApp: 'المتصفح اللي جوه فيسبوك أو انستجرام مبيسمحش بالمايك. افتح الرابط في كروم أو سفاري',
        noDevice: 'مفيش مايك متوصل بالجهاز',
        busy: 'المايك أو الكاميرا مستخدمين في برنامج تاني. اقفله وجرب تاني',
        noMedia: 'المتصفح مش قادر يوصل للمايك أو الكاميرا',
    }, window.wasalCallText || {});

    const csrf = (document.querySelector('meta[name=csrf-token]') || {}).content || '';
    const post = (url, body) => fetch(url, {
        method: 'POST',
        headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest'},
        body: JSON.stringify(body || {}),
        credentials: 'same-origin',
    }).then(async (r) => {
        const data = await r.json().catch(() => ({}));
        if (! r.ok) throw Object.assign(new Error(data.message || ('http ' + r.status)), {status: r.status, data});
        return data;
    });

    let iceServers = null;
    async function servers() {
        if (iceServers) return iceServers;
        try {
            const r = await fetch(window.wasalCallRoutes.ice, {headers: {'Accept': 'application/json'}});
            const d = await r.json();
            iceServers = d.ice_servers || [];
        } catch (e) {
            iceServers = [{urls: 'stun:stun.l.google.com:19302'}];
        }
        return iceServers;
    }

    /* ---------------------------------------------------------------- UI --- */
    let ui = null;
    function overlay() {
        if (ui) return ui;
        const root = document.createElement('div');
        root.id = 'call-overlay';
        root.setAttribute('dir', document.documentElement.getAttribute('dir') || 'rtl');
        root.style.cssText = 'position:fixed;inset:0;z-index:90;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:18px;background:rgba(9,9,16,.92);backdrop-filter:blur(18px);color:#fff;padding:24px;text-align:center';

        const remote = document.createElement('video');
        remote.id = 'call-remote';
        remote.autoplay = true;
        remote.playsInline = true;
        remote.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;object-fit:cover;background:#000;display:none';

        const local = document.createElement('video');
        local.id = 'call-local';
        local.autoplay = true;
        local.muted = true;
        local.playsInline = true;
        local.style.cssText = 'position:absolute;top:16px;inset-inline-end:16px;width:104px;height:148px;object-fit:cover;border-radius:16px;background:#111;display:none;border:1px solid rgba(255,255,255,.25)';

        const card = document.createElement('div');
        card.style.cssText = 'position:relative;z-index:2;display:flex;flex-direction:column;align-items:center;gap:10px;max-width:340px';

        const avatar = document.createElement('img');
        avatar.id = 'call-avatar';
        avatar.style.cssText = 'width:104px;height:104px;border-radius:999px;object-fit:cover;border:2px solid rgba(255,255,255,.35)';
        const name = document.createElement('div');
        name.id = 'call-name';
        name.style.cssText = 'font-weight:800;font-size:1.15rem';
        const status = document.createElement('div');
        status.id = 'call-status';
        status.style.cssText = 'opacity:.75;font-size:.9rem';

        const buttons = document.createElement('div');
        buttons.id = 'call-buttons';
        buttons.style.cssText = 'display:flex;gap:14px;margin-top:14px;flex-wrap:wrap;justify-content:center';

        card.appendChild(avatar); card.appendChild(name); card.appendChild(status); card.appendChild(buttons);
        root.appendChild(remote); root.appendChild(local); root.appendChild(card);
        document.body.appendChild(root);

        ui = {root, remote, local, avatar, name, status, buttons};
        return ui;
    }

    function button(icon, label, bg, onClick, id) {
        const b = document.createElement('button');
        b.type = 'button';
        if (id) b.id = id;
        b.title = label;
        b.setAttribute('aria-label', label);
        b.style.cssText = 'width:58px;height:58px;border-radius:999px;display:flex;align-items:center;justify-content:center;border:0;cursor:pointer;background:' + bg + ';color:#fff';
        b.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' + icon + '</svg>';
        b.addEventListener('click', onClick);
        return b;
    }

    const ICON = {
        phone: '<path d="M5 3h3l2 5-2.5 1.5a12 12 0 0 0 6 6L15 13l5 2v3a2 2 0 0 1-2 2A16 16 0 0 1 3 5a2 2 0 0 1 2-2z"/>',
        hangup: '<path d="M5 3h3l2 5-2.5 1.5a12 12 0 0 0 6 6L15 13l5 2v3a2 2 0 0 1-2 2A16 16 0 0 1 3 5a2 2 0 0 1 2-2z"/><path d="m3 3 18 18"/>',
        mic: '<path d="M12 15a3 3 0 0 0 3-3V6a3 3 0 0 0-6 0v6a3 3 0 0 0 3 3z"/><path d="M19 11a7 7 0 0 1-14 0"/><path d="M12 18v4"/>',
        micOff: '<path d="M12 15a3 3 0 0 0 3-3V6a3 3 0 0 0-6 0v6a3 3 0 0 0 3 3z"/><path d="M19 11a7 7 0 0 1-14 0"/><path d="M12 18v4"/><path d="m3 3 18 18"/>',
        video: '<rect x="2" y="6" width="13" height="12" rx="3"/><path d="m15 11 7-4v10l-7-4z"/>',
        speaker: '<path d="M11 5 6 9H3v6h3l5 4z"/><path d="M15.5 8.5a5 5 0 0 1 0 7"/><path d="M18.5 5.5a9 9 0 0 1 0 13"/>',
        flip: '<path d="M3 7h4l2-3h6l2 3h4v12H3z"/><path d="M9 13a3 3 0 0 1 5-2l1 1"/><path d="M15 13a3 3 0 0 1-5 2l-1-1"/>',
        videoOff: '<rect x="2" y="6" width="13" height="12" rx="3"/><path d="m15 11 7-4v10l-7-4z"/><path d="m3 3 18 18"/>',
    };

    /* ------------------------------------------------- a tab nobody sees --- */
    // The ringtone is only half the job: if the person is on another tab or the
    // phone is in their pocket, the tab title has to shout, the phone has to
    // buzz, and a real notification should pop up when they allowed them.
    let titleTimer = null, baseTitle = null;

    function flashTitle(on) {
        if (typeof document === 'undefined') return;
        if (on) {
            if (titleTimer) return;
            baseTitle = baseTitle || document.title;
            let flip = false;
            titleTimer = setInterval(function () {
                document.title = (flip = ! flip) ? '📞 ' + T.incomingAudio : baseTitle;
            }, 1200);
            document.title = '📞 ' + T.incomingAudio;
        } else {
            if (titleTimer) clearInterval(titleTimer);
            titleTimer = null;
            if (baseTitle !== null) { document.title = baseTitle; baseTitle = null; }
        }
    }

    function shoutIncoming(call) {
        const who = (call.caller && (call.caller.name || call.caller.username)) || '';
        const word = call.kind === 'video' ? T.incomingVideo : T.incomingAudio;
        try { if (navigator.vibrate) navigator.vibrate([500, 250, 500, 250, 500]); } catch (e) {}
        if (typeof Notification === 'undefined' || Notification.permission !== 'granted') return;
        try {
            const n = new Notification('📞 ' + word, {
                body: who,
                tag: 'wasal-call-' + call.id,
                requireInteraction: true,
            });
            n.onclick = function () { try { window.focus(); } catch (e) {} n.close(); };
        } catch (e) {}
    }

    /** Browsers only ask for notification permission on a tap, so ask when somebody calls. */
    function askNotifyPermission() {
        if (typeof Notification === 'undefined') return;
        if (Notification.permission !== 'default') return;
        try { Notification.requestPermission(); } catch (e) {}
    }

    function paintIncoming(call) {
        const el = overlay();
        el.remote.style.display = 'none';
        el.local.style.display = 'none';
        el.avatar.style.display = '';
        el.avatar.src = call.caller.avatar || '';
        el.name.textContent = call.caller.name || call.caller.username;
        el.status.textContent = call.kind === 'video' ? T.incomingVideo : T.incomingAudio;
        el.buttons.innerHTML = '';
        el.buttons.appendChild(button(ICON.hangup, T.decline, '#e11d48', () => decline(call)));
        el.buttons.appendChild(button(ICON.phone, T.accept, '#16a34a', () => accept(call)));
        el.root.style.display = 'flex';
        ring('ring');
        flashTitle(true);
        shoutIncoming(call);
        clearTimeout(incomingTimer);
        const id = call.id;
        incomingTimer = setTimeout(function () { if (current && current.id === id && current.status === 'ringing') hangup(); }, RING_MS + 2000);
    }

    function paintCall(call, text) {
        const el = overlay();
        const other = call.caller.id === meId ? call.callee : call.caller;
        el.avatar.src = other.avatar || '';
        el.name.textContent = other.name || other.username;
        el.status.textContent = text || T.connecting;
    }

    function hasRemoteVideo() { return !! (pc && pc.getReceivers().some(function (r) { return r.track && r.track.kind === 'video' && r.track.readyState === 'live' && ! r.track.muted; })); }
    function hasVideo() { return !! (stream && stream.getVideoTracks().length); }

    // Mute (works while ringing too), speaker, camera on/off, flip camera.
    function controls(el, video) {
        const glass = 'rgba(255,255,255,.16)';
        el.buttons.appendChild(button(ICON.mic, T.mute, glass, toggleMute, 'call-mute'));
        if (typeof HTMLMediaElement !== 'undefined' && 'setSinkId' in HTMLMediaElement.prototype) {
            el.buttons.appendChild(button(ICON.speaker, T.speaker, glass, cycleSpeaker, 'call-speaker'));
        }
        el.buttons.appendChild(button(video ? ICON.video : ICON.videoOff, video ? T.camOff : T.camOn, glass, toggleCam, 'call-cam'));
        if (video) el.buttons.appendChild(button(ICON.flip, T.flipCam, glass, flipCamera, 'call-flip'));
    }

    function paintActive(call, kind) {
        const el = overlay();
        el.buttons.innerHTML = '';
        el.root.style.display = 'flex';
        el.avatar.style.display = 'none';
        if (kind === 'video') {
            el.remote.style.display = 'block';
            el.local.style.display = 'block';
        }
        controls(el, kind === 'video' || hasVideo());
        el.buttons.appendChild(button(ICON.hangup, T.hangup, '#e11d48', () => hangup(), 'call-hangup'));
    }

    function hide() {
        ring(false);
        flashTitle(false);
        if (! ui) return;
        ui.root.remove();
        ui = null;
    }

    /* ------------------------------------------------------------- ringing --- */
    let ringCtx = null, ringTimer = null;
    function tone(freqs, from, len, vol) {
        freqs.forEach(function (f) {
            const o = ringCtx.createOscillator(), g = ringCtx.createGain();
            o.type = 'sine'; o.frequency.value = f;
            g.gain.setValueAtTime(0.0001, from);
            g.gain.exponentialRampToValueAtTime(vol, from + 0.03);
            g.gain.setValueAtTime(vol, from + len - 0.06);
            g.gain.exponentialRampToValueAtTime(0.0001, from + len);
            o.connect(g); g.connect(ringCtx.destination);
            o.start(from); o.stop(from + len + 0.02);
        });
    }
    // mode 'ring' = incoming ringtone, 'back' = ringback heard by the caller, false = silence
    function ring(mode) {
        try {
            const AC = window.AudioContext || window.webkitAudioContext;
            if (! AC) return;
            if (! mode) {
                if (ringCtx) { ringCtx.close().catch(function () {}); ringCtx = null; }
                clearInterval(ringTimer); ringTimer = null;
                return;
            }
            if (ringCtx) return;
            ringCtx = new AC();
            if (ringCtx.state === 'suspended') ringCtx.resume().catch(function () {});
            const play = function () {
                if (! ringCtx) return;
                const t = ringCtx.currentTime + 0.02;
                if (mode === 'back') {
                    tone([440, 480], t, 1.0, 0.12);
                    tone([440, 480], t + 1.2, 1.0, 0.12);
                } else {
                    [659, 784, 659, 784].forEach(function (f, i) { tone([f], t + i * 0.22, 0.18, 0.2); });
                    [659, 784, 659, 784].forEach(function (f, i) { tone([f], t + 1.1 + i * 0.22, 0.18, 0.2); });
                }
            };
            play();
            ringTimer = setInterval(play, mode === 'back' ? 4000 : 2600);
        } catch (e) {}
    }

    /* ---------------------------------------------------------------- state --- */
    const RING_MS = 40000;
    let incomingTimer = null, lostTimer = null;
    let current = null;
    let pc = null;
    let stream = null;
    let pendingCandidates = [];
    let timer = null, startedAt = null;

    function cleanup() {
        ring(false);
        clearTimeout(lostTimer);
        clearTimeout(incomingTimer);
        clearInterval(timer); timer = null; startedAt = null;
        pendingCandidates = [];
        if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
        if (pc) {
            try { pc.ontrack = pc.onicecandidate = pc.onconnectionstatechange = null; pc.close(); } catch (e) {}
            pc = null;
        }
        current = null;
        hide();
    }

    function mediaError(e) {
        const ua = navigator.userAgent || '';
        if (/FBAN|FBAV|Instagram|Line\/|Snapchat|TikTok|Messenger/i.test(ua)) return T.inApp;
        if (! window.isSecureContext || ! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia) return T.insecure;
        const n = e && e.name;
        if (n === 'NotAllowedError' || n === 'SecurityError' || n === 'PermissionDeniedError') return T.denied;
        if (n === 'NotFoundError' || n === 'OverconstrainedError' || n === 'DevicesNotFoundError') return T.noDevice;
        if (n === 'NotReadableError' || n === 'AbortError') return T.busy;
        return T.noMedia;
    }

    async function media(kind) {
        if (! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia) throw Object.assign(new Error('no mediaDevices'), {name: 'InsecureError'});
        if (kind !== 'video') return navigator.mediaDevices.getUserMedia({audio: true, video: false});
        try {
            return await navigator.mediaDevices.getUserMedia({audio: true, video: {width: {ideal: 1280}, facingMode: 'user'}});
        } catch (e) {
            if (e && (e.name === 'NotFoundError' || e.name === 'OverconstrainedError')) {
                return navigator.mediaDevices.getUserMedia({audio: true, video: false});
            }
            throw e;
        }
    }

    async function peer(kind) {
        const conn = new RTCPeerConnection({iceServers: await servers()});
        conn.onicecandidate = function (e) {
            if (! e.candidate || ! current) return;
            post(window.wasalCallRoutes.iceFor.replace('__ID__', current.id), {candidate: e.candidate.toJSON()}).catch(function () {});
        };
        conn.ontrack = function (e) {
            const el = overlay();
            if (el.remote.srcObject !== e.streams[0]) el.remote.srcObject = e.streams[0];
            if (e.track && e.track.kind === 'video') el.remote.style.display = 'block'; else if (kind !== 'video' && ! hasRemoteVideo()) el.remote.style.display = 'none';   // audio only: keep the sound, hide the picture
        };
        conn.onconnectionstatechange = function () {
            if (! pc) return;
            if (conn.connectionState === 'connected') {
                startedAt = startedAt || Date.now();
                clearTimeout(lostTimer);
                const el = overlay();
                if (el) el.status.textContent = T.inCall;
                clearInterval(timer);
                timer = setInterval(function () {
                    const s = Math.floor((Date.now() - startedAt) / 1000);
                    const box = overlay();
                    if (box) box.status.textContent = T.inCall + ' · ' + String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
                }, 1000);
            } else if (conn.connectionState === 'disconnected') {
                const el = overlay();
                if (el) el.status.textContent = T.reconnecting;
                clearTimeout(lostTimer);
                lostTimer = setTimeout(function () { if (current) hangup(); }, 25000);
            } else if (conn.connectionState === 'failed') {
                const el = overlay();
                if (el) el.status.textContent = T.failed;
                setTimeout(function () { if (current) hangup(); }, 1500);
            }
        };
        return conn;
    }

    async function start(username, kind) {
        askNotifyPermission();
        if (current) return;
        let s;
        try {
            s = await media(kind);
        } catch (e) {
            toast(mediaError(e) + ' [' + ((e && e.name) || 'error') + ']');
            return;
        }
        stream = s;
        pc = await peer(kind);

        const el = overlay();
        el.root.style.display = 'flex';
        el.remote.style.display = 'none';
        el.local.style.display = kind === 'video' ? 'block' : 'none';
        el.local.srcObject = s;
        el.avatar.style.display = '';
        el.avatar.src = window.wasalMeAvatar || '';
        el.name.textContent = username;
        el.status.textContent = T.calling;
        el.buttons.innerHTML = '';
        controls(el, kind === 'video' && s.getVideoTracks().length > 0);
        el.buttons.appendChild(button(ICON.hangup, T.hangup, '#e11d48', function () { hangup(); }, 'call-hangup'));
        ring('back');

        s.getTracks().forEach(function (t) { pc.addTrack(t, s); });

        const offer = await pc.createOffer();
        await pc.setLocalDescription(offer);

        try {
            const data = await post(window.wasalCallRoutes.start, {to: username, kind: kind, offer: {type: offer.type, sdp: offer.sdp}});
            current = data.call;
        } catch (err) {
            cleanup();
            toast(err.message);
            return;
        }

        timer = setTimeout(function () { if (current && ! startedAt) hangup(); }, RING_MS);
    }

    async function accept(call) {
        ring(false);
        flashTitle(false);
        clearTimeout(incomingTimer);
        let s;
        try {
            s = await media(call.kind);
        } catch (e) {
            toast(mediaError(e) + ' [' + ((e && e.name) || 'error') + ']');
            decline(call);
            return;
        }
        stream = s;
        current = call;
        pc = await peer(call.kind);
        s.getTracks().forEach(function (t) { pc.addTrack(t, s); });

        paintActive(call, call.kind);
        paintCall(call, T.connecting);
        overlay().local.srcObject = s;

        await pc.setRemoteDescription(new RTCSessionDescription(call.offer));
        for (const c of pendingCandidates) { try { await pc.addIceCandidate(c); } catch (e) {} }
        pendingCandidates = [];

        const answer = await pc.createAnswer();
        await pc.setLocalDescription(answer);

        try {
            await post(window.wasalCallRoutes.answer.replace('__ID__', call.id), {answer: {type: answer.type, sdp: answer.sdp}});
        } catch (e) {
            cleanup();
            toast(e.message);
        }
    }

    async function decline(call) {
        ring(false);
        const id = call && call.id;
        cleanup();
        if (id) { try { await post(window.wasalCallRoutes.decline.replace('__ID__', id)); } catch (e) {} }
    }

    async function hangup() {
        const call = current;
        cleanup();
        if (call) { try { await post(window.wasalCallRoutes.end.replace('__ID__', call.id)); } catch (e) {} }
    }

    function toggleMute() {
        if (! stream) return;
        const track = stream.getAudioTracks()[0];
        if (! track) return;
        track.enabled = ! track.enabled;
        const b = document.getElementById('call-mute');
        if (b) {
            b.title = track.enabled ? T.mute : T.unmute;
            b.style.background = track.enabled ? 'rgba(255,255,255,.16)' : '#e11d48';
            b.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' + (track.enabled ? ICON.mic : ICON.micOff) + '</svg>';
        }
    }

    function setBtn(id, icon, title, on) {
        const b = document.getElementById(id);
        if (! b) return;
        b.title = title;
        b.style.background = on ? 'rgba(255,255,255,.16)' : '#e11d48';
        b.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' + icon + '</svg>';
    }

    // Voice call -> turn the camera on without hanging up: add a video track and renegotiate.
    async function toggleCam() {
        if (! stream || ! pc) return;
        const track = stream.getVideoTracks()[0];
        if (track) {
            track.enabled = ! track.enabled;
            setBtn('call-cam', track.enabled ? ICON.video : ICON.videoOff, track.enabled ? T.camOff : T.camOn, track.enabled);
            return;
        }
        try {
            const v = await navigator.mediaDevices.getUserMedia({video: {facingMode: 'user'}});
            const vt = v.getVideoTracks()[0];
            stream.addTrack(vt);
            pc.addTrack(vt, stream);
            const el = overlay();
            el.local.srcObject = stream;
            el.local.style.display = 'block';
            el.remote.style.display = 'block';
            await renegotiate();
            const flip = document.getElementById('call-flip');
            if (! flip) {
                const cam = document.getElementById('call-cam');
                if (cam) cam.after(button(ICON.flip, T.flipCam, 'rgba(255,255,255,.16)', flipCamera, 'call-flip'));
            }
            setBtn('call-cam', ICON.video, T.camOff, true);
        } catch (e) {
            toast(T.camFail + ' [' + ((e && e.name) || 'error') + ']');
        }
    }

    async function renegotiate() {
        if (! pc || ! current) return;
        const offer = await pc.createOffer();
        await pc.setLocalDescription(offer);
        await post(window.wasalCallRoutes.iceFor.replace('__ID__', current.id), {candidate: {description: {type: offer.type, sdp: offer.sdp}}});
    }

    async function onDescription(desc) {
        if (! pc) return;
        if (desc.type === 'offer') {
            await pc.setRemoteDescription(new RTCSessionDescription(desc));
            const answer = await pc.createAnswer();
            await pc.setLocalDescription(answer);
            await post(window.wasalCallRoutes.iceFor.replace('__ID__', current.id), {candidate: {description: {type: answer.type, sdp: answer.sdp}}});
            const el = overlay();
            if (pc.getReceivers().some(function (r) { return r.track && r.track.kind === 'video'; })) el.remote.style.display = 'block';
        } else {
            await pc.setRemoteDescription(new RTCSessionDescription(desc));
        }
    }

    async function flipCamera() {
        if (! stream || ! pc) return;
        const old = stream.getVideoTracks()[0];
        if (! old) return;
        try {
            const cur = (old.getSettings && old.getSettings().facingMode) || 'user';
            const v = await navigator.mediaDevices.getUserMedia({video: {facingMode: cur === 'user' ? 'environment' : 'user'}});
            const nt = v.getVideoTracks()[0];
            const sender = pc.getSenders().find(function (x) { return x.track && x.track.kind === 'video'; });
            if (sender) await sender.replaceTrack(nt);
            stream.removeTrack(old); old.stop(); stream.addTrack(nt);
            overlay().local.srcObject = stream;
        } catch (e) {
            toast(T.camFail + ' [' + ((e && e.name) || 'error') + ']');
        }
    }

    // Loudspeaker / earpiece: browsers only expose output devices where setSinkId exists (desktop Chrome, Edge).
    let sinkIdx = 0;
    async function cycleSpeaker() {
        try {
            const devs = (await navigator.mediaDevices.enumerateDevices()).filter(function (d) { return d.kind === 'audiooutput'; });
            if (! devs.length) return;
            sinkIdx = (sinkIdx + 1) % devs.length;
            await overlay().remote.setSinkId(devs[sinkIdx].deviceId);
            toast(devs[sinkIdx].label || T.speaker);
        } catch (e) { toast(T.camFail + ' [' + ((e && e.name) || 'error') + ']'); }
    }

    function toast(text) {
        if (! text) return;
        const el = document.createElement('div');
        el.className = 'glass';
        el.style.cssText = 'position:fixed;bottom:96px;inset-inline-start:16px;z-index:95;padding:10px 14px;font-size:.85rem;max-width:320px';
        el.textContent = text;
        document.body.appendChild(el);
        setTimeout(function () { el.remove(); }, 5000);
    }

    /* ------------------------------------------------------------ signalling --- */
    function onSignal(payload) {
        if (! payload || ! payload.type) return;
        const call = payload.call;
        switch (payload.type) {
            case 'incoming':
                if (current) return;
                if (! call || call.status !== 'ringing') return;
                current = call;
                paintIncoming(call);
                break;
            case 'answered':
                if (! current || ! call || call.id !== current.id) return;
                current = call;
                ring(false);
                if (pc) {
                    pc.setRemoteDescription(new RTCSessionDescription(call.answer)).catch(function () {});
                    for (const c of pendingCandidates) { pc.addIceCandidate(c).catch(function () {}); }
                    pendingCandidates = [];
                }
                paintActive(current, current.kind);
                paintCall(current, T.connecting);
                break;
            case 'ice':
                if (! current || (payload.call_id && payload.call_id !== current.id)) return;
                if (payload.candidate && payload.candidate.description) { onDescription(payload.candidate.description).catch(function () {}); return; }
                if (pc && pc.remoteDescription) pc.addIceCandidate(new RTCIceCandidate(payload.candidate)).catch(function () {});
                else pendingCandidates.push(new RTCIceCandidate(payload.candidate));
                break;
            case 'declined':
                if (! current || ! call || call.id !== current.id) return;
                cleanup();
                toast(T.declined);
                break;
            case 'ended':
                if (! current || ! call || call.id !== current.id) return;
                cleanup();
                toast(T.ended);
                break;
        }
    }

    function wire() {
        if (window.wasal && typeof window.wasal.subscribe === 'function') {
            window.wasal.subscribe('call.' + meId, 'App\\Events\\CallSignal', onSignal);
        }
        fetch(window.wasalCallRoutes.pending, {headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}})
            .then(function (r) { return r.ok ? r.json() : {calls: []}; })
            .then(function (d) {
                if (current || ! d.calls || ! d.calls.length) return;
                current = d.calls[0];
                paintIncoming(current);
            }).catch(function () {});
    }

    /* A call-log line in the chat ("📞 مكالمة صوتية · 02:31") gets a redial button.
       Only on a chat page, and only once per bubble. */
    function decorateCallLogs() {
        const partner = window.wasalChatPartner;
        if (! partner) return;
        document.querySelectorAll('[data-bubble]').forEach(function (b) {
            if (b.querySelector('[data-call-back]')) return;
            const textEl = b.querySelector('div.whitespace-pre-line');
            if (! textEl) return;
            const text = (textEl.textContent || '').trim();
            if (text.indexOf('📞') !== 0) return;
            const kind = text.indexOf('فيديو') > -1 ? 'video' : 'audio';
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.setAttribute('data-call', kind);
            btn.setAttribute('data-call-to', partner);
            btn.setAttribute('data-call-back', '1');
            btn.className = 'ab';
            btn.style.cssText = 'margin-top:6px;font-size:11px;padding:3px 10px';
            btn.textContent = kind === 'video' ? 'اتصل تاني · فيديو' : 'اتصل تاني';
            // Handle here: stopping bubbling also bypasses the site's delegated handler.
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                start(partner, kind);
            });
            b.appendChild(btn);
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', decorateCallLogs);
    else decorateCallLogs();
    // The chat page sets the partner in its own inline script, which can run
    // after this file: try again once the page has fully loaded.
    window.addEventListener('load', decorateCallLogs);
    setTimeout(decorateCallLogs, 900);
    document.addEventListener('wasal:messages', decorateCallLogs);
    if (window.MutationObserver) {
        let queued = false;
        new MutationObserver(function () {
            if (queued) return;
            queued = true;
            setTimeout(function () { queued = false; decorateCallLogs(); }, 300);
        }).observe(document.body, {childList: true, subtree: true});
    }

    /* Polling fallback: the websocket is a bonus, not a requirement. Free hosting drops
       sockets, phones sleep them, so the page also asks the server on its own. */
    let lastCand = 0, lastCallId = null, lastStatus = null, polling = false;
    function getJson(url) {
        return fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}, credentials: 'same-origin'}).then(function (r) { return r.ok ? r.json() : null; });
    }
    async function pollTick() {
        if (polling) return;
        polling = true;
        try {
            if (! current) {
                lastCand = 0; lastCallId = null; lastStatus = null;
                const d = await getJson(window.wasalCallRoutes.pending);
                if (d && d.calls && d.calls.length && ! current) {
                    current = d.calls[0];
                    paintIncoming(current);
                }
                return;
            }
            const id = current.id;
            if (lastCallId !== id) { lastCallId = id; lastCand = 0; lastStatus = current.status; }
            const base = window.wasalCallRoutes.start + '/' + id;
            const d = await getJson(base);
            if (d && d.call && current && current.id === id && d.call.status !== lastStatus) {
                lastStatus = d.call.status;
                const map = {accepted: 'answered', declined: 'declined', ended: 'ended', missed: 'ended'};
                if (map[d.call.status] && (d.call.status !== 'accepted' || (pc && ! pc.remoteDescription && current.callee && current.caller && current.caller.id === meId))) {
                    onSignal({type: map[d.call.status], call: d.call});
                }
            }
            if (current && current.id === id && pc) {
                const c = await getJson(base + '/ice?after=' + lastCand);
                if (c && c.candidates) {
                    c.candidates.forEach(function (row) {
                        lastCand = Math.max(lastCand, row.id || 0);
                        if (row.candidate) onSignal({type: 'ice', call_id: id, candidate: row.candidate});
                    });
                }
            }
        } catch (e) {} finally { polling = false; }
    }
    setInterval(pollTick, 2500);

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', wire);
    else wire();
    document.addEventListener('wasal:socket', function (e) { if (e.detail) wire(); });

    // Buttons anywhere on the site: data-call="audio|video" data-call-to="username".
    document.addEventListener('click', function (e) {
        const b = e.target.closest('[data-call]');
        if (! b) return;
        e.preventDefault();
        start(b.getAttribute('data-call-to'), b.getAttribute('data-call') === 'video' ? 'video' : 'audio');
    });

    window.wasalCall = {start: start, hangup: hangup, accept: accept, decline: decline, get active() { return current; }};
})();

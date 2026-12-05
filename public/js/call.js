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
        videoOff: '<rect x="2" y="6" width="13" height="12" rx="3"/><path d="m15 11 7-4v10l-7-4z"/><path d="m3 3 18 18"/>',
    };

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
        ring(true);
    }

    function paintCall(call, text) {
        const el = overlay();
        const other = call.caller.id === meId ? call.callee : call.caller;
        el.avatar.src = other.avatar || '';
        el.name.textContent = other.name || other.username;
        el.status.textContent = text || T.connecting;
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
        el.buttons.appendChild(button(ICON.mic, T.mute, 'rgba(255,255,255,.16)', toggleMute, 'call-mute'));
        if (kind === 'video') el.buttons.appendChild(button(ICON.video, T.camOff, 'rgba(255,255,255,.16)', toggleCam, 'call-cam'));
        el.buttons.appendChild(button(ICON.hangup, T.hangup, '#e11d48', () => hangup(), 'call-hangup'));
    }

    function hide() {
        ring(false);
        if (! ui) return;
        ui.root.remove();
        ui = null;
    }

    /* ------------------------------------------------------------- ringing --- */
    let ringCtx = null, ringTimer = null;
    function ring(on) {
        try {
            const AC = window.AudioContext || window.webkitAudioContext;
            if (! AC) return;
            if (! on) {
                if (ringCtx) { ringCtx.close().catch(function () {}); ringCtx = null; }
                clearInterval(ringTimer); ringTimer = null;
                return;
            }
            if (ringCtx) return;
            ringCtx = new AC();
            const beep = function () {
                if (! ringCtx) return;
                const o = ringCtx.createOscillator(), g = ringCtx.createGain();
                o.type = 'sine'; o.frequency.value = 880;
                g.gain.setValueAtTime(0.0001, ringCtx.currentTime);
                g.gain.exponentialRampToValueAtTime(0.25, ringCtx.currentTime + 0.03);
                g.gain.exponentialRampToValueAtTime(0.0001, ringCtx.currentTime + 0.5);
                o.connect(g); g.connect(ringCtx.destination);
                o.start(); o.stop(ringCtx.currentTime + 0.55);
            };
            beep();
            ringTimer = setInterval(beep, 1400);
        } catch (e) {}
    }

    /* ---------------------------------------------------------------- state --- */
    let current = null;
    let pc = null;
    let stream = null;
    let pendingCandidates = [];
    let timer = null, startedAt = null;

    function cleanup() {
        ring(false);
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
            if (kind !== 'video') el.remote.style.display = 'none';   // audio only: keep the sound, hide the picture
        };
        conn.onconnectionstatechange = function () {
            if (! pc) return;
            if (conn.connectionState === 'connected') {
                startedAt = Date.now();
                const el = overlay();
                if (el) el.status.textContent = T.inCall;
                clearInterval(timer);
                timer = setInterval(function () {
                    const s = Math.floor((Date.now() - startedAt) / 1000);
                    const box = overlay();
                    if (box) box.status.textContent = T.inCall + ' · ' + String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
                }, 1000);
            } else if (conn.connectionState === 'failed') {
                const el = overlay();
                if (el) el.status.textContent = T.failed;
                setTimeout(function () { if (current) hangup(); }, 1500);
            }
        };
        return conn;
    }

    async function start(username, kind) {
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
        el.buttons.appendChild(button(ICON.hangup, T.hangup, '#e11d48', function () { hangup(); }, 'call-hangup'));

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

        timer = setTimeout(function () { if (current && ! startedAt) hangup(); }, 45000);
    }

    async function accept(call) {
        ring(false);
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

    function toggleCam() {
        if (! stream) return;
        const track = stream.getVideoTracks()[0];
        if (! track) return;
        track.enabled = ! track.enabled;
        const b = document.getElementById('call-cam');
        if (b) {
            b.title = track.enabled ? T.camOff : T.camOn;
            b.style.background = track.enabled ? 'rgba(255,255,255,.16)' : '#e11d48';
            b.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' + (track.enabled ? ICON.video : ICON.videoOff) + '</svg>';
        }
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
        fetch(window.wasalCallRoutes.pending, {headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.ok ? r.json() : {calls: []}; })
            .then(function (d) {
                if (current || ! d.calls || ! d.calls.length) return;
                current = d.calls[0];
                paintIncoming(current);
            }).catch(function () {});
    }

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

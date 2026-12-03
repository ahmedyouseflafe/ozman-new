/* Voice for the assistants on the website: talk instead of typing (the browser's own speech recognition), and hear
   the answer: a natural voice from the site (Azure) when it's set up, otherwise the browser's voices, otherwise the
   site's Google reader. Also drives the assistant's face (window.OzmanAvatar): listening, thinking, speaking, idle. */
(() => {
    if (window.OzmanVoice) return;
    const Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    const speechLang = (lang) => ({ar: 'ar-JO', he: 'he-IL', en: 'en-US'}[String(lang || 'ar').slice(0, 2)] || 'ar-JO');
    const ttsUrl = {ar: '/tts/arabic', he: '/tts/hebrew'};
    const config = {speechUrl: '/assistant-speech', csrf: () => document.querySelector('meta[name=csrf-token]')?.content || ''};
    let audio = null, queue = [], turn = 0, busy = false;

    const face = (state) => window.OzmanAvatar?.set(state);
    // Called once when she actually starts talking (or gives up), so the page can show the reply at that moment.
    let pendingStart = null;
    const fireStart = () => { const f = pendingStart; pendingStart = null; f?.(); };
    const started = () => { face('speaking'); fireStart(); };
    const finished = (myTurn) => { if (myTurn === turn) { busy = false; face('idle'); } };

    // What the assistant wrote, as it should sound: no markdown, links or emoji.
    const plain = (text) => String(text || '')
        .replace(/\*\*(.+?)\*\*/g, '$1').replace(/^#{1,3}\s+/gm, '').replace(/^\s*(?:[-•*]|\d+[.)])\s+/gm, '')
        .replace(/https?:\/\/\S+/g, '').replace(/[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}]/gu, '').replace(/\s+\n/g, '\n').trim();

    // Google's reader takes short pieces (under ~180 characters): whole sentences packed together, long ones cut at commas.
    const pieces = (text) => {
        const out = [];
        let packed = '';
        const keep = (piece) => {
            if (packed && (packed + ' ' + piece).length > 180) { out.push(packed); packed = piece; }
            else packed = packed ? packed + ' ' + piece : piece;
        };
        for (const sentence of text.split(/(?<=[.!؟?\n])\s+/)) {
            let rest = sentence.trim();
            while (rest.length > 180) {
                let cut = rest.lastIndexOf('،', 180);
                if (cut < 60) cut = rest.lastIndexOf(',', 180);
                if (cut < 60) cut = rest.lastIndexOf(' ', 180);
                if (cut < 60) cut = 180;
                keep(rest.slice(0, cut + 1).trim());
                rest = rest.slice(cut + 1).trim();
            }
            if (rest) keep(rest);
        }
        if (packed) out.push(packed);
        return out;
    };

    const stopSpeaking = () => {
        turn++;
        busy = false;
        queue = [];
        if (audio) { audio.pause(); audio = null; }
        try { window.speechSynthesis?.cancel(); } catch (e) {}
        face('idle');
        fireStart();
    };

    // The browser's own voice, or the site's Google reader. Resolves when it has finished.
    const speakLocally = (words, lang, myTurn) => new Promise((resolve) => {
        const code = speechLang(lang), short = code.slice(0, 2);
        const voice = (window.speechSynthesis?.getVoices() || []).find((v) => v.lang?.toLowerCase().startsWith(short));
        if (voice) {
            const utterance = new SpeechSynthesisUtterance(words);
            utterance.voice = voice; utterance.lang = voice.lang; utterance.rate = 1;
            utterance.onstart = started;
            utterance.onend = utterance.onerror = () => resolve();
            window.speechSynthesis.speak(utterance);
        } else if (ttsUrl[short]) {
            // All pieces are asked for at once and joined into one recording, so she talks without stopping between
            // sentences (one by one, every piece waited a second or more for the next).
            const chunks = pieces(words);
            Promise.all(chunks.map((piece) => fetch(`${ttsUrl[short]}?text=${encodeURIComponent(piece)}`)
                .then((r) => (r.ok ? r.blob() : null)).catch(() => null)))
                .then((blobs) => {
                    const good = blobs.filter((b) => b && b.size > 0);
                    if (!good.length || myTurn !== turn) { resolve(); return; }
                    const url = URL.createObjectURL(new Blob(good, {type: 'audio/mpeg'}));
                    playUrl(url, myTurn).then(resolve);
                });
        } else {
            resolve();
        }
    });

    // The first sentence alone, so she starts talking quickly while the rest is being made.
    const parts = (words) => {
        const m = words.match(/^[\s\S]{12,200}?[.!؟?\n،,]/u);
        if (!m || words.length - m[0].length < 15) return [words];
        return [m[0].trim(), words.slice(m[0].length).trim()];
    };

    // One part from the site: its audio, or (no natural voice) the text written for the browser's voice.
    const fetchPart = async (piece, short) => {
        try {
            const body = new FormData();
            body.append('text', piece); body.append('lang', short); body.append('_token', config.csrf());
            const response = await fetch(config.speechUrl, {method: 'POST', body, credentials: 'same-origin', headers: {Accept: 'audio/*'}});
            if (response.ok) return {url: URL.createObjectURL(await response.blob())};
            if (response.status === 503) return {spoken: (await response.json().catch(() => ({}))).spoken || piece};
        } catch (e) {}
        return {spoken: piece};
    };

    const playUrl = (url, myTurn) => new Promise((resolve) => {
        if (myTurn !== turn) { URL.revokeObjectURL(url); resolve(); return; }
        audio = new Audio(url);
        audio.onplaying = started;
        audio.onended = audio.onerror = () => { URL.revokeObjectURL(url); audio = null; resolve(); };
        audio.play().catch(() => { URL.revokeObjectURL(url); audio = null; resolve(); });
    });

    const speak = async (text, lang, {onStart} = {}) => {
        stopSpeaking();
        pendingStart = onStart || null;
        const words = plain(text);
        if (!words) { fireStart(); return; }
        const myTurn = turn;
        busy = true;
        face('thinking');
        const short = String(lang || 'ar').slice(0, 2);
        // Both parts are asked for at once; the first plays as soon as it's ready.
        const texts = parts(words);
        const jobs = texts.map((piece) => fetchPart(piece, short));
        for (let i = 0; i < jobs.length; i++) {
            const result = await jobs[i];
            if (myTurn !== turn) { if (result.url) URL.revokeObjectURL(result.url); return; }
            if (result.url) await playUrl(result.url, myTurn);
            else {
                // No natural voice: the device reads everything that's left in one go, without a break between parts.
                const rest = [result.spoken];
                for (let j = i + 1; j < jobs.length; j++) { const r = await jobs[j]; if (r.url) URL.revokeObjectURL(r.url); rest.push(r.spoken || texts[j]); }
                if (myTurn !== turn) return;
                await speakLocally(rest.filter(Boolean).join(' '), lang, myTurn);
                break;
            }
            if (myTurn !== turn) return;
        }
        fireStart();
        finished(myTurn);
    };

    /** Plays a voice the server already made (base64), and resolves when it has finished; onStart when she begins. */
    const playAudio = async (data, type, {onStart} = {}) => {
        stopSpeaking();
        pendingStart = onStart || null;
        const myTurn = turn;
        busy = true;
        let url = null;
        try {
            const bytes = Uint8Array.from(atob(String(data || '')), (c) => c.charCodeAt(0));
            url = URL.createObjectURL(new Blob([bytes], {type: type || 'audio/mpeg'}));
        } catch (e) {}
        if (url) await playUrl(url, myTurn);
        fireStart();
        finished(myTurn);
    };

    /** Starts reading and resolves when she begins talking (at most `wait` ms), so the text can appear with her voice. */
    const speakThen = (text, lang, wait = 8000) => new Promise((resolve) => {
        speak(text, lang, {onStart: resolve});
        setTimeout(resolve, wait);
    });

    /** Listens until the person has finished talking: the browser stops at the first short breath, so it is started
        again and the pieces are joined; it ends after ~2.8s of silence, or when stop() is called (a tap on the mic).
        onText gets the words as they come; onEnd the final text. Returns a stop function. */
    const listen = ({lang, onText, onEnd, onError, onStatus}) => {
        stopSpeaking();
        let said = '', current = '', finished = false, stopAsked = false, recognition = null;
        let lastHeard = Date.now();
        const began = Date.now();
        const all = () => [said, current].filter((piece) => piece.trim()).join(' ').trim();
        face('listening');
        const finish = () => {
            if (finished) return;
            finished = true;
            clearInterval(watch);
            try { recognition?.abort(); } catch (e) {}
            const text = all();
            face(text ? 'thinking' : 'idle');
            onEnd?.(text);
        };
        const round = () => {
            if (finished) return;
            current = '';
            recognition = new Recognition();
            recognition.lang = speechLang(lang);
            recognition.interimResults = true;
            recognition.continuous = false;
            recognition.maxAlternatives = 1;
            // What the browser is doing, so a silent mic can be told apart from a quiet person.
            recognition.onaudiostart = () => onStatus?.('audio');
            recognition.onspeechstart = () => onStatus?.('speech');
            recognition.onresult = (event) => {
                const heard = Array.from(event.results).map((r) => r[0].transcript).join(' ').trim();
                if (heard !== current) lastHeard = Date.now();
                current = heard;
                onText?.(all(), false);
            };
            recognition.onerror = (event) => {
                // "no-speech" / "aborted" are just pauses; anything else (no permission, no mic) ends listening.
                if (!['no-speech', 'aborted'].includes(event.error)) { console.warn('[Fulla] speech recognition:', event.error); onError?.(event.error); finish(); }
            };
            recognition.onend = () => {
                if (finished) return;
                if (current.trim()) { said = all(); current = ''; }
                if (stopAsked) finish(); else setTimeout(round, 120);
            };
            try { recognition.start(); } catch (e) { console.warn('[Fulla] speech recognition could not start:', e?.message); setTimeout(() => { try { recognition.start(); } catch (_) { onError?.('start'); finish(); } }, 300); }
        };
        const watch = setInterval(() => {
            const quiet = Date.now() - lastHeard;
            if (Date.now() - began > 90000 || (all() && quiet > 2800) || (!all() && quiet > 8000)) finish();
        }, 250);
        round();
        return () => { stopAsked = true; try { recognition?.stop(); } catch (e) {} };
    };

    /** Asks for the microphone right away (inside the tap), so the browser's question shows now and a refusal or a
        missing mic is known before listening: resolves 'ok', 'denied', 'missing' or 'failed'. */
    const micReady = async () => {
        try {
            if (navigator.permissions?.query) {
                const state = (await navigator.permissions.query({name: 'microphone'}).catch(() => null))?.state;
                if (state === 'granted') return 'ok';
                if (state === 'denied') return 'denied';
            }
            if (!navigator.mediaDevices?.getUserMedia) return 'ok';
            const stream = await navigator.mediaDevices.getUserMedia({audio: true});
            stream.getTracks().forEach((track) => track.stop());
            return 'ok';
        } catch (e) {
            console.warn('[Fulla] microphone:', e?.name);
            return e?.name === 'NotAllowedError' || e?.name === 'SecurityError' ? 'denied' : e?.name === 'NotFoundError' ? 'missing' : 'failed';
        }
    };

    window.speechSynthesis?.getVoices(); // loads the voice list early in Chrome
    window.OzmanVoice = {
        canListen: !!Recognition, listen, speak, speakThen, stopSpeaking, playAudio, micReady,
        /** True from asking for a reading until it ends. */
        busy: () => busy,
        configure(options) { Object.assign(config, options || {}); },
    };
})();

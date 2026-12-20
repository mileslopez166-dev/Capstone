const initNarration = root => {
    const start = root.querySelector('[data-narration-start]');
    const stop = root.querySelector('[data-narration-stop]');
    const status = root.querySelector('[data-narration-status]');
    const synth = window.speechSynthesis;
    if (!synth || !window.SpeechSynthesisUtterance) { start.disabled = true; status.textContent = 'Reading aloud is unavailable on this device.'; return; }
    start.addEventListener('click', () => {
        const voices = synth.getVoices().filter(voice => voice.localService);
        const voice = voices.find(v => /^en/i.test(v.lang)) || voices[0];
        if (!voice) { status.textContent = 'No installed offline voice is available. Ask a teacher to read with you.'; return; }
        synth.cancel();
        const utterance = new SpeechSynthesisUtterance(root.dataset.text);
        utterance.voice = voice;
        utterance.lang = voice.lang;
        utterance.rate = 0.85;
        stop.hidden = false;
        status.textContent = 'Reading the practice passage…';
        utterance.onend = () => { stop.hidden = true; status.textContent = 'Finished reading.'; };
        utterance.onerror = () => { stop.hidden = true; status.textContent = 'Reading stopped. You can try again.'; };
        synth.speak(utterance);
    });
    stop.addEventListener('click', () => { synth.cancel(); stop.hidden = true; status.textContent = 'Reading stopped.'; });
    window.addEventListener('pagehide', () => synth.cancel());
};

const initBreak = root => {
    const key = `pgaals-eye-break-${root.dataset.user}`;
    const limit = Number(root.dataset.minutes) * 60 * 1000;
    let state = { elapsed:0, lastSeen:Date.now() };
    try {
        const saved = JSON.parse(localStorage.getItem(key));
        if (saved && Number.isFinite(saved.elapsed) && Number.isFinite(saved.lastSeen) && Date.now()-saved.lastSeen < 30*60000) {
            state.elapsed = Math.max(0, Math.min(limit, saved.elapsed));
            state.lastSeen = saved.lastSeen;
        }
    } catch {}
    let last = Date.now();
    let activity = last;
    const persist = () => { try { localStorage.setItem(key, JSON.stringify(state)); } catch {} };
    const tick = () => {
        const at = Date.now();
        if (!document.hidden && document.hasFocus() && at - activity < 60000) {
            state.elapsed += Math.max(0, Math.min(10000, at - last));
            state.lastSeen = at;
        }
        last = at;
        root.hidden = state.elapsed < limit;
        persist();
    };
    ['pointerdown','keydown','scroll','touchstart'].forEach(event => document.addEventListener(event, () => { activity = Date.now(); }, {passive:true}));
    root.querySelector('[data-break-done]').addEventListener('click', () => { state.elapsed = 0; state.lastSeen = Date.now(); root.hidden = true; persist(); });
    root.querySelector('[data-break-later]').addEventListener('click', () => { state.elapsed = Math.max(0, limit - 5*60000); root.hidden = true; persist(); });
    window.addEventListener('storage', event => { if (event.key === key) { try { const data = JSON.parse(event.newValue); if (Number.isFinite(data?.elapsed)) state.elapsed = data.elapsed; } catch {} } });
    window.addEventListener('pagehide', tick);
    window.setInterval(tick, 5000);
    tick();
};

const initDemo = root => {
    let responses = [], theta = 0, repetitions = 0, interval = 0, easiness = 2.5;
    const probability = (t,b) => 1/(1+Math.exp(-(t-b)));
    const estimate = () => {
        let t = 0;
        for(let step=0;step<40;step++) {
            let gradient = -t/4, information = .25;
            for(const row of responses) { const p=probability(t,row.b); gradient += row.correct-p; information += p*(1-p); }
            const change = Math.max(-1,Math.min(1,gradient/information));
            t = Math.max(-4,Math.min(4,t+change));
            if(Math.abs(change)<.00001) break;
        }
        return t;
    };
    const difficulty = () => [-2,-1,0,1,2].sort((a,b) => Math.abs(a-theta)-Math.abs(b-theta))[0];
    const update = () => {
        root.querySelector('[data-demo-current]').textContent = `Learner θ = ${theta.toFixed(3)} · Next item b = ${difficulty()} · Estimated correct probability = ${(probability(theta,difficulty())*100).toFixed(1)}%`;
        root.querySelector('[data-demo-schedule]').textContent = `Consecutive successful reviews: ${repetitions} · Next review: ${interval} day(s) · Easiness: ${easiness.toFixed(2)}`;
    };
    root.querySelectorAll('[data-demo-answer]').forEach(button => button.addEventListener('click', () => {
        if(responses.length >= 100) return;
        const b=difficulty(), before=theta, correct=Number(button.dataset.demoAnswer), p=probability(theta,b);
        responses.push({b,correct}); theta=estimate();
        const row=document.createElement('tr');
        [correct?'Correct':'Incorrect',b,`${before.toFixed(3)} → ${theta.toFixed(3)}`,`${(p*100).toFixed(1)}%`].forEach(value => { const cell=document.createElement('td'); cell.textContent=value; row.append(cell); });
        root.querySelector('[data-demo-trace]').append(row); update();
    }));
    root.querySelectorAll('[data-demo-review]').forEach(button => button.addEventListener('click', () => {
        const quality=Number(button.dataset.demoReview);
        interval=quality<3?1:(repetitions===0?1:repetitions===1?6:Math.ceil(interval*easiness));
        easiness=Math.max(1.3,easiness+.1-(5-quality)*(.08+(5-quality)*.02));
        repetitions=quality<3?0:repetitions+1; update();
    }));
    root.querySelector('[data-demo-reset]').addEventListener('click', () => { responses=[];theta=0;repetitions=0;interval=0;easiness=2.5;root.querySelector('[data-demo-trace]').replaceChildren();update(); });
    update();
};

document.querySelectorAll('[data-reading-narration]').forEach(initNarration);
document.querySelectorAll('[data-session-reminder]').forEach(initBreak);
document.querySelectorAll('[data-learning-demo]').forEach(initDemo);

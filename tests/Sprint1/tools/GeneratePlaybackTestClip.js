/**
 * Generates a short, visibly labelled playback TEST clip using headless Chrome's
 * built-in encoder (canvas.captureStream + MediaRecorder, H.264/MP4).
 *
 * The clip is NOT course content. Every frame shows "CNM PLAYBACK TEST FIXTURE",
 * the nominal duration and the elapsed media time, so screenshots make it obvious.
 *
 * After encoding, the script reloads the file in a <video> element and verifies:
 *   - the browser-reported duration is finite and within 0.5 s of the target;
 *   - the clip is seekable (seek to 75% lands within 0.5 s).
 * The measured duration is printed as JSON so fixtures can use it as authoritative metadata.
 *
 * Usage: node GeneratePlaybackTestClip.js --out <path.mp4> [--seconds 20] [--port 9281]
 */
const { spawn } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

const args = process.argv.slice(2);
let out = '';
let seconds = 20;
let port = '9281';
for (let i = 0; i < args.length; i++) {
    if (args[i] === '--out') out = args[++i];
    if (args[i] === '--seconds') seconds = parseInt(args[++i], 10);
    if (args[i] === '--port') port = args[++i];
}
if (!out) { console.error('--out is required'); process.exit(2); }

(async () => {
    const profile = path.join(os.tmpdir(), `cnm_clipgen_${Date.now()}`);
    const chrome = spawn('C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe', [
        '--headless=new', `--remote-debugging-port=${port}`, `--user-data-dir=${profile}`,
        '--disable-gpu', '--no-sandbox', '--autoplay-policy=no-user-gesture-required', 'about:blank'
    ]);
    const cleanup = () => { try { chrome.kill(); } catch (e) {} try { fs.rmSync(profile, { recursive: true, force: true }); } catch (e) {} };
    process.on('exit', cleanup);

    for (let i = 0; i < 40; i++) {
        const ok = await new Promise(r => http.get(`http://127.0.0.1:${port}/json/version`, res => r(res.statusCode === 200)).on('error', () => r(false)));
        if (ok) break;
        await new Promise(r => setTimeout(r, 250));
    }
    const target = await new Promise((resolve, reject) => {
        const req = http.request(`http://127.0.0.1:${port}/json/new`, { method: 'PUT' }, res => {
            let d = ''; res.on('data', c => d += c); res.on('end', () => resolve(JSON.parse(d)));
        });
        req.on('error', reject); req.end();
    });
    const ws = new WebSocket(target.webSocketDebuggerUrl);
    let id = 1; const cbs = new Map();
    ws.onmessage = e => { const m = JSON.parse(e.data); if (m.id && cbs.has(m.id)) { const cb = cbs.get(m.id); cbs.delete(m.id); m.error ? cb.reject(m.error) : cb.resolve(m.result); } };
    const send = (method, params = {}) => new Promise((resolve, reject) => { const i = id++; cbs.set(i, { resolve, reject }); ws.send(JSON.stringify({ id: i, method, params })); });
    await new Promise(r => ws.onopen = r);
    const evaluate = async (expression) => {
        const res = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
        if (res.exceptionDetails) throw new Error(JSON.stringify(res.exceptionDetails));
        return res.result.value;
    };

    const encoded = await evaluate(`(async () => {
        const SECONDS = ${seconds};
        const mime = ['video/mp4;codecs=avc1.42E01E', 'video/mp4;codecs=avc1', 'video/mp4'].find(m => MediaRecorder.isTypeSupported(m));
        if (!mime) return { error: 'MediaRecorder MP4 not supported' };
        const c = document.createElement('canvas'); c.width = 640; c.height = 360;
        const g = c.getContext('2d');
        const stream = c.captureStream(30);
        const rec = new MediaRecorder(stream, { mimeType: mime, videoBitsPerSecond: 600000 });
        const chunks = [];
        rec.ondataavailable = e => { if (e.data && e.data.size) chunks.push(e.data); };
        const draw = (t) => {
            g.fillStyle = '#101211'; g.fillRect(0, 0, 640, 360);
            g.fillStyle = '#dfc182'; g.font = 'bold 26px sans-serif'; g.fillText('CNM PLAYBACK TEST FIXTURE', 40, 70);
            g.fillStyle = '#c9cfc9'; g.font = '18px sans-serif';
            g.fillText('Not course content. Nominal length: ' + SECONDS + ' s', 40, 105);
            g.fillStyle = '#ffffff'; g.font = 'bold 72px monospace'; g.fillText('t = ' + t.toFixed(1) + ' s', 40, 220);
            g.fillStyle = '#2c302c'; g.fillRect(40, 280, 560, 14);
            g.fillStyle = '#dfc182'; g.fillRect(40, 280, Math.min(560, 560 * t / SECONDS), 14);
        };
        draw(0);
        rec.start(1000);
        const t0 = performance.now();
        await new Promise(resolve => {
            const iv = setInterval(() => {
                const t = (performance.now() - t0) / 1000;
                draw(Math.min(t, SECONDS));
                if (t >= SECONDS) { clearInterval(iv); resolve(); }
            }, 33);
        });
        const stopped = new Promise(r => rec.onstop = r);
        rec.stop(); await stopped;
        const blob = new Blob(chunks, { type: 'video/mp4' });
        const buf = new Uint8Array(await blob.arrayBuffer());
        let bin = ''; for (let i = 0; i < buf.length; i += 0x8000) bin += String.fromCharCode.apply(null, buf.subarray(i, i + 0x8000));
        return { mime, size: buf.length, b64: btoa(bin) };
    })()`);
    if (encoded.error) { console.error(encoded.error); cleanup(); process.exit(1); }
    fs.mkdirSync(path.dirname(out), { recursive: true });
    fs.writeFileSync(out, Buffer.from(encoded.b64, 'base64'));

    // Verify the written file as the browser sees it
    const b64 = fs.readFileSync(out).toString('base64');
    const verify = await evaluate(`(async () => {
        const bin = atob('${b64}'); const u = new Uint8Array(bin.length); for (let i = 0; i < bin.length; i++) u[i] = bin.charCodeAt(i);
        const url = URL.createObjectURL(new Blob([u], { type: 'video/mp4' }));
        const v = document.createElement('video'); v.muted = true; v.preload = 'auto'; v.src = url; document.body.appendChild(v);
        await new Promise((res, rej) => { v.onloadedmetadata = res; v.onerror = () => rej(new Error('decode error')); });
        const duration = v.duration;
        const target = duration * 0.75;
        v.currentTime = target;
        await new Promise(r => v.onseeked = r);
        return { duration, seekTarget: target, seekLanded: v.currentTime, seekableEnd: v.seekable.length ? v.seekable.end(0) : 0 };
    })()`);
    const ok = isFinite(verify.duration) && Math.abs(verify.duration - seconds) <= 0.5 && Math.abs(verify.seekLanded - verify.seekTarget) <= 0.5;
    console.log(JSON.stringify({ out, mime: encoded.mime, bytes: encoded.size, ...verify, ok }));
    cleanup();
    process.exit(ok ? 0 : 1);
})().catch(e => { console.error(e); process.exit(1); });

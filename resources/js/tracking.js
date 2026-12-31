const watch = document.querySelector('[data-watch]');
if (watch) {
    const feedback = watch.querySelector('[data-sync]');
    const clock = watch.querySelector('[data-clock]');
    const link = watch.querySelector('[data-refresh]');
    const expiry = Number(watch.dataset.until);
    let serverOffset = Number(watch.dataset.now) * 1000 - Date.now();
    let busy = false;
    let expired = false;
    const tick = () => {
        if (!clock || !expiry) return;
        const left = Math.max(0, Math.ceil((expiry * 1000 - Date.now() - serverOffset) / 1000));
        const parts = [Math.floor(left / 3600), Math.floor(left / 60) % 60, left % 60];
        clock.textContent = left ? 'Giữ hàng còn ' + parts.map(n => String(n).padStart(2,'0')).join(':')
            : 'Hết thời gian giữ hàng. Vui lòng không chuyển tiền.';
        if (!left && !expired) {
            expired = true;
            document.querySelectorAll('[data-before-expiry]').forEach(el => {el.hidden = true;});
            check();
        }
    };
    async function check() {
        if (busy || document.hidden) return;
        busy = true;
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 8000);
        try {
            const response = await fetch(watch.dataset.watch, {
                cache: 'no-store', headers: {Accept:'application/json'}, signal:controller.signal
            });
            if ([401,403,404].includes(response.status)) {
                feedback.textContent = 'Hãy mở lại đơn hàng để kiểm tra quyền truy cập.';
                clearInterval(timer);
                link.removeEventListener('click', refresh);
                return;
            }
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (!data.version || !Number.isFinite(data.now)) throw new Error();
            if (data.version !== watch.dataset.version) {
                window.location.replace(link.href);
                return;
            }
            serverOffset = data.now * 1000 - Date.now();
            feedback.textContent = 'Đã kiểm tra lúc ' + new Date().toLocaleTimeString('vi-VN');
        } catch {
            feedback.textContent = 'Mất kết nối. Đang chờ kiểm tra lại.';
        } finally {
            busy = false;
            clearTimeout(timeout);
        }
    }
    function refresh(event) {event.preventDefault(); check();}
    const timer = setInterval(check, 15000);
    link.addEventListener('click', refresh);
    document.addEventListener('visibilitychange', check);
    window.addEventListener('pageshow', event => {if (event.persisted) check();});
    feedback.textContent = 'Tự kiểm tra mỗi 15 giây';
    if (clock) {tick(); setInterval(tick, 1000);}
}

const qr = document.querySelector('[data-qr]');
if (qr) {
    const fallback = () => {
        qr.hidden = true;
        document.querySelector('[data-qr-error]').hidden = false;
    };
    qr.addEventListener('error', fallback);
    if (qr.complete && !qr.naturalWidth) fallback();
}

const demo = document.querySelector('[data-demo-qr]');
if (demo) {
    import('qrcode').then(({default: QR}) =>
        QR.toCanvas(demo, demo.dataset.demoQr, {width: 240, margin: 4})
    ).catch(() => { document.querySelector('[data-qr-error]').hidden=false; });
}
document.querySelectorAll('[data-copy]').forEach(button=>button.addEventListener('click',async()=>{
    const status=document.getElementById('copy-status');
    try {
        await navigator.clipboard.writeText(button.dataset.copy);
        status.textContent='Đã sao chép';
    } catch {status.textContent='Vui lòng chọn và sao chép thủ công.';}
}));

/* Customer-only interactions: use server-owned links and SKU forms for purchases. */
const dialog = document.querySelector('#fashion-dialog');
const cards = [...document.querySelectorAll('[data-fashion-card]')];
const key = 'larashop-wishlist-v1';
let saved = {};
try { const data = JSON.parse(localStorage.getItem(key) || '{}'); if (data && typeof data === 'object' && !Array.isArray(data)) saved = data; } catch {}
const validUrl = value => { try { const url = new URL(value, location.origin); return url.origin === location.origin && ['http:', 'https:'].includes(url.protocol) ? url.href : null; } catch { return null; } };
function refreshFavorites() {
    document.querySelectorAll('[data-fashion-count]').forEach(e => e.textContent = Object.keys(saved).length);
    cards.forEach(card => {
        const button = card.querySelector('[data-fashion-fave]');
        const on = Object.hasOwn(saved, card.dataset.slug);
        button.setAttribute('aria-pressed', String(on));
        button.querySelector('i').className = (on ? 'fa-solid' : 'fa-regular') + ' fa-heart';
        button.setAttribute('aria-label', (on ? 'Xóa ' : 'Thêm ') + card.dataset.name + (on ? ' khỏi yêu thích' : ' vào yêu thích'));
    });
}
function persist() { try { localStorage.setItem(key, JSON.stringify(saved)); } catch {} refreshFavorites(); }
function addRow(item, remove = null) {
    if (!dialog || !item || !validUrl(item.url) || !validUrl(item.photo)) return;
    const row = document.createElement('div'); row.className = 'fashion-preview-row';
    const photo = document.createElement('img'); photo.src = validUrl(item.photo); photo.alt = String(item.name || '');
    const copy = document.createElement('div'); const name = document.createElement('h3'); name.textContent = String(item.name || '');
    const price = document.createElement('p'); price.textContent = String(item.price || '');
    const link = document.createElement('a'); link.href = validUrl(item.url); link.className = 'btn btn-primary'; link.textContent = 'Xem chi tiết và chọn size';
    copy.append(name,price,link);
    if (remove) { const button = document.createElement('button'); button.type = 'button'; button.className = 'remove-fave'; button.textContent = 'Xóa khỏi yêu thích'; button.addEventListener('click',remove); copy.append(button); }
    row.append(photo,copy); dialog.querySelector('[data-fashion-body]').append(row);
}
function favorites() {
    if (!dialog) return;
    dialog.querySelector('h2').textContent = 'Sản phẩm yêu thích';
    const body = dialog.querySelector('[data-fashion-body]'); body.replaceChildren();
    for (const [slug,item] of Object.entries(saved)) addRow(item,() => {delete saved[slug]; persist(); favorites();});
    if (!body.childElementCount) { const p = document.createElement('p'); p.textContent = 'Chưa có sản phẩm yêu thích. Chạm vào biểu tượng trái tim để lưu trên thiết bị này.'; body.append(p); }
    if (!dialog.open) dialog.showModal();
}
for (const card of cards) {
    const data = {name:card.dataset.name,price:card.dataset.price,url:card.dataset.url,photo:card.dataset.photo};
    card.querySelector('[data-fashion-fave]').addEventListener('click',() => {
        const slug = card.dataset.slug;
        if (Object.hasOwn(saved,slug)) delete saved[slug]; else saved[slug] = data;
        persist();
    });
    card.querySelector('[data-fashion-quick]').addEventListener('click',() => {
        if (!dialog) return;
        dialog.querySelector('h2').textContent = 'Xem nhanh';
        dialog.querySelector('[data-fashion-body]').replaceChildren(); addRow(data); dialog.showModal();
    });
}
dialog?.querySelector('[data-fashion-close]')?.addEventListener('click',() => dialog.close());
document.querySelector('[data-fashion-wishlist]')?.addEventListener('click',favorites);
refreshFavorites();

const viewer = document.querySelector('[data-turntable]');
if (viewer) {
    const canvas = viewer.querySelector('canvas');
    const trigger = document.querySelector('[data-spin-open]');
    const main = document.querySelector('#main-image');
    const status = viewer.querySelector('[data-spin-status]');
    const angle = viewer.querySelector('[data-spin-angle]');
    const context = canvas.getContext('2d');
    let atlas = null, loading = false, frame = 0, start = null;
    function draw(step=0) {
        if (!atlas || !context) return;
        frame = (frame + step + 40) % 40;
        const w = atlas.naturalWidth/8, h = atlas.naturalHeight/5;
        canvas.width = w; canvas.height = h;
        context.drawImage(atlas,(frame%8)*w,Math.floor(frame/8)*h,w,h,0,0,w,h);
        angle.value = String(frame * 9) + '°';
    }
    function reset() {viewer.hidden=true; main.hidden=false; trigger.hidden=false; start=null;}
    trigger.addEventListener('click',() => {
        if (loading) return;
        viewer.hidden=false; main.hidden=true; trigger.hidden=true;
        status.textContent='';
        if (atlas) {draw(); return;}
        if (!context) {reset(); trigger.textContent='Ảnh 360° không hỗ trợ trên thiết bị này'; return;}
        loading=true; status.textContent='Đang tải ảnh xoay…';
        const image = new Image();
        image.onload=() => {atlas=image;loading=false;status.textContent='';draw();};
        image.onerror=() => {loading=false;reset();trigger.textContent='Không tải được ảnh 360°, thử lại';};
        image.src = viewer.dataset.src;
    });
    viewer.querySelector('[data-spin-prev]').addEventListener('click',()=>draw(-5));
    viewer.querySelector('[data-spin-next]').addEventListener('click',()=>draw(5));
    viewer.querySelector('[data-spin-reset]').addEventListener('click',reset);
    canvas.addEventListener('keydown',e=>{if (e.key==='ArrowLeft'||e.key==='ArrowRight'){e.preventDefault();draw(e.key==='ArrowLeft'?-1:1);}});
    canvas.addEventListener('pointerdown',e=>{start=e.clientX;canvas.setPointerCapture(e.pointerId);});
    canvas.addEventListener('pointermove',e=>{if (start===null) return; const step=Math.trunc((e.clientX-start)/9);if(step){draw(step);start+=step*9;}});
    for (const type of ['pointerup','pointercancel','lostpointercapture']) canvas.addEventListener(type,()=>{start=null;});
    document.querySelectorAll('[data-gallery]').forEach(b=>b.addEventListener('click',reset));
}

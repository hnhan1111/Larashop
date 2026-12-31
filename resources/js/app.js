import 'bootstrap/dist/css/bootstrap.min.css';
import '@fortawesome/fontawesome-free/css/all.min.css';
import '../css/app.css';
import '../css/shop.css';
import '../css/storefront.css';
import '../css/transactions.css';
import './tracking.js';
import '../css/menswear.css';
import './menswear.js';
import 'bootstrap';

const money = new Intl.NumberFormat('vi-VN', {style: 'currency', currency: 'VND'});
const csrf = document.querySelector('meta[name=csrf-token]').content;

async function jsonRequest(url, options = {}) {
    const response = await fetch(url, {
        ...options,
        headers: {Accept: 'application/json', 'X-CSRF-TOKEN': csrf, ...options.headers},
    });
    const body = await response.json().catch(() => ({}));
    if (response.status === 429) throw new Error('Bạn đã gửi quá nhiều yêu cầu. Vui lòng thử lại sau.');
    if (response.status === 419) throw new Error('Phiên đã hết hạn. Hãy tải lại trang.');
    if (!response.ok) throw new Error(Object.values(body.errors ?? {}).flat()[0] || 'Thao tác chưa thành công. Vui lòng thử lại.');
    return body;
}

const buy = document.querySelector('#buy-form');
if (buy) {
    const variants = JSON.parse(buy.dataset.variants);
    const selectors = [...buy.querySelectorAll('[data-option]')];
    const submit = buy.querySelector('button[type=submit], button:not([type])');
    const message = buy.querySelector('[data-buy-message]');
    const price = document.querySelector('[data-price]');
    const original = document.querySelector('[data-original]');
    const itemCode = buy.querySelector('[data-item-code]');
    const itemCodeValue = itemCode.querySelector('[data-item-code-value]');
    const initialPrice = price.textContent.trim();
    let available = false;
    let submitting = false;

    function update() {
        const hasStock = variants.some(variant => Number(variant.stock) > 0);
        // Each option is enabled only when an in-stock SKU matches all earlier choices.
        // Changing color can reset an incompatible size and never traps the customer.
        selectors.forEach((select, index) => {
            const earlier = selectors.slice(0, index).filter(other => other.value);
            for (const option of select.options) {
                if (!option.value) continue;
                const possible = variants.filter(variant =>
                    variant.options[select.dataset.option] === option.value &&
                    earlier.every(other => variant.options[other.dataset.option] === other.value));
                const inStock = possible.some(variant => Number(variant.stock) > 0);
                option.disabled = !inStock;
                option.textContent = option.value + (inStock ? '' : possible.length ? ' (Hết hàng)' : ' (Không có)');
            }
            if (select.selectedOptions[0]?.disabled) select.value = '';
        });
        const complete = selectors.every(select => select.value);
        const sku = complete && variants.find(variant => selectors.every(select => variant.options[select.dataset.option] === select.value));
        available = Boolean(sku?.stock);
        buy.elements.sku_id.value = available ? sku.id : '';
        const quantity = buy.elements.quantity;
        quantity.disabled = !available;
        quantity.max = Math.min(99, Math.max(1, sku?.stock || 0));
        if (Number(quantity.value) > Number(quantity.max)) quantity.value = quantity.max;
        price.textContent = sku ? money.format(sku.price) : initialPrice;
        original.hidden = !sku || sku.original_price <= sku.price;
        original.textContent = original.hidden ? '' : money.format(sku.original_price);
        itemCode.hidden = !sku;
        itemCodeValue.textContent = sku?.sku ?? '';
        buy.querySelector('[data-stock]').textContent = !hasStock ? 'Sản phẩm đã hết hàng.' : !complete ? 'Chọn phiên bản để xem tình trạng hàng.'
            : !sku ? 'Phiên bản này không có sẵn.' : available ? 'Còn ' + sku.stock + ' sản phẩm' : 'Hết hàng';
        submit.disabled = submitting || !available;
    }

    selectors.forEach(select => select.addEventListener('change', () => {message.textContent = ''; update();}));
    update();
    buy.addEventListener('submit', async event => {
        event.preventDefault();
        if (!available || submitting) return;
        submitting = true;
        submit.disabled = true;
        message.className = 'mt-2 mb-0';
        message.textContent = 'Đang cập nhật giỏ hàng…';
        try {
            const response = await jsonRequest(buy.getAttribute('action'), {method: 'POST', body: new FormData(buy)});
            document.querySelector('[data-cart-count]').textContent = response.count;
            message.classList.add('text-success');
            message.textContent = response.message;
        } catch (error) {
            message.classList.add('text-danger');
            message.textContent = error.message;
        } finally {
            submitting = false;
            update();
        }
    });
}

document.querySelectorAll('[data-gallery]').forEach(button => button.addEventListener('click', () => {
    document.querySelector('#main-image').src = button.dataset.gallery;
    document.querySelectorAll('[data-gallery]').forEach(other => other.setAttribute('aria-pressed', String(other === button)));
}));

document.querySelectorAll('[data-copy]').forEach(button => button.addEventListener('click', async () => {
    try {
        await navigator.clipboard.writeText(button.dataset.copy);
        button.textContent = 'Đã sao chép';
    } catch {
        button.textContent = 'Chọn và sao chép mã';
    }
}));

document.querySelectorAll('[data-confirm]').forEach(form => form.addEventListener('submit', event => {
    if (!window.confirm(form.dataset.confirm)) event.preventDefault();
}));

const variantRows = document.querySelector('#variant-rows');
if (variantRows) {
    document.querySelector('#add-variant').addEventListener('click', () => {
        if (variantRows.children.length >= 60) return;
        const html = document.querySelector('#variant-template').innerHTML.replaceAll('__INDEX__', variantRows.dataset.next);
        variantRows.insertAdjacentHTML('beforeend', html);
        variantRows.dataset.next = Number(variantRows.dataset.next) + 1;
        variantRows.lastElementChild.querySelector('input').focus();
    });
    variantRows.addEventListener('click', event => {
        const row = event.target.closest('[data-remove-variant]')?.closest('[data-variant-row]');
        if (row && variantRows.children.length > 1) row.remove();
    });
}

const chat = document.querySelector('#chat-form');
if (chat) {
    const log = document.querySelector('#chat-log');
    const send = chat.querySelector('button');
    function bubble(text, user = false) {
        const p = document.createElement('p');
        p.className = 'chat-bubble' + (user ? ' user' : '');
        p.textContent = text;
        log.append(p);
        log.scrollTop = log.scrollHeight;
        return p;
    }
    chat.addEventListener('submit', async event => {
        event.preventDefault();
        if (send.disabled || !chat.elements.message.value.trim()) return;
        const body = new FormData(chat);
        bubble(body.get('message'), true);
        chat.reset();
        send.disabled = true;
        const reply = bubble('Đang tìm gợi ý…');
        try {
            const result = await jsonRequest(chat.action, {method: 'POST', body});
            reply.textContent = result.message;
            for (const product of result.products) {
                const link = document.createElement('a');
                link.className = 'chat-card';
                link.href = product.url;
                const image = document.createElement('img');
                image.src = product.image;
                image.alt = '';
                const label = document.createElement('span');
                label.textContent = product.name + ' · ' + money.format(product.price);
                link.append(image, label);
                log.append(link);
            }
        } catch (error) {
            reply.textContent = error.message;
        } finally {
            send.disabled = false;
            log.scrollTop = log.scrollHeight;
            chat.elements.message.focus();
        }
    });
}

const stats = document.querySelector('#stats-form');
if (stats) initializeDashboard();
async function initializeDashboard() {
    const charts = {};
    const progress = document.querySelector('#stats-message');
    const {default: Chart} = await import('chart.js/auto');
    const colors = ['#3264e8','#0d946d','#08a2bf','#d18005','#b958ce','#bc385c','#263d6a'];
    function renderSeries(key, type, labels, values) {
        charts[key]?.destroy();
        const round = type === 'doughnut';
        charts[key] = new Chart(document.querySelector('#chart-' + key), {
            type, data: {labels, datasets: [{label: key==='income'?'Doanh thu (₫)':'Số lượng', data: values,
                backgroundColor: round ? colors : '#376cf066', borderColor: round ? '#fff' : '#3467ef', borderWidth: 2, tension: .25, fill: type==='line'}]},
            options: {maintainAspectRatio: false, plugins: {legend: {display: round, position: 'bottom'}},
                ...(!round && {scales: {y: {beginAtZero: true}, x: {ticks: {maxTicksLimit: 14}}}})},
        });
        const table = document.createElement('table');
        table.className = 'table table-sm';
        for (const [index, label] of labels.entries()) {
            const row = table.insertRow();
            row.insertCell().textContent = label;
            row.insertCell().textContent = key==='income' ? money.format(values[index]) : values[index];
        }
        document.querySelector('#series-' + key).replaceChildren(table);
    }
    async function load() {
        const button = stats.querySelector('button');
        const fields = new FormData(stats);
        if (fields.get('period') !== 'custom') {fields.delete('from'); fields.delete('to');}
        button.disabled = true;
        progress.textContent = 'Đang tải thống kê…';
        try {
            const data = await jsonRequest(stats.action + '?' + new URLSearchParams(fields));
            stats.elements.from.value = data.from;
            stats.elements.to.value = data.to;
            for (const [key, value] of Object.entries(data.kpi)) document.querySelector('[data-kpi=' + key + ']').textContent = key==='revenue' ? money.format(value) : value.toLocaleString('vi-VN');
            renderSeries('income', 'line', data.labels, data.income);
            renderSeries('volume', 'bar', data.labels, data.volume);
            renderSeries('statuses', 'doughnut', Object.keys(data.statuses), Object.values(data.statuses));
            renderSeries('categories', 'doughnut', Object.keys(data.categories), Object.values(data.categories));
            progress.textContent = '';
        } catch (error) {
            progress.textContent = error.message;
        } finally {
            button.disabled = false;
        }
    }
    stats.addEventListener('submit', event => {event.preventDefault(); load();});
    load();
}

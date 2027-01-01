import { statusToast } from './portal-status';

async function image(src) {
    if (!src) return null;
    const img = new Image();
    img.crossOrigin = 'anonymous';
    img.src = src;
    try {
        await img.decode();
        return img;
    } catch {
        return null;
    }
}

function fit(ctx, value, x, y, width, size, color, weight = 700, maxLines = 1) {
    const words = value.trim().split(/\s+/);
    const minimum = Math.round(size * 0.65);
    let lines;
    for (; size >= minimum; size -= 1) {
        ctx.font = weight + ' ' + size + 'px system-ui, sans-serif';
        lines = [''];
        for (const word of words) {
            const next = (lines.at(-1) + ' ' + word).trim();
            if (lines.at(-1) && ctx.measureText(next).width > width) lines.push(word);
            else lines[lines.length - 1] = next;
        }
        if (lines.length <= maxLines && lines.every(line => ctx.measureText(line).width <= width)) break;
    }
    ctx.fillStyle = color;
    lines.slice(0, maxLines).forEach((line, i) => {
        if (i === maxLines - 1 && lines.length > maxLines) line += '…';
        if (ctx.measureText(line).width > width) {
            const chars = Array.from(line);
            while (chars.length && ctx.measureText(chars.join('') + '…').width > width) chars.pop();
            line = chars.join('') + '…';
        }
        ctx.fillText(line, x, y + i * size * 1.1);
    });
}

function draw(canvas, data, images, format, theme) {
    const wide = format === 'wide';
    const flyer = format === 'flyer';
    const light = theme === 'light';
    const navy = '#07162b';
    const ink = light ? navy : '#ffffff';
    const accent = light ? '#0065ba' : '#66d3ff';
    const scale = flyer ? 1700 / 1080 : wide ? 1200 / 1080 : 1;
    canvas.width = Math.round(1080 * scale);
    canvas.height = flyer ? 2200 : wide ? 630 : 1080;
    const h = canvas.height / scale;
    const ctx = canvas.getContext('2d');
    ctx.scale(scale, scale);
    ctx.textBaseline = 'top';
    const rect = (x, y, w, height, color, radius = 0) => {
        ctx.fillStyle = color;
        ctx.beginPath();
        ctx.roundRect(x, y, w, height, radius);
        ctx.fill();
    };
    rect(0, 0, 1080, h, light ? '#f1f7ff' : navy);
    const photoHeight = wide ? 565 : flyer ? 480 : 360;
    if (images.car) {
        const w = photoHeight * images.car.width / images.car.height;
        ctx.drawImage(images.car, 1080 - w, 0, w, photoHeight);
    }
    const shade = ctx.createLinearGradient(0, 0, 1080, 0);
    shade.addColorStop(0, navy);
    shade.addColorStop(wide ? 0.62 : 0.32, wide ? '#07162bde' : '#07162ba3');
    shade.addColorStop(1, '#07162b14');
    rect(0, 0, 1080, photoHeight, shade);
    rect(0, 0, 1080, 12, '#00a4f7');

    const pad = wide ? 48 : 66;
    const logo = images.logo;
    if (logo) {
        rect(pad, pad, 90, 90, 'white', 16);
        const s = Math.min(76 / logo.naturalWidth, 76 / logo.naturalHeight);
        const w = logo.naturalWidth * s, height = logo.naturalHeight * s;
        ctx.drawImage(logo, pad + (90 - w) / 2, pad + (90 - height) / 2, w, height);
    }
    const offset = pad + (logo ? 110 : 0);
    const event = data.kind === 'event';
    const headline = event ? 'HIRING EVENT' : 'NOW HIRING';
    const scan = event ? 'Scan for event details' : 'Scan for job details';
    fit(ctx, (data.test ? 'TEST ONLY  /  ' : '') + headline, offset, pad, 545, 23, '#6cdaff', 800);
    fit(ctx, data.company, offset, pad + 34, (wide ? 790 : 930) - offset, 38, 'white', 750, 2);
    const titleY = wide ? 180 : photoHeight + 50;
    if (wide && light) rect(0, 158, 785, 264, '#f1f7ff', 12);
    fit(ctx, data.title, pad, titleY, wide ? 704 : 949, wide ? 63 : 86, ink, 850, 2);
    const facts = titleY + (wide ? 145 : 210);
    fit(ctx, event ? data.schedule : data.location + '   /   ' + data.type, pad, facts, wide ? 695 : 945, wide ? 27 : 37, ink, 550);
    const detail = event ? data.location : data.pay;
    if (detail) fit(ctx, detail, pad, facts + (wide ? 41 : 64), wide ? 696 : 945, wide ? 30 : 44, accent, 800);

    const qrSize = wide ? 196 : flyer ? 300 : 218;
    const base = h - (wide ? 110 : flyer ? 373 : 270);
    rect(0, base, 1080, h - base, '#0e2c4f');
    rect(0, base, 1080, 5, '#00a4f7');
    const qr = flyer ? images.flyer : images.graphic;
    const top = wide ? 180 : base + (h - base - qrSize) / 2;
    ctx.imageSmoothingEnabled = false;
    ctx.drawImage(qr, 1080 - pad - qrSize, top, qrSize, qrSize);
    ctx.imageSmoothingEnabled = true;
    if (wide) {
        fit(ctx, scan, 830, 387, 210, 21, 'white');
    } else {
        fit(ctx, scan, pad, base + 44, 605, 44, 'white', 800);
        fit(ctx, data.urls[flyer ? 'flyer' : 'graphic'].replace(/^https?:\/\//, ''), pad, base + 114, 580, 25, '#a8defe', 500);
    }
    if (images.brand) ctx.drawImage(images.brand, pad, h - (wide ? 73 : 91), 300, 43);
    else fit(ctx, 'Car Business Jobs', pad, h - 76, 480, 34, 'white');
    if (wide) fit(ctx, 'Automotive careers', 736, h - 65, 300, 26, '#a8defe', 550);
}

async function printFlyer(canvas) {
    const frame = document.createElement('iframe');
    frame.title = 'Hiring flyer';
    frame.style.cssText = 'position:fixed;left:-9999px;top:0;width:816px;height:1056px;border:0';
    document.body.append(frame);
    const doc = frame.contentDocument;
    const style = doc.createElement('style');
    style.textContent = '@page{size:letter portrait;margin:0} body{margin:0} img{display:block;width:8in;margin:.25in auto 0}';
    doc.head.append(style);
    const img = doc.createElement('img');
    img.src = canvas.toDataURL('image/png');
    doc.body.append(img);
    try {
        await img.decode();
        frame.contentWindow.addEventListener('afterprint', () => frame.remove(), {once: true});
        frame.contentWindow.print();
    } catch {
        frame.remove();
        statusToast('Could not open the print dialog. Download the flyer PNG instead.', true);
    }
}

export async function initKit(root) {
    const data = JSON.parse(root.querySelector('[data-kit-data]').textContent);
    const channel = root.querySelector('[name=channel]');
    const link = root.querySelector('[data-kit-link]');
    const post = root.querySelector('[data-kit-post]');
    const event = data.kind === 'event';
    const caption = (event ? ['Join ' + data.company + ' for a hiring event', data.title, data.schedule, data.location]
        : ['Now hiring at ' + data.company, data.title, data.location + ' · ' + data.type, data.pay]).filter(Boolean).join('\n');
    function updateLink() {
        link.value = data.urls[channel.value];
        post.value = caption + (event ? '\n\nView the event → ' : '\n\nView the opening → ') + link.value;
    }
    channel.addEventListener('change', updateLink);
    updateLink();
    root.querySelectorAll('[data-copy-field]').forEach(button => button.addEventListener('click', async () => {
        const field = button.dataset.copyField === 'post' ? post : link;
        try {
            await navigator.clipboard.writeText(field.value);
            statusToast(field === post ? 'Post copied.' : 'Campaign link copied.');
        } catch {
            field.focus();
            field.select();
            statusToast('Text selected. Copy it with your keyboard.', true);
        }
    }));
    const share = root.querySelector('[data-kit-share]');
    if (navigator.share) {
        share.hidden = false;
        share.addEventListener('click', async () => {
            try {
                await navigator.share({title: data.title, text: caption, url: link.value});
            } catch (error) {
                if (error.name !== 'AbortError') statusToast('Use Copy link to share instead.', true);
            }
        });
    }

    if (!navigator.share) share.remove();

    const canvas = root.querySelector('canvas');
    const format = root.querySelector('[name=format]');
    const theme = root.querySelector('[name=theme]');
    const download = root.querySelector('[data-kit-download]');
    const print = root.querySelector('[data-kit-print]');
    const status = root.querySelector('[data-kit-status]');
    const [car, brand, logo, graphic, flyer] = await Promise.all([
        image(data.background), image(data.brand), image(data.logo), image(data.codes.graphic), image(data.codes.flyer),
    ]);
    if (!graphic || !flyer) {
        status.textContent = 'Could not load the QR codes. Reload to try again.';
        return;
    }
    function render() {
        draw(canvas, data, {car, brand, logo, graphic, flyer}, format.value, theme.value);
        status.textContent = format.value === 'flyer' ? 'US Letter · 1700 × 2200 px. Print at actual size.' :
            'Share the PNG with the tracked link in your caption. Print uses the US Letter layout.';
        download.disabled = false;
        print.disabled = false;
    }
    format.addEventListener('change', render);
    theme.addEventListener('change', render);
    render();
    download.addEventListener('click', () => {
        const a = document.createElement('a');
        a.download = (event ? 'event-' : 'hiring-') + format.value + '.png';
        a.href = canvas.toDataURL('image/png');
        a.click();
    });
    print.addEventListener('click', () => {
        format.value = 'flyer';
        format.dispatchEvent(new Event('change', { bubbles: true }));
        printFlyer(canvas);
    });
}

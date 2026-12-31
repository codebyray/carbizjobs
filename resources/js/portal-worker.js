// Keep the fallback in the worker itself. No session pages, API responses,
// documents or failed form submissions are stored or replayed.
const offline = `<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Offline · Car Business Jobs</title>
    <style>
        * { box-sizing: border-box }
        body { margin: 0; min-height: 100dvh; display: grid; place-items: center; background: #071529; color: white; font: 1rem/1.55 system-ui, sans-serif }
        main { width: min(100%, 28rem); padding: 2rem }
        strong { color: #86ccff; font-size: .95rem }
        h1 { margin: 1rem 0 .5rem; font-size: 2rem; letter-spacing: -.04em }
        p { margin: 0 0 1.6rem; color: #c8daef }
        a { display: inline-block; border-radius: .6rem; background: #076cc2; color: white; padding: .75rem 1.1rem; font-weight: 650; text-decoration: none }
        a + a { background: #29415f; margin: .5rem 0 0 .35rem }
    </style>
</head>
<body>
    <main>
        <strong>Car Business Jobs</strong>
        <h1>You’re offline</h1>
        <p>Reconnect to load this page. Your account details are available only while you’re online.</p>
        <a href="">Try again</a>
        <a href="/dashboard">Dashboard</a>
    </main>
</body>
</html>`;

// Let members finish editing before they choose to activate a waiting release.
self.addEventListener('message', event => {
    if (event.data === 'activate-update') event.waitUntil(self.skipWaiting());
});

self.addEventListener('activate', event => event.waitUntil(self.clients.claim()));

// Never display untrusted payload text or follow a URL supplied by a push service.
self.addEventListener('push', event => {
    const test = event.data?.text() === 'test';
    event.waitUntil(self.registration.showNotification('Car Business Jobs', {
        body: test ? 'Test successful. This device can receive notifications.' : 'You have a new update. Open your inbox to view it.',
        icon: '/images/portal-192.png',
        tag: test ? 'portal-test' : 'portal-inbox',
    }));
});

self.addEventListener('notificationclick', event => {
    event.notification.close();
    const target = new URL('/notifications', self.location.origin).href;
    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window' });
        const inbox = windows.find(client => client.url === target);
        if (inbox) {
            await inbox.focus();
            return inbox.navigate(target);
        }
        return self.clients.openWindow(target);
    })());
});

self.addEventListener('fetch', event => {
    const { request } = event;
    if (request.mode !== 'navigate' || request.method !== 'GET' || request.destination !== 'document'
        || new URL(request.url).origin !== self.location.origin) return;

    // Preserve real redirects, authentication challenges and HTTP errors.
    event.respondWith(fetch(request).catch(() => new Response(offline, {
        status: 503,
        headers: {
            'Content-Type': 'text/html; charset=utf-8',
            'Cache-Control': 'no-store',
            'Content-Security-Policy': "default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'",
            'Referrer-Policy': 'no-referrer',
        },
    })));
});

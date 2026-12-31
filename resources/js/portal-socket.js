import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

export function listen({ channel, key, auth, host, port, scheme }, connection, sync) {
    const echo = new Echo({
        broadcaster: 'reverb', Pusher, key, wsHost: host,
        wsPort: Number(port), wssPort: Number(port), forceTLS: scheme === 'https',
        enabledTransports: ['ws', 'wss'], disableStats: true, withoutInterceptors: true,
        authEndpoint: auth, auth: { headers: { Accept: 'application/json' } },
    });

    echo.connector.pusher.connection.bind('state_change', ({ current }) => {
        if (current !== 'connected') connection(false);
    });
    echo.private(channel)
        .listen('.portal.changed', sync)
        .subscribed(() => connection(true))
        .error(() => connection(false));

    return echo;
}

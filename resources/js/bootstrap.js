import axios from 'axios';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.axios = axios;
window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
window.Pusher = Pusher;

window.initGomsnEcho = function (overrideConfig = {}) {
    if (window.Echo) {
        return window.Echo;
    }

    const key = overrideConfig.key || import.meta.env.VITE_REVERB_APP_KEY;
    if (!key) {
        return null;
    }

    const isHttps = window.location.protocol === 'https:';
    const scheme = overrideConfig.scheme || import.meta.env.VITE_REVERB_SCHEME || (isHttps ? 'https' : 'http');
    const forceTLS = scheme === 'https';
    const defaultPort = window.location.port ? Number(window.location.port) : (forceTLS ? 443 : 80);

    window.Echo = new Echo({
        broadcaster: 'reverb',
        key: key,
        wsHost: overrideConfig.host || import.meta.env.VITE_REVERB_HOST || window.location.hostname,
        wsPort: Number(overrideConfig.wsPort || import.meta.env.VITE_REVERB_PORT || defaultPort),
        wssPort: Number(overrideConfig.wssPort || import.meta.env.VITE_REVERB_PORT || defaultPort),
        forceTLS: forceTLS,
        enabledTransports: ['ws', 'wss'],
    });

    return window.Echo;
};

if (import.meta.env.VITE_REVERB_APP_KEY) {
    window.initGomsnEcho();
}

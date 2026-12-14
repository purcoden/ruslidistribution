import '@fontsource/ibm-plex-sans/400.css';
import '@fontsource/ibm-plex-sans/500.css';
import '@fontsource/ibm-plex-sans/600.css';
import '@fontsource/ibm-plex-sans/700.css';
import '@fontsource/ibm-plex-mono/400.css';
import '@fontsource/ibm-plex-mono/500.css';

import Alpine from 'alpinejs';
import pwa from './pwa';
import notificationBell from './notifications';
import registerDialog from './dialog';

window.Alpine = Alpine;
Alpine.data('pwaInstall', pwa);
Alpine.data('notificationBell', notificationBell);
registerDialog(Alpine);
Alpine.start();

if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}

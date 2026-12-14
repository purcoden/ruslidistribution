import '@fontsource/ibm-plex-sans/400.css';
import '@fontsource/ibm-plex-sans/500.css';
import '@fontsource/ibm-plex-sans/600.css';
import '@fontsource/ibm-plex-sans/700.css';
import '@fontsource/ibm-plex-mono/400.css';
import '@fontsource/ibm-plex-mono/500.css';

import Alpine from 'alpinejs';
import kanban from './kanban';
import field from './field';
import quotationForm from './quotation';
import notifications from './notifications';
import pwa from './pwa';
import visitMap from './visit-map';
import emailBuilder from './email-builder';
import jobForm from './job-form';
import registerDialog from './dialog';
import registerMoney from './money';
import registerOffline from './offline-queue';
import messengerWork from './messenger-work';
import messengerForm from './messenger-form';
import ticketArrive from './ticket-arrive';
import officeReturn from './office-return';

window.Alpine = Alpine;
Alpine.data('kanban', kanban);
Alpine.data('field', field);
Alpine.data('quotationForm', quotationForm);
Alpine.data('jobForm', jobForm);
Alpine.data('notifications', notifications);
Alpine.data('pwaInstall', pwa);
Alpine.data('visitMap', visitMap);
Alpine.data('emailBuilder', emailBuilder);
registerDialog(Alpine);
registerMoney(Alpine);
registerOffline(Alpine);
Alpine.data('messengerWork', messengerWork);
Alpine.data('messengerForm', messengerForm);
Alpine.data('ticketArrive', ticketArrive);
Alpine.data('officeReturn', officeReturn);
Alpine.start();

if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}

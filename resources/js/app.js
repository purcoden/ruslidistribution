import Alpine from 'alpinejs';
import pwa from './pwa';
import notificationBell from './notifications';
import registerIosAlert from './ios-alert';
import sheet from './sheet';
import cardList from './card-list';
import productForm from './product-form';
import customerLookup from './customer-lookup';
import scanner from './scanner';
import stockLines from './stock-lines';
import stockCount from './stock-count';
import purchaseOrder from './purchase-order';
import goodsReceipt from './goods-receipt';
import labelPrint from './label-print';
import priceLines from './price-lines';
import orderForm from './order-form';
import pos from './pos';
import pagePictures from './page-pictures';
import orderPicture from './order-picture';

window.Alpine = Alpine;
Alpine.data('pwaInstall', pwa);
Alpine.data('notificationBell', notificationBell);
Alpine.data('sheet', sheet);
Alpine.data('cardList', cardList);
Alpine.data('productForm', productForm);
Alpine.data('customerLookup', customerLookup);
Alpine.data('scanner', scanner);
Alpine.data('stockLines', stockLines);
Alpine.data('stockCount', stockCount);
Alpine.data('purchaseOrder', purchaseOrder);
Alpine.data('goodsReceipt', goodsReceipt);
Alpine.data('labelPrint', labelPrint);
Alpine.data('priceLines', priceLines);
Alpine.data('orderForm', orderForm);
Alpine.data('pos', pos);
Alpine.data('pagePictures', pagePictures);
Alpine.data('orderPicture', orderPicture);
registerIosAlert(Alpine);
Alpine.start();

// The app lives under /admin-panel/. Workers registered for the whole site before the move are removed,
// so public pages are never controlled by the backoffice app.
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', async () => {
        try {
            const old = (await navigator.serviceWorker.getRegistrations()).filter((r) => r.scope === `${window.location.origin}/`);
            await Promise.all(old.map((r) => r.unregister()));
            await navigator.serviceWorker.register('/sw.js', { scope: '/admin-panel/' });
        } catch {
            // No offline support in this browser; the app still works online.
        }
    });
}

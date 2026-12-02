import './bootstrap';
// Build CSP do Alpine: não usa eval/new Function, compatível com "script-src 'self'".
import Alpine from '@alpinejs/csp';
import { autoSubmit, confirmSubmit, contactList, documentPicker, linkPicker, navDrawer, passwordToggle, priceCalculator, quoteSuppliers, resultForm, commitmentItems, sessionWarning, tenderItems, userMenu } from './components.js';

Alpine.data('passwordToggle', passwordToggle);
Alpine.data('confirmSubmit', confirmSubmit);
Alpine.data('navDrawer', navDrawer);
Alpine.data('userMenu', userMenu);
Alpine.data('linkPicker', linkPicker);
Alpine.data('contactList', contactList);
Alpine.data('tenderItems', tenderItems);
Alpine.data('sessionWarning', sessionWarning);
Alpine.data('documentPicker', documentPicker);
Alpine.data('autoSubmit', autoSubmit);
Alpine.data('quoteSuppliers', quoteSuppliers);
Alpine.data('priceCalculator', priceCalculator);
Alpine.data('resultForm', resultForm);
Alpine.data('commitmentItems', commitmentItems);

window.Alpine = Alpine;
Alpine.start();

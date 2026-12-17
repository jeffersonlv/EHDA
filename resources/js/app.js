import './bootstrap';
import { initFormGuards } from './forms.js';
import { pushOptIn } from './push.js';
// Build CSP do Alpine: não usa eval/new Function, compatível com "script-src 'self'".
import Alpine from '@alpinejs/csp';
import { undoToast, autoSubmit, catalogKind, confirmSubmit, contactList, credentialCopy, documentPicker, invoiceForm, linkPicker, navDrawer, overrideSelect, pageHelp, passwordToggle, permissionMatrix, priceCalculator, promptCopy, quoteSuppliers, resultForm, commitmentItems, pickerDirective, quickCreate, sessionWarning, tenderItems, userMenu } from './components.js';

Alpine.data('passwordToggle', passwordToggle);
Alpine.data('confirmSubmit', confirmSubmit);
Alpine.data('navDrawer', navDrawer);
Alpine.data('userMenu', userMenu);
Alpine.data('linkPicker', linkPicker);
Alpine.data('contactList', contactList);
Alpine.data('catalogKind', catalogKind);
Alpine.data('tenderItems', tenderItems);
Alpine.directive('picker', pickerDirective);
Alpine.data('quickCreate', quickCreate);
Alpine.data('sessionWarning', sessionWarning);
Alpine.data('documentPicker', documentPicker);
Alpine.data('autoSubmit', autoSubmit);
Alpine.data('quoteSuppliers', quoteSuppliers);
Alpine.data('priceCalculator', priceCalculator);
Alpine.data('resultForm', resultForm);
Alpine.data('invoiceForm', invoiceForm);
Alpine.data('commitmentItems', commitmentItems);
Alpine.data('permissionMatrix', permissionMatrix);
Alpine.data('overrideSelect', overrideSelect);
Alpine.data('credentialCopy', credentialCopy);
Alpine.data('undoToast', undoToast);
Alpine.data('pageHelp', pageHelp);
Alpine.data('promptCopy', promptCopy);
Alpine.data('pushOptIn', pushOptIn);

window.Alpine = Alpine;
Alpine.start();
initFormGuards();

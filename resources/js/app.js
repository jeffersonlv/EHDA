import './bootstrap';
import { initFormGuards } from './forms.js';
import './push.js';
import './pwa.js';
import { initPublicNoticeItems } from './public-notice-items.js';
import { initPublicNoticeFavorites } from './public-notice-favorites.js';
import { initKanban } from './kanban.js';
// Build CSP do Alpine: não usa eval/new Function, compatível com "script-src 'self'".
import Alpine from '@alpinejs/csp';
import { densityToggle, selectionCounter, sortableTable, collapsible, filterBar, infoTip, postSaleStepper, undoToast, autoSubmit, catalogKind, confirmSubmit, contactList, credentialCopy, documentPicker, invoiceForm, linkPicker, navDrawer, overrideSelect, pageHelp, passwordToggle, permissionMatrix, priceCalculator, promptCopy, quoteSuppliers, resultForm, commitmentItems, cnpjMaskDirective, initDecimalMask, pickerDirective, quickCreate, sessionWarning, tenderItems, themeMode, initTheme, userMenu, widgetBoard } from './components.js';
Alpine.data('widgetBoard', widgetBoard);

Alpine.data('passwordToggle', passwordToggle);
Alpine.data('confirmSubmit', confirmSubmit);
Alpine.data('sortableTable', sortableTable);
Alpine.data('densityToggle', densityToggle);
Alpine.data('selectionCounter', selectionCounter);

try {
    document.documentElement.dataset.density = localStorage.getItem('ehda.density') === 'compact' ? 'compact' : 'comfortable';
} catch {
    document.documentElement.dataset.density = 'comfortable';
}
Alpine.data('navDrawer', navDrawer);
Alpine.data('userMenu', userMenu);
Alpine.data('themeMode', themeMode);
Alpine.data('linkPicker', linkPicker);
Alpine.data('contactList', contactList);
Alpine.data('catalogKind', catalogKind);
Alpine.data('tenderItems', tenderItems);
Alpine.directive('picker', pickerDirective);
Alpine.directive('cnpj-mask', cnpjMaskDirective);
Alpine.data('quickCreate', quickCreate);
Alpine.data('sessionWarning', sessionWarning);
Alpine.data('infoTip', infoTip);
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
Alpine.data('collapsible', collapsible);
Alpine.data('filterBar', filterBar);
Alpine.data('postSaleStepper', postSaleStepper);
Alpine.data('pageHelp', pageHelp);
Alpine.data('promptCopy', promptCopy);

window.Alpine = Alpine;
Alpine.start();
initFormGuards();
initPublicNoticeItems();
initPublicNoticeFavorites();
initKanban();
initDecimalMask();
initTheme();

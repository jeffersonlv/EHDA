import './bootstrap';
// Build CSP do Alpine: não usa eval/new Function, compatível com "script-src 'self'".
import Alpine from '@alpinejs/csp';
import { confirmSubmit, navDrawer, passwordToggle, userMenu } from './components.js';

Alpine.data('passwordToggle', passwordToggle);
Alpine.data('confirmSubmit', confirmSubmit);
Alpine.data('navDrawer', navDrawer);
Alpine.data('userMenu', userMenu);

window.Alpine = Alpine;
Alpine.start();

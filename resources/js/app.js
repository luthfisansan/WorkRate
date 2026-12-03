import './bootstrap';
import * as bootstrap from 'bootstrap';
import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';

window.bootstrap = bootstrap;
window.Alpine = Alpine;
window.Chart = Chart;

window.dispatchEvent(new Event('workrate:ready'));

Alpine.start();

// Agenda: os filtros aplicam-se ao escolher.
import '../core/filtros.js';
import '../core/menu.js';

// Num ecrã estreito a semana não cabe toda: começa no dia de hoje.
const hoje = document.querySelector('.ocupacao [aria-current]');
if (hoje) hoje.closest('[tabindex]').scrollLeft = hoje.closest('th').offsetLeft - 80;

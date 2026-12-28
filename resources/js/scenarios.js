import { localMoney } from './pricing/engine.js';

export const scenarioKey = 'platimetr-v2';

/** @param {number} cents @param {string} taxMode @param {string} currency */
export function paymentTitle(cents, taxMode, currency) {
    return 'Оплата ' + localMoney(cents, taxMode === 'included' ? currency : 'USD');
}

export function readScenarios() {
    try {
        const value = localStorage.getItem(scenarioKey) ?? localStorage.getItem('sravni-oplatu-v2');
        return JSON.parse(value || '{}');
    } catch {
        return {};
    }
}

export const scenarioKey = 'platimetr-v2';

export function readScenarios() {
    try {
        const value = localStorage.getItem(scenarioKey) ?? localStorage.getItem('sravni-oplatu-v2');
        return JSON.parse(value || '{}');
    } catch {
        return {};
    }
}

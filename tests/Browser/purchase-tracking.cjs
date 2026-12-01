const vm = require('node:vm');
const assert = require('node:assert/strict');
let input = '';
process.stdin.setEncoding('utf8');
process.stdin.on('data', chunk => input += chunk);
process.stdin.on('end', () => {
    const {html, value, transaction} = JSON.parse(input);
    const script = [...html.matchAll(/<script\b[^>]*>([\s\S]*?)<\/script>/g)]
        .map(match => match[1]).find(source => source.includes('var purchase ='));
    assert.ok(script, 'Paid order must render a purchase payload');
    const storage = new Map();
    const calls = [];
    const listeners = {};
    const window = {dataLayer: [], gtag: (...args) => calls.push(args),
        addEventListener: (name, fn) => (listeners[name] ??= []).push(fn)};
    const context = vm.createContext({window, localStorage: {
        getItem: key => storage.get(key) ?? null, setItem: (key, val) => storage.set(key, val)
    }});
    vm.runInContext(script, context);
    assert.equal(calls.length, 0, 'No transmission before consent');
    storage.set('tajira_analytics_consent', 'granted');
    listeners['tajira-consent-granted'].forEach(fn => fn());
    const conversions = calls.filter(args => args[1] === 'conversion');
    assert.equal(conversions.length, 1);
    assert.equal(conversions[0][2].transaction_id, transaction);
    assert.equal(conversions[0][2].currency, 'KES');
    assert.equal(conversions[0][2].value, value);
    assert.equal(conversions[0][2].send_to, 'AW-123456/test-label');
    assert.equal(calls.filter(args => args[1] === 'purchase').length, 1);
    listeners['tajira-consent-granted'].forEach(fn => fn());
    vm.runInContext(script, context);
    assert.equal(calls.filter(args => args[1] === 'conversion').length, 1, 'Reload must not duplicate conversion');
    assert.equal(calls.filter(args => args[1] === 'purchase').length, 1, 'Reload must not duplicate purchase');
    process.stdout.write('Consent, value, KES, transaction ID and reload deduplication verified');
});

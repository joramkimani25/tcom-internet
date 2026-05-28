/**
 * Direct API test — bypasses Express server, calls SmartOLT API directly
 * Runs ONE request at a time with a 3-second delay to avoid IP blocking.
 * Run: node test-direct.js
 */
const smartOlt = require('./services/smartOltApi');

const DELAY_MS = 3000; // 3 seconds between requests

function sleep(ms) {
    return new Promise(resolve => setTimeout(resolve, ms));
}

(async () => {
    console.log('===========================================');
    console.log('  Direct SmartOLT API Tests');
    console.log(`  (${DELAY_MS / 1000}s delay between requests)`);
    console.log('===========================================\n');

    let pass = 0, fail = 0;

    async function test(label, fn) {
        try {
            const data = await fn();
            const preview = JSON.stringify(data).substring(0, 300);
            const count = Array.isArray(data?.response) ? ` (${data.response.length} items)` : '';
            console.log(`  ✅ ${label}${count}`);
            console.log(`     ${preview}\n`);
            pass++;
            await sleep(DELAY_MS);
            return data;
        } catch (e) {
            const status = e.response?.status || 'ERR';
            const msg = e.response?.data || e.message;
            console.log(`  ❌ ${label} → ${status}`);
            console.log(`     ${typeof msg === 'object' ? JSON.stringify(msg) : msg}\n`);
            fail++;
            await sleep(DELAY_MS);
            return null;
        }
    }

    // 1. OLTs
    await test('Get OLTs', () => smartOlt.getOLTs());
    await test('OLT Uptime & Temp', () => smartOlt.getOltsUptimeAndTemp());
    await test('OLT PON Ports (ID=2)', () => smartOlt.getOltPonPortsDetails(2));

    // 2. Config
    await test('Speed Profiles', () => smartOlt.getSpeedProfiles());
    await test('Zones', () => smartOlt.getZones());

    // 3. ONU Bulk
    await test('All ONU Statuses', () => smartOlt.getAllOnusStatuses());
    await test('Unconfigured ONUs', () => smartOlt.getUnconfiguredOnus());

    console.log('===========================================');
    console.log(`  Results: ${pass} passed, ${fail} failed`);
    console.log('===========================================');
})();

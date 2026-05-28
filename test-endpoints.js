/**
 * Test all major SmartOLT API endpoints against the live server
 * Run: node test-endpoints.js
 */
const axios = require('axios');

const BASE = 'http://localhost:3000';

async function testEndpoint(method, path, label) {
    try {
        const r = method === 'GET'
            ? await axios.get(BASE + path, { timeout: 15000 })
            : await axios.post(BASE + path, {}, { timeout: 15000 });

        const preview = JSON.stringify(r.data).substring(0, 250);
        const count = Array.isArray(r.data?.response) ? ` (${r.data.response.length} items)` : '';
        console.log(`  ✅ ${label}${count}`);
        console.log(`     ${preview}\n`);
        return true;
    } catch (e) {
        const status = e.response?.status || 'TIMEOUT';
        const msg = e.response?.data?.error || e.message;
        console.log(`  ❌ ${label} → ${status}: ${msg}\n`);
        return false;
    }
}

(async () => {
    console.log('===========================================');
    console.log('  SmartOLT API Endpoint Tests');
    console.log('  Server: ' + BASE);
    console.log('===========================================\n');

    let pass = 0, fail = 0;

    const tests = [
        // System / OLT
        ['GET', '/api/test', 'Test Connection'],
        ['GET', '/api/olts', 'Get OLTs'],
        ['GET', '/api/olts/uptime-temp', 'OLT Uptime & Temperature'],
        ['GET', '/api/olts/2/cards', 'OLT Cards (ID=2)'],
        ['GET', '/api/olts/2/pon-ports', 'OLT PON Ports (ID=2)'],
        ['GET', '/api/olts/2/uplink-ports', 'OLT Uplink Ports (ID=2)'],

        // Config
        ['GET', '/api/onu-types', 'ONU Types'],
        ['GET', '/api/zones', 'Zones'],
        ['GET', '/api/odbs', 'ODBs'],
        ['GET', '/api/speed-profiles', 'Speed Profiles'],
        ['GET', '/api/vlans', 'VLANs'],

        // Bulk ONU
        ['GET', '/api/onus/unconfigured', 'Unconfigured ONUs'],
        ['GET', '/api/onus/statuses', 'All ONU Statuses'],
        ['GET', '/api/onus/signals', 'All ONU Signals'],
        ['GET', '/api/onus/details', 'All ONU Details'],

        // KPI Dashboard
        ['GET', '/api/dashboard/kpi', 'KPI Dashboard (Aggregated)'],
    ];

    for (const [method, path, label] of tests) {
        const ok = await testEndpoint(method, path, label);
        ok ? pass++ : fail++;
    }

    console.log('===========================================');
    console.log(`  Results: ${pass} passed, ${fail} failed out of ${tests.length}`);
    console.log('===========================================');
})();

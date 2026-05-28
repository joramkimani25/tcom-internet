/**
 * Quick test to verify SmartOLT API connectivity
 * Run: node test-connection.js
 */
const smartOlt = require('./services/smartOltApi');

(async () => {
    console.log('🔍 Testing SmartOLT API connection...\n');
    console.log(`   URL: ${process.env.SMARTOLT_BASE_URL || 'https://tonycomm.smartolt.com'}`);
    console.log(`   API Key: ${(process.env.SMARTOLT_API_KEY || '').substring(0, 8)}...`);
    console.log('');

    const result = await smartOlt.testConnection();

    if (result.success) {
        console.log('✅ CONNECTION SUCCESSFUL!\n');
        console.log('Response:', JSON.stringify(result.data, null, 2));
    } else {
        console.log('❌ CONNECTION FAILED\n');
        console.log('Status:', result.status);
        console.log('Message:', result.message);
        console.log('\nTroubleshooting:');
        console.log('  1. Verify API key in .env file');
        console.log('  2. Check if API access is enabled in SmartOLT dashboard');
        console.log('  3. Ensure your IP is whitelisted (Settings → API → IP Whitelist)');
    }
})();

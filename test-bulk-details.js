// Quick test: check bulk details fields
const api = require('./services/smartOltApi');

(async () => {
  try {
    console.log('Fetching bulk details...');
    const r = await api.getAllOnusDetails({ olt_id: 2 });
    console.log('Top keys:', Object.keys(r));
    console.log('Status:', r.status);
    
    // Try different response shapes
    const resp = r.response || r;
    const vals = Object.values(resp);
    console.log('Total entries:', vals.length);
    
    const first = vals[0];
    console.log('Type of entry:', typeof first);
    
    if (typeof first === 'object' && first !== null) {
      console.log('Keys:', Object.keys(first).join(', '));
      console.log('name:', first.name);
      console.log('username:', first.username);
      console.log('sn:', first.sn);
      console.log(JSON.stringify(first, null, 2).substring(0, 800));
    } else {
      console.log('Value:', String(first).substring(0, 500));
    }
  } catch (e) {
    console.error('Error:', e.message);
  }
})();

// Quick test to check the SmartOLT response format for get_all_onus_details
const axios = require('axios');

const BASE_URL = 'https://tonycomm.smartolt.com';
const API_KEY = '94e5a2ebf1c6420fb9fdcd18f1a44619';

const client = axios.create({
  baseURL: `${BASE_URL}/api`,
  headers: {
    'X-Token': API_KEY,
    'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
    'Accept': 'application/json, text/plain, */*',
    'Accept-Language': 'en-US,en;q=0.9',
    'Referer': `${BASE_URL}/`,
    'Origin': BASE_URL,
  },
  timeout: 60000,
});

(async () => {
  try {
    console.log('Fetching get_all_onus_details...');
    const { data } = await client.get('/onu/get_all_onus_details');
    
    console.log('Top keys:', Object.keys(data));
    console.log('status:', data.status);
    console.log('response_code:', data.response_code);
    
    const onus = data.onus;
    console.log('\nonus type:', Array.isArray(onus) ? 'array' : typeof onus);
    
    if (Array.isArray(onus)) {
      console.log('onus count:', onus.length);
      if (onus.length > 0) {
        console.log('\nFirst ONU keys:', Object.keys(onus[0]));
        console.log('\nFirst ONU:');
        console.log(JSON.stringify(onus[0], null, 2).substring(0, 2000));
        if (onus.length > 1) {
          console.log('\n--- ONU #2 username:', onus[1].username);
          console.log('--- ONU #2 unique_external_id:', onus[1].unique_external_id);
        }
      }
    } else if (typeof onus === 'object' && onus !== null) {
      const entries = Object.entries(onus).filter(([k, v]) => typeof v === 'object');
      console.log('onus dict entries:', entries.length);
      if (entries.length > 0) {
        console.log('\nFirst key:', entries[0][0]);
        console.log('First value keys:', Object.keys(entries[0][1]));
        console.log(JSON.stringify(entries[0][1], null, 2).substring(0, 2000));
      }
    }
  } catch (e) {
    console.error('Error:', e.response?.status, e.response?.data || e.message);
  }
})();

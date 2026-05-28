const http = require('http');

function post(path, body) {
  return new Promise((resolve, reject) => {
    const data = JSON.stringify(body);
    const req = http.request({
      hostname: '127.0.0.1', port: 3500, path, method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Content-Length': data.length }
    }, res => {
      let b = '';
      res.on('data', c => b += c);
      res.on('end', () => resolve(JSON.parse(b)));
    });
    req.on('error', reject);
    req.write(data);
    req.end();
  });
}

function get(path, token) {
  return new Promise((resolve, reject) => {
    const req = http.request({
      hostname: '127.0.0.1', port: 3500, path, method: 'GET',
      headers: { 'Authorization': 'Bearer ' + token }
    }, res => {
      let b = '';
      res.on('data', c => b += c);
      res.on('end', () => resolve(JSON.parse(b)));
    });
    req.on('error', reject);
    req.end();
  });
}

(async () => {
  // Login
  const login = await post('/api/auth/login', { phone: '0712848481', password: '123456' });
  console.log('LOGIN:', login.success ? 'OK' : 'FAIL');
  
  if (login.accessToken) {
    // Get dashboard to check weekly/bi-weekly prices
    const dash = await get('/api/customer/dashboard', login.accessToken);
    const svc = dash?.service;
    if (svc) {
      console.log('\nSERVICE:', svc.planName);
      console.log('  Monthly:', svc.price);
      console.log('  Weekly:', svc.weeklyPrice);
      console.log('  Bi-Weekly:', svc.biWeeklyPrice);
    }
    // Also check all services
    if (dash?.services) {
      dash.services.forEach(s => {
        console.log(`\nService #${s.id}: ${s.planName}`);
        console.log(`  Monthly: ${s.price}, Weekly: ${s.weeklyPrice}, Bi-Weekly: ${s.biWeeklyPrice}`);
      });
    }
  }
})();

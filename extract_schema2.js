const fs = require('fs');
const rl = require('readline').createInterface({
  input: fs.createReadStream('c:\\Users\\j\\Desktop\\smartOLT\\tonycomm (6).sql'),
  crlfDelay: Infinity
});
const targets = ['payments','plans','mpesa','mpesa_transactions','services','routers','radcheck','radusergroup','manual_payments'];
let cap = false, buf = '', tname = '';
rl.on('line', line => {
  const m = line.match(/^CREATE TABLE `(\w+)`/);
  if (m) {
    tname = m[1];
    cap = targets.includes(tname);
    buf = cap ? line + '\n' : '';
  } else if (cap) {
    buf += line + '\n';
    if (/^\)/.test(line)) {
      process.stdout.write('=== ' + tname + ' ===\n' + buf + '\n');
      cap = false;
    }
  }
});
rl.on('close', () => process.exit(0));
rl.on('error', () => process.exit(0));

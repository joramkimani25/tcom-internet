const fs = require('fs');
const rl = require('readline').createInterface({
  input: fs.createReadStream('c:\\Users\\j\\Desktop\\smartOLT\\tonycomm (6).sql')
});
const targets = ['customers','services','invoices','invoice_details','payments','plans','mpesa','mpesa_transactions','routers','radcheck','radusergroup'];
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
      console.log('=== ' + tname + ' ===');
      console.log(buf);
      cap = false;
    }
  }
});
rl.on('close', () => process.exit(0));

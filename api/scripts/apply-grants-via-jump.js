#!/usr/bin/env node
/**
 * Local → VPS (root) → DB host (joram) → mysql -u root (no password)
 * Apply loyalty redeem grants for Joram@78.159.111.191
 */
require('dotenv').config({ path: require('path').join(__dirname, '..', '.env') });
const { Client } = require('ssh2');

const VPS = { host: '78.159.111.191', username: 'root', password: process.argv[2] };
const DB_SSH = { host: '100.42.182.120', username: 'joram', password: process.argv[3] || process.env.DB_SSH_PASSWORD || '' };
const VPS_IP = '78.159.111.191';
const DB_USER = process.env.REMOTE_DB_USER || 'Joram';
const RD = process.env.REMOTE_DB_NAME || 'tonycomm';
const RH = process.env.REMOTE_DB_HOST || '100.42.182.120';
const JORAM_DB_PASS = (process.env.REMOTE_DB_PASSWORD || '').replace(/'/g, "'\\''");

const GRANT_SQL = [
  `GRANT UPDATE ON ${RD}.services TO '${DB_USER}'@'${VPS_IP}';`,
  `GRANT INSERT ON ${RD}.service_bill_date_changes TO '${DB_USER}'@'${VPS_IP}';`,
  'FLUSH PRIVILEGES;',
  `SHOW GRANTS FOR '${DB_USER}'@'${VPS_IP}';`,
].join(' ');

function exec(conn, cmd, label) {
  return new Promise((resolve, reject) => {
    conn.exec(cmd, (err, stream) => {
      if (err) return reject(err);
      let out = '';
      let errOut = '';
      stream.on('data', (d) => { out += d.toString(); });
      stream.stderr.on('data', (d) => { errOut += d.toString(); });
      stream.on('close', (code) => {
        if (code !== 0) reject(new Error(`[${label}] ${(errOut || out).trim()}`));
        else resolve(out);
      });
    });
  });
}

function shellQuote(s) {
  return `'${String(s).replace(/'/g, `'\"'\"'`)}'`;
}

async function main() {
  if (!VPS.password) {
    console.error('Usage: node apply-grants-via-jump.js <vps_root_password> [joram_ssh_password]');
    process.exit(1);
  }

  const vps = new Client();
  await new Promise((r, j) => vps.on('ready', r).on('error', j).connect(VPS));
  console.log('Connected to VPS', VPS.host);

  const sqlEsc = GRANT_SQL.replace(/'/g, "'\\''");
  const dbPassEsc = DB_SSH.password.replace(/'/g, "'\\''");

  // Try mysql -u root on DB host (local socket); fallback sudo mysql
  const remoteCmd = [
    `mysql -u root -e '${sqlEsc}'`,
    `sudo mysql -u root -e '${sqlEsc}'`,
    `echo '${dbPassEsc}' | sudo -S mysql -u root -e '${sqlEsc}'`,
  ];

  const sshBase = `sshpass -p ${shellQuote(DB_SSH.password)} ssh -o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null ${DB_SSH.username}@${DB_SSH.host}`;

  let granted = false;
  try {
    await exec(vps, 'which sshpass 2>/dev/null || (yum install -y sshpass 2>/dev/null || apt-get install -y sshpass 2>/dev/null)', 'install-sshpass');
  } catch {
    console.log('Note: sshpass install step skipped or failed — trying anyway');
  }

  for (let i = 0; i < remoteCmd.length; i++) {
    const cmd = `${sshBase} ${shellQuote(remoteCmd[i])} 2>&1`;
    console.log(`\nTrying method ${i + 1}...`);
    try {
      const out = await exec(vps, cmd, `grant-${i + 1}`);
      console.log(out);
      granted = true;
      break;
    } catch (e) {
      console.log(e.message.split('\n')[0]);
    }
  }

  if (!granted) {
    vps.end();
    console.error('\nAll methods failed.');
    process.exit(1);
  }

  console.log('\n=== Verify from VPS as Joram ===\n');
  try {
    const grants = await exec(
      vps,
      `mysql -h ${RH} -u ${DB_USER} -p'${JORAM_DB_PASS}' ${RD} -e "SHOW GRANTS;" 2>&1`,
      'verify-grants'
    );
    console.log(grants);
    await exec(vps, `mysql -h ${RH} -u ${DB_USER} -p'${JORAM_DB_PASS}' ${RD} -e "UPDATE services SET updated_at=updated_at WHERE 1=0;" 2>&1`, 'verify-update');
    console.log('UPDATE services: OK');
    await exec(
      vps,
      `mysql -h ${RH} -u ${DB_USER} -p'${JORAM_DB_PASS}' ${RD} -e "INSERT INTO service_bill_date_changes (service_id,new_bill_date,remarks,created_at,updated_at) SELECT id,CURDATE(),'grant-test',NOW(),NOW() FROM services WHERE 1=0;" 2>&1`,
      'verify-insert'
    );
    console.log('INSERT service_bill_date_changes: OK');
    console.log('\nLoyalty redemption should work now. Deploy updated loyaltyRoutes.js if not already.');
  } catch (e) {
    console.log('Verify warning:', e.message);
  }

  vps.end();
}

main().catch((e) => {
  console.error('Fatal:', e.message);
  process.exit(1);
});

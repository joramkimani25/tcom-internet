#!/usr/bin/env node
/**
 * Grant UPDATE on customers for profile edit (via VPS → joram@DB → sudo mysql root).
 */
require('dotenv').config({ path: require('path').join(__dirname, '..', '.env') });
const { Client } = require('ssh2');

const VPS_PASS = process.argv[2];
const DB_SSH_PASS = process.argv[3] || process.env.DB_SSH_PASSWORD || '';
const VPS_IP = '78.159.111.191';
const DB_USER = process.env.REMOTE_DB_USER || 'Joram';
const RD = process.env.REMOTE_DB_NAME || 'tonycomm';
const RH = process.env.REMOTE_DB_HOST || '100.42.182.120';

const GRANT_SQL = [
  `GRANT UPDATE ON ${RD}.customers TO '${DB_USER}'@'${VPS_IP}';`,
  'FLUSH PRIVILEGES;',
  `SHOW GRANTS FOR '${DB_USER}'@'${VPS_IP}';`,
].join(' ');

function exec(conn, cmd) {
  return new Promise((resolve, reject) => {
    conn.exec(cmd, (err, stream) => {
      if (err) return reject(err);
      let out = '';
      let errOut = '';
      stream.on('data', (d) => { out += d.toString(); });
      stream.stderr.on('data', (d) => { errOut += d.toString(); });
      stream.on('close', (code) => {
        if (code !== 0) reject(new Error((errOut || out).trim()));
        else resolve(out);
      });
    });
  });
}

function shellQuote(s) {
  return `'${String(s).replace(/'/g, `'\"'\"'`)}'`;
}

async function main() {
  if (!VPS_PASS) {
    console.error('Usage: node grant-profile-update.js <vps_root_password> [joram_ssh_password]');
    process.exit(1);
  }

  const vps = new Client();
  await new Promise((r, j) => vps.on('ready', r).on('error', j).connect({
    host: '78.159.111.191', username: 'root', password: VPS_PASS,
  }));

  const sqlEsc = GRANT_SQL.replace(/'/g, "'\\''");
  const dbPassEsc = DB_SSH_PASS.replace(/'/g, "'\\''");
  const ssh = `sshpass -p ${shellQuote(DB_SSH_PASS)} ssh -o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null joram@${RH}`;
  const cmd = `${ssh} ${shellQuote(`echo '${dbPassEsc}' | sudo -S mysql -u root -e '${sqlEsc}'`)} 2>&1`;

  console.log('Granting UPDATE on customers...\n');
  console.log(await exec(vps, cmd));

  const jp = (process.env.REMOTE_DB_PASSWORD || '').replace(/'/g, "'\\''");
  console.log('\nTest UPDATE customers (no rows changed):');
  await exec(vps, `mysql -h ${RH} -u ${DB_USER} -p'${jp}' ${RD} -e "UPDATE customers SET updated_at=updated_at WHERE 1=0;" 2>&1`);
  console.log('OK — profile edit should work now.');

  vps.end();
}

main().catch((e) => {
  console.error('Failed:', e.message);
  process.exit(1);
});

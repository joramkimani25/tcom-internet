#!/usr/bin/env node
/**
 * VPS → DB server: apply loyalty redeem grants for Joram@78.159.111.191
 */
const { Client } = require('ssh2');

const VPS_PASS = process.argv[2];
const DB_SSH_USER = 'joram';
const DB_SSH_PASS = process.argv[3] || process.env.DB_SSH_PASSWORD || '';

const SQL = `
GRANT UPDATE ON tonycomm.services TO 'Joram'@'78.159.111.191';
GRANT INSERT ON tonycomm.service_bill_date_changes TO 'Joram'@'78.159.111.191';
FLUSH PRIVILEGES;
SHOW GRANTS FOR 'Joram'@'78.159.111.191';
`;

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

async function main() {
  if (!VPS_PASS) {
    console.error('Usage: node apply-grants-via-vps.js <vps_root_password> [db_ssh_password]');
    process.exit(1);
  }

  const vps = new Client();
  await new Promise((r, j) => vps.on('ready', r).on('error', j).connect({
    host: '78.159.111.191', username: 'root', password: VPS_PASS,
  }));

  console.log('On VPS — applying grants on 100.42.182.120...\n');
  const sqlB64 = Buffer.from(SQL).toString('base64');
  const cmd = [
    `echo '${DB_SSH_PASS}' | ssh -o StrictHostKeyChecking=no ${DB_SSH_USER}@100.42.182.120`,
    `"echo '${sqlB64}' | base64 -d | sudo -S mysql 2>&1"`,
  ].join(' ');

  try {
    const out = await exec(vps, cmd);
    console.log(out);
    console.log('\nDone. Re-run check-grants-via-vps.js to verify UPDATE/INSERT.');
  } catch (e) {
    console.error('Failed:', e.message);
    console.error('\nApply manually on DB server (as MySQL root):');
    console.error(SQL);
    process.exit(1);
  } finally {
    vps.end();
  }
}

main();

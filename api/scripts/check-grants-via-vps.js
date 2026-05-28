#!/usr/bin/env node
require('dotenv').config({ path: require('path').join(__dirname, '..', '.env') });
const { Client } = require('ssh2');

const VPS = {
  host: '78.159.111.191',
  username: 'root',
  password: process.argv[2] || process.env.VPS_PASS,
};

const RH = process.env.REMOTE_DB_HOST || '100.42.182.120';
const RU = process.env.REMOTE_DB_USER || 'Joram';
const RP = process.env.REMOTE_DB_PASSWORD || '';
const RD = process.env.REMOTE_DB_NAME || 'tonycomm';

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

function mysql(sql) {
  const pass = RP.replace(/'/g, "'\\''");
  return `mysql -h ${RH} -u ${RU} -p'${pass}' ${RD} -e "${sql.replace(/"/g, '\\"')}" 2>&1`;
}

async function tryStep(conn, label, sql) {
  process.stdout.write(`${label}: `);
  try {
    const out = await exec(conn, mysql(sql));
    console.log('OK');
    if (out.trim()) console.log(out.trim());
    return true;
  } catch (e) {
    console.log('FAIL');
    console.log('  ', e.message.split('\n')[0]);
    return false;
  }
}

async function main() {
  if (!VPS.password) {
    console.error('Usage: node check-grants-via-vps.js <vps_root_password>');
    process.exit(1);
  }

  const conn = new Client();
  await new Promise((resolve, reject) => {
    conn.on('ready', resolve).on('error', reject).connect(VPS);
  });

  console.log(`VPS ${VPS.host} → remote MySQL ${RH} as ${RU}\n`);

  const who = await exec(conn, mysql('SELECT CURRENT_USER() AS user, @@hostname AS db_host'));
  console.log(who);

  console.log('\n--- SHOW GRANTS (current session) ---\n');
  try {
    console.log(await exec(conn, mysql('SHOW GRANTS')));
  } catch (e) {
    console.log('Could not SHOW GRANTS:', e.message);
  }

  console.log('\n--- Permission tests (no data changed) ---\n');
  await tryStep(conn, 'SELECT services', 'SELECT id, bill_to FROM services LIMIT 1');
  await tryStep(conn, 'UPDATE services', 'UPDATE services SET updated_at = updated_at WHERE 1 = 0');
  await tryStep(
    conn,
    'INSERT service_bill_date_changes',
    'INSERT INTO service_bill_date_changes (service_id, new_bill_date, remarks, created_at, updated_at) ' +
      "SELECT id, CURDATE(), 'grant-test', NOW(), NOW() FROM services WHERE 1 = 0"
  );

  conn.end();
}

main().catch((e) => {
  console.error('Error:', e.message);
  process.exit(1);
});

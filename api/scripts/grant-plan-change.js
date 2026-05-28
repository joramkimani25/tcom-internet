#!/usr/bin/env node
/**
 * Grant remote DB permissions for plan upgrade/downgrade (applyPlanChange).
 */
const path = require('path');
require('dotenv').config({ path: path.join(path.dirname(__filename), '..', '.env') });
const { Client } = require('ssh2');

const VPS_PASS = process.argv[2];
const DB_SSH_PASS = process.argv[3] || process.env.DB_SSH_PASSWORD || '';
const VPS_IP = '78.159.111.191';
const DB_USER = process.env.REMOTE_DB_USER || 'Joram';
const RD = process.env.REMOTE_DB_NAME || 'tonycomm';
const RH = process.env.REMOTE_DB_HOST || '100.42.182.120';
const JP = (process.env.REMOTE_DB_PASSWORD || '').replace(/'/g, "'\\''");

const GRANTS = [
  `GRANT UPDATE ON ${RD}.services TO '${DB_USER}'@'${VPS_IP}';`,
  `GRANT INSERT ON ${RD}.service_change_logs TO '${DB_USER}'@'${VPS_IP}';`,
  `GRANT INSERT ON ${RD}.balances TO '${DB_USER}'@'${VPS_IP}';`,
  'FLUSH PRIVILEGES;',
  `SHOW GRANTS FOR '${DB_USER}'@'${VPS_IP}';`,
].join(' ');

const TESTS = [
  ['UPDATE services', `UPDATE services SET updated_at=updated_at WHERE 1=0`],
  ['INSERT service_change_logs', `INSERT INTO service_change_logs (service_id,changed_by,field,old_value,new_value,notes,created_at,updated_at) SELECT id,1,'plan_id','0','0','grant-test',NOW(),NOW() FROM services WHERE 1=0`],
  ['INSERT balances', `INSERT INTO balances (balanceable_type,balanceable_id,amount,reason,created_at,updated_at) SELECT 'App\\\\Models\\\\Customer',id,0,'grant-test',NOW(),NOW() FROM customers WHERE 1=0`],
];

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

async function runGrants(vps) {
  const sqlEsc = GRANTS.replace(/'/g, "'\\''");
  const dbPassEsc = DB_SSH_PASS.replace(/'/g, "'\\''");
  const ssh = `sshpass -p ${shellQuote(DB_SSH_PASS)} ssh -o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null joram@${RH}`;
  const cmd = `${ssh} ${shellQuote(`echo '${dbPassEsc}' | sudo -S mysql -u root -e '${sqlEsc}'`)} 2>&1`;
  return exec(vps, cmd);
}

async function testPerm(vps, label, sql) {
  process.stdout.write(`  ${label}: `);
  try {
    await exec(vps, `mysql -h ${RH} -u ${DB_USER} -p'${JP}' ${RD} -e "${sql.replace(/"/g, '\\"')}" 2>&1`);
    console.log('OK');
    return true;
  } catch (e) {
    console.log('FAIL —', e.message.split('\n')[0]);
    return false;
  }
}

async function main() {
  if (!VPS_PASS) {
    console.error('Usage: node grant-plan-change.js <vps_root_password> [joram_ssh_password]');
    process.exit(1);
  }

  const vps = new Client();
  await new Promise((r, j) => vps.on('ready', r).on('error', j).connect({
    host: '78.159.111.191', username: 'root', password: VPS_PASS,
  }));

  console.log('=== Before grants (permission tests) ===\n');
  for (const [label, sql] of TESTS) await testPerm(vps, label, sql);

  console.log('\n=== Applying grants ===\n');
  console.log(await runGrants(vps));

  console.log('\n=== After grants ===\n');
  let allOk = true;
  for (const [label, sql] of TESTS) {
    if (!(await testPerm(vps, label, sql))) allOk = false;
  }

  vps.end();
  console.log(allOk ? '\nPlan upgrade/downgrade DB permissions OK.' : '\nSome permissions still missing.');
  process.exit(allOk ? 0 : 1);
}

main().catch((e) => {
  console.error('Failed:', e.message);
  process.exit(1);
});

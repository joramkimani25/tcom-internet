#!/usr/bin/env node
/**
 * Via VPS: grant loyalty permissions using MySQL user root (empty password).
 * Tries: remote -h DB as root, then SSH to DB host + mysql -u root locally.
 */
require('dotenv').config({ path: require('path').join(__dirname, '..', '.env') });
const { Client } = require('ssh2');

const VPS_PASS = process.argv[2];
const RH = process.env.REMOTE_DB_HOST || '100.42.182.120';
const RD = process.env.REMOTE_DB_NAME || 'tonycomm';
const VPS_IP = '78.159.111.191';
const DB_USER = process.env.REMOTE_DB_USER || 'Joram';

const GRANT_SQL = `
GRANT UPDATE ON ${RD}.services TO '${DB_USER}'@'${VPS_IP}';
GRANT INSERT ON ${RD}.service_bill_date_changes TO '${DB_USER}'@'${VPS_IP}';
FLUSH PRIVILEGES;
SHOW GRANTS FOR '${DB_USER}'@'${VPS_IP}';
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

async function tryGrant(conn, label, cmd) {
  console.log(`\n--- ${label} ---`);
  try {
    const out = await exec(conn, cmd);
    console.log(out);
    return true;
  } catch (e) {
    console.log('Failed:', e.message.split('\n').slice(0, 2).join(' '));
    return false;
  }
}

async function main() {
  if (!VPS_PASS) {
    console.error('Usage: node apply-grants-mysql-root.js <vps_root_password>');
    process.exit(1);
  }

  const sqlB64 = Buffer.from(GRANT_SQL).toString('base64');
  const sqlPipe = `echo ${sqlB64} | base64 -d | mysql`;

  const vps = new Client();
  await new Promise((r, j) => vps.on('ready', r).on('error', j).connect({
    host: '78.159.111.191', username: 'root', password: VPS_PASS,
  }));

  console.log(`VPS jump → MySQL on ${RH} (user root, empty password)`);

  // 1) Remote TCP: root, explicitly no password
  const remoteAttempts = [
    ['mysql --skip-password', `${sqlPipe} -h ${RH} -u root`],
    ['mysql -u root (no -p)', `${sqlPipe} -h ${RH} -u root --password=`],
    ['MYSQL_PWD empty', `MYSQL_PWD= ${sqlPipe} -h ${RH} -u root`],
  ];

  let ok = false;
  for (const [label, cmd] of remoteAttempts) {
    if (await tryGrant(vps, `Remote: ${label}`, `${cmd} 2>&1`)) {
      ok = true;
      break;
    }
  }

  // 2) SSH to DB host, mysql root on localhost (socket)
  if (!ok) {
    const localMysql = `${sqlPipe} -u root 2>&1`;
    const sshAttempts = [
      ['ssh root@DB (no pass)', `ssh -o StrictHostKeyChecking=no -o BatchMode=yes root@${RH} "${localMysql}"`],
      ['ssh root@DB (accept-new)', `ssh -o StrictHostKeyChecking=accept-new root@${RH} "${localMysql}"`],
    ];
    for (const [label, cmd] of sshAttempts) {
      if (await tryGrant(vps, label, cmd)) {
        ok = true;
        break;
      }
    }
  }

  if (ok) {
    console.log('\n=== Verify Joram from VPS ===\n');
    const jp = (process.env.REMOTE_DB_PASSWORD || '').replace(/'/g, "'\\''");
    try {
      console.log(await exec(vps, `mysql -h ${RH} -u ${DB_USER} -p'${jp}' ${RD} -e "SHOW GRANTS;" 2>&1`));
      await exec(vps, `mysql -h ${RH} -u ${DB_USER} -p'${jp}' ${RD} -e "UPDATE services SET updated_at=updated_at WHERE 1=0;" 2>&1`);
      console.log('UPDATE test: OK');
      await exec(vps, `mysql -h ${RH} -u ${DB_USER} -p'${jp}' ${RD} -e "INSERT INTO service_bill_date_changes (service_id,new_bill_date,remarks,created_at,updated_at) SELECT id,CURDATE(),'t',NOW(),NOW() FROM services WHERE 1=0;" 2>&1`);
      console.log('INSERT test: OK');
    } catch (e) {
      console.log('Verify issue:', e.message.split('\n')[0]);
    }
  } else {
    console.log('\nCould not connect as MySQL root. On the DB server itself run:');
    console.log(GRANT_SQL);
    process.exit(1);
  }

  vps.end();
}

main().catch((e) => {
  console.error(e.message);
  process.exit(1);
});

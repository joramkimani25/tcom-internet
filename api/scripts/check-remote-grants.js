#!/usr/bin/env node
/**
 * Check MySQL grants for REMOTE_DB_USER from VPS IP (loyalty redeem needs UPDATE + INSERT).
 */
require('dotenv').config({ path: require('path').join(__dirname, '..', '.env') });
const mysql = require('mysql2/promise');

const VPS_IP = process.argv[2] || '78.159.111.191';
const user = process.env.REMOTE_DB_USER || 'Joram';
const host = process.env.REMOTE_DB_HOST || '100.42.182.120';
const password = process.env.REMOTE_DB_PASSWORD || '';

async function showGrants(conn, grantee) {
  try {
    const [rows] = await conn.query(`SHOW GRANTS FOR ${grantee}`);
    console.log(`\n=== GRANTS FOR ${grantee} ===`);
    for (const row of rows) {
      console.log(Object.values(row)[0]);
    }
    return true;
  } catch (e) {
    console.log(`\n=== ${grantee} — not found or denied: ${e.message} ===`);
    return false;
  }
}

async function main() {
  console.log(`Connecting to ${host} as ${user}...`);
  const conn = await mysql.createConnection({
    host,
    port: Number(process.env.REMOTE_DB_PORT) || 3306,
    user,
    password,
    database: process.env.REMOTE_DB_NAME || 'tonycomm',
  });

  const [[who]] = await conn.query('SELECT CURRENT_USER() AS current_user, USER() AS session_user');
  console.log('CURRENT_USER():', who.current_user);
  console.log('USER():', who.session_user);
  console.log('Checking grantees for loyalty redeem (VPS connects as):', `${user}@${VPS_IP}`);

  await showGrants(conn, `'${user}'@'${VPS_IP}'`);
  await showGrants(conn, `'${user}'@'%'`);

  // Parse grants for required privileges
  const required = [
    { table: 'services', priv: 'UPDATE' },
    { table: 'service_bill_date_changes', priv: 'INSERT' },
  ];

  let grantRows = [];
  try {
    const [rows] = await conn.query(`SHOW GRANTS FOR '${user}'@'${VPS_IP}'`);
    grantRows = rows.map((r) => Object.values(r)[0]);
  } catch {
    try {
      const [rows] = await conn.query(`SHOW GRANTS FOR '${user}'@'%'`);
      grantRows = rows.map((r) => Object.values(r)[0]);
    } catch (e) {
      console.error('\nCould not load any grants for', user);
    }
  }

  const grantText = grantRows.join('\n').toUpperCase();
  console.log('\n=== LOYALTY REDEEM PERMISSION CHECK ===');
  for (const { table, priv } of required) {
    const hasAll = grantText.includes('ALL PRIVILEGES') || grantText.includes(`ALL PRIVILEGES ON \`TONYCOMM\`.*`);
    const hasTable =
      grantText.includes(`${priv} ON \`TONYCOMM\`.\`${table.toUpperCase()}\``) ||
      grantText.includes(`${priv} ON TONYCOMM.${table.toUpperCase()}`);
    const ok = hasAll || hasTable;
    console.log(`${ok ? '✓' : '✗'} ${priv} on tonycomm.${table}`);
  }

  await conn.end();
}

main().catch((e) => {
  console.error('Connection failed:', e.message);
  process.exit(1);
});

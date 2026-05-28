const express = require('express');
const cors = require('cors');
const smartOlt = require('./services/smartOltApi');
require('dotenv').config();

const app = express();
app.use(cors());
app.use(express.json());

// ============================================================
//  IN-MEMORY CACHE — prevents SmartOLT API rate-limit errors
// ============================================================
const _cache = new Map();   // key → { data, expiry }

/**
 * Returns cached data if fresh, otherwise calls `fetchFn`, caches result.
 * @param {string}   key       Unique cache key
 * @param {Function} fetchFn   Async function that returns the data
 * @param {number}   ttlSec    Time-to-live in seconds (default 120)
 */
async function cached(key, fetchFn, ttlSec = 120) {
  const now = Date.now();
  const entry = _cache.get(key);
  if (entry && entry.expiry > now) return entry.data;
  const data = await fetchFn();
  _cache.set(key, { data, expiry: now + ttlSec * 1000 });
  return data;
}

// Manual cache-clear endpoint
app.post('/api/cache/clear', (req, res) => {
  const size = _cache.size;
  _cache.clear();
  res.json({ cleared: size, message: `Cleared ${size} cached entries` });
});
app.get('/api/cache/stats', (req, res) => {
  const now = Date.now();
  const entries = [];
  for (const [key, { expiry }] of _cache) {
    entries.push({ key, fresh: expiry > now, ttlRemaining: Math.max(0, Math.round((expiry - now) / 1000)) });
  }
  res.json({ totalEntries: _cache.size, entries });
});

// Cache TTLs (seconds)
const TTL = {
  BULK: 300,      // 5 min — bulk ONU lists (statuses, details, signals)
  KPI: 300,       // 5 min — dashboard KPI
  OLT: 600,       // 10 min — OLT info, pon ports (rarely changes)
  DETAIL: 120,    // 2 min — individual ONU details
  SIGNAL: 60,     // 1 min — individual ONU signal
  FULL_STATUS: 90 // 1.5 min — individual ONU full status
};

// helper — wraps async route handlers
const wrap = (fn) => (req, res) =>
    fn(req, res).catch(err => {
        const status = err.response?.status || 500;
        const message = err.response?.data || { error: err.message };
        res.status(status).json(message);
    });

// ============================================================
//  HEALTH / TEST
// ============================================================
app.get('/api/test', wrap(async (req, res) => {
    const result = await smartOlt.testConnection();
    res.json(result);
}));

// ============================================================
//  OLT / SYSTEM  (GET)
// ============================================================
app.get('/api/olts', wrap(async (req, res) => {
    res.json(await cached('olts', () => smartOlt.getOLTs(), TTL.OLT));
}));

app.get('/api/olts/uptime-temp', wrap(async (req, res) => {
    res.json(await cached('olts-uptime', () => smartOlt.getOltsUptimeAndTemp(), TTL.OLT));
}));

app.get('/api/olts/:oltId/cards', wrap(async (req, res) => {
    res.json(await cached(`olt-cards-${req.params.oltId}`, () => smartOlt.getOltCardsDetails(req.params.oltId), TTL.OLT));
}));

app.get('/api/olts/:oltId/pon-ports', wrap(async (req, res) => {
    res.json(await cached(`olt-pons-${req.params.oltId}`, () => smartOlt.getOltPonPortsDetails(req.params.oltId), TTL.OLT));
}));

app.get('/api/olts/:oltId/outage-pons', wrap(async (req, res) => {
    res.json(await cached(`olt-outage-${req.params.oltId}`, () => smartOlt.getOltOutagePonsDetails(req.params.oltId), TTL.OLT));
}));

app.get('/api/olts/:oltId/uplink-ports', wrap(async (req, res) => {
    res.json(await cached(`olt-uplink-${req.params.oltId}`, () => smartOlt.getOltUplinkPortsDetails(req.params.oltId), TTL.OLT));
}));

// ============================================================
//  ONU TYPES / ZONES / ODBs / SPEED PROFILES / VLANs
// ============================================================
app.get('/api/onu-types', wrap(async (req, res) => {
    res.json(await cached('onu-types', () => smartOlt.getOnuTypes(), TTL.OLT));
}));

app.get('/api/onu-types/pon/:ponType', wrap(async (req, res) => {
    res.json(await cached(`onu-types-${req.params.ponType}`, () => smartOlt.getOnuTypesByPonType(req.params.ponType), TTL.OLT));
}));

app.get('/api/onu-types/:id/image', wrap(async (req, res) => {
    res.json(await smartOlt.getOnuTypeImage(req.params.id));
}));

app.post('/api/onu-types', wrap(async (req, res) => {
    res.json(await smartOlt.addOnuType(req.body));
}));

app.get('/api/zones', wrap(async (req, res) => {
    res.json(await cached('zones', () => smartOlt.getZones(), TTL.OLT));
}));

app.post('/api/zones', wrap(async (req, res) => {
    _cache.delete('zones');
    res.json(await smartOlt.addZone(req.body));
}));

app.get('/api/odbs', wrap(async (req, res) => {
    res.json(await cached('odbs', () => smartOlt.getODBs(), TTL.OLT));
}));

app.post('/api/odbs', wrap(async (req, res) => {
    _cache.delete('odbs');
    res.json(await smartOlt.addODB(req.body));
}));

app.get('/api/speed-profiles', wrap(async (req, res) => {
    res.json(await cached('speed-profiles', () => smartOlt.getSpeedProfiles(), TTL.OLT));
}));

app.get('/api/vlans', wrap(async (req, res) => {
    res.json(await cached('vlans', () => smartOlt.getVlans(), TTL.OLT));
}));

app.post('/api/vlans', wrap(async (req, res) => {
    _cache.delete('vlans');
    res.json(await smartOlt.addVlan(req.body));
}));

app.get('/api/billing', wrap(async (req, res) => {
    res.json(await cached('billing', () => smartOlt.getBillingDetails(), TTL.OLT));
}));

// ============================================================
//  UNCONFIGURED ONUs
// ============================================================
app.get('/api/onus/unconfigured', wrap(async (req, res) => {
    res.json(await cached('onus-unconfig', () => smartOlt.getUnconfiguredOnus(), TTL.BULK));
}));

app.get('/api/onus/unconfigured/:oltId', wrap(async (req, res) => {
    res.json(await cached(`onus-unconfig-${req.params.oltId}`, () => smartOlt.getUnconfiguredOnusByOlt(req.params.oltId), TTL.BULK));
}));

// ============================================================
//  BULK ONU QUERIES  (supports ?olt_id=&board=&port=&zone=)
// ============================================================
app.get('/api/onus/statuses', wrap(async (req, res) => {
    const qk = JSON.stringify(req.query);
    res.json(await cached(`onus-statuses-${qk}`, () => smartOlt.getAllOnusStatuses(req.query), TTL.BULK));
}));

app.get('/api/onus/admin-statuses', wrap(async (req, res) => {
    const qk = JSON.stringify(req.query);
    res.json(await cached(`onus-admin-${qk}`, () => smartOlt.getAllOnusAdminStatuses(req.query), TTL.BULK));
}));

app.get('/api/onus/catv-statuses', wrap(async (req, res) => {
    res.json(await cached('onus-catv', () => smartOlt.getAllOnusCatvStatuses(), TTL.BULK));
}));

app.get('/api/onus/signals', wrap(async (req, res) => {
    const qk = JSON.stringify(req.query);
    res.json(await cached(`onus-signals-${qk}`, () => smartOlt.getAllOnusSignals(req.query), TTL.BULK));
}));

app.get('/api/onus/details', wrap(async (req, res) => {
    const qk = JSON.stringify(req.query);
    res.json(await cached(`onus-details-${qk}`, () => smartOlt.getAllOnusDetails(req.query), TTL.BULK));
}));

app.get('/api/onus/gps', wrap(async (req, res) => {
    res.json(await cached('onus-gps', () => smartOlt.getAllOnusGpsCoordinates(), TTL.BULK));
}));

// ============================================================
//  INDIVIDUAL ONU QUERIES  (by external ID)
// ============================================================
app.get('/api/onus/:id/status', wrap(async (req, res) => {
    res.json(await cached(`onu-status-${req.params.id}`, () => smartOlt.getOnuStatus(req.params.id), TTL.DETAIL));
}));

app.get('/api/onus/:id/admin-status', wrap(async (req, res) => {
    res.json(await cached(`onu-admin-${req.params.id}`, () => smartOlt.getOnuAdminStatus(req.params.id), TTL.DETAIL));
}));

app.get('/api/onus/:id/catv-status', wrap(async (req, res) => {
    res.json(await cached(`onu-catv-${req.params.id}`, () => smartOlt.getOnuCatvStatus(req.params.id), TTL.DETAIL));
}));

app.get('/api/onus/:id/signal', wrap(async (req, res) => {
    res.json(await cached(`onu-signal-${req.params.id}`, () => smartOlt.getOnuSignal(req.params.id), TTL.SIGNAL));
}));

app.get('/api/onus/:id/details', wrap(async (req, res) => {
    res.json(await cached(`onu-detail-${req.params.id}`, () => smartOlt.getOnuDetails(req.params.id), TTL.DETAIL));
}));

app.get('/api/onus/by-sn/:sn', wrap(async (req, res) => {
    res.json(await cached(`onu-sn-${req.params.sn}`, () => smartOlt.getOnuDetailsBySn(req.params.sn), TTL.DETAIL));
}));

app.get('/api/onus/:id/custom-fields', wrap(async (req, res) => {
    res.json(await cached(`onu-cf-${req.params.id}`, () => smartOlt.getOnuCustomizedFields(req.params.id), TTL.DETAIL));
}));

app.get('/api/onus/:id/running-config', wrap(async (req, res) => {
    res.json(await smartOlt.getOnuRunningConfig(req.params.id));
}));

app.get('/api/onus/:id/ethernet-ports', wrap(async (req, res) => {
    res.json(await cached(`onu-eth-${req.params.id}`, () => smartOlt.getOnuEthernetPorts(req.params.id), TTL.DETAIL));
}));

app.get('/api/onus/:id/full-status', wrap(async (req, res) => {
    res.json(await cached(`onu-fs-${req.params.id}`, () => smartOlt.getOnuFullStatusInfo(req.params.id), TTL.FULL_STATUS));
}));

app.get('/api/onus/:id/logs', wrap(async (req, res) => {
    res.json(await cached(`onu-logs-${req.params.id}`, () => smartOlt.getOnuLogs(req.params.id), TTL.DETAIL));
}));

// ============================================================
//  ONU AUTHORIZE / ACTIONS  (POST) — invalidate cache on write
// ============================================================
// Helper: clear ONU-specific cache entries after a write action
function invalidateOnu(id) {
  for (const key of _cache.keys()) {
    if (key.includes(id) || key.startsWith('onus-')) _cache.delete(key);
  }
}

app.post('/api/onus/authorize', wrap(async (req, res) => {
    const result = await smartOlt.authorizeOnu(req.body);
    // Clear bulk caches after authorize
    for (const key of _cache.keys()) { if (key.startsWith('onus-')) _cache.delete(key); }
    res.json(result);
}));

app.post('/api/onus/:id/reboot', wrap(async (req, res) => {
    const result = await smartOlt.rebootOnu(req.params.id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/disable', wrap(async (req, res) => {
    const result = await smartOlt.disableOnu(req.params.id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/enable', wrap(async (req, res) => {
    const result = await smartOlt.enableOnu(req.params.id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/delete', wrap(async (req, res) => {
    const result = await smartOlt.deleteOnu(req.params.id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/reprovision', wrap(async (req, res) => {
    const result = await smartOlt.reprovisionOnu(req.params.id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/factory-reset', wrap(async (req, res) => {
    const result = await smartOlt.factoryResetOnu(req.params.id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/restore-config', wrap(async (req, res) => {
    const result = await smartOlt.restoreConfigOnu(req.params.id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/backup-config', wrap(async (req, res) => {
    const result = await smartOlt.backupConfigOnu(req.params.id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

// ============================================================
//  ONU CONFIG UPDATES  (POST)
// ============================================================
app.post('/api/onus/:id/update-sn', wrap(async (req, res) => {
    const result = await smartOlt.updateOnuSn(req.params.id, req.body.sn);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/update-type', wrap(async (req, res) => {
    const result = await smartOlt.updateOnuType(req.params.id, req.body.onu_type);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/update-speed-profiles', wrap(async (req, res) => {
    const result = await smartOlt.updateOnuSpeedProfiles(req.params.id, req.body);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/update-zone', wrap(async (req, res) => {
    const result = await smartOlt.updateOnuZone(req.params.id, req.body.zone);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/update-odb', wrap(async (req, res) => {
    const result = await smartOlt.updateOnuOdb(req.params.id, req.body.odb_id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/update-name', wrap(async (req, res) => {
    const result = await smartOlt.updateOnuName(req.params.id, req.body.name);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/update-comment', wrap(async (req, res) => {
    const result = await smartOlt.updateOnuComment(req.params.id, req.body.comment);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/update-gps', wrap(async (req, res) => {
    const result = await smartOlt.updateOnuGps(req.params.id, req.body.gps_coordinates);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/update-external-id', wrap(async (req, res) => {
    const result = await smartOlt.updateOnuExternalId(req.params.id, req.body.new_external_id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/update-vlan', wrap(async (req, res) => {
    const result = await smartOlt.updateOnuVlan(req.params.id, req.body.vlan);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/update-custom-fields', wrap(async (req, res) => {
    const result = await smartOlt.updateOnuCustomizedFields(req.params.id, req.body);
    invalidateOnu(req.params.id);
    res.json(result);
}));

// ============================================================
//  ONU WAN / MGMT / TR-069 / WiFi / VoIP  (POST)
// ============================================================
app.post('/api/onus/:id/wan-pppoe', wrap(async (req, res) => {
    const result = await smartOlt.setOnuWanPppoe(req.params.id, req.body);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/wan-dhcp', wrap(async (req, res) => {
    const result = await smartOlt.setOnuWanDhcp(req.params.id, req.body);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/wan-static', wrap(async (req, res) => {
    const result = await smartOlt.setOnuWanStatic(req.params.id, req.body);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/mgmt-ip-dhcp', wrap(async (req, res) => {
    const result = await smartOlt.setOnuMgmtIpDhcp(req.params.id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/mgmt-ip-static', wrap(async (req, res) => {
    const result = await smartOlt.setOnuMgmtIpStatic(req.params.id, req.body);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/enable-tr069', wrap(async (req, res) => {
    const result = await smartOlt.enableOnuTr069(req.params.id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/disable-tr069', wrap(async (req, res) => {
    const result = await smartOlt.disableOnuTr069(req.params.id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/wifi', wrap(async (req, res) => {
    const { ssid, password, wifi_port, authentication_mode, dhcp, mode } = req.body;
    if (!ssid || !password) return res.status(400).json({ error: 'ssid and password are required' });
    const result = await smartOlt.setOnuWifi(req.params.id, {
        ssid, password, wifi_port, authentication_mode, dhcp, mode
    });
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/voip-line1', wrap(async (req, res) => {
    const result = await smartOlt.setOnuVoipLine1(req.params.id, req.body);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/voip-line2', wrap(async (req, res) => {
    const result = await smartOlt.setOnuVoipLine2(req.params.id, req.body);
    invalidateOnu(req.params.id);
    res.json(result);
}));

// ============================================================
//  ONU SECURITY  (POST)
// ============================================================
app.post('/api/onus/:id/enable-dhcp-snooping', wrap(async (req, res) => {
    const result = await smartOlt.enableIpDhcpSnooping(req.params.id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/disable-dhcp-snooping', wrap(async (req, res) => {
    const result = await smartOlt.disableIpDhcpSnooping(req.params.id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/enable-source-guard', wrap(async (req, res) => {
    const result = await smartOlt.enableIpSourceGuard(req.params.id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/disable-source-guard', wrap(async (req, res) => {
    const result = await smartOlt.disableIpSourceGuard(req.params.id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/add-mac', wrap(async (req, res) => {
    const result = await smartOlt.addMacAddress(req.params.id, req.body.mac_address);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/remove-mac', wrap(async (req, res) => {
    const result = await smartOlt.removeMacAddress(req.params.id, req.body.mac_address);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/add-ip-host', wrap(async (req, res) => {
    const result = await smartOlt.addIpHost(req.params.id, req.body.ip);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/remove-ip-host', wrap(async (req, res) => {
    const result = await smartOlt.removeIpHost(req.params.id, req.body.ip);
    invalidateOnu(req.params.id);
    res.json(result);
}));

// ============================================================
//  ONU ETHERNET / WIFI PORTS  (POST)
// ============================================================
app.post('/api/onus/:id/ethernet-port-lan', wrap(async (req, res) => {
    const result = await smartOlt.setEthernetPortLan(req.params.id, req.body);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/ethernet-port-wan-pppoe', wrap(async (req, res) => {
    const result = await smartOlt.setEthernetPortWanPppoe(req.params.id, req.body);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/ethernet-port-wan-dhcp', wrap(async (req, res) => {
    const result = await smartOlt.setEthernetPortWanDhcp(req.params.id, req.body);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/ethernet-port-wan-static', wrap(async (req, res) => {
    const result = await smartOlt.setEthernetPortWanStatic(req.params.id, req.body);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/ethernet-port-trunk', wrap(async (req, res) => {
    const result = await smartOlt.setEthernetPortTrunk(req.params.id, req.body);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/enable-ethernet-port', wrap(async (req, res) => {
    const result = await smartOlt.enableEthernetPort(req.params.id, req.body.port_number);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/disable-ethernet-port', wrap(async (req, res) => {
    const result = await smartOlt.disableEthernetPort(req.params.id, req.body.port_number);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/ethernet-port-speed', wrap(async (req, res) => {
    const result = await smartOlt.setEthernetPortSpeed(req.params.id, req.body);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/enable-wifi', wrap(async (req, res) => {
    const result = await smartOlt.enableWifi(req.params.id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/disable-wifi', wrap(async (req, res) => {
    const result = await smartOlt.disableWifi(req.params.id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

// ============================================================
//  ONU IPTV / CATV / MISC  (POST)
// ============================================================
app.post('/api/onus/:id/enable-catv', wrap(async (req, res) => {
    const result = await smartOlt.enableCatv(req.params.id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/disable-catv', wrap(async (req, res) => {
    const result = await smartOlt.disableCatv(req.params.id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/set-iptv', wrap(async (req, res) => {
    const result = await smartOlt.setIptv(req.params.id, req.body);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/unset-iptv', wrap(async (req, res) => {
    const result = await smartOlt.unsetIptv(req.params.id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/set-bandwidth', wrap(async (req, res) => {
    const result = await smartOlt.setCustomOnuBandwidth(req.params.id, req.body);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/unset-bandwidth', wrap(async (req, res) => {
    const result = await smartOlt.unsetCustomOnuBandwidth(req.params.id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/web-admin-password', wrap(async (req, res) => {
    const result = await smartOlt.setOnuWebAdminPassword(req.params.id, req.body.password);
    invalidateOnu(req.params.id);
    res.json(result);
}));

app.post('/api/onus/:id/diagnostic', wrap(async (req, res) => {
    const result = await smartOlt.runOnuDiagnostic(req.params.id);
    invalidateOnu(req.params.id);
    res.json(result);
}));

// ============================================================
//  KPI DASHBOARD — Aggregated view
// ============================================================
app.get('/api/dashboard/kpi', wrap(async (req, res) => {
    const qk = JSON.stringify(req.query);
    const [olts, uptimeTemp, statuses, signals, unconfigured] = await Promise.allSettled([
        cached('olts', () => smartOlt.getOLTs(), TTL.OLT),
        cached('olts-uptime', () => smartOlt.getOltsUptimeAndTemp(), TTL.OLT),
        cached(`onus-statuses-${qk}`, () => smartOlt.getAllOnusStatuses(req.query), TTL.BULK),
        cached(`onus-signals-${qk}`, () => smartOlt.getAllOnusSignals(req.query), TTL.BULK),
        cached('onus-unconfig', () => smartOlt.getUnconfiguredOnus(), TTL.BULK)
    ]);

    const onuList = statuses.status === 'fulfilled' ? (statuses.value.response || []) : [];
    const onlineCount = onuList.filter(o => (o.status || '').toLowerCase() === 'online').length;
    const offlineCount = onuList.filter(o => { const s = (o.status || '').toLowerCase(); return s === 'offline' || s === 'power_off' || s === 'power fail'; }).length;

    res.json({
        timestamp: new Date().toISOString(),
        olts: {
            total: olts.status === 'fulfilled' ? (olts.value.response?.length || 0) : 0,
            data: olts.status === 'fulfilled' ? olts.value.response : null,
            uptime: uptimeTemp.status === 'fulfilled' ? uptimeTemp.value.response : null
        },
        onus: {
            total: onuList.length,
            online: onlineCount,
            offline: offlineCount,
            unconfigured: unconfigured.status === 'fulfilled' ? (unconfigured.value.response?.length || 0) : 0
        },
        signals: signals.status === 'fulfilled' ? signals.value.response : null
    });
}));

// ============================================================
//  START SERVER
// ============================================================
const PORT = process.env.PORT || 3000;
app.listen(PORT, () => {
    console.log(`\n🟢 SmartOLT API Server running at http://localhost:${PORT}`);
    console.log(`   Base: ${process.env.SMARTOLT_BASE_URL}`);
    console.log(`\n📡 Endpoints:`);
    console.log(`   Test connection       GET  /api/test`);
    console.log(`   KPI Dashboard         GET  /api/dashboard/kpi`);
    console.log(`   All OLTs              GET  /api/olts`);
    console.log(`   OLT Uptime & Temp     GET  /api/olts/uptime-temp`);
    console.log(`   OLT Cards             GET  /api/olts/:id/cards`);
    console.log(`   OLT PON Ports         GET  /api/olts/:id/pon-ports`);
    console.log(`   All ONU Statuses      GET  /api/onus/statuses`);
    console.log(`   All ONU Signals       GET  /api/onus/signals`);
    console.log(`   All ONU Details       GET  /api/onus/details`);
    console.log(`   Unconfigured ONUs     GET  /api/onus/unconfigured`);
    console.log(`   ONU by SN             GET  /api/onus/by-sn/:sn`);
    console.log(`   ONU Details           GET  /api/onus/:id/details`);
    console.log(`   ONU Signal            GET  /api/onus/:id/signal`);
    console.log(`   ONU Full Status       GET  /api/onus/:id/full-status`);
    console.log(`   ONU Logs              GET  /api/onus/:id/logs`);
    console.log(`   Reboot ONU            POST /api/onus/:id/reboot`);
    console.log(`   Enable/Disable ONU    POST /api/onus/:id/enable | /disable`);
    console.log(`   ... and 70+ more endpoints\n`);
});

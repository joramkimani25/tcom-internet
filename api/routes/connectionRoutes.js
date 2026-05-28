// ============================================
// TCOM API — Connection Routes
// ============================================
// GET  /service         — Get user's ONU / connection info
// POST /wifi-password   — Change WiFi SSID & password
// POST /pppoe-password  — Change PPPoE password
//
// All ONU lookups use the cached onu_devices table
// (synced from SmartOLT every 10 min). Only the actual
// password-change POST hits SmartOLT (1 API call each).
// ============================================

const express = require('express');
const axios = require('axios');
const router = express.Router();
const { localPool, remotePool } = require('../db');
const { authMiddleware } = require('../auth');

// SmartOLT config
const SMARTOLT_BASE      = process.env.SMARTOLT_BASE_URL       || 'https://tonycomm.smartolt.com';
const SMARTOLT_WRITE_KEY = process.env.SMARTOLT_WRITE_API_KEY  || process.env.SMARTOLT_API_KEY || '';
const SMARTOLT_READ_KEY  = process.env.SMARTOLT_READ_API_KEY   || process.env.SMARTOLT_API_KEY || '';

const BROWSER_HEADERS = {
  'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
  'Accept': 'application/json, text/plain, */*',
  'Accept-Language': 'en-US,en;q=0.9',
  'Referer': `${SMARTOLT_BASE}/`,
  'Origin': SMARTOLT_BASE,
};

// Client for write operations (password changes)
const smartOlt = axios.create({
  baseURL: `${SMARTOLT_BASE}/api`,
  headers: { 'X-Token': SMARTOLT_WRITE_KEY, ...BROWSER_HEADERS },
  timeout: 60000,
});

// Client for read operations (full status queries) — separate rate limit
const smartOltRead = axios.create({
  baseURL: `${SMARTOLT_BASE}/api`,
  headers: { 'X-Token': SMARTOLT_READ_KEY, ...BROWSER_HEADERS },
  timeout: 60000,
});

// Legacy alias used below
const SMARTOLT_KEY = SMARTOLT_WRITE_KEY;

// POST with URL-encoded form data (SmartOLT expects this)
async function postSmartOlt(url, params = {}) {
  const form = new URLSearchParams();
  for (const [k, v] of Object.entries(params)) {
    if (v !== undefined && v !== null) form.append(k, String(v));
  }
  console.log(`[SMARTOLT POST] ${url} params:`, JSON.stringify(params));
  const res = await smartOlt.post(url, form.toString(), {
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
  });
  console.log(`[SMARTOLT POST] ${url} response:`, JSON.stringify(res.data));
  return res.data;
}

/**
 * Helper: find the user's ONU by matching their PPPoE username.
 * 1) Get mikrotik_name from remote services table (using customer_id from JWT)
 * 2) Look up that PPPoE username in our cached onu_devices table
 */
async function findUserOnu(customerId, serviceId = null) {
  // Step 1: get PPPoE username from remote DB
  let svcQuery = `SELECT s.id, s.mikrotik_name, s.mikrotik_password
     FROM services s
     WHERE s.customer_id = ? AND s.mikrotik_name IS NOT NULL`;
  const svcParams = [customerId];
  if (serviceId) {
    svcQuery += ' AND s.id = ?';
    svcParams.push(serviceId);
  }
  svcQuery += ' LIMIT 1';
  const [services] = await remotePool.query(svcQuery, svcParams);

  if (services.length === 0) {
    return { error: 'No service found for your account', pppoeUsername: null };
  }

  const svc = services[0];
  const pppoeUsername = svc.mikrotik_name;

  if (!pppoeUsername) {
    return { error: 'No PPPoE username configured', pppoeUsername: null };
  }

  // Step 2: look up in cached onu_devices
  const [onus] = await localPool.query(
    'SELECT * FROM onu_devices WHERE pppoe_username = ? LIMIT 1',
    [pppoeUsername]
  );

  if (onus.length === 0) {
    // Check if sync has ever run (are there ANY devices in cache?)
    const [countRes] = await localPool.query('SELECT COUNT(*) as cnt FROM onu_devices');
    const syncHasRun = countRes[0].cnt > 0;

    return {
      pppoeUsername,
      pppoePassword: svc.mikrotik_password,
      onu: null,
      syncHasRun,
      message: syncHasRun
        ? 'Your device is not managed via SmartOLT. Use the manual router guide to change WiFi settings.'
        : 'ONU data is still syncing. Please try again in a few minutes.',
    };
  }

  return {
    pppoeUsername,
    pppoePassword: svc.mikrotik_password,
    onu: onus[0],
    syncHasRun: true,
  };
}

// ==================================================
// GET /api/connection/service — Connection info
// ==================================================
router.get('/service', authMiddleware, async (req, res) => {
  try {
    const serviceId = req.query.serviceId || null;
    const result = await findUserOnu(req.user.customerId, serviceId);

    if (result.error) {
      return res.status(404).json({ error: result.error });
    }

    const onu = result.onu;
    res.json({
      pppoeUsername: result.pppoeUsername,
      onuFound: !!onu,
      syncHasRun: result.syncHasRun ?? true,
      message: result.message || null,
      onu: onu ? {
        externalId: onu.onu_external_id,
        name: onu.name,
        serialNumber: onu.serial_number,
        status: onu.status,
        adminStatus: onu.admin_status,
        wifiSsid: onu.wifi_ssid,
        wifiPassword: onu.wifi_password,
        wifiMode: onu.wifi_mode,
        onuType: onu.onu_type,
        oltName: onu.olt_name,
        zone: onu.zone,
        speedProfile: onu.speed_profile,
        lastSynced: onu.last_synced,
      } : null,
    });

  } catch (err) {
    console.error('[CONNECTION/SERVICE ERROR]', err);
    res.status(500).json({ error: 'Internal server error' });
  }
});

// ==================================================
// POST /api/connection/wifi-password — Change WiFi
// ==================================================
router.post('/wifi-password', authMiddleware, async (req, res) => {
  try {
    console.log(`[WIFI-PASSWORD] Request from customer ${req.user.customerId}:`, JSON.stringify(req.body));
    const { ssid, newPassword, serviceId } = req.body;

    if (!newPassword || newPassword.length < 8) {
      return res.status(400).json({ error: 'WiFi password must be at least 8 characters' });
    }
    if (!ssid || ssid.trim().length === 0) {
      return res.status(400).json({ error: 'WiFi name (SSID) is required' });
    }

    // Find ONU
    const result = await findUserOnu(req.user.customerId, serviceId || null);
    if (result.error) return res.status(404).json({ error: result.error });
    if (!result.onu) return res.status(404).json({ error: 'Your ONU has not been synced yet. Please try again in a few minutes.' });

    if (!SMARTOLT_KEY) {
      return res.status(503).json({ error: 'SmartOLT integration not configured' });
    }

    const extId = result.onu.onu_external_id;

    // === ONE SmartOLT API call: set WiFi ===
    const smartResult = await postSmartOlt(`/onu/set_wifi_port_lan/${extId}`, {
      wifi_port: 'wifi_0/1',
      ssid: ssid.trim(),
      password: newPassword,
      authentication_mode: 'WPA2',
      dhcp: 'No control',
    });

    // Update our cache
    await localPool.query(
      'UPDATE onu_devices SET wifi_ssid = ?, wifi_password = ? WHERE onu_external_id = ?',
      [ssid.trim(), newPassword, extId]
    );

    console.log(`[WIFI CHANGE] Customer ${req.user.customerId} ONU ${extId} — SSID: ${ssid.trim()}`);

    res.json({
      success: true,
      message: 'WiFi settings updated successfully. All devices will need to reconnect with the new credentials.',
      ssid: ssid.trim(),
    });

  } catch (err) {
    console.error('[WIFI-PASSWORD ERROR]', err.response?.data || err.message);
    if (err.response?.status === 404) {
      return res.status(404).json({ error: 'ONU not found on SmartOLT. Contact support.' });
    }
    res.status(500).json({ error: 'Failed to update WiFi settings. Please try again later.' });
  }
});

// ==================================================
// POST /api/connection/pppoe-password — Change PPPoE
// ==================================================
router.post('/pppoe-password', authMiddleware, async (req, res) => {
  try {
    const { newPassword, serviceId } = req.body;

    if (!newPassword || newPassword.length < 6) {
      return res.status(400).json({ error: 'Password must be at least 6 characters' });
    }

    // Find ONU
    const result = await findUserOnu(req.user.customerId, serviceId || null);
    if (result.error) return res.status(404).json({ error: result.error });
    if (!result.onu) return res.status(404).json({ error: 'Your ONU has not been synced yet. Please try again in a few minutes.' });

    if (!SMARTOLT_KEY) {
      return res.status(503).json({ error: 'SmartOLT integration not configured' });
    }

    const extId = result.onu.onu_external_id;

    // === ONE SmartOLT API call: set PPPoE WAN ===
    const smartResult = await postSmartOlt(`/onu/set_onu_wan_mode_pppoe/${extId}`, {
      username: result.pppoeUsername,
      password: newPassword,
    });

    // Update our cache
    await localPool.query(
      'UPDATE onu_devices SET pppoe_password = ? WHERE onu_external_id = ?',
      [newPassword, extId]
    );

    // Also update the remote services table (mikrotik_password)
    try {
      await remotePool.query(
        'UPDATE services SET mikrotik_password = ? WHERE customer_id = ? AND mikrotik_name = ?',
        [newPassword, req.user.customerId, result.pppoeUsername]
      );
    } catch (dbErr) {
      console.warn('[PPPOE] Remote DB update failed (non-critical):', dbErr.message);
    }

    console.log(`[PPPOE CHANGE] Customer ${req.user.customerId} ONU ${extId}`);

    res.json({
      success: true,
      message: 'PPPoE password changed successfully. Your router will reconnect automatically within a few minutes.',
    });

  } catch (err) {
    console.error('[PPPOE-PASSWORD ERROR]', err.response?.data || err.message);
    if (err.response?.status === 404) {
      return res.status(404).json({ error: 'ONU not found on SmartOLT. Contact support.' });
    }
    res.status(500).json({ error: 'Failed to change PPPoE password. Please try again later.' });
  }
});

// ==================================================
// GET /api/connection/onu-details — Full ONU details
// Uses READ key. Returns details + signal + full status
// (connected devices, LAN ports, WAN interfaces, optical)
// Same data the frontend OnuDetail.jsx shows, but the
// mobile user can only CHANGE WiFi SSID & password.
// ==================================================
router.get('/onu-details', authMiddleware, async (req, res) => {
  try {
    const serviceId = req.query.serviceId || null;
    const result = await findUserOnu(req.user.customerId, serviceId);
    if (result.error) return res.status(404).json({ error: result.error });
    if (!result.onu) {
      return res.json({
        onuFound: false,
        syncHasRun: result.syncHasRun ?? false,
        pppoeUsername: result.pppoeUsername,
        message: result.message || null,
      });
    }

    const extId = result.onu.onu_external_id;
    const READ_KEY = process.env.SMARTOLT_READ_API_KEY || process.env.SMARTOLT_API_KEY || '';

    if (!READ_KEY) {
      // Return cached DB data only
      return res.json({
        onuFound: true,
        syncHasRun: true,
        pppoeUsername: result.pppoeUsername,
        onu: formatOnuFromDb(result.onu),
        details: null,
        signal: null,
        fullStatus: null,
      });
    }

    // --- Fetch live data from SmartOLT (read-only key) ---
    const delay = ms => new Promise(r => setTimeout(r, ms));

    // 1) ONU details
    let details = null;
    try {
      const detRes = await smartOltRead.get(`/onu/get_onu_details/${extId}`);
      const d = detRes.data;
      details = d?.onu_details || d?.response || d;
    } catch (e) {
      console.warn(`[ONU-DETAILS] Details fetch failed for ${extId}:`, e.message);
    }

    await delay(3000);

    // 2) Signal
    let signal = null;
    try {
      const sigRes = await smartOltRead.get(`/onu/get_onu_signal/${extId}`);
      signal = sigRes.data;
    } catch (e) {
      console.warn(`[ONU-DETAILS] Signal fetch failed for ${extId}:`, e.message);
    }

    await delay(3000);

    // 3) Full status (connected devices, LAN, WAN, optical)
    let fullStatus = null;
    try {
      const fsRes = await smartOltRead.get(`/onu/get_onu_full_status_info/${extId}`);
      fullStatus = fsRes.data;
    } catch (e) {
      console.warn(`[ONU-DETAILS] Full status fetch failed for ${extId}:`, e.message);
    }

    // Parse full_status_json sections (same logic as frontend OnuDetail.jsx)
    let connectedDevices = [];
    let opticalStatus = null;
    let wanInterfaces = [];
    let lanPorts = [];

    if (fullStatus?.full_status_json) {
      try {
        const parsed = typeof fullStatus.full_status_json === 'string'
          ? JSON.parse(fullStatus.full_status_json)
          : fullStatus.full_status_json;

        // Connected devices — "Online MACs on this ONU"
        const macSection = parsed['Online MACs on this ONU'];
        if (macSection) {
          const list = Array.isArray(macSection) ? macSection : Object.values(macSection);
          connectedDevices = list.map(dev => ({
            mac: dev['MAC address'] || dev.mac_address || dev.mac || '—',
            port: dev['Port'] || dev.port || '—',
            vlan: dev['VLAN'] || dev.vlan || '—',
          }));
        }

        // Optical status
        opticalStatus = parsed['Optical status'] || null;

        // WAN Interfaces
        const wan = parsed['ONU WAN Interfaces'];
        if (wan) {
          wanInterfaces = Array.isArray(wan) ? wan : Object.values(wan);
        }

        // LAN Ports
        const lan = parsed['ONU LAN Interfaces status'];
        if (lan) {
          lanPorts = Array.isArray(lan) ? lan : Object.entries(lan).map(([k, v]) => ({ port: k, ...v }));
        }
      } catch { /* ignore parse errors */ }
    }

    res.json({
      onuFound: true,
      syncHasRun: true,
      pppoeUsername: result.pppoeUsername,
      onu: {
        externalId: extId,
        name: details?.name || result.onu.name,
        serialNumber: details?.sn || result.onu.serial_number,
        status: details?.status || result.onu.status,
        adminStatus: details?.administrative_status || result.onu.admin_status,
        onuType: details?.onu_type_name || result.onu.onu_type,
        oltName: details?.olt_name || result.onu.olt_name,
        zone: details?.zone_name || result.onu.zone,
        odb: details?.odb_name || result.onu.odb,
        wanMode: details?.wan_mode || null,
        vlan: details?.vlan || null,
        speedProfile: result.onu.speed_profile,
        speedDown: details?.service_ports?.[0]?.download_speed || null,
        speedUp: details?.service_ports?.[0]?.upload_speed || null,
        ipAddress: details?.ip_address || result.onu.ip_address,
        macAddress: details?.mac_address || result.onu.mac_address,
        authorizedDate: details?.authorization_date || null,
        pppoeUsername: details?.username || result.pppoeUsername,
        // WiFi from details (live) — user can change these
        wifiPorts: details?.wifi_ports || [],
        wifiSsid: result.onu.wifi_ssid,
        wifiPassword: result.onu.wifi_password,
        lastSynced: result.onu.last_synced,
      },
      signal: signal ? {
        quality: signal.onu_signal || null,
        value: signal.onu_signal_value || null,
        rx1490: signal.onu_signal_1490 || null,
        tx1310: signal.onu_signal_1310 || null,
      } : null,
      opticalStatus,
      connectedDevices,
      wanInterfaces: wanInterfaces.map(wan => ({
        name: wan['Name'] || null,
        connectionStatus: wan['IPv4 Connection status'] || null,
        serviceType: wan['Service type'] || null,
        accessType: wan['IPv4 access type'] || null,
        ipv4Address: wan['IPv4 address'] || null,
        gateway: wan['Default gateway'] || null,
        subnet: wan['Subnet mask'] || null,
        vlan: wan['Manage VLAN'] || null,
        mac: wan['MAC address'] || null,
        connectionType: wan['Connection type'] || null,
      })),
      lanPorts: lanPorts.map(lp => ({
        port: lp.port || null,
        type: lp['Type'] || null,
        speed: lp['Speed'] || null,
        duplex: lp['Duplex'] || null,
        linkState: lp['Link state'] || null,
        loopStatus: lp['Ring Status'] || null,
      })),
    });

  } catch (err) {
    console.error('[ONU-DETAILS ERROR]', err.response?.data || err.message);
    res.status(500).json({ error: 'Failed to load device details. Please try again.' });
  }
});

// Helper: format onu_devices DB row for API response
function formatOnuFromDb(onu) {
  return {
    externalId: onu.onu_external_id,
    name: onu.name,
    serialNumber: onu.serial_number,
    status: onu.status,
    adminStatus: onu.admin_status,
    onuType: onu.onu_type,
    oltName: onu.olt_name,
    zone: onu.zone,
    odb: onu.odb,
    speedProfile: onu.speed_profile,
    ipAddress: onu.ip_address,
    macAddress: onu.mac_address,
    wifiSsid: onu.wifi_ssid,
    wifiPassword: onu.wifi_password,
    pppoeUsername: onu.pppoe_username,
    lastSynced: onu.last_synced,
    wifiPorts: [],
  };
}

module.exports = router;

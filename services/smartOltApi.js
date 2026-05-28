const axios = require('axios');
const FormData = require('form-data');
require('dotenv').config();

const BASE_URL = process.env.SMARTOLT_BASE_URL;
const API_KEY = process.env.SMARTOLT_API_KEY;

/**
 * SmartOLT API Client — based on official docs at https://api.smartolt.com/
 * Auth: X-Token header
 * POST bodies use form-data
 * Includes retry logic, throttle, and realistic headers to avoid bot detection.
 */
const apiClient = axios.create({
    baseURL: `${BASE_URL}/api`,
    headers: {
        'X-Token': API_KEY,
        'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
        'Accept': 'application/json, text/plain, */*',
        'Accept-Language': 'en-US,en;q=0.9',
        'Referer': `${BASE_URL}/`,
        'Origin': BASE_URL,
    },
    timeout: 60000
});

// ---- Retry with exponential backoff ----
const MAX_RETRIES = 3;
const RETRY_DELAY_MS = 2000; // base delay between retries

apiClient.interceptors.response.use(
    (response) => response,
    async (error) => {
        const config = error.config;
        if (!config) return Promise.reject(error);

        config.__retryCount = config.__retryCount || 0;

        // Retry on network errors (ETIMEDOUT, ECONNRESET) or 429/5xx
        const status = error.response?.status;
        const isRetryable =
            !error.response ||
            status === 429 ||
            (status >= 500 && status < 600);

        if (isRetryable && config.__retryCount < MAX_RETRIES) {
            config.__retryCount++;
            const delay = RETRY_DELAY_MS * Math.pow(2, config.__retryCount - 1);
            console.log(`  ⏳ Retry ${config.__retryCount}/${MAX_RETRIES} for ${config.url} in ${delay}ms...`);
            await new Promise((resolve) => setTimeout(resolve, delay));
            return apiClient(config);
        }

        return Promise.reject(error);
    }
);

// ---- Request throttle (min gap between requests) ----
const MIN_REQUEST_GAP_MS = 500;
let lastRequestTime = 0;

apiClient.interceptors.request.use(async (config) => {
    const now = Date.now();
    const elapsed = now - lastRequestTime;
    if (elapsed < MIN_REQUEST_GAP_MS) {
        await new Promise((r) => setTimeout(r, MIN_REQUEST_GAP_MS - elapsed));
    }
    lastRequestTime = Date.now();
    return config;
});

// Helper: build form-data for POST requests
function buildFormData(params) {
    const form = new FormData();
    for (const [key, value] of Object.entries(params)) {
        if (value !== undefined && value !== null) {
            form.append(key, String(value));
        }
    }
    return form;
}

// Helper: POST with form-data
async function postForm(url, params = {}) {
    const form = buildFormData(params);
    const res = await apiClient.post(url, form, {
        headers: form.getHeaders()
    });
    return res.data;
}

// ============================================================
//  SYSTEM / OLT  (GET)
// ============================================================

/** GET /api/system/get_olts — list all OLTs */
async function getOLTs() {
    const res = await apiClient.get('/system/get_olts');
    return res.data;
}

/** GET /api/olt/get_olts_uptime_and_env_temperature */
async function getOltsUptimeAndTemp() {
    const res = await apiClient.get('/olt/get_olts_uptime_and_env_temperature');
    return res.data;
}

/** GET /api/system/get_olt_cards_details/:olt_id */
async function getOltCardsDetails(oltId) {
    const res = await apiClient.get(`/system/get_olt_cards_details/${oltId}`);
    return res.data;
}

/** GET /api/system/get_olt_pon_ports_details/:olt_id */
async function getOltPonPortsDetails(oltId) {
    const res = await apiClient.get(`/system/get_olt_pon_ports_details/${oltId}`);
    return res.data;
}

/** GET /api/olt/get_olt_outage_pons_details/:olt_id */
async function getOltOutagePonsDetails(oltId) {
    const res = await apiClient.get(`/olt/get_olt_outage_pons_details/${oltId}`);
    return res.data;
}

/** GET /api/olt/get_olt_uplink_ports_details/:olt_id */
async function getOltUplinkPortsDetails(oltId) {
    const res = await apiClient.get(`/olt/get_olt_uplink_ports_details/${oltId}`);
    return res.data;
}

// ============================================================
//  ONU TYPES / ZONES / ODBs / SPEED PROFILES / VLANS (GET)
// ============================================================

/** GET /api/system/get_onu_types */
async function getOnuTypes() {
    const res = await apiClient.get('/system/get_onu_types');
    return res.data;
}

/** GET /api/system/get_onu_types_by_pon_type/:pon_type (gpon/epon) */
async function getOnuTypesByPonType(ponType) {
    const res = await apiClient.get(`/system/get_onu_types_by_pon_type/${ponType}`);
    return res.data;
}

/** GET /api/system/get_onu_type_image/:onu_type_id */
async function getOnuTypeImage(onuTypeId) {
    const res = await apiClient.get(`/system/get_onu_type_image/${onuTypeId}`);
    return res.data;
}

/** POST /api/system/add_onu_type */
async function addOnuType(params) {
    return postForm('/system/add_onu_type', params);
}

/** GET /api/system/get_zones */
async function getZones() {
    const res = await apiClient.get('/system/get_zones');
    return res.data;
}

/** POST /api/system/add_zone */
async function addZone(params) {
    return postForm('/system/add_zone', params);
}

/** GET /api/system/get_odbs */
async function getODBs() {
    const res = await apiClient.get('/system/get_odbs');
    return res.data;
}

/** POST /api/system/add_odb */
async function addODB(params) {
    return postForm('/system/add_odb', params);
}

/** GET /api/system/get_speed_profiles */
async function getSpeedProfiles() {
    const res = await apiClient.get('/system/get_speed_profiles');
    return res.data;
}

/** GET /api/system/get_vlans */
async function getVlans() {
    const res = await apiClient.get('/system/get_vlans');
    return res.data;
}

/** POST /api/system/add_vlan */
async function addVlan(params) {
    return postForm('/system/add_vlan', params);
}

/** GET /api/system/get_billing_details */
async function getBillingDetails() {
    const res = await apiClient.get('/system/get_billing_details');
    return res.data;
}

// ============================================================
//  UNCONFIGURED ONUs  (GET)
// ============================================================

/** GET /api/onu/unconfigured_onus — all unconfigured ONUs */
async function getUnconfiguredOnus() {
    const res = await apiClient.get('/onu/unconfigured_onus');
    return res.data;
}

/** GET /api/onu/unconfigured_onus/:olt_id — unconfigured ONUs by OLT */
async function getUnconfiguredOnusByOlt(oltId) {
    const res = await apiClient.get(`/onu/unconfigured_onus/${oltId}`);
    return res.data;
}

// ============================================================
//  BULK ONU QUERIES  (GET)
// ============================================================

/** GET /api/onu/get_onus_statuses?olt_id=&board=&port=&zone= */
async function getAllOnusStatuses(query = {}) {
    const res = await apiClient.get('/onu/get_onus_statuses', { params: query });
    return res.data;
}

/** GET /api/onu/get_onus_admin_statuses?olt_id=&board=&port=&zone= */
async function getAllOnusAdminStatuses(query = {}) {
    const res = await apiClient.get('/onu/get_onus_admin_statuses', { params: query });
    return res.data;
}

/** GET /api/onu/get_onus_catv_statuses */
async function getAllOnusCatvStatuses() {
    const res = await apiClient.get('/onu/get_onus_catv_statuses');
    return res.data;
}

/** GET /api/onu/get_onus_signals?olt_id=&board=&port=&zone= */
async function getAllOnusSignals(query = {}) {
    const res = await apiClient.get('/onu/get_onus_signals', { params: query });
    return res.data;
}

/** GET /api/onu/get_all_onus_details?olt_id=&board=&port=&zone=&odb= */
async function getAllOnusDetails(query = {}) {
    const res = await apiClient.get('/onu/get_all_onus_details', { params: query });
    return res.data;
}

/** GET /api/onu/get_onus_gps_coordinates */
async function getAllOnusGpsCoordinates() {
    const res = await apiClient.get('/onu/get_onus_gps_coordinates');
    return res.data;
}

// ============================================================
//  INDIVIDUAL ONU QUERIES  (GET by external ID)
// ============================================================

/** GET /api/onu/get_onu_status/:onu_external_id */
async function getOnuStatus(externalId) {
    const res = await apiClient.get(`/onu/get_onu_status/${externalId}`);
    return res.data;
}

/** GET /api/onu/get_onu_admin_status/:onu_external_id */
async function getOnuAdminStatus(externalId) {
    const res = await apiClient.get(`/onu/get_onu_admin_status/${externalId}`);
    return res.data;
}

/** GET /api/onu/get_onu_catv_status/:onu_external_id */
async function getOnuCatvStatus(externalId) {
    const res = await apiClient.get(`/onu/get_onu_catv_status/${externalId}`);
    return res.data;
}

/** GET /api/onu/get_onu_signal/:onu_external_id */
async function getOnuSignal(externalId) {
    const res = await apiClient.get(`/onu/get_onu_signal/${externalId}`);
    return res.data;
}

/** GET /api/onu/get_onu_details/:onu_external_id */
async function getOnuDetails(externalId) {
    const res = await apiClient.get(`/onu/get_onu_details/${externalId}`);
    return res.data;
}

/** GET /api/onu/get_onu_details_by_sn/:sn */
async function getOnuDetailsBySn(sn) {
    const res = await apiClient.get(`/onu/get_onu_details_by_sn/${sn}`);
    return res.data;
}

/** GET /api/onu/get_onu_customized_fields/:onu_external_id */
async function getOnuCustomizedFields(externalId) {
    const res = await apiClient.get(`/onu/get_onu_customized_fields/${externalId}`);
    return res.data;
}

/** GET /api/onu/get_onu_running_config/:onu_external_id */
async function getOnuRunningConfig(externalId) {
    const res = await apiClient.get(`/onu/get_onu_running_config/${externalId}`);
    return res.data;
}

/** GET /api/onu/get_onu_ethernet_ports/:onu_external_id */
async function getOnuEthernetPorts(externalId) {
    const res = await apiClient.get(`/onu/get_onu_ethernet_ports/${externalId}`);
    return res.data;
}

/** GET /api/onu/get_onu_full_status_info/:onu_external_id */
async function getOnuFullStatusInfo(externalId) {
    const res = await apiClient.get(`/onu/get_onu_full_status_info/${externalId}`);
    return res.data;
}

/** GET /api/onu/get_onu_logs/:onu_external_id */
async function getOnuLogs(externalId) {
    const res = await apiClient.get(`/onu/get_onu_logs/${externalId}`);
    return res.data;
}

// ============================================================
//  ONU AUTHORIZE / ACTION  (POST with form-data)
// ============================================================

/** POST /api/onu/authorize_onu — authorize a new ONU */
async function authorizeOnu(params) {
    return postForm('/onu/authorize_onu', params);
}

/** POST /api/onu/reboot/:onu_external_id */
async function rebootOnu(externalId) {
    return postForm(`/onu/reboot/${externalId}`);
}

/** POST /api/onu/disable/:onu_external_id */
async function disableOnu(externalId) {
    return postForm(`/onu/disable/${externalId}`);
}

/** POST /api/onu/enable/:onu_external_id */
async function enableOnu(externalId) {
    return postForm(`/onu/enable/${externalId}`);
}

/** POST /api/onu/delete/:onu_external_id */
async function deleteOnu(externalId) {
    return postForm(`/onu/delete/${externalId}`);
}

/** POST /api/onu/reprovision/:onu_external_id */
async function reprovisionOnu(externalId) {
    return postForm(`/onu/reprovision/${externalId}`);
}

/** POST /api/onu/factory_reset/:onu_external_id */
async function factoryResetOnu(externalId) {
    return postForm(`/onu/factory_reset/${externalId}`);
}

/** POST /api/onu/restore_config/:onu_external_id */
async function restoreConfigOnu(externalId) {
    return postForm(`/onu/restore_config/${externalId}`);
}

/** POST /api/onu/backup_config/:onu_external_id */
async function backupConfigOnu(externalId) {
    return postForm(`/onu/backup_config/${externalId}`);
}

// ============================================================
//  ONU CONFIG UPDATES  (POST with form-data)
// ============================================================

/** POST /api/onu/update_sn/:onu_external_id { sn } */
async function updateOnuSn(externalId, sn) {
    return postForm(`/onu/update_sn/${externalId}`, { sn });
}

/** POST /api/onu/update_onu_type/:onu_external_id { onu_type } */
async function updateOnuType(externalId, onuType) {
    return postForm(`/onu/update_onu_type/${externalId}`, { onu_type: onuType });
}

/** POST /api/onu/update_onu_speed_profiles/:onu_external_id { upload_speed_profile_id, download_speed_profile_id } */
async function updateOnuSpeedProfiles(externalId, params) {
    return postForm(`/onu/update_onu_speed_profiles/${externalId}`, params);
}

/** POST /api/onu/update_onu_zone/:onu_external_id { zone } */
async function updateOnuZone(externalId, zone) {
    return postForm(`/onu/update_onu_zone/${externalId}`, { zone });
}

/** POST /api/onu/update_onu_odb/:onu_external_id { odb_id } */
async function updateOnuOdb(externalId, odbId) {
    return postForm(`/onu/update_onu_odb/${externalId}`, { odb_id: odbId });
}

/** POST /api/onu/update_onu_name/:onu_external_id { name } */
async function updateOnuName(externalId, name) {
    return postForm(`/onu/update_onu_name/${externalId}`, { name });
}

/** POST /api/onu/update_onu_comment/:onu_external_id { comment } */
async function updateOnuComment(externalId, comment) {
    return postForm(`/onu/update_onu_comment/${externalId}`, { comment });
}

/** POST /api/onu/update_onu_gps_coordinates/:onu_external_id { gps_coordinates } */
async function updateOnuGps(externalId, gpsCoordinates) {
    return postForm(`/onu/update_onu_gps_coordinates/${externalId}`, { gps_coordinates: gpsCoordinates });
}

/** POST /api/onu/update_onu_external_id/:onu_external_id { new_external_id } */
async function updateOnuExternalId(externalId, newExternalId) {
    return postForm(`/onu/update_onu_external_id/${externalId}`, { new_external_id: newExternalId });
}

/** POST /api/onu/update_onu_vlan/:onu_external_id { vlan } */
async function updateOnuVlan(externalId, vlan) {
    return postForm(`/onu/update_onu_vlan/${externalId}`, { vlan });
}

/** POST /api/onu/update_onu_customized_fields/:onu_external_id { field_1..field_10 } */
async function updateOnuCustomizedFields(externalId, fields) {
    return postForm(`/onu/update_onu_customized_fields/${externalId}`, fields);
}

// ============================================================
//  ONU WAN / MANAGEMENT / TR-069 / VoIP  (POST)
// ============================================================

/** POST /api/onu/set_onu_wan_mode_pppoe/:id { username, password, vlan } */
async function setOnuWanPppoe(externalId, params) {
    return postForm(`/onu/set_onu_wan_mode_pppoe/${externalId}`, params);
}

/** POST /api/onu/set_onu_wan_mode_dhcp/:id { vlan } */
async function setOnuWanDhcp(externalId, params) {
    return postForm(`/onu/set_onu_wan_mode_dhcp/${externalId}`, params);
}

/** POST /api/onu/set_onu_wan_mode_static/:id { ip, netmask, gateway, dns, vlan } */
async function setOnuWanStatic(externalId, params) {
    return postForm(`/onu/set_onu_wan_mode_static/${externalId}`, params);
}

/** POST /api/onu/set_onu_management_ip_mode_dhcp/:id */
async function setOnuMgmtIpDhcp(externalId) {
    return postForm(`/onu/set_onu_management_ip_mode_dhcp/${externalId}`);
}

/** POST /api/onu/set_onu_management_ip_mode_static/:id { ip, netmask, gateway, vlan } */
async function setOnuMgmtIpStatic(externalId, params) {
    return postForm(`/onu/set_onu_management_ip_mode_static/${externalId}`, params);
}

/** POST /api/onu/enable_onu_tr069/:id */
async function enableOnuTr069(externalId) {
    return postForm(`/onu/enable_onu_tr069/${externalId}`);
}

/** POST /api/onu/disable_onu_tr069/:id */
async function disableOnuTr069(externalId) {
    return postForm(`/onu/disable_onu_tr069/${externalId}`);
}

/**
 * Set WiFi port config.  Uses the mode-specific SmartOLT endpoint.
 * Supported modes: lan (default), iptv, access, hybrid, trunk.
 * Required params vary by mode; at minimum: wifi_port, ssid, password.
 */
async function setOnuWifi(externalId, params) {
    const mode = (params.mode || 'lan').toLowerCase();
    const body = { ...params };
    delete body.mode;                       // don't send 'mode' to SmartOLT
    if (!body.wifi_port)           body.wifi_port = 'wifi_0/1';
    if (!body.authentication_mode) body.authentication_mode = 'WPA2';
    if (!body.dhcp)                body.dhcp = 'No control';
    return postForm(`/onu/set_wifi_port_${mode}/${externalId}`, body);
}

/** POST /api/onu/set_onu_voip_line1/:id { sip_username, sip_password, sip_server } */
async function setOnuVoipLine1(externalId, params) {
    return postForm(`/onu/set_onu_voip_line1/${externalId}`, params);
}

/** POST /api/onu/set_onu_voip_line2/:id */
async function setOnuVoipLine2(externalId, params) {
    return postForm(`/onu/set_onu_voip_line2/${externalId}`, params);
}

// ============================================================
//  ONU SECURITY  (POST)
// ============================================================

/** POST /api/onu/enable_ip_dhcp_snooping/:id */
async function enableIpDhcpSnooping(externalId) {
    return postForm(`/onu/enable_ip_dhcp_snooping/${externalId}`);
}

/** POST /api/onu/disable_ip_dhcp_snooping/:id */
async function disableIpDhcpSnooping(externalId) {
    return postForm(`/onu/disable_ip_dhcp_snooping/${externalId}`);
}

/** POST /api/onu/enable_ip_source_guard/:id */
async function enableIpSourceGuard(externalId) {
    return postForm(`/onu/enable_ip_source_guard/${externalId}`);
}

/** POST /api/onu/disable_ip_source_guard/:id */
async function disableIpSourceGuard(externalId) {
    return postForm(`/onu/disable_ip_source_guard/${externalId}`);
}

/** POST /api/onu/add_mac_address/:id { mac_address } */
async function addMacAddress(externalId, macAddress) {
    return postForm(`/onu/add_mac_address/${externalId}`, { mac_address: macAddress });
}

/** POST /api/onu/remove_mac_address/:id { mac_address } */
async function removeMacAddress(externalId, macAddress) {
    return postForm(`/onu/remove_mac_address/${externalId}`, { mac_address: macAddress });
}

/** POST /api/onu/add_ip_host/:id { ip } */
async function addIpHost(externalId, ip) {
    return postForm(`/onu/add_ip_host/${externalId}`, { ip });
}

/** POST /api/onu/remove_ip_host/:id { ip } */
async function removeIpHost(externalId, ip) {
    return postForm(`/onu/remove_ip_host/${externalId}`, { ip });
}

// ============================================================
//  ONU ETHERNET / WIFI PORTS  (POST)
// ============================================================

/** POST /api/onu/set_ethernet_port_lan/:id { port_number, vlan } */
async function setEthernetPortLan(externalId, params) {
    return postForm(`/onu/set_ethernet_port_lan/${externalId}`, params);
}

/** POST /api/onu/set_ethernet_port_wan_pppoe/:id { port_number, username, password, vlan } */
async function setEthernetPortWanPppoe(externalId, params) {
    return postForm(`/onu/set_ethernet_port_wan_pppoe/${externalId}`, params);
}

/** POST /api/onu/set_ethernet_port_wan_dhcp/:id { port_number, vlan } */
async function setEthernetPortWanDhcp(externalId, params) {
    return postForm(`/onu/set_ethernet_port_wan_dhcp/${externalId}`, params);
}

/** POST /api/onu/set_ethernet_port_wan_static/:id { port_number, ip, netmask, gateway, dns, vlan } */
async function setEthernetPortWanStatic(externalId, params) {
    return postForm(`/onu/set_ethernet_port_wan_static/${externalId}`, params);
}

/** POST /api/onu/set_ethernet_port_trunk/:id { port_number, vlans } */
async function setEthernetPortTrunk(externalId, params) {
    return postForm(`/onu/set_ethernet_port_trunk/${externalId}`, params);
}

/** POST /api/onu/enable_ethernet_port/:id { port_number } */
async function enableEthernetPort(externalId, portNumber) {
    return postForm(`/onu/enable_ethernet_port/${externalId}`, { port_number: portNumber });
}

/** POST /api/onu/disable_ethernet_port/:id { port_number } */
async function disableEthernetPort(externalId, portNumber) {
    return postForm(`/onu/disable_ethernet_port/${externalId}`, { port_number: portNumber });
}

/** POST /api/onu/set_ethernet_port_speed/:id { port_number, speed } */
async function setEthernetPortSpeed(externalId, params) {
    return postForm(`/onu/set_ethernet_port_speed/${externalId}`, params);
}

/** POST /api/onu/enable_wifi/:id */
async function enableWifi(externalId) {
    return postForm(`/onu/enable_wifi/${externalId}`);
}

/** POST /api/onu/disable_wifi/:id */
async function disableWifi(externalId) {
    return postForm(`/onu/disable_wifi/${externalId}`);
}

// ============================================================
//  ONU IPTV / CATV / MISC  (POST)
// ============================================================

/** POST /api/onu/enable_catv/:id */
async function enableCatv(externalId) {
    return postForm(`/onu/enable_catv/${externalId}`);
}

/** POST /api/onu/disable_catv/:id */
async function disableCatv(externalId) {
    return postForm(`/onu/disable_catv/${externalId}`);
}

/** POST /api/onu/set_iptv/:id { multicast_vlan } */
async function setIptv(externalId, params) {
    return postForm(`/onu/set_iptv/${externalId}`, params);
}

/** POST /api/onu/unset_iptv/:id */
async function unsetIptv(externalId) {
    return postForm(`/onu/unset_iptv/${externalId}`);
}

/** POST /api/onu/set_custom_onu_bandwidth/:id { upload, download } */
async function setCustomOnuBandwidth(externalId, params) {
    return postForm(`/onu/set_custom_onu_bandwidth/${externalId}`, params);
}

/** POST /api/onu/unset_custom_onu_bandwidth/:id */
async function unsetCustomOnuBandwidth(externalId) {
    return postForm(`/onu/unset_custom_onu_bandwidth/${externalId}`);
}

/** POST /api/onu/set_onu_web_admin_password/:id { password } */
async function setOnuWebAdminPassword(externalId, password) {
    return postForm(`/onu/set_onu_web_admin_password/${externalId}`, { password });
}

/** POST /api/onu/run_onu_diagnostic/:id */
async function runOnuDiagnostic(externalId) {
    return postForm(`/onu/run_onu_diagnostic/${externalId}`);
}

// ============================================================
//  DIAGNOSTIC — test connectivity
// ============================================================

async function testConnection() {
    try {
        const res = await apiClient.get('/system/get_olts');
        return { success: true, message: 'Connected to SmartOLT API successfully', data: res.data };
    } catch (error) {
        return {
            success: false,
            message: error.response?.data?.message || error.message,
            status: error.response?.status
        };
    }
}

// ============================================================
//  EXPORTS
// ============================================================
module.exports = {
    // System / OLT
    getOLTs, getOltsUptimeAndTemp, getOltCardsDetails,
    getOltPonPortsDetails, getOltOutagePonsDetails, getOltUplinkPortsDetails,

    // ONU Types / Zones / ODBs / Speed Profiles / VLANs
    getOnuTypes, getOnuTypesByPonType, getOnuTypeImage, addOnuType,
    getZones, addZone, getODBs, addODB,
    getSpeedProfiles, getVlans, addVlan, getBillingDetails,

    // Unconfigured ONUs
    getUnconfiguredOnus, getUnconfiguredOnusByOlt,

    // Bulk ONU queries
    getAllOnusStatuses, getAllOnusAdminStatuses, getAllOnusCatvStatuses,
    getAllOnusSignals, getAllOnusDetails, getAllOnusGpsCoordinates,

    // Individual ONU queries
    getOnuStatus, getOnuAdminStatus, getOnuCatvStatus, getOnuSignal,
    getOnuDetails, getOnuDetailsBySn, getOnuCustomizedFields,
    getOnuRunningConfig, getOnuEthernetPorts, getOnuFullStatusInfo, getOnuLogs,

    // ONU Authorize / Actions
    authorizeOnu, rebootOnu, disableOnu, enableOnu, deleteOnu,
    reprovisionOnu, factoryResetOnu, restoreConfigOnu, backupConfigOnu,

    // ONU Config Updates
    updateOnuSn, updateOnuType, updateOnuSpeedProfiles, updateOnuZone,
    updateOnuOdb, updateOnuName, updateOnuComment, updateOnuGps,
    updateOnuExternalId, updateOnuVlan, updateOnuCustomizedFields,

    // ONU WAN / Mgmt / TR-069 / VoIP
    setOnuWanPppoe, setOnuWanDhcp, setOnuWanStatic,
    setOnuMgmtIpDhcp, setOnuMgmtIpStatic,
    enableOnuTr069, disableOnuTr069,
    setOnuWifi, setOnuVoipLine1, setOnuVoipLine2,

    // ONU Security
    enableIpDhcpSnooping, disableIpDhcpSnooping,
    enableIpSourceGuard, disableIpSourceGuard,
    addMacAddress, removeMacAddress, addIpHost, removeIpHost,

    // ONU Ethernet / WiFi
    setEthernetPortLan, setEthernetPortWanPppoe, setEthernetPortWanDhcp,
    setEthernetPortWanStatic, setEthernetPortTrunk,
    enableEthernetPort, disableEthernetPort, setEthernetPortSpeed,
    enableWifi, disableWifi,

    // ONU IPTV / CATV / Misc
    enableCatv, disableCatv, setIptv, unsetIptv,
    setCustomOnuBandwidth, unsetCustomOnuBandwidth,
    setOnuWebAdminPassword, runOnuDiagnostic,

    // Diagnostic
    testConnection
};

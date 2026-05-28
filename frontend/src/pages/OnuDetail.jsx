import { useEffect, useState } from 'react';
import { useParams, Link } from 'react-router-dom';
import api from '../api';
import StatusBadge from '../components/StatusBadge';
import SignalBadge from '../components/SignalBadge';
import Spinner from '../components/Spinner';

export default function OnuDetail() {
  const { id } = useParams();
  const [details, setDetails] = useState(null);
  const [signal, setSignal] = useState(null);
  const [fullStatus, setFullStatus] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [actionLoading, setActionLoading] = useState(null);
  const [actionMsg, setActionMsg] = useState(null);

  // Config form state
  const [pppoeUser, setPppoeUser] = useState('');
  const [pppoePwd, setPppoePwd] = useState('');
  const [wifiSsid, setWifiSsid] = useState('');
  const [wifiPwd, setWifiPwd] = useState('');
  const [wifiPort, setWifiPort] = useState('wifi_0/1');
  const [webPwd, setWebPwd] = useState('');
  // Visibility toggles for masked fields
  const [showPppoePwd, setShowPppoePwd] = useState(false);
  const [showWifiPwd, setShowWifiPwd] = useState(false);
  const [showWebPwd, setShowWebPwd] = useState(false);
  const [showExistingPwd, setShowExistingPwd] = useState(false);
  const [showWifiPortPwds, setShowWifiPortPwds] = useState({});

  const delay = ms => new Promise(r => setTimeout(r, ms));

  useEffect(() => {
    let cancelled = false;
    (async () => {
      try {
        setLoading(true);
        setError(null);

        // Fetch details first
        const detRes = await api.get(`/onus/${id}/details`);
        const detData = detRes.data;
        const det = detData?.onu_details || detData?.response || detData;
        if (!cancelled) {
          setDetails(det);
          // Pre-fill config forms with existing values
          if (det?.username) setPppoeUser(det.username);
          if (det?.password) setPppoePwd(det.password);
          // Pre-fill WiFi from first active wifi port
          if (det?.wifi_ports?.length) {
            const activeWifi = det.wifi_ports.find(p => p.ssid) || det.wifi_ports[0];
            if (activeWifi?.port) setWifiPort(activeWifi.port);
            if (activeWifi?.ssid) setWifiSsid(activeWifi.ssid);
            if (activeWifi?.password) setWifiPwd(activeWifi.password);
          }
        }

        await delay(3000);

        // Fetch signal — API returns flat: { onu_signal, onu_signal_value, onu_signal_1310, onu_signal_1490 }
        try {
          const sigRes = await api.get(`/onus/${id}/signal`);
          if (!cancelled) setSignal(sigRes.data);
        } catch (sigErr) {
          console.warn('Signal fetch failed:', sigErr.message);
        }

        await delay(3000);

        // Fetch full status (includes connected devices / MACs)
        try {
          const fsRes = await api.get(`/onus/${id}/full-status`);
          if (!cancelled) setFullStatus(fsRes.data);
        } catch (fsErr) {
          console.warn('Full status fetch failed:', fsErr.message);
        }
      } catch (err) {
        if (!cancelled) setError(err.response?.data?.error || err.message);
      } finally {
        if (!cancelled) setLoading(false);
      }
    })();
    return () => { cancelled = true; };
  }, [id]);

  // Parse connected devices from full_status_json
  // Shape: { "1": { "Port": "WLAN 1", "MAC address": "xx:xx:xx", "VLAN": "-" }, ... }
  const connectedDevices = (() => {
    if (!fullStatus?.full_status_json) return [];
    try {
      const parsed = typeof fullStatus.full_status_json === 'string'
        ? JSON.parse(fullStatus.full_status_json)
        : fullStatus.full_status_json;

      const macSection = parsed['Online MACs on this ONU'];
      if (!macSection) return [];

      // It's an object with numeric keys like {"1": {...}, "2": {...}}
      const list = Array.isArray(macSection) ? macSection : Object.values(macSection);
      return list.map(dev => ({
        mac: dev['MAC address'] || dev.mac_address || dev.mac || '—',
        port: dev['Port'] || dev.port || '—',
        vlan: dev['VLAN'] || dev.vlan || '—',
      }));
    } catch {
      return [];
    }
  })();

  // Parse optical info from full_status_json
  const opticalStatus = (() => {
    if (!fullStatus?.full_status_json) return null;
    try {
      const parsed = typeof fullStatus.full_status_json === 'string'
        ? JSON.parse(fullStatus.full_status_json)
        : fullStatus.full_status_json;
      return parsed['Optical status'] || null;
    } catch {
      return null;
    }
  })();

  // Parse WAN interfaces from full_status_json
  const wanInterfaces = (() => {
    if (!fullStatus?.full_status_json) return [];
    try {
      const parsed = typeof fullStatus.full_status_json === 'string'
        ? JSON.parse(fullStatus.full_status_json)
        : fullStatus.full_status_json;
      const wan = parsed['ONU WAN Interfaces'];
      if (!wan) return [];
      return Array.isArray(wan) ? wan : Object.values(wan);
    } catch {
      return [];
    }
  })();

  // Parse LAN interface status
  const lanPorts = (() => {
    if (!fullStatus?.full_status_json) return [];
    try {
      const parsed = typeof fullStatus.full_status_json === 'string'
        ? JSON.parse(fullStatus.full_status_json)
        : fullStatus.full_status_json;
      const lan = parsed['ONU LAN Interfaces status'];
      if (!lan) return [];
      const list = Array.isArray(lan) ? lan : Object.entries(lan).map(([k, v]) => ({ port: k, ...v }));
      return list;
    } catch {
      return [];
    }
  })();

  const runAction = async (action, label) => {
    if (!confirm(`Are you sure you want to ${label} this ONU?`)) return;
    setActionLoading(action);
    setActionMsg(null);
    try {
      const { data } = await api.post(`/onus/${id}/${action}`);
      setActionMsg({ type: 'success', text: `${label} successful: ${data.status || 'OK'}` });
    } catch (err) {
      setActionMsg({ type: 'error', text: `${label} failed: ${err.response?.data?.error || err.message}` });
    } finally {
      setActionLoading(null);
    }
  };

  const submitConfig = async (endpoint, body, label) => {
    setActionLoading(label);
    setActionMsg(null);
    try {
      const { data } = await api.post(`/onus/${id}/${endpoint}`, body);
      setActionMsg({ type: 'success', text: `${label}: ${data.status || 'OK'}` });
    } catch (err) {
      setActionMsg({ type: 'error', text: `${label} failed: ${err.response?.data?.error || err.message}` });
    } finally {
      setActionLoading(null);
    }
  };

  if (loading) return <Spinner size="lg" className="mt-32" />;
  if (error) return (
    <div className="text-center mt-20">
      <p className="text-red-400 mb-4">Error: {error}</p>
      <Link to="/onus" className="text-emerald-400 hover:underline">← Back to ONUs</Link>
    </div>
  );

  const d = details || {};

  return (
    <div className="space-y-6 max-w-5xl">
      {/* Breadcrumb */}
      <div className="flex items-center gap-2 text-sm">
        <Link to="/onus" className="text-emerald-400 hover:underline">ONUs</Link>
        <span className="text-gray-600">›</span>
        <span className="text-gray-400">{d.name || d.sn || `#${id}`}</span>
      </div>

      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-gray-100">{d.name || 'Unnamed ONU'}</h1>
          <p className="text-sm text-gray-500 font-mono mt-1">SN: {d.sn || '—'} · ID: {id}</p>
        </div>
        <StatusBadge status={d.status} />
      </div>

      {/* Action buttons */}
      <div className="flex flex-wrap gap-2">
        {['reboot', 'enable', 'disable', 'reprovision'].map(action => (
          <button
            key={action}
            disabled={!!actionLoading}
            onClick={() => runAction(action, action.charAt(0).toUpperCase() + action.slice(1))}
            className={`px-4 py-2 rounded-lg text-sm font-medium transition
              ${action === 'disable'
                ? 'bg-red-500/20 text-red-400 border border-red-500/30 hover:bg-red-500/30'
                : 'bg-gray-800 text-gray-300 border border-gray-700 hover:bg-gray-700'
              } disabled:opacity-50`}
          >
            {actionLoading === action ? '...' : action.charAt(0).toUpperCase() + action.slice(1)}
          </button>
        ))}
      </div>

      {/* Action feedback */}
      {actionMsg && (
        <div className={`px-4 py-3 rounded-lg text-sm ${actionMsg.type === 'success'
          ? 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/30'
          : 'bg-red-500/10 text-red-400 border border-red-500/30'
        }`}>
          {actionMsg.text}
        </div>
      )}

      {/* ONU Details Grid */}
      <div className="bg-gray-900 border border-gray-800 rounded-xl p-6">
        <h2 className="text-lg font-semibold text-gray-200 mb-4">ONU Information</h2>
        <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4 text-sm">
          <Info label="External ID" value={d.unique_external_id || id} />
          <Info label="Serial Number" value={d.sn} />
          <Info label="ONU Type" value={d.onu_type_name || d.onu_type} />
          <Info label="PON Type" value={d.pon_type} />
          <Info label="OLT" value={d.olt_name || d.olt_id} />
          <Info label="Board / Port" value={d.board != null && d.port != null ? `${d.board}/${d.port}` : null} />
          <Info label="Zone" value={d.zone_name} />
          <Info label="ODB" value={d.odb_name} />
          <Info label="WAN Mode" value={d.wan_mode} />
          <Info label="Mode" value={d.mode} />
          <Info label="VLAN" value={d.vlan} />
          <Info label="Speed (Down)" value={d.service_ports?.[0]?.download_speed} />
          <Info label="Speed (Up)" value={d.service_ports?.[0]?.upload_speed} />
          <Info label="Admin Status" value={d.administrative_status} />
          <Info label="TR-069" value={d.tr069} />
          <Info label="Authorized" value={d.authorization_date} />
          <Info label="PPPoE User" value={d.username} />
          <Info label="Address" value={d.address} />
        </div>
      </div>

      {/* Signal Info */}
      <div className="bg-gray-900 border border-gray-800 rounded-xl p-6">
        <h2 className="text-lg font-semibold text-gray-200 mb-4">Optical Signal</h2>
        <div className="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
          <div>
            <span className="text-gray-500 block text-xs">RX Power (1490nm)</span>
            <SignalBadge value={signal?.onu_signal_1490 || d.signal_1490} />
          </div>
          <div>
            <span className="text-gray-500 block text-xs">TX Power (1310nm)</span>
            <SignalBadge value={signal?.onu_signal_1310 || d.signal_1310} />
          </div>
          <Info label="Signal Quality" value={signal?.onu_signal || d.signal} />
          <Info label="Combined" value={signal?.onu_signal_value} />
        </div>
        {opticalStatus && typeof opticalStatus === 'object' && (
          <div className="mt-4 grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
            {Object.entries(opticalStatus).map(([key, val]) => (
              <Info key={key} label={key} value={typeof val === 'object' ? JSON.stringify(val) : String(val)} />
            ))}
          </div>
        )}
      </div>

      {/* Connected Devices */}
      <div className="bg-gray-900 border border-gray-800 rounded-xl p-6">
        <h2 className="text-lg font-semibold text-gray-200 mb-4">
          Connected Devices
          <span className="ml-2 text-sm font-normal text-gray-500">
            ({connectedDevices.length} device{connectedDevices.length !== 1 ? 's' : ''})
          </span>
        </h2>
        {connectedDevices.length === 0 ? (
          <p className="text-gray-500 text-sm">No connected devices detected, or ONU is offline.</p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="text-gray-500 border-b border-gray-800">
                  <th className="text-left py-2 px-3 font-medium">#</th>
                  <th className="text-left py-2 px-3 font-medium">MAC Address</th>
                  <th className="text-left py-2 px-3 font-medium">Port</th>
                  <th className="text-left py-2 px-3 font-medium">VLAN</th>
                </tr>
              </thead>
              <tbody>
                {connectedDevices.map((dev, i) => (
                  <tr key={i} className="border-b border-gray-800/50">
                    <td className="py-2 px-3 text-gray-500">{i + 1}</td>
                    <td className="py-2 px-3 font-mono text-gray-300">{dev.mac}</td>
                    <td className="py-2 px-3 text-gray-400">{dev.port}</td>
                    <td className="py-2 px-3 text-gray-400">{dev.vlan}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {/* Current WAN / PPPoE Configuration */}
      <div className="bg-gray-900 border border-gray-800 rounded-xl p-6">
        <h2 className="text-lg font-semibold text-gray-200 mb-4">🌐 Current WAN / PPPoE Configuration</h2>
        <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4 text-sm">
          <Info label="WAN Mode" value={d.wan_mode} />
          <Info label="Mode" value={d.mode} />
          <Info label="PPPoE Username" value={d.username} />
          <div>
            <span className="text-gray-500 block text-xs">PPPoE Password</span>
            <div className="flex items-center gap-2">
              <span className="text-gray-200 font-medium font-mono">
                {d.password ? (showExistingPwd ? d.password : '••••••••') : '—'}
              </span>
              {d.password && (
                <button
                  onClick={() => setShowExistingPwd(!showExistingPwd)}
                  className="text-xs text-gray-500 hover:text-gray-300 transition"
                >{showExistingPwd ? 'Hide' : 'Show'}</button>
              )}
            </div>
          </div>
          <Info label="VLAN" value={d.vlan} />
          <Info label="IP Address" value={d.ip_address} />
          <Info label="Subnet Mask" value={d.subnet_mask} />
          <Info label="Gateway" value={d.default_gateway} />
          <Info label="DNS 1" value={d.dns1} />
          <Info label="DNS 2" value={d.dns2} />
          <Info label="Mgmt IP Mode" value={d.mgmt_ip_mode} />
          <Info label="Mgmt IP" value={d.mgmt_ip_address} />
        </div>
      </div>

      {/* Live WAN Interfaces (from full_status) */}
      {wanInterfaces.length > 0 && (
        <div className="bg-gray-900 border border-gray-800 rounded-xl p-6">
          <h2 className="text-lg font-semibold text-gray-200 mb-4">
            📡 Live WAN Interfaces ({wanInterfaces.length})
          </h2>
          <div className="space-y-4">
            {wanInterfaces.map((wan, i) => (
              <div key={i} className="bg-gray-800/50 border border-gray-700/50 rounded-lg p-4">
                <div className="flex items-center gap-2 mb-3">
                  <span className="text-sm font-semibold text-gray-200">{wan['Name'] || `WAN ${i + 1}`}</span>
                  <span className={`text-xs px-2 py-0.5 rounded-full ${
                    wan['IPv4 Connection status'] === 'Connected'
                      ? 'bg-emerald-500/20 text-emerald-400'
                      : 'bg-red-500/20 text-red-400'
                  }`}>{wan['IPv4 Connection status'] || 'Unknown'}</span>
                </div>
                <div className="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm">
                  <Info label="Service Type" value={wan['Service type']} />
                  <Info label="Access Type" value={wan['IPv4 access type']} />
                  <Info label="IPv4 Address" value={wan['IPv4 address']} />
                  <Info label="Gateway" value={wan['Default gateway']} />
                  <Info label="Subnet" value={wan['Subnet mask']} />
                  <Info label="VLAN" value={wan['Manage VLAN']} />
                  <Info label="MAC" value={wan['MAC address']} />
                  <Info label="Connection Type" value={wan['Connection type']} />
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* LAN Port Status */}
      {lanPorts.length > 0 && (
        <div className="bg-gray-900 border border-gray-800 rounded-xl p-6">
          <h2 className="text-lg font-semibold text-gray-200 mb-4">🔌 LAN Ports</h2>
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="text-gray-500 border-b border-gray-800">
                  <th className="text-left py-2 px-3 font-medium">Port</th>
                  <th className="text-left py-2 px-3 font-medium">Type</th>
                  <th className="text-left py-2 px-3 font-medium">Speed</th>
                  <th className="text-left py-2 px-3 font-medium">Duplex</th>
                  <th className="text-left py-2 px-3 font-medium">Link</th>
                  <th className="text-left py-2 px-3 font-medium">Loop</th>
                </tr>
              </thead>
              <tbody>
                {lanPorts.map((lp, i) => (
                  <tr key={i} className="border-b border-gray-800/50">
                    <td className="py-2 px-3 text-gray-300 font-mono">LAN {lp.port || i + 1}</td>
                    <td className="py-2 px-3 text-gray-400">{lp['Type'] || '—'}</td>
                    <td className="py-2 px-3 text-gray-400">{lp['Speed'] || '—'}</td>
                    <td className="py-2 px-3 text-gray-400">{lp['Duplex'] || '—'}</td>
                    <td className="py-2 px-3">
                      <span className={`text-xs px-2 py-0.5 rounded-full ${
                        (lp['Link state'] || '').toLowerCase() === 'up'
                          ? 'bg-emerald-500/20 text-emerald-400'
                          : 'bg-gray-500/20 text-gray-400'
                      }`}>{lp['Link state'] || '—'}</span>
                    </td>
                    <td className="py-2 px-3 text-gray-400">{lp['Ring Status'] || '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* WiFi Configuration (from ONU details wifi_ports) */}
      {d.wifi_ports?.length > 0 && (
        <div className="bg-gray-900 border border-gray-800 rounded-xl p-6">
          <h2 className="text-lg font-semibold text-gray-200 mb-4">📶 WiFi Configuration</h2>
          <div className="space-y-4">
            {d.wifi_ports.map((wp, i) => (
              <div key={i} className={`bg-gray-800/50 border rounded-lg p-4 ${
                wp.admin_state === 'Enabled'
                  ? 'border-emerald-500/30'
                  : 'border-gray-700/50 opacity-60'
              }`}>
                <div className="flex items-center gap-2 mb-3">
                  <span className="text-sm font-semibold text-gray-200">{wp.port || `WiFi ${i + 1}`}</span>
                  <span className={`text-xs px-2 py-0.5 rounded-full ${
                    wp.admin_state === 'Enabled'
                      ? 'bg-emerald-500/20 text-emerald-400'
                      : 'bg-gray-500/20 text-gray-400'
                  }`}>{wp.admin_state || 'Unknown'}</span>
                  {wp.mode && (
                    <span className="text-xs px-2 py-0.5 rounded-full bg-blue-500/20 text-blue-400">{wp.mode}</span>
                  )}
                </div>
                {!wp.ssid && wp.admin_state === 'Enabled' && (
                  <p className="text-xs text-amber-400/80 bg-amber-500/10 border border-amber-500/20 rounded px-3 py-1.5 mb-3">
                    ⚠️ WiFi is active but SSID/password were set locally on the ONU — not managed by SmartOLT. Use SmartOLT web UI → TR-069 to view, or set new values below to take over management.
                  </p>
                )}
                <div className="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
                  <Info label="SSID" value={wp.ssid || '(not managed)'} />
                  <div>
                    <span className="text-gray-500 block text-xs">Password</span>
                    <div className="flex items-center gap-2">
                      <span className="text-gray-200 font-medium font-mono">
                        {wp.password
                          ? (showWifiPortPwds[i] ? wp.password : '••••••••')
                          : '(not managed)'}
                      </span>
                      {wp.password && (
                        <button
                          onClick={() => setShowWifiPortPwds(prev => ({ ...prev, [i]: !prev[i] }))}
                          className="text-xs text-gray-500 hover:text-gray-300 transition"
                        >{showWifiPortPwds[i] ? 'Hide' : 'Show'}</button>
                      )}
                    </div>
                  </div>
                  <Info label="Auth Mode" value={wp.auth_mode?.toUpperCase()} />
                  <Info label="DHCP" value={wp.dhcp} />
                  {wp.vlan && <Info label="VLAN" value={wp.vlan} />}
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* Configuration Forms — Edit */}
      <h2 className="text-lg font-semibold text-gray-200 mt-2">✏️ Edit Configuration</h2>
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">

        {/* PPPoE Config */}
        <ConfigCard title="PPPoE Configuration" icon="🌐">
          <FormInput label="Username" value={pppoeUser} onChange={setPppoeUser} placeholder="PPPoE username" />
          <FormInputPassword label="Password" value={pppoePwd} onChange={setPppoePwd} show={showPppoePwd} onToggle={() => setShowPppoePwd(!showPppoePwd)} placeholder="PPPoE password" />
          <button
            disabled={!!actionLoading || !pppoeUser || !pppoePwd}
            onClick={() => submitConfig('wan-pppoe', { pppoe_username: pppoeUser, pppoe_password: pppoePwd }, 'PPPoE')}
            className="w-full mt-3 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-sm font-medium disabled:opacity-40 transition"
          >
            {actionLoading === 'PPPoE' ? 'Applying...' : 'Apply PPPoE'}
          </button>
        </ConfigCard>

        {/* WiFi Config */}
        <ConfigCard title="WiFi Configuration" icon="📶">
          {/* Warning if WiFi not managed by SmartOLT */}
          {d.wifi_ports?.length > 0 && !d.wifi_ports.some(p => p.ssid) && (
            <p className="text-xs text-amber-400/80 bg-amber-500/10 border border-amber-500/20 rounded px-3 py-1.5">
              ⚠️ WiFi was configured locally on this ONU. Setting values here will push the config via SmartOLT and take over management. The ONU may need a reprovision afterwards.
            </p>
          )}
          {/* WiFi port selector — populated from detail data */}
          {d.wifi_ports?.length > 1 && (
            <div>
              <label className="block text-xs text-gray-500 mb-1">WiFi Port</label>
              <select
                value={wifiPort}
                onChange={e => {
                  setWifiPort(e.target.value);
                  const wp = d.wifi_ports?.find(p => p.port === e.target.value);
                  if (wp?.ssid) setWifiSsid(wp.ssid);
                  if (wp?.password) setWifiPwd(wp.password);
                }}
                className="w-full bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-gray-200 focus:outline-none focus:border-emerald-500 transition"
              >
                {d.wifi_ports.map((wp, i) => (
                  <option key={i} value={wp.port}>{wp.port} {wp.ssid ? `(${wp.ssid})` : ''} — {wp.admin_state}</option>
                ))}
              </select>
            </div>
          )}
          <FormInput label="SSID" value={wifiSsid} onChange={setWifiSsid} placeholder="WiFi network name" />
          <FormInputPassword label="Password" value={wifiPwd} onChange={setWifiPwd} show={showWifiPwd} onToggle={() => setShowWifiPwd(!showWifiPwd)} placeholder="WiFi password (min 8 chars)" />
          <button
            disabled={!!actionLoading || !wifiSsid || wifiPwd.length < 8}
            onClick={() => submitConfig('wifi', { ssid: wifiSsid, password: wifiPwd, wifi_port: wifiPort }, 'WiFi')}
            className="w-full mt-3 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-sm font-medium disabled:opacity-40 transition"
          >
            {actionLoading === 'WiFi' ? 'Applying...' : 'Apply WiFi'}
          </button>
        </ConfigCard>

        {/* Web Admin Password */}
        <ConfigCard title="Web Admin Password" icon="🔐">
          <FormInputPassword label="New Password" value={webPwd} onChange={setWebPwd} show={showWebPwd} onToggle={() => setShowWebPwd(!showWebPwd)} placeholder="New admin password" />
          <button
            disabled={!!actionLoading || !webPwd}
            onClick={() => submitConfig('web-admin-password', { password: webPwd }, 'Web Admin Password')}
            className="w-full mt-3 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-sm font-medium disabled:opacity-40 transition"
          >
            {actionLoading === 'Web Admin Password' ? 'Applying...' : 'Set Password'}
          </button>
        </ConfigCard>
      </div>
    </div>
  );
}

function Info({ label, value }) {
  return (
    <div>
      <span className="text-gray-500 block text-xs">{label}</span>
      <span className="text-gray-200 font-medium">{value || '—'}</span>
    </div>
  );
}

function ConfigCard({ title, icon, children }) {
  return (
    <div className="bg-gray-900 border border-gray-800 rounded-xl p-5">
      <h3 className="text-sm font-semibold text-gray-200 mb-4">{icon} {title}</h3>
      <div className="space-y-3">{children}</div>
    </div>
  );
}

function FormInput({ label, value, onChange, type = 'text', placeholder }) {
  return (
    <div>
      <label className="block text-xs text-gray-500 mb-1">{label}</label>
      <input
        type={type}
        value={value}
        onChange={e => onChange(e.target.value)}
        placeholder={placeholder}
        className="w-full bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 text-sm text-gray-200 placeholder-gray-600 focus:outline-none focus:border-emerald-500 transition"
      />
    </div>
  );
}

function FormInputPassword({ label, value, onChange, show, onToggle, placeholder }) {
  return (
    <div>
      <label className="block text-xs text-gray-500 mb-1">{label}</label>
      <div className="relative">
        <input
          type={show ? 'text' : 'password'}
          value={value}
          onChange={e => onChange(e.target.value)}
          placeholder={placeholder}
          className="w-full bg-gray-800 border border-gray-700 rounded-lg px-3 py-2 pr-14 text-sm text-gray-200 placeholder-gray-600 focus:outline-none focus:border-emerald-500 transition"
        />
        <button
          type="button"
          onClick={onToggle}
          className="absolute right-2 top-1/2 -translate-y-1/2 text-xs text-gray-500 hover:text-gray-300 transition px-1"
        >{show ? 'Hide' : 'Show'}</button>
      </div>
    </div>
  );
}

import { useEffect, useState } from 'react';
import api from '../api';
import KpiCard from '../components/KpiCard';
import Spinner from '../components/Spinner';

export default function Dashboard() {
  const [kpi, setKpi] = useState(null);
  const [ponPorts, setPonPorts] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);

  useEffect(() => {
    let cancelled = false;
    (async () => {
      try {
        setLoading(true);
        // Fetch KPI data (aggregated endpoint — single request)
        const { data } = await api.get('/dashboard/kpi');
        if (!cancelled) setKpi(data);

        // Fetch PON ports for OLT 2 (our single OLT)
        const ponRes = await api.get('/olts/2/pon-ports');
        if (!cancelled) setPonPorts(ponRes.data?.response || []);
      } catch (err) {
        if (!cancelled) setError(err.response?.data?.error || err.message);
      } finally {
        if (!cancelled) setLoading(false);
      }
    })();
    return () => { cancelled = true; };
  }, []);

  if (loading) return <Spinner size="lg" className="mt-32" />;
  if (error) return <div className="text-red-400 text-center mt-20">Error: {error}</div>;
  if (!kpi) return null;

  const olt = kpi.olts?.data?.[0];
  const uptimeInfo = kpi.olts?.uptime ? Object.values(kpi.olts.uptime)[0] : null;
  const onlinePercent = kpi.onus.total > 0
    ? ((kpi.onus.online / kpi.onus.total) * 100).toFixed(1)
    : 0;

  return (
    <div className="space-y-8">
      {/* Header */}
      <div>
        <h1 className="text-2xl font-bold text-gray-100">Dashboard</h1>
        <p className="text-sm text-gray-500 mt-1">
          Last refreshed: {new Date(kpi.timestamp).toLocaleString()}
        </p>
      </div>

      {/* KPI Grid */}
      <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">
        <KpiCard title="Total ONUs" value={kpi.onus.total} icon="📡" color="blue" />
        <KpiCard
          title="Online"
          value={kpi.onus.online}
          subtitle={`${onlinePercent}% of total`}
          icon="✅"
          color="emerald"
        />
        <KpiCard title="Offline" value={kpi.onus.offline} icon="🔴" color="red" />
        <KpiCard title="Unconfigured" value={kpi.onus.unconfigured} icon="⚙️" color="amber" />
        <KpiCard title="OLTs" value={kpi.olts.total} icon="🏢" color="purple" />
        <KpiCard
          title="PON Ports"
          value={ponPorts?.length || '—'}
          icon="🔌"
          color="cyan"
        />
      </div>

      {/* OLT Info */}
      {olt && (
        <div className="bg-gray-900 border border-gray-800 rounded-xl p-6">
          <h2 className="text-lg font-semibold text-gray-200 mb-4">OLT Details</h2>
          <div className="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
            <Info label="Name" value={olt.name} />
            <Info label="Model" value={olt.hardware_version} />
            <Info label="IP Address" value={olt.ip_address} />
            <Info label="Software" value={olt.software_version} />
            {uptimeInfo && (
              <>
                <Info label="Uptime" value={uptimeInfo.uptime} />
                <Info label="Temperature" value={uptimeInfo.temperature ? `${uptimeInfo.temperature}°C` : 'N/A'} />
                <Info label="CPU Usage" value={uptimeInfo.cpu ? `${uptimeInfo.cpu}%` : 'N/A'} />
                <Info label="Memory" value={uptimeInfo.memory ? `${uptimeInfo.memory}%` : 'N/A'} />
              </>
            )}
          </div>
        </div>
      )}

      {/* PON Port Overview */}
      {ponPorts && ponPorts.length > 0 && (
        <div className="bg-gray-900 border border-gray-800 rounded-xl p-6">
          <h2 className="text-lg font-semibold text-gray-200 mb-4">
            PON Ports ({ponPorts.length})
          </h2>
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="text-gray-500 border-b border-gray-800">
                  <th className="text-left py-2 px-3 font-medium">Port</th>
                  <th className="text-left py-2 px-3 font-medium">Board</th>
                  <th className="text-left py-2 px-3 font-medium">PON Type</th>
                  <th className="text-right py-2 px-3 font-medium">ONUs</th>
                  <th className="text-right py-2 px-3 font-medium">Online</th>
                  <th className="text-right py-2 px-3 font-medium">Offline</th>
                </tr>
              </thead>
              <tbody>
                {ponPorts.map((p, i) => (
                  <tr key={i} className="border-b border-gray-800/50 hover:bg-gray-800/30">
                    <td className="py-2 px-3 font-mono text-gray-300">{p.port}</td>
                    <td className="py-2 px-3 text-gray-400">{p.board}</td>
                    <td className="py-2 px-3 text-gray-400">{p.pon_type}</td>
                    <td className="py-2 px-3 text-right text-gray-300">{p.onus_count ?? '—'}</td>
                    <td className="py-2 px-3 text-right text-emerald-400">{p.online_onus ?? '—'}</td>
                    <td className="py-2 px-3 text-right text-red-400">{p.offline_onus ?? '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}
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

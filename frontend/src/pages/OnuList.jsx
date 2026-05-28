import { useEffect, useState, useMemo } from 'react';
import { Link } from 'react-router-dom';
import api from '../api';
import StatusBadge from '../components/StatusBadge';
import Spinner from '../components/Spinner';

const PAGE_SIZE = 50;

export default function OnuList() {
  const [onus, setOnus] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);

  // Filters
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('all');
  const [zoneFilter, setZoneFilter] = useState('all');
  const [page, setPage] = useState(1);

  useEffect(() => {
    let cancelled = false;
    (async () => {
      try {
        setLoading(true);
        // Use bulk details endpoint — includes name, username, zone_name, onu_type_name
        const { data } = await api.get('/onus/details');
        const list = Array.isArray(data.onus) ? data.onus : Object.values(data.onus || {});
        if (!cancelled) setOnus(list);
      } catch (err) {
        if (!cancelled) setError(err.response?.data?.error || err.message);
      } finally {
        if (!cancelled) setLoading(false);
      }
    })();
    return () => { cancelled = true; };
  }, []);

  // Unique zones from ONU data (details includes zone_name)
  const zoneOptions = useMemo(() => {
    const seen = new Map();
    onus.forEach(o => {
      const id = o.zone_id;
      if (id && !seen.has(id)) seen.set(id, o.zone_name || `Zone ${id}`);
    });
    return [...seen.entries()].sort((a, b) => a[0] - b[0]).map(([id, name]) => ({ id, name }));
  }, [onus]);

  // Filtered & searched
  const filtered = useMemo(() => {
    let list = onus;

    if (statusFilter !== 'all') {
      list = list.filter(o => {
        const s = (o.status || '').toLowerCase();
        if (statusFilter === 'online') return s === 'online';
        if (statusFilter === 'offline') return s === 'offline' || s === 'power_off' || s === 'power fail';
        return true;
      });
    }

    if (zoneFilter !== 'all') {
      list = list.filter(o => String(o.zone_id || o.zone) === zoneFilter);
    }

    if (search.trim()) {
      const q = search.toLowerCase().trim();
      list = list.filter(o =>
        (o.sn || '').toLowerCase().includes(q) ||
        (o.name || '').toLowerCase().includes(q) ||
        (o.username || '').toLowerCase().includes(q) ||
        (o.unique_external_id || '').toString().toLowerCase().includes(q) ||
        (o.zone_name || '').toLowerCase().includes(q)
      );
    }

    return list;
  }, [onus, search, statusFilter, zoneFilter]);

  // Pagination
  const totalPages = Math.ceil(filtered.length / PAGE_SIZE);
  const paged = filtered.slice((page - 1) * PAGE_SIZE, page * PAGE_SIZE);

  // Reset page when filters change
  useEffect(() => { setPage(1); }, [search, statusFilter, zoneFilter]);

  if (loading) return <Spinner size="lg" className="mt-32" />;
  if (error) return <div className="text-red-400 text-center mt-20">Error: {error}</div>;

  const onlineCount = onus.filter(o => (o.status || '').toLowerCase() === 'online').length;
  const offlineCount = onus.filter(o => { const s = (o.status || '').toLowerCase(); return s === 'offline' || s === 'power_off'; }).length;

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-gray-100">ONUs</h1>
          <p className="text-sm text-gray-500">
            {onus.length} total · {onlineCount} online · {offlineCount} offline
          </p>
        </div>
      </div>

      {/* Filters */}
      <div className="flex flex-col sm:flex-row gap-3">
        <input
          type="text"
          placeholder="Search PPPoE name, SN, zone..."
          value={search}
          onChange={e => setSearch(e.target.value)}
          className="flex-1 bg-gray-900 border border-gray-700 rounded-lg px-4 py-2 text-sm text-gray-200 placeholder-gray-500 focus:outline-none focus:border-emerald-500 transition"
        />
        <select
          value={statusFilter}
          onChange={e => setStatusFilter(e.target.value)}
          className="bg-gray-900 border border-gray-700 rounded-lg px-4 py-2 text-sm text-gray-200 focus:outline-none focus:border-emerald-500"
        >
          <option value="all">All Status</option>
          <option value="online">Online</option>
          <option value="offline">Offline</option>
        </select>
        <select
          value={zoneFilter}
          onChange={e => setZoneFilter(e.target.value)}
          className="bg-gray-900 border border-gray-700 rounded-lg px-4 py-2 text-sm text-gray-200 focus:outline-none focus:border-emerald-500 max-w-xs"
        >
          <option value="all">All Zones</option>
          {zoneOptions.map(z => (
            <option key={z.id} value={z.id}>{z.name}</option>
          ))}
        </select>
      </div>

      {/* Results count */}
      <p className="text-xs text-gray-500">
        Showing {paged.length} of {filtered.length} ONUs
        {filtered.length !== onus.length && ` (filtered from ${onus.length})`}
      </p>

      {/* Table */}
      <div className="bg-gray-900 border border-gray-800 rounded-xl overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead>
              <tr className="text-gray-500 border-b border-gray-800 bg-gray-900/80">
                <th className="text-left py-3 px-4 font-medium">PPPoE Name</th>
                <th className="text-left py-3 px-4 font-medium">Status</th>
                <th className="text-left py-3 px-4 font-medium">SN</th>
                <th className="text-left py-3 px-4 font-medium">Zone</th>
                <th className="text-left py-3 px-4 font-medium">PON</th>
                <th className="text-left py-3 px-4 font-medium">ONU Type</th>
                <th className="text-left py-3 px-4 font-medium">WAN</th>
              </tr>
            </thead>
            <tbody>
              {paged.map(onu => (
                <tr
                  key={onu.unique_external_id || onu.sn}
                  className="border-b border-gray-800/50 hover:bg-gray-800/40 transition"
                >
                  <td className="py-2.5 px-4">
                    <Link
                      to={`/onus/${onu.unique_external_id}`}
                      className="text-emerald-400 hover:text-emerald-300 font-medium transition"
                    >
                      {onu.name || onu.username || onu.sn || 'Unnamed'}
                    </Link>
                  </td>
                  <td className="py-2.5 px-4"><StatusBadge status={onu.status} /></td>
                  <td className="py-2.5 px-4 font-mono text-gray-400 text-xs">{onu.sn}</td>
                  <td className="py-2.5 px-4 text-gray-400">{onu.zone_name || '—'}</td>
                  <td className="py-2.5 px-4 font-mono text-gray-400 text-xs">
                    {onu.board !== undefined && onu.port !== undefined
                      ? `${onu.board}/${onu.port}`
                      : '—'}
                  </td>
                  <td className="py-2.5 px-4 text-gray-400 text-xs">{onu.onu_type_name || '—'}</td>
                  <td className="py-2.5 px-4 text-gray-400 text-xs">{onu.wan_mode || '—'}</td>
                </tr>
              ))}
              {paged.length === 0 && (
                <tr>
                  <td colSpan={7} className="text-center py-12 text-gray-500">
                    No ONUs match your filters.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* Pagination */}
      {totalPages > 1 && (
        <div className="flex items-center justify-center gap-2">
          <button
            disabled={page <= 1}
            onClick={() => setPage(p => p - 1)}
            className="px-3 py-1.5 rounded bg-gray-800 text-gray-300 text-sm disabled:opacity-30 hover:bg-gray-700 transition"
          >
            ← Prev
          </button>
          <span className="text-sm text-gray-500">
            Page {page} of {totalPages}
          </span>
          <button
            disabled={page >= totalPages}
            onClick={() => setPage(p => p + 1)}
            className="px-3 py-1.5 rounded bg-gray-800 text-gray-300 text-sm disabled:opacity-30 hover:bg-gray-700 transition"
          >
            Next →
          </button>
        </div>
      )}
    </div>
  );
}

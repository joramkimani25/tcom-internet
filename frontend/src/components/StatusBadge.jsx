export default function StatusBadge({ status }) {
  const map = {
    online: 'bg-emerald-500/20 text-emerald-400 border-emerald-500/40',
    offline: 'bg-red-500/20 text-red-400 border-red-500/40',
    power_off: 'bg-red-500/20 text-red-400 border-red-500/40',
    'power fail': 'bg-red-500/20 text-red-400 border-red-500/40',
    los: 'bg-amber-500/20 text-amber-400 border-amber-500/40',
    unknown: 'bg-gray-500/20 text-gray-400 border-gray-500/40',
  };

  const label = {
    online: 'Online',
    offline: 'Offline',
    power_off: 'Power Off',
    'power fail': 'Power Fail',
    los: 'LOS',
    unknown: 'Unknown',
  };

  const s = (status || 'unknown').toString().toLowerCase();

  return (
    <span className={`inline-flex items-center gap-1.5 text-xs font-medium px-2.5 py-1 rounded-full border ${map[s] || map.unknown}`}>
      <span className={`w-1.5 h-1.5 rounded-full ${s === 'online' ? 'bg-emerald-400 animate-pulse' : s === 'offline' || s === 'power_off' || s === 'power fail' ? 'bg-red-400' : 'bg-gray-400'}`} />
      {label[s] || s}
    </span>
  );
}

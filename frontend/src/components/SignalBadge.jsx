export default function SignalBadge({ value }) {
  if (value === null || value === undefined || value === '' || value === 'N/A') {
    return <span className="text-xs text-gray-500">N/A</span>;
  }

  const num = parseFloat(value);
  if (isNaN(num)) return <span className="text-xs text-gray-500">{value}</span>;

  let color, label;
  if (num >= -25) {
    color = 'text-emerald-400';
    label = 'Good';
  } else if (num >= -28) {
    color = 'text-amber-400';
    label = 'Fair';
  } else {
    color = 'text-red-400';
    label = 'Weak';
  }

  return (
    <span className={`text-xs font-mono ${color}`} title={label}>
      {num.toFixed(2)} dBm
    </span>
  );
}

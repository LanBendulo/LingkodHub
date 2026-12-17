import '../../pages/provider/ProviderTools.css';

const compact = (n) => (n >= 10000 ? `${Math.round(n / 1000)}K` : n.toLocaleString('en-PH'));

/** A clean axis top above `max`: 1, 2 or 5 times a power of ten. */
const niceMax = (max) => {
  if (max <= 0) return 1;
  const power = 10 ** Math.floor(Math.log10(max));
  return [1, 2, 5, 10].map((m) => m * power).find((v) => v >= max);
};

/**
 * Single-series columns (one colour, 24px bars, 4px rounded tops) with a hover/focus tooltip per bar, two
 * gridlines and the value on the tallest bar. Pair it with a "Show as table" view on the page.
 *
 * points: [{ key, label, axis, value, tip }]: `label` names the bar for screen readers, `axis` is the short label
 * under it ('' to skip one), `tip` the tooltip text. `format(value)` writes values; `tick(value)` the gridline labels.
 * `counts`: whole numbers only, so a half-way gridline like 0.5 is left out.
 */
const ColumnChart = ({ points, format = (v) => String(v), tick = compact, counts = false }) => {
  const values = points.map((p) => p.value);
  const top = niceMax(Math.max(...values, 0));
  const peak = values.indexOf(Math.max(...values));
  const dense = points.length > 16;

  return (
    <div className="pv-chart">
      <div className="pv-plot" style={dense ? { gap: '0.125rem' } : undefined}>
        {[top, top / 2].filter((t) => !counts || Number.isInteger(t)).map((t) => (
          <div key={t} className="pv-gridline" style={{ bottom: `calc((100% - 1.25rem) * ${(t / top) * 0.9})` }}>
            <span>{tick(t)}</span>
          </div>
        ))}
        {points.map((p, i) => (
          <div key={p.key} className="pv-col" tabIndex={0} aria-label={`${p.label}: ${format(p.value)}`}>
            <span className="pv-col-tip">{p.tip ?? `${p.label}: ${format(p.value)}`}</span>
            {/* The peak value sits on top of its bar, outside the layout, so the bar keeps its true height. */}
            <div className="pv-col-bar" style={{ height: `${(p.value / top) * 90}%` }}>
              {i === peak && p.value > 0 && <span className="pv-col-value">{format(p.value)}</span>}
            </div>
          </div>
        ))}
      </div>
      <div className="pv-axis" style={dense ? { gap: '0.125rem' } : undefined}>
        {points.map((p) => <span key={p.key}>{p.axis}</span>)}
      </div>
    </div>
  );
};

export default ColumnChart;

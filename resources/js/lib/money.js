// Money arrives from the server as exact decimal strings ("0.381887500").
// We never turn it into a JS number; we only trim trailing zeros for display.
export function usd(value) {
    if (value === null || value === undefined) return '—';
    const negative = value.startsWith('-');
    const [whole, fraction = ''] = value.replace('-', '').split('.');
    const trimmed = fraction.replace(/0+$/, '').padEnd(2, '0');
    return `${negative ? '-' : ''}$${whole}.${trimmed}`;
}

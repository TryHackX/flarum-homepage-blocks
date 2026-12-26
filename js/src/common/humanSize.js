const UNITS = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];

export default function humanSize(bytes, locale) {
  const power = Math.min(UNITS.length - 1, Math.max(0, Math.floor(Math.log(Math.max(1, bytes)) / Math.log(1024))));
  const size = bytes / 1024 ** power;

  return new Intl.NumberFormat(locale || undefined, { maximumFractionDigits: size < 10 ? 2 : 1 }).format(size) + ' ' + UNITS[power];
}

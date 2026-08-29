/// Helpers de formatação compartilhados.
String formatBytes(int bytes) {
  if (bytes <= 0) return '—';
  const units = ['B', 'KB', 'MB', 'GB', 'TB'];
  var size = bytes.toDouble();
  var i = 0;
  while (size >= 1024 && i < units.length - 1) {
    size /= 1024;
    i++;
  }
  final precision = (i >= 2 && size < 10) ? 1 : 0;
  return '${size.toStringAsFixed(precision)} ${units[i]}';
}

/// Central API and media URL configuration for DIS Manager Support.
class ApiConfig {
  static const String baseUrl = 'https://support.disjaipur.com/api/v1';
  static const String imgBaseUrl = 'https://support.disjaipur.com/img/';

  /// Resolves relative paths (including `../img/...` from legacy chat HTML)
  /// into full HTTPS URLs.
  static String resolveMediaUrl(String? path) {
    if (path == null || path.trim().isEmpty) return '';
    final clean = path.trim();
    if (clean.startsWith('http://') || clean.startsWith('https://')) {
      return clean;
    }
    if (clean.startsWith('../img/')) {
      return imgBaseUrl + clean.substring(7);
    }
    if (clean.startsWith('img/')) {
      return imgBaseUrl + clean.substring(4);
    }
    if (clean.startsWith('/img/')) {
      return imgBaseUrl + clean.substring(5);
    }
    return imgBaseUrl + clean.replaceFirst(RegExp(r'^/+'), '');
  }
}

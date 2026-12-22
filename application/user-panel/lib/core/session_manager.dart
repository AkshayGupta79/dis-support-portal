import 'dart:io';

import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'api_client.dart';

/// Holds authenticated user session, AMC summary, Company Group, and theme mode.
class SessionManager extends ChangeNotifier {
  static final SessionManager instance = SessionManager._();
  SessionManager._() {
    ApiClient.instance.onUnauthorized = () {
      _authenticated = false;
      _profile = {};
      _companyGroup = null;
      _amcSubscription = {};
      notifyListeners();
    };
  }

  static const String _themeKey = 'dis_user_dark_mode';

  bool _initializing = true;
  bool _authenticated = false;
  bool _darkMode = false;
  Map<String, dynamic> _profile = {};
  Map<String, dynamic>? _companyGroup;
  Map<String, dynamic> _amcSubscription = {};
  int _unreadNotifications = 0;

  bool get initializing => _initializing;
  bool get isAuthenticated => _authenticated;
  bool get isDarkMode => _darkMode;
  Map<String, dynamic> get profile => _profile;
  Map<String, dynamic>? get companyGroup => _companyGroup;
  Map<String, dynamic> get amcSubscription => _amcSubscription;
  int get unreadNotifications => _unreadNotifications;

  String get fullName {
    final f = (_profile['fname'] ?? '').toString().trim();
    final l = (_profile['lname'] ?? '').toString().trim();
    final full = '$f $l'.trim();
    return full.isEmpty ? 'Client' : full;
  }

  Future<void> toggleTheme() async {
    _darkMode = !_darkMode;
    notifyListeners();
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool(_themeKey, _darkMode);
  }

  Future<void> bootstrap() async {
    _initializing = true;
    notifyListeners();
    try {
      final prefs = await SharedPreferences.getInstance();
      _darkMode = prefs.getBool(_themeKey) ?? false;

      final token = await ApiClient.instance.getToken();
      if (token != null && token.isNotEmpty) {
        await refreshMe();
        _authenticated = true;
        await registerDeviceTokenIfPossible();
      }
    } catch (_) {
      await ApiClient.instance.setToken(null);
      _authenticated = false;
      _profile = {};
      _companyGroup = null;
      _amcSubscription = {};
    } finally {
      _initializing = false;
      notifyListeners();
    }
  }

  Future<void> login(String email, String password) async {
    final res = await ApiClient.instance.post('/auth/login.php', body: {
      'role': 'user',
      'email': email.trim(),
      'password': password,
      'device_name': 'DIS User Support Android',
      'platform': 'android',
    });
    final data = res.data as Map<String, dynamic>;
    final token = (data['token'] ?? '').toString();
    if (token.isEmpty) {
      throw ApiException('Missing token from server.');
    }
    await ApiClient.instance.setToken(token);
    _profile = (data['profile'] as Map<String, dynamic>?) ?? {};
    _authenticated = true;
    notifyListeners();
    await refreshMe();
    await refreshUnreadCount();
    await registerDeviceTokenIfPossible();
  }

  Future<void> register({
    required String fname,
    required String lname,
    required String email,
    required String mobile,
    required String password,
    required String type,
    String address = '',
    String referenceName = '',
    String companyName = '',
    String companyAddress = '',
    String kycDocType = '',
    String kycDocNumber = '',
    File? kycDocFile,
  }) async {
    final fields = {
      'fname': fname.trim(),
      'lname': lname.trim(),
      'email': email.trim(),
      'mobile': mobile.trim(),
      'password': password,
      'type': type,
      'address': address.trim(),
      'reference_name': referenceName.trim(),
      'company_name': companyName.trim(),
      'company_address': companyAddress.trim(),
      'kyc_doc_type': kycDocType.trim(),
      'kyc_doc_number': kycDocNumber.trim(),
      'device_name': 'DIS User Support Android',
      'platform': 'android',
    };
    final res = kycDocFile != null
        ? await ApiClient.instance.postMultipart(
            '/auth/register.php',
            fields: fields,
            files: {'kyc_doc_file': kycDocFile},
          )
        : await ApiClient.instance.post('/auth/register.php', body: fields);

    final data = res.data as Map<String, dynamic>;
    final token = (data['token'] ?? '').toString();
    if (token.isNotEmpty) {
      await ApiClient.instance.setToken(token);
      _profile = (data['profile'] as Map<String, dynamic>?) ?? {};
      _authenticated = true;
      notifyListeners();
      await refreshMe();
      await registerDeviceTokenIfPossible();
    }
  }

  Future<void> refreshMe() async {
    final res = await ApiClient.instance.get('/auth/me.php');
    final data = res.data as Map<String, dynamic>;
    _profile = (data['profile'] as Map<String, dynamic>?) ?? {};
    _companyGroup = data['company_group'] as Map<String, dynamic>?;
    _amcSubscription = (data['amc_subscription'] as Map<String, dynamic>?) ?? {};
    notifyListeners();
  }

  Future<void> refreshUnreadCount() async {
    try {
      final res = await ApiClient.instance.get('/notifications/index.php', query: {'limit': '1'});
      final data = res.data as Map<String, dynamic>;
      _unreadNotifications = int.tryParse((data['unread_count'] ?? 0).toString()) ?? 0;
      notifyListeners();
    } catch (_) {}
  }

  /// Registers/refreshes device token with api_device_tokens.
  Future<void> registerDeviceTokenIfPossible({String? fcmToken}) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      var token = fcmToken ?? prefs.getString('dis_fcm_token');
      if (token == null || token.isEmpty) {
        token = 'android-app-${ApiClient.instance.generateClientUuid()}';
        await prefs.setString('dis_fcm_token', token);
      }
      await ApiClient.instance.post('/auth/device_token.php', body: {
        'fcm_token': token,
        'platform': 'android',
        'app_version': '1.0.0',
      });
    } catch (_) {}
  }

  Future<void> logout() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final fcm = prefs.getString('dis_fcm_token') ?? '';
      await ApiClient.instance.post('/auth/logout.php', body: {
        if (fcm.isNotEmpty) 'fcm_token': fcm,
      });
    } catch (_) {}
    await ApiClient.instance.setToken(null);
    _authenticated = false;
    _profile = {};
    _companyGroup = null;
    _amcSubscription = {};
    _unreadNotifications = 0;
    notifyListeners();
  }
}

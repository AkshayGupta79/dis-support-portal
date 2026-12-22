import 'dart:convert';
import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Persists Manager session, Bearer token, RBAC effective_permissions,
/// perm_version, and Light/Dark theme preference.
class SessionManager {
  static const _kToken = 'mgr_token';
  static const _kProfile = 'mgr_profile';
  static const _kPerms = 'mgr_effective_perms';
  static const _kPermVersion = 'mgr_perm_version';
  static const _kDarkMode = 'mgr_dark_mode';

  static String? _token;
  static Map<String, dynamic> _profile = {};
  static Map<String, dynamic> _effectivePerms = {};
  static int _permVersion = 1;

  static final ValueNotifier<ThemeMode> themeNotifier = ValueNotifier(ThemeMode.light);
  static final ValueNotifier<Map<String, dynamic>> permsNotifier = ValueNotifier({});

  static Future<void> init() async {
    final prefs = await SharedPreferences.getInstance();
    _token = prefs.getString(_kToken);
    _permVersion = prefs.getInt(_kPermVersion) ?? 1;

    final dark = prefs.getBool(_kDarkMode) ?? false;
    themeNotifier.value = dark ? ThemeMode.dark : ThemeMode.light;

    final profStr = prefs.getString(_kProfile);
    if (profStr != null && profStr.isNotEmpty) {
      try {
        _profile = Map<String, dynamic>.from(jsonDecode(profStr) as Map);
      } catch (_) {}
    }

    final permStr = prefs.getString(_kPerms);
    if (permStr != null && permStr.isNotEmpty) {
      try {
        _effectivePerms = Map<String, dynamic>.from(jsonDecode(permStr) as Map);
        permsNotifier.value = _effectivePerms;
      } catch (_) {}
    }
  }

  static bool get isLoggedIn => _token != null && _token!.isNotEmpty;
  static String? get token => _token;
  static Map<String, dynamic> get profile => _profile;
  static Map<String, dynamic> get effectivePerms => _effectivePerms;
  static int get permVersion => _permVersion;
  static bool get isDark => themeNotifier.value == ThemeMode.dark;

  static int get managerId => int.tryParse('${_profile['sno'] ?? 0}') ?? 0;
  static String get fullName {
    final f = '${_profile['fname'] ?? ''}'.trim();
    final l = '${_profile['lname'] ?? ''}'.trim();
    final name = '$f $l'.trim();
    return name.isEmpty ? 'Manager' : name;
  }

  /// Checks RBAC permission matrix: effective_permissions[module][action] == 1.
  static bool can(String module, [String action = 'view']) {
    final mod = _effectivePerms[module];
    if (mod is Map) {
      final val = mod[action];
      return val == 1 || val == true || '$val' == '1';
    }
    return false;
  }

  static Future<void> saveSession({
    required String token,
    required Map<String, dynamic> profile,
    required Map<String, dynamic> effectivePermissions,
    required int permVersion,
  }) async {
    _token = token;
    _profile = profile;
    _effectivePerms = effectivePermissions;
    _permVersion = permVersion;
    permsNotifier.value = Map<String, dynamic>.from(effectivePermissions);

    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_kToken, token);
    await prefs.setString(_kProfile, jsonEncode(profile));
    await prefs.setString(_kPerms, jsonEncode(effectivePermissions));
    await prefs.setInt(_kPermVersion, permVersion);
  }

  static Future<void> updatePermissions({
    required Map<String, dynamic> profile,
    required Map<String, dynamic> effectivePermissions,
    required int permVersion,
  }) async {
    _profile = profile;
    _effectivePerms = effectivePermissions;
    _permVersion = permVersion;
    permsNotifier.value = Map<String, dynamic>.from(effectivePermissions);

    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_kProfile, jsonEncode(profile));
    await prefs.setString(_kPerms, jsonEncode(effectivePermissions));
    await prefs.setInt(_kPermVersion, permVersion);
  }

  static Future<void> setDarkMode(bool dark) async {
    themeNotifier.value = dark ? ThemeMode.dark : ThemeMode.light;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool(_kDarkMode, dark);
  }

  static Future<void> clear() async {
    _token = null;
    _profile = {};
    _effectivePerms = {};
    _permVersion = 1;
    permsNotifier.value = {};
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_kToken);
    await prefs.remove(_kProfile);
    await prefs.remove(_kPerms);
    await prefs.remove(_kPermVersion);
  }
}

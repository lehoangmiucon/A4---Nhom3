import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart' show ThemeMode;

import 'api_client.dart';
import 'push_service.dart';

final _campusNamePart = RegExp(r'\d+|\D+');

int compareCampusNames(String first, String second) {
  final firstName = first.trim().toLowerCase();
  final secondName = second.trim().toLowerCase();
  final firstParts = _campusNamePart.allMatches(firstName).iterator;
  final secondParts = _campusNamePart.allMatches(secondName).iterator;

  while (firstParts.moveNext() && secondParts.moveNext()) {
    final firstPart = firstParts.current.group(0)!;
    final secondPart = secondParts.current.group(0)!;
    final firstNumber = int.tryParse(firstPart);
    final secondNumber = int.tryParse(secondPart);
    final order = firstNumber != null && secondNumber != null
        ? firstNumber.compareTo(secondNumber)
        : firstPart.compareTo(secondPart);
    if (order != 0) return order;
  }

  return firstName.compareTo(secondName);
}

class AppState extends ChangeNotifier {
  AppState(this.api) : push = PushService(api);

  final ApiClient api;
  final PushService push;
  Map<String, dynamic>? user;
  List<String> managementPermissions = [];
  List<Map<String, dynamic>> campuses = [];
  bool initializing = true;
  int unreadNotificationCount = 0;
  int unreadChatCount = 0;
  Timer? _notificationRefreshTimer;
  ThemeMode themeMode = ThemeMode.dark;

  bool get signedIn => user != null;
  String get role => user?['role']?.toString() ?? 'student';
  bool hasManagementPermission(String key) =>
      role == 'admin' &&
      (user?['is_system_admin'] == true || user?[key] == true);
  bool canAccessPermission(String slug) =>
      (role == 'admin' || role == 'staff') &&
      managementPermissions.contains(slug);
  String? get selectedCampusId => api.campusId;
  Map<String, dynamic>? get selectedCampus {
    for (final campus in campuses) {
      if (campus['id']?.toString() == selectedCampusId) return campus;
    }
    return null;
  }

  Future<void> initialize() async {
    await api.initialize();
    await push.initialize();
    themeMode = await api.loadAppearance() == 'light'
        ? ThemeMode.light
        : ThemeMode.dark;
    if (api.token != null) {
      try {
        await refreshProfile();
        await loadCampuses();
        await push.sync();
        await refreshUnreadNotifications();
        await refreshUnreadChats();
        _startNotificationRefresh();
      } on ApiException catch (error) {
        if (error.statusCode == 401) await api.clearToken();
      }
    }
    initializing = false;
    notifyListeners();
  }

  Future<Map<String, dynamic>> login(
    String email,
    String password,
    String deviceName,
    {required bool remember}
  ) async {
    final result = _map(
      await api.post(
        '/auth/login',
        body: {
          'email': email.trim(),
          'password': password,
          'device_name': deviceName,
        },
      ),
    );
    final token = result['access_token']?.toString();
    if (token == null || token.isEmpty) {
      throw ApiException('Máy chủ chưa trả access token.');
    }
    await api.saveToken(token, remember: remember);
    await refreshProfile();
    await loadCampuses();
    await push.sync();
    await refreshUnreadNotifications();
    await refreshUnreadChats();
    _startNotificationRefresh();
    return result;
  }

  Future<void> refreshProfile() async {
    final result = _map(await api.get('/me'));
    user = _map(result['data']);
    managementPermissions = (result['management_permissions'] as List?)
            ?.map((value) => value.toString())
            .toList() ??
        [];
    notifyListeners();
  }

  Future<void> loadCampuses() async {
    if (role != 'admin' && role != 'staff') {
      campuses = [];
      await api.setCampusId(null);
      return;
    }
    try {
      final result = _map(await api.get('/campuses'));
      campuses = _rows(result['data'])
        ..sort((first, second) => compareCampusNames(
          first['name']?.toString() ?? '',
          second['name']?.toString() ?? '',
        ));
      final currentId = api.campusId;
      if (currentId != null &&
          !campuses.any((campus) => campus['id']?.toString() == currentId)) {
        await api.setCampusId(null);
      }
      notifyListeners();
    } on ApiException catch (error) {
      if (error.statusCode == 401) rethrow;
      // Campus selection is an optional scope; keep the rest of the app usable.
    }
  }

  Future<void> selectCampus(String? campusId) async {
    await api.setCampusId(campusId);
    notifyListeners();
  }

  Future<void> refreshCampuses() async {
    await loadCampuses();
  }

  Future<void> refreshUnreadNotifications() async {
    if (api.token == null) return;
    try {
      final result = _map(await api.get('/notifications', query: {'per_page': 1}));
      final count = int.tryParse(result['unread_count']?.toString() ?? '') ?? 0;
      if (count != unreadNotificationCount) {
        unreadNotificationCount = count;
        notifyListeners();
      }
    } catch (_) {
      // Keep the app usable while the API is temporarily unavailable.
    }
  }

  Future<void> refreshUnreadChats() async {
    if (api.token == null) return;
    try {
      final response = _map(await api.get('/chat/conversations'));
      final rows = response['data'];
      final count = rows is List
          ? rows.fold<int>(0, (total, row) {
              final conversation = _map(row);
              return total +
                  (int.tryParse(conversation['unread_count']?.toString() ?? '') ??
                      0);
            })
          : 0;
      setUnreadChatCount(count);
    } catch (_) {
      // Keep the app usable while the API is temporarily unavailable.
    }
  }

  void setUnreadChatCount(int count) {
    if (count == unreadChatCount) return;
    unreadChatCount = count;
    notifyListeners();
  }

  void _startNotificationRefresh() {
    _notificationRefreshTimer?.cancel();
    _notificationRefreshTimer = Timer.periodic(
      const Duration(seconds: 30),
      (_) {
        refreshUnreadNotifications();
        refreshUnreadChats();
      },
    );
  }

  Future<dynamic> register(Map<String, dynamic> body) =>
      api.post('/auth/register', body: body);
  Future<dynamic> verifyOtp(String email, String otp) => api.post(
    '/auth/email/verify-otp',
    body: {'email': email.trim(), 'otp': otp},
  );
  Future<dynamic> resendOtp(String email) =>
      api.post('/auth/email/resend-otp', body: {'email': email.trim()});
  Future<dynamic> forgotPassword(String email) =>
      api.post('/auth/password/forgot', body: {'email': email.trim()});
  Future<dynamic> resetPassword(
    String email,
    String otp,
    String password,
    String confirmation,
  ) => api.post(
    '/auth/password/reset',
    body: {
      'email': email.trim(),
      'otp': otp,
      'password': password,
      'password_confirmation': confirmation,
    },
  );

  Future<void> changePassword(
    String current,
    String next,
    String confirmation,
  ) async {
    await api.post(
      '/account/password',
      body: {
        'current_password': current,
        'password': next,
        'password_confirmation': confirmation,
      },
    );
  }

  Future<void> logout() async {
    try {
      await push.unregister();
      await api.post('/auth/logout');
    } finally {
      await api.clearToken();
      await api.setCampusId(null);
      user = null;
      campuses = [];
      unreadNotificationCount = 0;
      unreadChatCount = 0;
      _notificationRefreshTimer?.cancel();
      notifyListeners();
    }
  }

  Future<void> setThemeMode(ThemeMode mode) async {
    themeMode = mode;
    notifyListeners();
    await api.saveAppearance(mode == ThemeMode.light ? 'light' : 'dark');
  }

  Future<void> setServerUrl(String url) async {
    await api.setBaseUrl(url);
    if (api.token != null) {
      try {
        await refreshProfile();
        await push.sync();
      } on ApiException catch (error) {
        if (error.statusCode == 401) {
          await api.clearToken();
          user = null;
        }
      }
    }
    notifyListeners();
  }

  static Map<String, dynamic> _map(dynamic value) =>
      value is Map ? Map<String, dynamic>.from(value) : <String, dynamic>{};

  static List<Map<String, dynamic>> _rows(dynamic value) =>
      value is List ? value.map(_map).toList() : <Map<String, dynamic>>[];
}

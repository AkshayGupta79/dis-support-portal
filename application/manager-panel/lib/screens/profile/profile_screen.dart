import 'package:material_ui/material_ui.dart';
import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import '../../core/session_manager.dart';
import '../auth/login_screen.dart';
import '../rewards/rewards_screen.dart';

class ProfileScreen extends StatefulWidget {
  const ProfileScreen({super.key});

  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  Future<void> _logout() async {
    try {
      await ApiClient.post('/auth/logout.php');
    } catch (_) {}
    await SessionManager.clear();
    if (!mounted) return;
    Navigator.of(context).pushAndRemoveUntil(
      MaterialPageRoute(builder: (_) => const LoginScreen()),
      (_) => false,
    );
  }

  @override
  Widget build(BuildContext context) {
    final prof = SessionManager.profile;
    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(18),
            child: Row(
              children: [
                CircleAvatar(
                  radius: 28,
                  backgroundColor: AppTheme.primarySoft,
                  child: Text(
                    SessionManager.fullName.substring(0, 1).toUpperCase(),
                    style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w700, color: AppTheme.primary),
                  ),
                ),
                const SizedBox(width: 14),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(SessionManager.fullName, style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w700)),
                      const SizedBox(height: 2),
                      Text('${prof['email'] ?? ''}', style: const TextStyle(fontSize: 13, color: AppTheme.lightSubtext)),
                      const SizedBox(height: 6),
                      StatusTag(label: 'Perm v${SessionManager.permVersion}', color: AppTheme.primary),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: 14),
        Card(
          child: Column(
            children: [
              ValueListenableBuilder<ThemeMode>(
                valueListenable: SessionManager.themeNotifier,
                builder: (_, mode, _) => SwitchListTile(
                  secondary: const Icon(Icons.dark_mode_outlined),
                  title: const Text('Dark Mode'),
                  value: mode == ThemeMode.dark,
                  onChanged: (v) => SessionManager.setDarkMode(v),
                ),
              ),
              const Divider(height: 1),
              ListTile(
                leading: const Icon(Icons.emoji_events_outlined, color: AppTheme.primary),
                title: const Text('My Performance & Rewards'),
                trailing: const Icon(Icons.chevron_right),
                onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const RewardsScreen())),
              ),
              const Divider(height: 1),
              ListTile(
                leading: const Icon(Icons.logout, color: AppTheme.danger),
                title: const Text('Sign Out', style: TextStyle(color: AppTheme.danger, fontWeight: FontWeight.w600)),
                onTap: _logout,
              ),
            ],
          ),
        ),
      ],
    );
  }
}

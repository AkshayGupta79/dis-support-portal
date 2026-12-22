import 'package:material_ui/material_ui.dart';
import 'core/app_theme.dart';
import 'core/session_manager.dart';
import 'screens/auth/login_screen.dart';
import 'screens/main_shell.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await SessionManager.init();
  runApp(const DisManagerApp());
}

class DisManagerApp extends StatelessWidget {
  const DisManagerApp({super.key});

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<ThemeMode>(
      valueListenable: SessionManager.themeNotifier,
      builder: (_, mode, _) {
        return MaterialApp(
          title: 'DIS Manager',
          debugShowCheckedModeBanner: false,
          theme: AppTheme.lightTheme(),
          darkTheme: AppTheme.darkTheme(),
          themeMode: mode,
          home: SessionManager.isLoggedIn ? const MainShell() : const LoginScreen(),
        );
      },
    );
  }
}

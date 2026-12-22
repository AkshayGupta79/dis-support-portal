import 'package:material_ui/material_ui.dart';

import 'core/app_theme.dart';
import 'core/session_manager.dart';
import 'screens/auth/login_screen.dart';
import 'screens/main_shell.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  SessionManager.instance.bootstrap();
  runApp(const DisUserSupportApp());
}

class DisUserSupportApp extends StatelessWidget {
  const DisUserSupportApp({super.key});

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: SessionManager.instance,
      builder: (context, _) {
        final session = SessionManager.instance;
        return MaterialApp(
          title: 'DIS User Support',
          debugShowCheckedModeBanner: false,
          theme: AppTheme.light(),
          darkTheme: AppTheme.dark(),
          themeMode: session.isDarkMode ? ThemeMode.dark : ThemeMode.light,
          home: session.initializing
              ? const Scaffold(
                  body: Center(child: CircularProgressIndicator()),
                )
              : (session.isAuthenticated
                  ? const MainShell()
                  : const LoginScreen()),
        );
      },
    );
  }
}

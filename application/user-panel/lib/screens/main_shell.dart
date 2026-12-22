import 'package:material_ui/material_ui.dart';

import '../core/app_theme.dart';
import '../core/cart_manager.dart';
import '../core/session_manager.dart';
import 'dashboard/dashboard_screen.dart';
import 'devices/devices_screen.dart';
import 'notifications/notifications_screen.dart';
import 'products/cart_screen.dart';
import 'products/products_screen.dart';
import 'profile/profile_screen.dart';
import 'tickets/tickets_list_screen.dart';

class MainShell extends StatefulWidget {
  const MainShell({super.key});

  @override
  State<MainShell> createState() => _MainShellState();
}

class _MainShellState extends State<MainShell> {
  int _index = 0;

  static const List<String> _titles = [
    'DIS User Support',
    'My Tickets',
    'My Devices',
    'Hardware Store',
    'My Profile',
  ];

  @override
  Widget build(BuildContext context) {
    final pages = [
      DashboardScreen(
        onViewAllTickets: () => setState(() => _index = 1),
        onOpenStore: () => setState(() => _index = 3),
      ),
      const TicketsListScreen(),
      const DevicesScreen(),
      const ProductsScreen(),
      const ProfileScreen(),
    ];

    return AnimatedBuilder(
      animation: Listenable.merge([SessionManager.instance, CartManager.instance]),
      builder: (context, _) {
        final session = SessionManager.instance;
        final unread = session.unreadNotifications;
        final cartCount = CartManager.instance.totalItems;
        final userName = session.fullName;
        final isDark = session.isDarkMode;

        return Scaffold(
          appBar: AppBar(
            titleSpacing: 16,
            shape: Border(
              bottom: BorderSide(
                color: isDark ? AppTheme.darkBorder : AppTheme.lightBorder,
              ),
            ),
            title: Row(
              children: [
                Container(
                  padding: const EdgeInsets.all(4),
                  decoration: BoxDecoration(
                    color: AppTheme.primary.withValues(alpha: 0.1),
                    borderRadius: BorderRadius.circular(8),
                  ),
                  child: Image.asset(
                    'assets/images/logo.png',
                    height: 24,
                    width: 24,
                    fit: BoxFit.contain,
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(
                        _titles[_index],
                        style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700),
                      ),
                      GestureDetector(
                        onTap: () => setState(() => _index = 4),
                        child: Text(
                          'User: $userName',
                          style: const TextStyle(
                            fontSize: 11.5,
                            color: AppTheme.primary,
                            fontWeight: FontWeight.w600,
                          ),
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
            actions: [
              if (cartCount > 0 || _index == 3)
                IconButton(
                  tooltip: 'Cart',
                  onPressed: () {
                    Navigator.of(context).push(
                      MaterialPageRoute(builder: (_) => const CartScreen()),
                    );
                  },
                  icon: Badge(
                    isLabelVisible: cartCount > 0,
                    backgroundColor: AppTheme.primary,
                    label: Text('$cartCount'),
                    child: const Icon(Icons.shopping_cart_outlined),
                  ),
                ),
              IconButton(
                tooltip: isDark ? 'Light Mode' : 'Dark Mode',
                onPressed: () => session.toggleTheme(),
                icon: Icon(isDark ? Icons.light_mode_outlined : Icons.dark_mode_outlined),
              ),
              IconButton(
                tooltip: 'Notifications',
                onPressed: () {
                  Navigator.of(context).push(
                    MaterialPageRoute(builder: (_) => const NotificationsScreen()),
                  );
                },
                icon: Badge(
                  isLabelVisible: unread > 0,
                  backgroundColor: AppTheme.danger,
                  label: Text('$unread'),
                  child: const Icon(Icons.notifications_outlined),
                ),
              ),
              const SizedBox(width: 4),
            ],
          ),
          body: IndexedStack(index: _index, children: pages),
          bottomNavigationBar: Container(
            decoration: BoxDecoration(
              border: Border(
                top: BorderSide(
                  color: isDark ? AppTheme.darkBorder : AppTheme.lightBorder,
                ),
              ),
            ),
            child: NavigationBar(
              selectedIndex: _index,
              onDestinationSelected: (i) => setState(() => _index = i),
              destinations: const [
                NavigationDestination(
                  icon: Icon(Icons.dashboard_outlined),
                  selectedIcon: Icon(Icons.dashboard, color: AppTheme.primary),
                  label: 'Home',
                ),
                NavigationDestination(
                  icon: Icon(Icons.confirmation_number_outlined),
                  selectedIcon: Icon(Icons.confirmation_number, color: AppTheme.primary),
                  label: 'Tickets',
                ),
                NavigationDestination(
                  icon: Icon(Icons.laptop_mac_outlined),
                  selectedIcon: Icon(Icons.laptop_mac, color: AppTheme.primary),
                  label: 'Devices',
                ),
                NavigationDestination(
                  icon: Icon(Icons.storefront_outlined),
                  selectedIcon: Icon(Icons.storefront, color: AppTheme.primary),
                  label: 'Store',
                ),
                NavigationDestination(
                  icon: Icon(Icons.person_outline),
                  selectedIcon: Icon(Icons.person, color: AppTheme.primary),
                  label: 'Profile',
                ),
              ],
            ),
          ),
        );
      },
    );
  }
}

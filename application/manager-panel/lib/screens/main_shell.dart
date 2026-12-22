import 'package:material_ui/material_ui.dart';
import '../core/app_theme.dart';
import '../core/session_manager.dart';
import 'admin_modules/amc_plans_screen.dart';
import 'admin_modules/orders_screen.dart';
import 'admin_modules/products_screen.dart';
import 'admin_modules/users_screen.dart';
import 'dashboard/dashboard_screen.dart';
import 'notifications/notifications_screen.dart';
import 'profile/profile_screen.dart';
import 'rewards/rewards_screen.dart';
import 'tickets/tickets_list_screen.dart';

class MainShell extends StatefulWidget {
  const MainShell({super.key});

  @override
  State<MainShell> createState() => _MainShellState();
}

class _MainShellState extends State<MainShell> {
  int _index = 0;

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<Map<String, dynamic>>(
      valueListenable: SessionManager.permsNotifier,
      builder: (_, _, _) {
        final canTickets = SessionManager.can('tickets', 'view');
        final canProducts = SessionManager.can('products', 'view');
        final canOrders = SessionManager.can('orders', 'view');
        final canAmc = SessionManager.can('amc_plans', 'view');
        final canUsers = SessionManager.can('users', 'view');

        final pages = <Widget>[
          const DashboardScreen(),
          if (canTickets) const TicketsListScreen(),
          const ProfileScreen(),
        ];
        final navItems = <NavigationDestination>[
          const NavigationDestination(icon: Icon(Icons.dashboard_outlined), selectedIcon: Icon(Icons.dashboard), label: 'Dashboard'),
          if (canTickets)
            const NavigationDestination(icon: Icon(Icons.confirmation_number_outlined), selectedIcon: Icon(Icons.confirmation_number), label: 'Tickets'),
          const NavigationDestination(icon: Icon(Icons.person_outline), selectedIcon: Icon(Icons.person), label: 'Profile'),
        ];

        final safeIdx = _index >= pages.length ? 0 : _index;

        return Scaffold(
          appBar: AppBar(
            title: const Text('DIS Manager'),
            actions: [
              IconButton(
                icon: const Icon(Icons.notifications_outlined),
                onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const NotificationsScreen())),
              ),
            ],
          ),
          drawer: Drawer(
            child: SafeArea(
              child: ListView(
                padding: EdgeInsets.zero,
                children: [
                  DrawerHeader(
                    decoration: const BoxDecoration(color: AppTheme.primary),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      mainAxisAlignment: MainAxisAlignment.end,
                      children: [
                        Text(SessionManager.fullName, style: const TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.w700)),
                        const SizedBox(height: 4),
                        Text('RBAC v${SessionManager.permVersion}', style: const TextStyle(color: Colors.white70, fontSize: 12)),
                      ],
                    ),
                  ),
                  ListTile(
                    leading: const Icon(Icons.emoji_events_outlined),
                    title: const Text('My Performance & Rewards'),
                    onTap: () {
                      Navigator.pop(context);
                      Navigator.push(context, MaterialPageRoute(builder: (_) => const RewardsScreen()));
                    },
                  ),
                  if (canProducts)
                    ListTile(
                      leading: const Icon(Icons.inventory_2_outlined),
                      title: const Text('Products & Inventory'),
                      onTap: () {
                        Navigator.pop(context);
                        Navigator.push(context, MaterialPageRoute(builder: (_) => const ProductsScreen()));
                      },
                    ),
                  if (canOrders)
                    ListTile(
                      leading: const Icon(Icons.local_shipping_outlined),
                      title: const Text('Hardware Orders'),
                      onTap: () {
                        Navigator.pop(context);
                        Navigator.push(context, MaterialPageRoute(builder: (_) => const OrdersScreen()));
                      },
                    ),
                  if (canAmc)
                    ListTile(
                      leading: const Icon(Icons.verified_user_outlined),
                      title: const Text('AMC Plans'),
                      onTap: () {
                        Navigator.pop(context);
                        Navigator.push(context, MaterialPageRoute(builder: (_) => const AmcPlansScreen()));
                      },
                    ),
                  if (canUsers)
                    ListTile(
                      leading: const Icon(Icons.people_outline),
                      title: const Text('Clients / Users'),
                      onTap: () {
                        Navigator.pop(context);
                        Navigator.push(context, MaterialPageRoute(builder: (_) => const UsersScreen()));
                      },
                    ),
                ],
              ),
            ),
          ),
          body: pages[safeIdx],
          bottomNavigationBar: NavigationBar(
            selectedIndex: safeIdx,
            onDestinationSelected: (i) => setState(() => _index = i),
            destinations: navItems,
          ),
        );
      },
    );
  }
}

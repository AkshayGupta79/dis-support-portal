import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import '../../core/session_manager.dart';
import '../amc/amc_plans_screen.dart';
import '../products/orders_screen.dart';
import '../tickets/ticket_detail_screen.dart';

class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({super.key});

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  String _filter = 'all';
  bool _loading = true;
  List<Map<String, dynamic>> _items = [];

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final res = await ApiClient.instance.get(
        '/notifications/index.php',
        query: {'filter': _filter, 'limit': '50'},
      );
      final data = res.data as Map<String, dynamic>;
      setState(() {
        _items = ((data['notifications'] as List?) ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .toList();
      });
      await SessionManager.instance.refreshUnreadCount();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(e.toString()), backgroundColor: AppTheme.danger),
        );
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _markAllRead() async {
    await ApiClient.instance.post('/notifications/read.php', body: {'mark_all': 1});
    _load();
  }

  Future<void> _clearAll() async {
    await ApiClient.instance.delete('/notifications/delete.php', body: {'clear_all': 1});
    _load();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Notifications'),
        actions: [
          IconButton(
            icon: const Icon(Icons.done_all),
            tooltip: 'Mark all read',
            onPressed: _markAllRead,
          ),
          IconButton(
            icon: const Icon(Icons.delete_sweep_outlined),
            tooltip: 'Clear all',
            onPressed: _clearAll,
          ),
        ],
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 10, 16, 6),
            child: Row(
              children: [
                ChoiceChip(
                  label: const Text('All'),
                  selected: _filter == 'all',
                  onSelected: (_) {
                    setState(() => _filter = 'all');
                    _load();
                  },
                ),
                const SizedBox(width: 8),
                ChoiceChip(
                  label: const Text('Unread'),
                  selected: _filter == 'unread',
                  onSelected: (_) {
                    setState(() => _filter = 'unread');
                    _load();
                  },
                ),
              ],
            ),
          ),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : _items.isEmpty
                    ? const Center(child: Text('No notifications.'))
                    : RefreshIndicator(
                        onRefresh: _load,
                        child: ListView.builder(
                          padding: const EdgeInsets.all(14),
                          itemCount: _items.length,
                          itemBuilder: (_, i) {
                            final n = _items[i];
                            final sno = int.tryParse('${n['sno']}') ?? 0;
                            final unread = (int.tryParse('${n['is_read'] ?? 0}') ?? 0) == 0;
                            return Card(
                              color: unread ? const Color(0xFFF0F4FF) : Colors.white,
                              margin: const EdgeInsets.only(bottom: 8),
                              child: ListTile(
                                title: Text(
                                  (n['title'] ?? '').toString(),
                                  style: TextStyle(
                                    fontWeight: unread ? FontWeight.w700 : FontWeight.w500,
                                  ),
                                ),
                                subtitle: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text((n['message'] ?? '').toString()),
                                    const SizedBox(height: 4),
                                    Text(
                                      (n['date_time'] ?? '').toString(),
                                      style: TextStyle(fontSize: 11, color: Colors.grey.shade600),
                                    ),
                                  ],
                                ),
                                onTap: () async {
                                  if (unread && sno > 0) {
                                    await ApiClient.instance.post(
                                      '/notifications/read.php',
                                      body: {'sno': sno},
                                    );
                                  }
                                  if (!context.mounted) return;
                                  final link = (n['link'] ?? '').toString();
                                  final tidMatch = RegExp(r'ticket_id=([^&]+)').firstMatch(link);
                                  if (tidMatch != null) {
                                    final tid = Uri.decodeComponent(tidMatch.group(1)!);
                                    await Navigator.of(context).push(
                                      MaterialPageRoute(builder: (_) => TicketDetailScreen(ticketId: tid)),
                                    );
                                  } else if (link.contains('orders.php')) {
                                    await Navigator.of(context).push(
                                      MaterialPageRoute(builder: (_) => const OrdersScreen()),
                                    );
                                  } else if (link.contains('amc_plans.php')) {
                                    await Navigator.of(context).push(
                                      MaterialPageRoute(builder: (_) => const AmcPlansScreen()),
                                    );
                                  }
                                  _load();
                                },
                                trailing: IconButton(
                                  icon: const Icon(Icons.close, size: 18),
                                  onPressed: () async {
                                    await ApiClient.instance.delete(
                                      '/notifications/delete.php',
                                      body: {'sno': sno},
                                    );
                                    _load();
                                  },
                                ),
                              ),
                            );
                          },
                        ),
                      ),
          ),
        ],
      ),
    );
  }
}

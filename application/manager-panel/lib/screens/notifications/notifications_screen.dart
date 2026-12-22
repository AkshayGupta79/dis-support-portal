import 'package:material_ui/material_ui.dart';
import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import '../tickets/ticket_detail_screen.dart';

class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({super.key});

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  bool _loading = true;
  List<dynamic> _items = [];
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await ApiClient.get('/notifications/index.php', {'limit': '50'});
      if (res is List) _items = res;
    } catch (e) {
      _error = e.toString();
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  String? _extractTicketId(String link, String body) {
    final m1 = RegExp(r'ticket_id=([^&\s]+)').firstMatch(link);
    if (m1 != null) return Uri.decodeComponent(m1.group(1)!);
    final m2 = RegExp(r'(DIS-[A-Z0-9-]+|TKT-[A-Z0-9-]+)', caseSensitive: false).firstMatch(body);
    return m2?.group(1);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Notifications')),
      body: RefreshIndicator(
        onRefresh: _load,
        child: _loading
            ? const Center(child: CircularProgressIndicator())
            : _error != null
                ? ListView(padding: const EdgeInsets.all(20), children: [Text(_error!, style: const TextStyle(color: AppTheme.danger))])
                : _items.isEmpty
                    ? ListView(padding: const EdgeInsets.all(24), children: const [Center(child: Text('No notifications yet.'))])
                    : ListView.builder(
                        padding: const EdgeInsets.all(16),
                        itemCount: _items.length,
                        itemBuilder: (_, idx) {
                          final n = _items[idx] as Map<String, dynamic>;
                          final title = '${n['title'] ?? 'Alert'}';
                          final body = '${n['message'] ?? n['body'] ?? ''}';
                          final link = '${n['link'] ?? ''}';
                          final tid = _extractTicketId(link, body);
                          return Padding(
                            padding: const EdgeInsets.only(bottom: 10),
                            child: Card(
                              child: ListTile(
                                leading: const Icon(Icons.notifications_outlined, color: AppTheme.primary),
                                title: Text(title, style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14)),
                                subtitle: Text(body, style: const TextStyle(fontSize: 12)),
                                trailing: tid != null ? const Icon(Icons.chevron_right) : null,
                                onTap: tid != null
                                    ? () => Navigator.push(context, MaterialPageRoute(builder: (_) => TicketDetailScreen(ticketId: tid)))
                                    : null,
                              ),
                            ),
                          );
                        },
                      ),
      ),
    );
  }
}

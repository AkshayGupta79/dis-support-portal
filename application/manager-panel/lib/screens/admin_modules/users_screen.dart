import 'package:material_ui/material_ui.dart';
import '../../core/api_client.dart';
import '../../core/app_theme.dart';

class UsersScreen extends StatefulWidget {
  const UsersScreen({super.key});

  @override
  State<UsersScreen> createState() => _UsersScreenState();
}

class _UsersScreenState extends State<UsersScreen> {
  bool _loading = true;
  List<dynamic> _users = [];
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
      final res = await ApiClient.get('/admin/users.php', {'limit': '50'});
      if (res is List) _users = res;
    } catch (e) {
      _error = e.toString();
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Clients / Users')),
      body: RefreshIndicator(
        onRefresh: _load,
        child: _loading
            ? const Center(child: CircularProgressIndicator())
            : _error != null
                ? ListView(padding: const EdgeInsets.all(20), children: [Text(_error!, style: const TextStyle(color: AppTheme.danger))])
                : ListView.builder(
                    padding: const EdgeInsets.all(16),
                    itemCount: _users.length,
                    itemBuilder: (_, idx) {
                      final u = _users[idx] as Map<String, dynamic>;
                      return Padding(
                        padding: const EdgeInsets.only(bottom: 10),
                        child: Card(
                          child: ListTile(
                            leading: CircleAvatar(
                              backgroundColor: AppTheme.primarySoft,
                              child: Text('${u['fname'] ?? 'U'}'.substring(0, 1).toUpperCase(), style: const TextStyle(color: AppTheme.primary)),
                            ),
                            title: Text('${u['fname'] ?? ''} ${u['lname'] ?? ''}'.trim(), style: const TextStyle(fontWeight: FontWeight.w600)),
                            subtitle: Text('${u['email'] ?? ''} • ${u['mobile'] ?? ''}'),
                            trailing: StatusTag(label: '${u['type'] ?? 'user'}', color: AppTheme.info),
                          ),
                        ),
                      );
                    },
                  ),
      ),
    );
  }
}

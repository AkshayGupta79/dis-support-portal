import 'package:material_ui/material_ui.dart';
import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import '../../core/session_manager.dart';

class AmcPlansScreen extends StatefulWidget {
  const AmcPlansScreen({super.key});

  @override
  State<AmcPlansScreen> createState() => _AmcPlansScreenState();
}

class _AmcPlansScreenState extends State<AmcPlansScreen> {
  bool _loading = true;
  List<dynamic> _plans = [];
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
      final res = await ApiClient.get('/manager/amc_plans.php');
      if (res is List) _plans = res;
    } catch (e) {
      _error = e.toString();
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _showCreateDialog() async {
    final nameCtrl = TextEditingController();
    final priceCtrl = TextEditingController();
    final callsCtrl = TextEditingController(text: '12');
    final ok = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        title: const Text('New AMC Plan'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(controller: nameCtrl, decoration: const InputDecoration(labelText: 'Plan Name *')),
            const SizedBox(height: 10),
            TextField(controller: priceCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Price (INR) *')),
            const SizedBox(height: 10),
            TextField(controller: callsCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Call Limit')),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
          ElevatedButton(onPressed: () => Navigator.pop(context, true), child: const Text('Create')),
        ],
      ),
    );
    if (ok == true && nameCtrl.text.trim().isNotEmpty) {
      try {
        await ApiClient.post('/manager/amc_plans.php', {
          'action': 'create',
          'plan_name': nameCtrl.text.trim(),
          'price': double.tryParse(priceCtrl.text.trim()) ?? 0,
          'call_limit': int.tryParse(callsCtrl.text.trim()) ?? 12,
        });
        await _load();
      } catch (e) {
        if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final canCreate = SessionManager.can('amc_plans', 'create');
    return Scaffold(
      appBar: AppBar(title: const Text('AMC Plans')),
      floatingActionButton: canCreate
          ? FloatingActionButton(
              backgroundColor: AppTheme.primary,
              foregroundColor: Colors.white,
              onPressed: _showCreateDialog,
              child: const Icon(Icons.add),
            )
          : null,
      body: RefreshIndicator(
        onRefresh: _load,
        child: _loading
            ? const Center(child: CircularProgressIndicator())
            : _error != null
                ? ListView(padding: const EdgeInsets.all(20), children: [Text(_error!, style: const TextStyle(color: AppTheme.danger))])
                : ListView.builder(
                    padding: const EdgeInsets.all(16),
                    itemCount: _plans.length,
                    itemBuilder: (_, idx) {
                      final p = _plans[idx] as Map<String, dynamic>;
                      final active = '${p['status']}' == '1';
                      return Padding(
                        padding: const EdgeInsets.only(bottom: 10),
                        child: Card(
                          child: ListTile(
                            title: Text('${p['plan_name'] ?? ''}', style: const TextStyle(fontWeight: FontWeight.w600)),
                            subtitle: Text('₹${p['price'] ?? 0} • ${p['call_limit'] ?? 0} calls • ${p['duration_days'] ?? 365} days'),
                            trailing: StatusTag(label: active ? 'ACTIVE' : 'INACTIVE', color: active ? AppTheme.success : AppTheme.lightSubtext),
                          ),
                        ),
                      );
                    },
                  ),
      ),
    );
  }
}

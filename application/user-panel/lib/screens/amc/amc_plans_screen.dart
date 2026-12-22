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
  bool _subscribing = false;
  String? _error;
  Map<String, dynamic> _sub = {};
  List<Map<String, dynamic>> _plans = [];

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
      final res = await ApiClient.instance.get('/amc/plans.php');
      final data = res.data as Map<String, dynamic>;
      setState(() {
        _sub = (data['subscription'] as Map<String, dynamic>?) ?? {};
        _plans = ((data['plans'] as List?) ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .toList();
      });
    } catch (e) {
      setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _subscribe(Map<String, dynamic> plan) async {
    final pid = int.tryParse('${plan['id']}') ?? 0;
    if (pid <= 0) return;
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Confirm AMC Plan'),
        content: Text(
          'Activate ${plan['plan_name']} (${plan['call_limit']} calls / ${plan['duration_days']} days) for ₹${plan['price']}?',
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          ElevatedButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Pay & Activate')),
        ],
      ),
    );
    if (ok != true) return;
    setState(() => _subscribing = true);
    try {
      await ApiClient.instance.post('/amc/subscribe.php', body: {'plan_id': pid});
      await SessionManager.instance.refreshMe();
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('${plan['plan_name']} activated!')),
      );
      _load();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.toString()), backgroundColor: AppTheme.danger),
      );
    } finally {
      if (mounted) setState(() => _subscribing = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final active = _sub['is_amc_active'] == true;
    final rem = int.tryParse('${_sub['remaining_calls'] ?? 0}') ?? 0;
    final total = int.tryParse('${_sub['total_calls'] ?? 0}') ?? 0;

    return Scaffold(
      appBar: AppBar(title: const Text('AMC Plans & Coverage')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(_error!),
                      const SizedBox(height: 10),
                      ElevatedButton(onPressed: _load, child: const Text('Retry')),
                    ],
                  ),
                )
              : RefreshIndicator(
                  onRefresh: _load,
                  child: ListView(
                    padding: const EdgeInsets.all(16),
                    children: [
                      Card(
                        child: Padding(
                          padding: const EdgeInsets.all(16),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                children: [
                                  const Text('Current Subscription', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
                                  AppTheme.statusTag(
                                    active ? 'ACTIVE' : (_sub['status'] ?? 'NONE').toString().toUpperCase(),
                                    active ? AppTheme.primary : AppTheme.warning,
                                  ),
                                ],
                              ),
                              const SizedBox(height: 8),
                              Text(
                                '${_sub['plan_name'] ?? 'Non-AMC'}',
                                style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700),
                              ),
                              const SizedBox(height: 4),
                              Text(
                                total > 0
                                    ? '$rem of $total Calls Left • Valid till ${_sub['valid_till'] ?? 'N/A'}'
                                    : 'No active AMC call pool. Subscribe below to unlock ₹0 service calls.',
                                style: TextStyle(
                                  fontSize: 13,
                                  color: Colors.grey.shade600,
                                  fontFeatures: AppTheme.tabularNums,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                      const SizedBox(height: 18),
                      const Text('Available Annual Plans', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
                      const SizedBox(height: 10),
                      ..._plans.map((p) => Card(
                            margin: const EdgeInsets.only(bottom: 12),
                            child: Padding(
                              padding: const EdgeInsets.all(16),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Row(
                                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                    children: [
                                      Expanded(
                                        child: Text(
                                          (p['plan_name'] ?? '').toString(),
                                          style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15),
                                        ),
                                      ),
                                      Text(
                                        '₹${p['price']}',
                                        style: const TextStyle(
                                          fontWeight: FontWeight.w800,
                                          fontSize: 17,
                                          color: AppTheme.primary,
                                          fontFeatures: AppTheme.tabularNums,
                                        ),
                                      ),
                                    ],
                                  ),
                                  const SizedBox(height: 6),
                                  Text(
                                    '${p['call_limit']} Support Calls • ${p['duration_days']} Days • ${p['product_scope'] ?? 'All Hardware'}',
                                    style: TextStyle(fontSize: 12.5, color: Colors.grey.shade600, fontFeatures: AppTheme.tabularNums),
                                  ),
                                  if ((p['description'] ?? '').toString().isNotEmpty) ...[
                                    const SizedBox(height: 6),
                                    Text((p['description'] ?? '').toString(), style: const TextStyle(fontSize: 13)),
                                  ],
                                  const SizedBox(height: 12),
                                  SizedBox(
                                    width: double.infinity,
                                    child: ElevatedButton(
                                      onPressed: _subscribing ? null : () => _subscribe(p),
                                      child: Text(active ? 'Renew / Switch Plan' : 'Buy AMC Plan'),
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          )),
                    ],
                  ),
                ),
    );
  }
}

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import '../../core/session_manager.dart';
import '../../widgets/repair_step_bar.dart';
import '../amc/amc_plans_screen.dart';
import '../tickets/create_ticket_screen.dart';
import '../tickets/ticket_detail_screen.dart';

class DashboardScreen extends StatefulWidget {
  final VoidCallback onViewAllTickets;
  final VoidCallback onOpenStore;

  const DashboardScreen({
    super.key,
    required this.onViewAllTickets,
    required this.onOpenStore,
  });

  @override
  State<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends State<DashboardScreen> {
  bool _loading = true;
  String? _error;
  Map<String, dynamic> _amc = {};
  Map<String, dynamic> _kpis = {};
  List<Map<String, dynamic>> _recent = [];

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
      final res = await ApiClient.instance.get('/dashboard/summary.php');
      final data = res.data as Map<String, dynamic>;
      setState(() {
        _amc = (data['amc_plan'] as Map<String, dynamic>?) ?? {};
        _kpis = (data['kpis'] as Map<String, dynamic>?) ?? {};
        _recent = ((data['recent_tickets'] as List?) ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .toList();
      });
      await SessionManager.instance.refreshUnreadCount();
    } catch (e) {
      setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) {
      return const Center(child: CircularProgressIndicator());
    }
    if (_error != null) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Icon(Icons.cloud_off, size: 44, color: Colors.grey),
              const SizedBox(height: 10),
              Text(_error!, textAlign: TextAlign.center),
              const SizedBox(height: 12),
              ElevatedButton(onPressed: _load, child: const Text('Retry')),
            ],
          ),
        ),
      );
    }

    final isAmc = _amc['is_amc_active'] == true;
    final planName = (_amc['plan_name'] ?? 'Non-AMC').toString();
    final rem = int.tryParse('${_amc['remaining_calls'] ?? 0}') ?? 0;
    final total = int.tryParse('${_amc['total_calls'] ?? 0}') ?? 0;
    final validTill = (_amc['valid_till'] ?? '').toString();

    return RefreshIndicator(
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
                    children: [
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'Welcome, ${SessionManager.instance.fullName}',
                              style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700),
                            ),
                            const SizedBox(height: 2),
                            Text(
                              'Track service calls, AMC balance & orders',
                              style: TextStyle(color: Colors.grey.shade600, fontSize: 12.5),
                            ),
                          ],
                        ),
                      ),
                      ElevatedButton.icon(
                        onPressed: () async {
                          final created = await Navigator.of(context).push<bool>(
                            MaterialPageRoute(builder: (_) => const CreateTicketScreen()),
                          );
                          if (created == true) _load();
                        },
                        icon: const Icon(Icons.add, size: 18),
                        label: const Text('New Ticket'),
                      ),
                    ],
                  ),
                  const Divider(height: 22),
                  Row(
                    children: [
                      Container(
                        padding: const EdgeInsets.all(9),
                        decoration: BoxDecoration(
                          color: (isAmc ? AppTheme.primary : AppTheme.warning).withValues(alpha: 0.12),
                          borderRadius: BorderRadius.circular(8),
                        ),
                        child: Icon(
                          isAmc ? Icons.verified_user_outlined : Icons.shield_outlined,
                          color: isAmc ? AppTheme.primary : AppTheme.warning,
                          size: 20,
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              children: [
                                Expanded(
                                  child: Text(
                                    planName,
                                    style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14),
                                  ),
                                ),
                                AppTheme.statusTag(
                                  isAmc ? '$rem of $total Calls Left' : 'Pay-Per-Call',
                                  isAmc ? AppTheme.primary : AppTheme.warning,
                                ),
                              ],
                            ),
                            const SizedBox(height: 3),
                            Text(
                              isAmc
                                  ? 'Valid till $validTill • FRT ${_amc['frt_sla_hours'] ?? 12}h'
                                  : 'AMC expired or 0 calls left • Renew for ₹0 calls',
                              style: TextStyle(
                                fontSize: 12,
                                color: Colors.grey.shade600,
                                fontFeatures: AppTheme.tabularNums,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                  if (!isAmc || rem <= 1) ...[
                    const SizedBox(height: 12),
                    SizedBox(
                      width: double.infinity,
                      child: OutlinedButton.icon(
                        onPressed: () async {
                          await Navigator.of(context).push(
                            MaterialPageRoute(builder: (_) => const AmcPlansScreen()),
                          );
                          _load();
                        },
                        icon: const Icon(Icons.autorenew, size: 17),
                        label: Text(isAmc ? 'Renew / Upgrade AMC Plan' : 'Buy AMC Plan'),
                      ),
                    ),
                  ],
                ],
              ),
            ),
          ),
          const SizedBox(height: 14),
          GridView.count(
            crossAxisCount: 2,
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            crossAxisSpacing: 10,
            mainAxisSpacing: 10,
            childAspectRatio: 1.85,
            children: [
              _kpiCard('Total Tickets', _kpis['total_count'] ?? 0, AppTheme.info, Icons.confirmation_number_outlined),
              _kpiCard('Pending', _kpis['pending_count'] ?? 0, AppTheme.danger, Icons.schedule),
              _kpiCard('Active', _kpis['active_count'] ?? 0, AppTheme.warning, Icons.build_circle_outlined),
              _kpiCard('Closed', _kpis['closed_count'] ?? 0, AppTheme.primary, Icons.check_circle_outline),
            ],
          ),
          const SizedBox(height: 18),
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              const Text('Active Tickets', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
              Row(
                children: [
                  TextButton(onPressed: widget.onOpenStore, child: const Text('Store')),
                  TextButton(onPressed: widget.onViewAllTickets, child: const Text('View All')),
                ],
              ),
            ],
          ),
          if (_recent.isEmpty)
            Card(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Column(
                  children: [
                    Icon(Icons.task_alt, size: 36, color: Colors.grey.shade400),
                    const SizedBox(height: 8),
                    Text('No active tickets right now.', style: TextStyle(color: Colors.grey.shade600)),
                  ],
                ),
              ),
            )
          else
            ..._recent.map((t) {
              final tid = (t['ticket_id'] ?? '').toString();
              final step = int.tryParse((t['repair_step'] ?? 1).toString()) ?? 1;
              final brandModel = '${t['device_brand'] ?? ''} ${t['device_model'] ?? ''}'.trim();
              final stage = (t['call_type_name'] ?? 'Open').toString();
              return Card(
                margin: const EdgeInsets.only(bottom: 10),
                child: InkWell(
                  borderRadius: BorderRadius.circular(10),
                  onTap: () async {
                    await Navigator.of(context).push(
                      MaterialPageRoute(builder: (_) => TicketDetailScreen(ticketId: tid)),
                    );
                    _load();
                  },
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Text(tid, style: const TextStyle(fontWeight: FontWeight.w700, color: AppTheme.primary)),
                            AppTheme.statusTag(stage, AppTheme.info),
                          ],
                        ),
                        const SizedBox(height: 6),
                        Text(
                          brandModel.isEmpty ? (t['hardware_category'] ?? 'Device').toString() : brandModel,
                          style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600),
                        ),
                        const SizedBox(height: 10),
                        RepairStepBar(currentStep: step, compact: true),
                      ],
                    ),
                  ),
                ),
              );
            }),
        ],
      ),
    );
  }

  Widget _kpiCard(String label, dynamic value, Color color, IconData icon) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Row(
          children: [
            Container(
              width: 38,
              height: 38,
              decoration: BoxDecoration(
                color: color.withValues(alpha: 0.12),
                borderRadius: BorderRadius.circular(8),
              ),
              child: Icon(icon, color: color, size: 20),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Text(
                    '$value',
                    style: TextStyle(
                      fontSize: 20,
                      fontWeight: FontWeight.w800,
                      color: color,
                      fontFeatures: AppTheme.tabularNums,
                    ),
                  ),
                  Text(
                    label,
                    style: TextStyle(fontSize: 11.5, color: Colors.grey.shade600, fontWeight: FontWeight.w500),
                    overflow: TextOverflow.ellipsis,
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

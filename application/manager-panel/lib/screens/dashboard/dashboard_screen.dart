import 'package:material_ui/material_ui.dart';
import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import '../../core/session_manager.dart';
import '../rewards/rewards_screen.dart';
import '../tickets/ticket_detail_screen.dart';

class DashboardScreen extends StatefulWidget {
  const DashboardScreen({super.key});

  @override
  State<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends State<DashboardScreen> {
  bool _loading = true;
  Map<String, dynamic> _summary = {};
  Map<String, dynamic> _rewards = {};
  List<dynamic> _priorityTickets = [];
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
      final results = await Future.wait([
        ApiClient.get('/dashboard/summary.php'),
        ApiClient.get('/manager/me.php'),
        ApiClient.get('/tickets/index.php', {'scope': 'my', 'status': 'active', 'limit': '8'}),
      ]);
      if (results[0] is Map<String, dynamic>) {
        _summary = results[0] as Map<String, dynamic>;
      }
      if (results[1] is Map<String, dynamic>) {
        final me = results[1] as Map<String, dynamic>;
        _rewards = Map<String, dynamic>.from(me['rewards_summary'] ?? {});
        await SessionManager.updatePermissions(
          profile: Map<String, dynamic>.from(me['profile'] ?? {}),
          effectivePermissions: Map<String, dynamic>.from(me['effective_permissions'] ?? {}),
          permVersion: int.tryParse('${me['perm_version'] ?? 1}') ?? 1,
        );
      }
      if (results[2] is List) {
        _priorityTickets = results[2] as List;
      }
    } catch (e) {
      _error = e.toString();
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final counts = (_summary['tickets'] is Map) ? Map<String, dynamic>.from(_summary['tickets']) : _summary;
    return RefreshIndicator(
      onRefresh: _load,
      child: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                if (_error != null) ...[
                  Text(_error!, style: const TextStyle(color: AppTheme.danger)),
                  const SizedBox(height: 12),
                ],
                Text(
                  'Welcome, ${SessionManager.fullName}',
                  style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700),
                ),
                const SizedBox(height: 12),
                GridView.count(
                  crossAxisCount: 2,
                  shrinkWrap: true,
                  physics: const NeverScrollableScrollPhysics(),
                  mainAxisSpacing: 10,
                  crossAxisSpacing: 10,
                  childAspectRatio: 1.7,
                  children: [
                    _kpi('Open Tickets', '${counts['open'] ?? counts['active'] ?? 0}', AppTheme.primary),
                    _kpi('Pending Accept', '${counts['pending'] ?? 0}', AppTheme.warning),
                    _kpi('Closed', '${counts['closed'] ?? 0}', AppTheme.success),
                    _kpi('Total', '${counts['total'] ?? 0}', AppTheme.info),
                  ],
                ),
                const SizedBox(height: 14),
                Card(
                  child: InkWell(
                    borderRadius: BorderRadius.circular(10),
                    onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const RewardsScreen())),
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            mainAxisAlignment: MainAxisAlignment.spaceBetween,
                            children: [
                              const Text('My Performance & Rewards', style: TextStyle(fontSize: 15, fontWeight: FontWeight.w700)),
                              StatusTag(label: '${_rewards['reward_points'] ?? 0} pts', color: AppTheme.primary),
                            ],
                          ),
                          const SizedBox(height: 12),
                          Row(
                            mainAxisAlignment: MainAxisAlignment.spaceBetween,
                            children: [
                              _miniStat('Completed', '${_rewards['completed_calls'] ?? 0}'),
                              _miniStat('Online Solve', '${_rewards['online_solve_pct'] ?? 0}%'),
                              _miniStat('CSAT Avg', '${_rewards['csat_avg'] ?? 0.0}'),
                            ],
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
                const SizedBox(height: 18),
                const Text('Priority Assigned Tickets', style: TextStyle(fontSize: 15, fontWeight: FontWeight.w700)),
                const SizedBox(height: 8),
                if (_priorityTickets.isEmpty)
                  const Card(
                    child: Padding(
                      padding: EdgeInsets.all(20),
                      child: Text('No active assigned tickets right now.'),
                    ),
                  )
                else
                  ..._priorityTickets.map((t) {
                    final tid = '${t['ticket_id'] ?? ''}';
                    final triage = '${t['triage_status'] ?? 'pending_accept'}';
                    return Padding(
                      padding: const EdgeInsets.only(bottom: 10),
                      child: Card(
                        child: ListTile(
                          minVerticalPadding: 12,
                          title: Text('$tid • ${t['device_model'] ?? t['subject'] ?? 'Support Ticket'}', style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14)),
                          subtitle: Text('${t['u_fname'] ?? ''} ${t['u_lname'] ?? ''} • ${t['priority'] ?? 'NORMAL'}', style: const TextStyle(fontSize: 12)),
                          trailing: StatusTag(
                            label: triage.replaceAll('_', ' ').toUpperCase(),
                            color: triage == 'accepted' ? AppTheme.success : AppTheme.warning,
                          ),
                          onTap: () => Navigator.push(
                            context,
                            MaterialPageRoute(builder: (_) => TicketDetailScreen(ticketId: tid)),
                          ).then((_) => _load()),
                        ),
                      ),
                    );
                  }),
              ],
            ),
    );
  }

  Widget _kpi(String label, String val, Color color) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Text(label, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600)),
            Text(val, style: AppTheme.tabularNumbers.copyWith(fontSize: 22, color: color)),
          ],
        ),
      ),
    );
  }

  Widget _miniStat(String label, String val) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: const TextStyle(fontSize: 11, color: AppTheme.lightSubtext)),
        const SizedBox(height: 2),
        Text(val, style: AppTheme.tabularNumbers.copyWith(fontSize: 16)),
      ],
    );
  }
}

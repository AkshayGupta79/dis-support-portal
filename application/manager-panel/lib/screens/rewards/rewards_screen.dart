import 'package:material_ui/material_ui.dart';
import '../../core/api_client.dart';
import '../../core/app_theme.dart';

class RewardsScreen extends StatefulWidget {
  const RewardsScreen({super.key});

  @override
  State<RewardsScreen> createState() => _RewardsScreenState();
}

class _RewardsScreenState extends State<RewardsScreen> {
  bool _loading = true;
  String? _error;
  Map<String, dynamic> _data = {};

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
      final res = await ApiClient.get('/manager/rewards.php');
      if (res is Map<String, dynamic>) {
        _data = res;
      }
    } catch (e) {
      _error = e.toString();
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final milestones = (_data['milestones'] as List?) ?? [];
    return Scaffold(
      appBar: AppBar(title: const Text('My Performance & Rewards')),
      body: RefreshIndicator(
        onRefresh: _load,
        child: _loading
            ? const Center(child: CircularProgressIndicator())
            : _error != null
                ? ListView(
                    padding: const EdgeInsets.all(20),
                    children: [Text(_error!, style: const TextStyle(color: AppTheme.danger))],
                  )
                : ListView(
                    padding: const EdgeInsets.all(16),
                    children: [
                      GridView.count(
                        crossAxisCount: 2,
                        shrinkWrap: true,
                        physics: const NeverScrollableScrollPhysics(),
                        mainAxisSpacing: 12,
                        crossAxisSpacing: 12,
                        childAspectRatio: 1.55,
                        children: [
                          _kpiCard('Completed Calls', '${_data['completed_calls'] ?? 0}', Icons.check_circle_outline, AppTheme.success),
                          _kpiCard('Online Solve %', '${_data['online_solve_pct'] ?? 0}%', Icons.bolt_rounded, AppTheme.primary),
                          _kpiCard('CSAT Avg', '${_data['csat_avg'] ?? 0.0} / 5', Icons.star_outline_rounded, AppTheme.warning),
                          _kpiCard('Reward Points', '${_data['reward_points'] ?? 0} pts', Icons.emoji_events_outlined, AppTheme.info),
                        ],
                      ),
                      const SizedBox(height: 20),
                      const Text('Milestone History', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
                      const SizedBox(height: 10),
                      if (milestones.isEmpty)
                        const Card(
                          child: Padding(
                            padding: EdgeInsets.all(20),
                            child: Text('No reward milestones logged yet.'),
                          ),
                        )
                      else
                        ...milestones.map((m) {
                          final pts = int.tryParse('${m['points'] ?? 0}') ?? 0;
                          return Padding(
                            padding: const EdgeInsets.only(bottom: 10),
                            child: Card(
                              child: ListTile(
                                leading: CircleAvatar(
                                  backgroundColor: AppTheme.primary.withValues(alpha: 0.12),
                                  child: const Icon(Icons.stars_rounded, color: AppTheme.primary),
                                ),
                                title: Text('${m['description'] ?? m['event_type'] ?? 'Reward'}', style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14)),
                                subtitle: Text('Ticket: ${m['ticket_id'] ?? '-'} • ${m['created_at'] ?? ''}', style: const TextStyle(fontSize: 12)),
                                trailing: StatusTag(label: '+$pts pts', color: AppTheme.success),
                              ),
                            ),
                          );
                        }),
                    ],
                  ),
      ),
    );
  }

  Widget _kpiCard(String title, String value, IconData icon, Color color) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Row(
              children: [
                Icon(icon, size: 18, color: color),
                const SizedBox(width: 6),
                Expanded(
                  child: Text(title, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600), overflow: TextOverflow.ellipsis),
                ),
              ],
            ),
            Text(value, style: AppTheme.tabularNumbers.copyWith(fontSize: 22)),
          ],
        ),
      ),
    );
  }
}

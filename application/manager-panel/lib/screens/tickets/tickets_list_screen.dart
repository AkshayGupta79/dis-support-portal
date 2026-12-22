import 'package:material_ui/material_ui.dart';
import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import 'ticket_detail_screen.dart';

class TicketsListScreen extends StatefulWidget {
  const TicketsListScreen({super.key});

  @override
  State<TicketsListScreen> createState() => _TicketsListScreenState();
}

class _TicketsListScreenState extends State<TicketsListScreen> with SingleTickerProviderStateMixin {
  late TabController _tabCtrl;
  final List<String> _scopes = ['my', 'unassigned', 'others', 'all'];
  final _searchCtrl = TextEditingController();
  bool _loading = true;
  List<dynamic> _tickets = [];
  String? _error;

  @override
  void initState() {
    super.initState();
    _tabCtrl = TabController(length: _scopes.length, vsync: this);
    _tabCtrl.addListener(() {
      if (!_tabCtrl.indexIsChanging) _load();
    });
    _load();
  }

  @override
  void dispose() {
    _tabCtrl.dispose();
    _searchCtrl.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final scope = _scopes[_tabCtrl.index];
      final query = <String, String>{
        'scope': scope,
        'status': 'all',
        'limit': '50',
      };
      if (_searchCtrl.text.trim().isNotEmpty) {
        query['search'] = _searchCtrl.text.trim();
      }
      final res = await ApiClient.get('/tickets/index.php', query);
      if (res is List) {
        _tickets = res;
      }
    } catch (e) {
      _error = e.toString();
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Color _triageColor(String triage) {
    switch (triage) {
      case 'accepted':
        return AppTheme.success;
      case 'rejected':
        return AppTheme.danger;
      case 'online_solved':
        return AppTheme.primary;
      case 'field_visit':
        return AppTheme.info;
      default:
        return AppTheme.warning;
    }
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Material(
          color: Theme.of(context).cardTheme.color,
          child: TabBar(
            controller: _tabCtrl,
            indicatorColor: AppTheme.primary,
            labelColor: AppTheme.primary,
            tabs: const [
              Tab(text: 'My'),
              Tab(text: 'Unassigned'),
              Tab(text: 'Others'),
              Tab(text: 'All'),
            ],
          ),
        ),
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 6),
          child: TextField(
            controller: _searchCtrl,
            decoration: InputDecoration(
              hintText: 'Search ticket ID, client, device...',
              prefixIcon: const Icon(Icons.search),
              suffixIcon: IconButton(
                icon: const Icon(Icons.clear),
                onPressed: () {
                  _searchCtrl.clear();
                  _load();
                },
              ),
            ),
            onSubmitted: (_) => _load(),
          ),
        ),
        Expanded(
          child: RefreshIndicator(
            onRefresh: _load,
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : _error != null
                    ? ListView(
                        padding: const EdgeInsets.all(20),
                        children: [Text(_error!, style: const TextStyle(color: AppTheme.danger))],
                      )
                    : _tickets.isEmpty
                        ? ListView(
                            padding: const EdgeInsets.all(24),
                            children: const [Center(child: Text('No tickets in this queue.'))],
                          )
                        : ListView.builder(
                            padding: const EdgeInsets.all(16),
                            itemCount: _tickets.length,
                            itemBuilder: (_, idx) {
                              final t = _tickets[idx] as Map<String, dynamic>;
                              final tid = '${t['ticket_id'] ?? ''}';
                              final triage = '${t['triage_status'] ?? 'pending_accept'}';
                              final verifiedAt = '${t['charge_verified_at'] ?? ''}';
                              return Padding(
                                padding: const EdgeInsets.only(bottom: 10),
                                child: Card(
                                  child: InkWell(
                                    borderRadius: BorderRadius.circular(10),
                                    onTap: () => Navigator.push(
                                      context,
                                      MaterialPageRoute(builder: (_) => TicketDetailScreen(ticketId: tid)),
                                    ).then((_) => _load()),
                                    child: Padding(
                                      padding: const EdgeInsets.all(14),
                                      child: Column(
                                        crossAxisAlignment: CrossAxisAlignment.start,
                                        children: [
                                          Row(
                                            mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                            children: [
                                              Text(tid, style: AppTheme.tabularNumbers.copyWith(fontSize: 14, color: AppTheme.primary)),
                                              StatusTag(
                                                label: triage.replaceAll('_', ' ').toUpperCase(),
                                                color: _triageColor(triage),
                                              ),
                                            ],
                                          ),
                                          const SizedBox(height: 6),
                                          Text(
                                            '${t['device_model'] ?? t['subject'] ?? 'Hardware Issue'}',
                                            style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 15),
                                          ),
                                          const SizedBox(height: 4),
                                          Text(
                                            'Client: ${t['u_fname'] ?? ''} ${t['u_lname'] ?? ''} • Priority: ${t['priority'] ?? 'NORMAL'}',
                                            style: const TextStyle(fontSize: 12, color: AppTheme.lightSubtext),
                                          ),
                                          if (verifiedAt.isNotEmpty && verifiedAt != 'null') ...[
                                            const SizedBox(height: 8),
                                            const StatusTag(label: 'PAYMENT VERIFIED', color: AppTheme.success),
                                          ],
                                        ],
                                      ),
                                    ),
                                  ),
                                ),
                              );
                            },
                          ),
          ),
        ),
      ],
    );
  }
}

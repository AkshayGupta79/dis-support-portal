import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import 'create_ticket_screen.dart';
import 'ticket_detail_screen.dart';

class TicketsListScreen extends StatefulWidget {
  const TicketsListScreen({super.key});

  @override
  State<TicketsListScreen> createState() => _TicketsListScreenState();
}

class _TicketsListScreenState extends State<TicketsListScreen> {
  final _searchCtrl = TextEditingController();
  String _statusFilter = 'active';
  bool _loading = true;
  String? _error;
  List<Map<String, dynamic>> _tickets = [];

  static const List<Map<String, String>> _filters = [
    {'key': 'active', 'label': 'Active'},
    {'key': 'pending', 'label': 'Pending'},
    {'key': 'assigned', 'label': 'Assigned'},
    {'key': 'closed', 'label': 'Closed'},
    {'key': 'all', 'label': 'All'},
  ];

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _searchCtrl.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final query = <String, String>{
        'status': _statusFilter,
        'limit': '50',
      };
      if (_searchCtrl.text.trim().isNotEmpty) {
        query['search'] = _searchCtrl.text.trim();
      }
      final res = await ApiClient.instance.get('/tickets/index.php', query: query);
      setState(() {
        _tickets = ((res.data as List?) ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .toList();
      });
    } catch (e) {
      setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _deleteTicket(String ticketId) async {
    final confirm = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Delete Pending Ticket?'),
        content: Text('Delete $ticketId? Only pending unassigned tickets can be deleted.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          TextButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Delete', style: TextStyle(color: AppTheme.danger)),
          ),
        ],
      ),
    );
    if (confirm != true) return;
    try {
      await ApiClient.instance.delete('/tickets/delete.php', body: {'ticket_id': ticketId});
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Ticket deleted.')),
      );
      _load();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.toString()), backgroundColor: AppTheme.danger),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 14, 16, 8),
          child: Row(
            children: [
              Expanded(
                child: TextField(
                  controller: _searchCtrl,
                  decoration: InputDecoration(
                    hintText: 'Search ticket ID or device...',
                    prefixIcon: const Icon(Icons.search),
                    suffixIcon: _searchCtrl.text.isNotEmpty
                        ? IconButton(
                            icon: const Icon(Icons.clear),
                            onPressed: () {
                              _searchCtrl.clear();
                              _load();
                            },
                          )
                        : null,
                  ),
                  onSubmitted: (_) => _load(),
                ),
              ),
              const SizedBox(width: 10),
              FloatingActionButton.small(
                heroTag: 'tickets_add_fab',
                backgroundColor: AppTheme.primary,
                foregroundColor: Colors.white,
                elevation: 1,
                onPressed: () async {
                  final created = await Navigator.of(context).push<bool>(
                    MaterialPageRoute(builder: (_) => const CreateTicketScreen()),
                  );
                  if (created == true) _load();
                },
                child: const Icon(Icons.add),
              ),
            ],
          ),
        ),
        SizedBox(
          height: 44,
          child: ListView.separated(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 16),
            itemCount: _filters.length,
            separatorBuilder: (_, _) => const SizedBox(width: 8),
            itemBuilder: (_, i) {
              final f = _filters[i];
              final selected = f['key'] == _statusFilter;
              return ChoiceChip(
                label: Text(f['label']!),
                selected: selected,
                selectedColor: AppTheme.primary.withValues(alpha: 0.14),
                labelStyle: TextStyle(
                  fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
                  color: selected ? AppTheme.primary : Colors.grey.shade700,
                ),
                onSelected: (_) {
                  setState(() => _statusFilter = f['key']!);
                  _load();
                },
              );
            },
          ),
        ),
        const SizedBox(height: 8),
        Expanded(
          child: _loading
              ? const Center(child: CircularProgressIndicator())
              : _error != null
                  ? Center(
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Text(_error!, textAlign: TextAlign.center),
                          const SizedBox(height: 10),
                          ElevatedButton(onPressed: _load, child: const Text('Retry')),
                        ],
                      ),
                    )
                  : _tickets.isEmpty
                      ? Center(
                          child: Column(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Icon(Icons.confirmation_number_outlined, size: 48, color: Colors.grey.shade400),
                              const SizedBox(height: 8),
                              Text('No tickets found.', style: TextStyle(color: Colors.grey.shade600)),
                            ],
                          ),
                        )
                      : RefreshIndicator(
                          onRefresh: _load,
                          child: ListView.builder(
                            padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
                            itemCount: _tickets.length,
                            itemBuilder: (_, i) {
                              final t = _tickets[i];
                              final tid = (t['ticket_id'] ?? '').toString();
                              final status = int.tryParse((t['status'] ?? 0).toString()) ?? 0;
                              final priority = (t['priority'] ?? 'NORMAL').toString();
                              final stage = (t['call_type_name'] ?? AppTheme.statusLabel(status)).toString();
                              final device = '${t['device_brand'] ?? ''} ${t['device_model'] ?? ''}'.trim();
                              final sColor = AppTheme.statusColor(status);
                              return Card(
                                margin: const EdgeInsets.only(bottom: 10),
                                child: InkWell(
                                  borderRadius: BorderRadius.circular(16),
                                  onTap: () async {
                                    await Navigator.of(context).push(
                                      MaterialPageRoute(
                                        builder: (_) => TicketDetailScreen(ticketId: tid),
                                      ),
                                    );
                                    _load();
                                  },
                                  child: Padding(
                                    padding: const EdgeInsets.all(14),
                                    child: Row(
                                      children: [
                                        Container(
                                          width: 4,
                                          height: 58,
                                          decoration: BoxDecoration(
                                            color: sColor,
                                            borderRadius: BorderRadius.circular(4),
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
                                                      tid,
                                                      style: const TextStyle(
                                                        fontWeight: FontWeight.w700,
                                                        color: AppTheme.primary,
                                                        fontSize: 14.5,
                                                      ),
                                                    ),
                                                  ),
                                                  _badge(priority, AppTheme.priorityColor(priority)),
                                                ],
                                              ),
                                              const SizedBox(height: 4),
                                              Text(
                                                device.isEmpty
                                                    ? '${t['hardware_category'] ?? 'Hardware'} • ${t['service_mode'] ?? 'ON_SITE'}'
                                                    : '$device • ${t['service_mode'] ?? 'ON_SITE'}',
                                                style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w500),
                                              ),
                                              const SizedBox(height: 6),
                                              Row(
                                                children: [
                                                  _badge(stage, sColor),
                                                  const SizedBox(width: 8),
                                                  Text(
                                                    (t['date'] ?? '').toString(),
                                                    style: TextStyle(fontSize: 11, color: Colors.grey.shade600),
                                                  ),
                                                ],
                                              ),
                                            ],
                                          ),
                                        ),
                                        if (status == 0)
                                          IconButton(
                                            icon: const Icon(Icons.delete_outline, color: AppTheme.danger),
                                            onPressed: () => _deleteTicket(tid),
                                          )
                                        else
                                          const Icon(Icons.chevron_right, color: Colors.grey),
                                      ],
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

  Widget _badge(String text, Color color) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(20),
      ),
      child: Text(
        text,
        style: TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: color),
      ),
    );
  }
}

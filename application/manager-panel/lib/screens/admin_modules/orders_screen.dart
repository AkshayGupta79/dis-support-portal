import 'package:material_ui/material_ui.dart';
import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import '../../core/session_manager.dart';

class OrdersScreen extends StatefulWidget {
  const OrdersScreen({super.key});

  @override
  State<OrdersScreen> createState() => _OrdersScreenState();
}

class _OrdersScreenState extends State<OrdersScreen> {
  bool _loading = true;
  List<dynamic> _orders = [];
  String? _error;

  static const _statuses = ['Confirmed', 'Packed', 'Shipped', 'Delivered'];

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
      final res = await ApiClient.get('/manager/orders.php', {'limit': '50'});
      if (res is List) _orders = res;
    } catch (e) {
      _error = e.toString();
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _updateStatus(int orderId, String newStatus) async {
    try {
      await ApiClient.post('/manager/orders.php', {'order_id': orderId, 'order_status': newStatus});
      await _load();
    } catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
    }
  }

  @override
  Widget build(BuildContext context) {
    final canEdit = SessionManager.can('orders', 'edit');
    return Scaffold(
      appBar: AppBar(title: const Text('Hardware Orders')),
      body: RefreshIndicator(
        onRefresh: _load,
        child: _loading
            ? const Center(child: CircularProgressIndicator())
            : _error != null
                ? ListView(padding: const EdgeInsets.all(20), children: [Text(_error!, style: const TextStyle(color: AppTheme.danger))])
                : ListView.builder(
                    padding: const EdgeInsets.all(16),
                    itemCount: _orders.length,
                    itemBuilder: (_, idx) {
                      final o = _orders[idx] as Map<String, dynamic>;
                      final oid = int.tryParse('${o['id'] ?? 0}') ?? 0;
                      final st = '${o['order_status'] ?? 'Pending'}';
                      return Padding(
                        padding: const EdgeInsets.only(bottom: 10),
                        child: Card(
                          child: Padding(
                            padding: const EdgeInsets.all(14),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Row(
                                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                  children: [
                                    Text('Order #$oid', style: AppTheme.tabularNumbers),
                                    StatusTag(label: st.toUpperCase(), color: AppTheme.primary),
                                  ],
                                ),
                                const SizedBox(height: 6),
                                Text('${o['primary_product_name'] ?? 'Hardware'} • ₹${o['total_amount'] ?? 0}'),
                                Text('Client: ${o['u_fname'] ?? ''} ${o['u_lname'] ?? ''}', style: const TextStyle(fontSize: 12, color: AppTheme.lightSubtext)),
                                if (canEdit) ...[
                                  const SizedBox(height: 10),
                                  Wrap(
                                    spacing: 6,
                                    children: _statuses
                                        .map((s) => ChoiceChip(
                                              label: Text(s, style: const TextStyle(fontSize: 11)),
                                              selected: st == s,
                                              onSelected: (_) => _updateStatus(oid, s),
                                            ))
                                        .toList(),
                                  ),
                                ],
                              ],
                            ),
                          ),
                        ),
                      );
                    },
                  ),
      ),
    );
  }
}

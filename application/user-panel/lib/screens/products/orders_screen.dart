import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/app_theme.dart';

class OrdersScreen extends StatefulWidget {
  const OrdersScreen({super.key});

  @override
  State<OrdersScreen> createState() => _OrdersScreenState();
}

class _OrdersScreenState extends State<OrdersScreen> {
  bool _loading = true;
  String? _error;
  List<Map<String, dynamic>> _orders = [];

  static const List<String> _stages = [
    'pending',
    'confirmed',
    'packed',
    'shipped',
    'delivered',
  ];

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
      final res = await ApiClient.instance.get('/orders/index.php', query: {'limit': '50'});
      setState(() {
        _orders = ((res.data as List?) ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .toList();
      });
    } catch (e) {
      setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('My Hardware Orders')),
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
              : _orders.isEmpty
                  ? const Center(child: Text('No orders placed yet.'))
                  : RefreshIndicator(
                      onRefresh: _load,
                      child: ListView.builder(
                        padding: const EdgeInsets.all(16),
                        itemCount: _orders.length,
                        itemBuilder: (_, i) {
                          final o = _orders[i];
                          final status = (o['order_status'] ?? 'pending').toString().toLowerCase();
                          final stageIdx = _stages.indexOf(status);
                          final items = ((o['items'] as List?) ?? [])
                              .map((e) => Map<String, dynamic>.from(e as Map))
                              .toList();

                          return Card(
                            margin: const EdgeInsets.only(bottom: 12),
                            child: Padding(
                              padding: const EdgeInsets.all(14),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Row(
                                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                    children: [
                                      Text(
                                        (o['order_number'] ?? '').toString(),
                                        style: const TextStyle(fontWeight: FontWeight.w700, color: AppTheme.primary),
                                      ),
                                      AppTheme.statusTag(
                                        status.toUpperCase(),
                                        status == 'cancelled' ? AppTheme.danger : AppTheme.primary,
                                      ),
                                    ],
                                  ),
                                  const SizedBox(height: 6),
                                  Text(
                                    'Total: ₹${o['total_amount'] ?? 0} • ${o['payment_status'] ?? 'paid'}',
                                    style: const TextStyle(fontWeight: FontWeight.w700, fontFeatures: AppTheme.tabularNums),
                                  ),
                                  if (items.isNotEmpty) ...[
                                    const Divider(height: 16),
                                    ...items.map((it) => Padding(
                                          padding: const EdgeInsets.only(bottom: 4),
                                          child: Text(
                                            '• ${it['product_name'] ?? 'Item'} × ${it['quantity']} (₹${it['line_total']})',
                                            style: const TextStyle(fontSize: 12.5),
                                          ),
                                        )),
                                  ],
                                  if (status != 'cancelled') ...[
                                    const SizedBox(height: 10),
                                    Row(
                                      children: List.generate(_stages.length, (idx) {
                                        final active = idx <= (stageIdx < 0 ? 0 : stageIdx);
                                        return Expanded(
                                          child: Container(
                                            height: 5,
                                            margin: EdgeInsets.only(right: idx < _stages.length - 1 ? 4 : 0),
                                            decoration: BoxDecoration(
                                              color: active ? AppTheme.primary : Colors.grey.shade300,
                                              borderRadius: BorderRadius.circular(3),
                                            ),
                                          ),
                                        );
                                      }),
                                    ),
                                    const SizedBox(height: 4),
                                    Text(
                                      'Pending → Confirmed → Packed → Shipped → Delivered',
                                      style: TextStyle(fontSize: 10, color: Colors.grey.shade600),
                                    ),
                                  ],
                                ],
                              ),
                            ),
                          );
                        },
                      ),
                    ),
    );
  }
}

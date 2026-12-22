import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import '../../core/cart_manager.dart';
import '../../core/session_manager.dart';
import 'orders_screen.dart';

class CartScreen extends StatefulWidget {
  const CartScreen({super.key});

  @override
  State<CartScreen> createState() => _CartScreenState();
}

class _CartScreenState extends State<CartScreen> {
  final _addrCtrl = TextEditingController();
  bool _placing = false;

  @override
  void initState() {
    super.initState();
    _addrCtrl.text = (SessionManager.instance.profile['address'] ?? '').toString();
  }

  @override
  void dispose() {
    _addrCtrl.dispose();
    super.dispose();
  }

  Future<void> _checkout() async {
    final cart = CartManager.instance;
    if (cart.items.isEmpty) return;
    if (_addrCtrl.text.trim().isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Please enter a shipping address.'), backgroundColor: AppTheme.danger),
      );
      return;
    }

    setState(() => _placing = true);
    try {
      final res = await ApiClient.instance.post('/orders/create.php', body: {
        'shipping_address': _addrCtrl.text.trim(),
        'payment_method': 'online',
        'items': cart.items
            .map((e) => {'product_id': e.productId, 'quantity': e.quantity})
            .toList(),
      });
      cart.clear();
      if (!mounted) return;
      final ordNo = ((res.data as Map)['order_number'] ?? '').toString();
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('Order $ordNo confirmed!')),
      );
      Navigator.of(context).pushReplacement(
        MaterialPageRoute(builder: (_) => const OrdersScreen()),
      );
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.toString()), backgroundColor: AppTheme.danger),
      );
    } finally {
      if (mounted) setState(() => _placing = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: CartManager.instance,
      builder: (context, _) {
        final cart = CartManager.instance;
        return Scaffold(
          appBar: AppBar(title: const Text('Cart & Checkout')),
          body: cart.items.isEmpty
              ? const Center(child: Text('Your cart is empty.'))
              : ListView(
                  padding: const EdgeInsets.all(16),
                  children: [
                    ...cart.items.map((item) => Card(
                          margin: const EdgeInsets.only(bottom: 10),
                          child: ListTile(
                            leading: item.imageUrl.isNotEmpty
                                ? ClipRRect(
                                    borderRadius: BorderRadius.circular(6),
                                    child: Image.network(item.imageUrl, width: 48, height: 48, fit: BoxFit.cover),
                                  )
                                : const Icon(Icons.inventory_2_outlined),
                            title: Text(item.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                            subtitle: Text(
                              '₹${item.price.toStringAsFixed(0)} × ${item.quantity}',
                              style: const TextStyle(fontFeatures: AppTheme.tabularNums),
                            ),
                            trailing: Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                IconButton(
                                  icon: const Icon(Icons.remove_circle_outline),
                                  onPressed: () => cart.updateQty(item.productId, item.quantity - 1),
                                ),
                                Text('${item.quantity}', style: const TextStyle(fontWeight: FontWeight.w700)),
                                IconButton(
                                  icon: const Icon(Icons.add_circle_outline),
                                  onPressed: () => cart.updateQty(item.productId, item.quantity + 1),
                                ),
                              ],
                            ),
                          ),
                        )),
                    const SizedBox(height: 12),
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            const Text('Delivery Details', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
                            const SizedBox(height: 10),
                            TextField(
                              controller: _addrCtrl,
                              maxLines: 2,
                              decoration: const InputDecoration(labelText: 'Shipping Address *'),
                            ),
                            const Divider(height: 24),
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                const Text('Total Payable', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
                                Text(
                                  '₹${cart.totalAmount.toStringAsFixed(2)}',
                                  style: const TextStyle(
                                    fontSize: 18,
                                    fontWeight: FontWeight.w800,
                                    color: AppTheme.primary,
                                    fontFeatures: AppTheme.tabularNums,
                                  ),
                                ),
                              ],
                            ),
                            const SizedBox(height: 14),
                            ElevatedButton(
                              onPressed: _placing ? null : _checkout,
                              child: _placing
                                  ? const SizedBox(
                                      height: 20,
                                      width: 20,
                                      child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                                    )
                                  : const Text('Pay & Place Order'),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ],
                ),
        );
      },
    );
  }
}

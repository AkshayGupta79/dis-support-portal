import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import '../../core/cart_manager.dart';
import '../tickets/create_ticket_screen.dart';
import 'cart_screen.dart';
import 'orders_screen.dart';

class ProductsScreen extends StatefulWidget {
  const ProductsScreen({super.key});

  @override
  State<ProductsScreen> createState() => _ProductsScreenState();
}

class _ProductsScreenState extends State<ProductsScreen> {
  String _category = 'All';
  bool _loading = true;
  String? _error;
  List<Map<String, dynamic>> _products = [];

  static const List<String> _categories = [
    'All',
    'CCTV',
    'RAM',
    'SSD',
    'Laptop',
    'Keyboard',
    'Mouse',
    'Stand',
    'Other',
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
      final query = <String, String>{'avail': '1', 'limit': '50'};
      if (_category != 'All') {
        query['category'] = _category;
      }
      final res = await ApiClient.instance.get('/public/products.php', query: query);
      setState(() {
        _products = ((res.data as List?) ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .where((p) => (int.tryParse('${p['is_ecommerce_visible'] ?? 1}') ?? 1) == 1)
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
    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 10, 16, 4),
          child: Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              const Text('Categories', style: TextStyle(fontWeight: FontWeight.w700)),
              TextButton.icon(
                onPressed: () {
                  Navigator.of(context).push(
                    MaterialPageRoute(builder: (_) => const OrdersScreen()),
                  );
                },
                icon: const Icon(Icons.receipt_long_outlined, size: 17),
                label: const Text('My Orders'),
              ),
            ],
          ),
        ),
        SizedBox(
          height: 42,
          child: ListView.separated(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 16),
            itemCount: _categories.length,
            separatorBuilder: (_, _) => const SizedBox(width: 8),
            itemBuilder: (_, i) {
              final cat = _categories[i];
              final selected = cat == _category;
              return ChoiceChip(
                label: Text(cat),
                selected: selected,
                selectedColor: AppTheme.primary.withValues(alpha: 0.14),
                onSelected: (_) {
                  setState(() => _category = cat);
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
                          Text(_error!),
                          const SizedBox(height: 10),
                          ElevatedButton(onPressed: _load, child: const Text('Retry')),
                        ],
                      ),
                    )
                  : _products.isEmpty
                      ? const Center(child: Text('No products found in this category.'))
                      : RefreshIndicator(
                          onRefresh: _load,
                          child: ListView.builder(
                            padding: const EdgeInsets.all(16),
                            itemCount: _products.length,
                            itemBuilder: (_, i) {
                              final p = _products[i];
                              final imgUrl = (p['image_url'] ?? '').toString();
                              final name = (p['name'] ?? '').toString();
                              final price = p['price'] ?? 0;
                              final stock = int.tryParse('${p['stock_qty'] ?? 0}') ?? 0;
                              final cat = (p['category'] ?? 'Other').toString();
                              final detail = (p['detail'] ?? '').toString();

                              return Card(
                                margin: const EdgeInsets.only(bottom: 12),
                                clipBehavior: Clip.antiAlias,
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    AspectRatio(
                                      aspectRatio: 4 / 3,
                                      child: imgUrl.isNotEmpty
                                          ? Image.network(
                                              imgUrl,
                                              fit: BoxFit.cover,
                                              errorBuilder: (_, _, _) => _placeholder(),
                                            )
                                          : _placeholder(),
                                    ),
                                    Padding(
                                      padding: const EdgeInsets.all(14),
                                      child: Column(
                                        crossAxisAlignment: CrossAxisAlignment.start,
                                        children: [
                                          Row(
                                            mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                            children: [
                                              AppTheme.statusTag(cat, AppTheme.info),
                                              AppTheme.statusTag(
                                                stock > 0 ? 'In Stock ($stock)' : 'Available',
                                                AppTheme.primary,
                                              ),
                                            ],
                                          ),
                                          const SizedBox(height: 8),
                                          Row(
                                            mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                            children: [
                                              Expanded(
                                                child: Text(
                                                  name,
                                                  style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15),
                                                ),
                                              ),
                                              Text(
                                                '₹$price',
                                                style: const TextStyle(
                                                  fontWeight: FontWeight.w800,
                                                  color: AppTheme.primary,
                                                  fontSize: 16,
                                                  fontFeatures: AppTheme.tabularNums,
                                                ),
                                              ),
                                            ],
                                          ),
                                          if (detail.isNotEmpty) ...[
                                            const SizedBox(height: 4),
                                            Text(
                                              detail,
                                              maxLines: 2,
                                              overflow: TextOverflow.ellipsis,
                                              style: TextStyle(fontSize: 12.5, color: Colors.grey.shade600),
                                            ),
                                          ],
                                          const SizedBox(height: 12),
                                          Row(
                                            children: [
                                              Expanded(
                                                child: OutlinedButton.icon(
                                                  onPressed: () {
                                                    CartManager.instance.addProduct(p);
                                                    ScaffoldMessenger.of(context).showSnackBar(
                                                      SnackBar(content: Text('$name added to cart.')),
                                                    );
                                                  },
                                                  icon: const Icon(Icons.add_shopping_cart, size: 17),
                                                  label: const Text('Add to Cart'),
                                                ),
                                              ),
                                              const SizedBox(width: 8),
                                              Expanded(
                                                child: ElevatedButton(
                                                  onPressed: () {
                                                    CartManager.instance.addProduct(p);
                                                    Navigator.of(context).push(
                                                      MaterialPageRoute(builder: (_) => const CartScreen()),
                                                    );
                                                  },
                                                  child: const Text('Buy Now'),
                                                ),
                                              ),
                                              IconButton(
                                                tooltip: 'Request Quote',
                                                icon: const Icon(Icons.request_quote_outlined),
                                                onPressed: () {
                                                  Navigator.of(context).push(
                                                    MaterialPageRoute(
                                                      builder: (_) => CreateTicketScreen(
                                                        prefillMessage: 'Quote Request for $name (₹$price)',
                                                      ),
                                                    ),
                                                  );
                                                },
                                              ),
                                            ],
                                          ),
                                        ],
                                      ),
                                    ),
                                  ],
                                ),
                              );
                            },
                          ),
                        ),
        ),
      ],
    );
  }

  Widget _placeholder() {
    return Container(
      color: Colors.grey.shade200,
      child: const Center(child: Icon(Icons.inventory_2_outlined, size: 42, color: Colors.grey)),
    );
  }
}

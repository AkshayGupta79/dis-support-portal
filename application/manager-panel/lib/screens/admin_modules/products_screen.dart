import 'package:material_ui/material_ui.dart';
import '../../core/api_client.dart';
import '../../core/app_theme.dart';
import '../../core/session_manager.dart';

class ProductsScreen extends StatefulWidget {
  const ProductsScreen({super.key});

  @override
  State<ProductsScreen> createState() => _ProductsScreenState();
}

class _ProductsScreenState extends State<ProductsScreen> {
  bool _loading = true;
  List<dynamic> _items = [];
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
      final res = await ApiClient.get('/master/products.php', {'limit': '50'});
      if (res is List) _items = res;
    } catch (e) {
      _error = e.toString();
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _showProductDialog([Map<String, dynamic>? item]) async {
    final nameCtrl = TextEditingController(text: '${item?['name'] ?? ''}');
    final priceCtrl = TextEditingController(text: '${item?['price'] ?? '0'}');
    final stockCtrl = TextEditingController(text: '${item?['stock_qty'] ?? '0'}');
    final ok = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        title: Text(item == null ? 'Add Product' : 'Edit Product'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(controller: nameCtrl, decoration: const InputDecoration(labelText: 'Product Name *')),
            const SizedBox(height: 10),
            TextField(controller: priceCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Price (INR)')),
            const SizedBox(height: 10),
            TextField(controller: stockCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Stock Qty')),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
          ElevatedButton(onPressed: () => Navigator.pop(context, true), child: const Text('Save')),
        ],
      ),
    );
    if (ok == true && nameCtrl.text.trim().isNotEmpty) {
      try {
        await ApiClient.post('/master/products.php', {
          if (item != null) 'sno': item['sno'],
          'name': nameCtrl.text.trim(),
          'price': double.tryParse(priceCtrl.text.trim()) ?? 0,
          'stock_qty': int.tryParse(stockCtrl.text.trim()) ?? 0,
          'availability': 1,
        });
        await _load();
      } catch (e) {
        if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final canCreate = SessionManager.can('products', 'create');
    final canEdit = SessionManager.can('products', 'edit');
    return Scaffold(
      appBar: AppBar(title: const Text('Products & Inventory')),
      floatingActionButton: canCreate
          ? FloatingActionButton(
              backgroundColor: AppTheme.primary,
              foregroundColor: Colors.white,
              onPressed: () => _showProductDialog(),
              child: const Icon(Icons.add),
            )
          : null,
      body: RefreshIndicator(
        onRefresh: _load,
        child: _loading
            ? const Center(child: CircularProgressIndicator())
            : _error != null
                ? ListView(padding: const EdgeInsets.all(20), children: [Text(_error!, style: const TextStyle(color: AppTheme.danger))])
                : ListView.builder(
                    padding: const EdgeInsets.all(16),
                    itemCount: _items.length,
                    itemBuilder: (_, idx) {
                      final p = _items[idx] as Map<String, dynamic>;
                      return Padding(
                        padding: const EdgeInsets.only(bottom: 10),
                        child: Card(
                          child: ListTile(
                            title: Text('${p['name'] ?? ''}', style: const TextStyle(fontWeight: FontWeight.w600)),
                            subtitle: Text('₹${p['price'] ?? 0} • Stock: ${p['stock_qty'] ?? 0}'),
                            trailing: canEdit
                                ? IconButton(icon: const Icon(Icons.edit_outlined), onPressed: () => _showProductDialog(p))
                                : null,
                          ),
                        ),
                      );
                    },
                  ),
      ),
    );
  }
}

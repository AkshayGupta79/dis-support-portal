import 'package:material_ui/material_ui.dart';

class CartItem {
  final int productId;
  final String name;
  final double price;
  final String imageUrl;
  final int maxStock;
  int quantity;

  CartItem({
    required this.productId,
    required this.name,
    required this.price,
    required this.imageUrl,
    required this.maxStock,
    this.quantity = 1,
  });
}

class CartManager extends ChangeNotifier {
  static final CartManager instance = CartManager._();
  CartManager._();

  final Map<int, CartItem> _items = {};

  List<CartItem> get items => _items.values.toList();
  int get totalItems => _items.values.fold(0, (sum, i) => sum + i.quantity);
  double get totalAmount => _items.values.fold(0.0, (sum, i) => sum + (i.price * i.quantity));

  void addProduct(Map<String, dynamic> p, {int qty = 1}) {
    final pid = int.tryParse('${p['sno']}') ?? 0;
    if (pid <= 0) return;
    final stock = int.tryParse('${p['stock_qty'] ?? 0}') ?? 0;
    final price = double.tryParse('${p['price'] ?? 0}') ?? 0.0;

    if (_items.containsKey(pid)) {
      final existing = _items[pid]!;
      final next = existing.quantity + qty;
      existing.quantity = stock > 0 ? next.clamp(1, stock) : next;
    } else {
      _items[pid] = CartItem(
        productId: pid,
        name: (p['name'] ?? 'Product').toString(),
        price: price,
        imageUrl: (p['image_url'] ?? '').toString(),
        maxStock: stock,
        quantity: stock > 0 ? qty.clamp(1, stock) : qty,
      );
    }
    notifyListeners();
  }

  void updateQty(int productId, int qty) {
    if (!_items.containsKey(productId)) return;
    if (qty <= 0) {
      _items.remove(productId);
    } else {
      final item = _items[productId]!;
      item.quantity = item.maxStock > 0 ? qty.clamp(1, item.maxStock) : qty;
    }
    notifyListeners();
  }

  void clear() {
    _items.clear();
    notifyListeners();
  }
}

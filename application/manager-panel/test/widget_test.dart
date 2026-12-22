import 'package:flutter_test/flutter_test.dart';
import 'package:dis_support_manager/main.dart';

void main() {
  testWidgets('DisManagerApp renders login when logged out', (WidgetTester tester) async {
    await tester.pumpWidget(const DisManagerApp());
    expect(find.text('DIS Manager & Field App'), findsOneWidget);
  });
}

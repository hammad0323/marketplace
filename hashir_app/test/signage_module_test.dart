import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:hashir_app/signage/signage_module.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  setUp(() {
    SharedPreferences.setMockInitialValues({});
    GoogleFonts.config.allowRuntimeFetching = false;
    FlutterSecureStorageMock.install();
  });

  testWidgets('Mosque Login opens the signage login and Back returns to The Hashir', (tester) async {
    await tester.pumpWidget(MaterialApp(
      home: Builder(
        builder: (context) => Scaffold(
          body: Center(child: ElevatedButton(onPressed: () => SignageModule.open(context), child: const Text('Mosque Login'))),
        ),
      ),
    ));
    await tester.tap(find.text('Mosque Login'));
    for (var i = 0; i < 20; i++) {
      await tester.pump(const Duration(milliseconds: 100));
    }
    expect(find.text('Masjid sign in'), findsOneWidget);
    expect(find.text('Masjid username'), findsOneWidget);

    await tester.tap(find.byTooltip('Back to The Hashir'));
    await tester.pumpAndSettle();
    expect(find.text('Masjid sign in'), findsNothing);
    expect(find.text('Mosque Login'), findsOneWidget);
  });

  testWidgets('System back inside the module goes back to The Hashir from the login page', (tester) async {
    await tester.pumpWidget(MaterialApp(
      home: Builder(
        builder: (context) => Scaffold(
          body: Center(child: ElevatedButton(onPressed: () => SignageModule.open(context), child: const Text('Mosque Login'))),
        ),
      ),
    ));
    await tester.tap(find.text('Mosque Login'));
    for (var i = 0; i < 20; i++) {
      await tester.pump(const Duration(milliseconds: 100));
    }
    expect(find.text('Masjid sign in'), findsOneWidget);
    // An inner page: Back returns to the signage login, not to The Hashir.
    await tester.tap(find.textContaining('Forgot'));
    await tester.pumpAndSettle();
    expect(find.text('Masjid sign in'), findsNothing);
    await tester.binding.handlePopRoute();
    await tester.pumpAndSettle();
    expect(find.text('Masjid sign in'), findsOneWidget);
    // Nothing left inside the module: Back leaves it.
    await tester.binding.handlePopRoute();
    await tester.pumpAndSettle();
    expect(find.text('Masjid sign in'), findsNothing);
    expect(find.text('Mosque Login'), findsOneWidget);
  });
}

/// flutter_secure_storage has no platform side in tests: answer from memory.
class FlutterSecureStorageMock {
  static void install() {
    final store = <String, String>{};
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(
      const MethodChannel('plugins.it_nomads.com/flutter_secure_storage'),
      (call) async {
        final args = (call.arguments as Map?) ?? {};
        final key = args['key'] as String?;
        switch (call.method) {
          case 'read':
            return store[key];
          case 'write':
            store[key!] = args['value'] as String;
            return null;
          case 'delete':
            store.remove(key);
            return null;
          case 'readAll':
            return store;
          case 'containsKey':
            return store.containsKey(key);
        }
        return null;
      },
    );
  }
}

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:hashir_app/signage/features/widgets_library/masjid_widgets.dart';
import 'package:hashir_app/signage/features/widgets_library/render_context.dart';
import 'package:hashir_app/signage/features/widgets_library/widget_renderers.dart';
import 'package:hashir_app/signage/models/layout.dart';
import 'package:timezone/data/latest_all.dart' as tzdata;

/// Renders every masjid widget with sample data (no mosque chosen = editor preview) at TV-like sizes
/// and fails on any layout overflow or exception.
void main() {
  setUpAll(() {
    tzdata.initializeTimeZones();
    GoogleFonts.config.allowRuntimeFetching = false;
    SharedPreferences.setMockInitialValues({});
  });

  const types = ['masjid_prayer_times', 'masjid_next_prayer', 'masjid_jummah', 'masjid_profile', 'masjid_date', 'masjid_announcements', 'masjid_events'];
  const sizes = [Size(1700, 280), Size(900, 700), Size(400, 300), Size(1000, 200)];

  for (final type in types) {
    for (final size in sizes) {
      for (final style in ['vertical', 'horizontal']) {
        if (style == 'horizontal' && type != 'masjid_prayer_times') continue;
        testWidgets('$type $style ${size.width.toInt()}x${size.height.toInt()}', (tester) async {
          tester.view.physicalSize = size;
          tester.view.devicePixelRatio = 1;
          addTearDown(tester.view.reset);
          final w = WidgetItem(widgetType: type, configuration: {'venue_id': null, 'display_style': style, 'title': 'Prayer Times', 'show_seconds': true});
          await tester.pumpWidget(MaterialApp(
            home: Scaffold(
              backgroundColor: Colors.black,
              body: RenderScope(
                mode: RenderMode.preview,
                media: NetworkMediaSource(const {}),
                child: SizedBox(width: size.width, height: size.height, child: Builder(builder: (c) => buildWidgetContent(c, w))),
              ),
            ),
          ));
          await tester.pump(const Duration(seconds: 1));
          expect(tester.takeException(), isNull);
          expect(find.byType(SizedBox), findsWidgets);
        });
      }
    }
  }

  test('time formatting', () {
    expect(masjidTime('13:05', '12h'), '1:05 PM');
    expect(masjidTime('00:30', '12h'), '12:30 AM');
    expect(masjidTime('13:05', '24h'), '13:05');
    expect(masjidTime('', '12h'), '—');
  });
}

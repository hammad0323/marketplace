import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../models/listing.dart';
import '../common/empty_state.dart';
import '../common/listing_card.dart';
import '../common/loading_view.dart';
import 'listing_detail_screen.dart';
import 'listings_filter_sheet.dart' show formatFilterDate;

/// A dynamic month calendar for events — every dot comes from a real API
/// call for that month (details/list.php?type=event&date_from=&date_to=),
/// re-fetched every time the user flips to a different month. Every event
/// everywhere, not scoped to the device's own city — this is part of
/// Explore, where results should match the unfiltered totals shown
/// elsewhere, not silently drop events outside the user's own city. Tapping
/// a day shows that day's events below the grid.
class EventsCalendarScreen extends StatefulWidget {
  const EventsCalendarScreen({super.key});

  @override
  State<EventsCalendarScreen> createState() => _EventsCalendarScreenState();
}

class _EventsCalendarScreenState extends State<EventsCalendarScreen> {
  static const _monthNames = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  static const _weekdayLabels = ['S', 'M', 'T', 'W', 'T', 'F', 'S'];

  late DateTime _month = DateTime(DateTime.now().year, DateTime.now().month, 1);
  DateTime _selectedDay = DateTime.now();
  Map<String, List<Listing>> _eventsByDate = {};
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _loadMonth();
  }

  Future<void> _loadMonth() async {
    setState(() { _loading = true; _error = null; });
    try {
      final services = context.read<AppServices>();
      final firstDay = DateTime(_month.year, _month.month, 1);
      final lastDay = DateTime(_month.year, _month.month + 1, 0);
      final dateFrom = formatFilterDate(firstDay);
      final dateTo = formatFilterDate(lastDay);

      // One month of events is rarely more than a page or two — loop until
      // the API says there's no more, so no event is missed off a dot just
      // because it landed on page 2+.
      final grouped = <String, List<Listing>>{};
      var page = 1;
      var hasMore = true;
      while (hasMore && page <= 20) {
        final result = await services.listings.list(type: 'event', dateFrom: dateFrom, dateTo: dateTo, page: page);
        for (final item in result.items) {
          final d = item.displayStartDate;
          if (d == null) continue;
          grouped.putIfAbsent(d, () => []).add(item);
        }
        hasMore = result.hasMore;
        page++;
      }
      if (!mounted) return;
      setState(() { _eventsByDate = grouped; _loading = false; });
    } catch (e) {
      if (mounted) setState(() { _error = e.toString(); _loading = false; });
    }
  }

  void _changeMonth(int delta) {
    setState(() => _month = DateTime(_month.year, _month.month + delta, 1));
    _loadMonth();
  }

  List<Listing> _eventsFor(DateTime day) => _eventsByDate[formatFilterDate(day)] ?? [];

  bool _isSameDay(DateTime a, DateTime b) => a.year == b.year && a.month == b.month && a.day == b.day;

  @override
  Widget build(BuildContext context) {
    final selectedEvents = _eventsFor(_selectedDay);
    return Scaffold(
      appBar: AppBar(title: const Text('Events Calendar')),
      body: Column(
        children: [
          _monthHeader(),
          if (_loading) const LinearProgressIndicator(minHeight: 2),
          _weekdayHeader(),
          _monthGrid(),
          const Divider(height: 1),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 6),
            child: Text(_selectedDayLabel(), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15)),
          ),
          Expanded(child: _selectedDayList(selectedEvents)),
        ],
      ),
    );
  }

  String _selectedDayLabel() {
    final today = DateTime.now();
    final prefix = _isSameDay(_selectedDay, today) ? 'Today · ' : '';
    return '$prefix${_monthNames[_selectedDay.month - 1]} ${_selectedDay.day}, ${_selectedDay.year}';
  }

  Widget _monthHeader() {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 4),
      child: Row(
        children: [
          IconButton(icon: const Icon(Icons.chevron_left), onPressed: () => _changeMonth(-1)),
          Expanded(child: Center(child: Text('${_monthNames[_month.month - 1]} ${_month.year}', style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)))),
          IconButton(icon: const Icon(Icons.chevron_right), onPressed: () => _changeMonth(1)),
        ],
      ),
    );
  }

  Widget _weekdayHeader() {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 12),
      child: Row(children: [for (final l in _weekdayLabels) Expanded(child: Center(child: Text(l, style: const TextStyle(fontWeight: FontWeight.w700, color: AppColors.textMuted, fontSize: 12))))]),
    );
  }

  Widget _monthGrid() {
    final firstOfMonth = DateTime(_month.year, _month.month, 1);
    final daysInMonth = DateTime(_month.year, _month.month + 1, 0).day;
    // DateTime.weekday is Mon=1..Sun=7; this grid starts weeks on Sunday,
    // so Sunday needs 0 leading blanks, Monday 1, ... Saturday 6.
    final leadingBlanks = firstOfMonth.weekday % 7;
    final totalCells = leadingBlanks + daysInMonth;
    final rows = (totalCells / 7).ceil();

    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      child: Column(
        children: [
          for (var r = 0; r < rows; r++)
            Row(children: [for (var c = 0; c < 7; c++) _dayCell(r * 7 + c, leadingBlanks, daysInMonth)]),
        ],
      ),
    );
  }

  Widget _dayCell(int index, int leadingBlanks, int daysInMonth) {
    final dayNum = index - leadingBlanks + 1;
    if (dayNum < 1 || dayNum > daysInMonth) {
      return const Expanded(child: SizedBox(height: 44));
    }
    final date = DateTime(_month.year, _month.month, dayNum);
    final hasEvents = _eventsFor(date).isNotEmpty;
    final isSelected = _isSameDay(_selectedDay, date);
    final isToday = _isSameDay(DateTime.now(), date);

    return Expanded(
      child: GestureDetector(
        onTap: () => setState(() => _selectedDay = date),
        child: Container(
          height: 44,
          margin: const EdgeInsets.all(2),
          decoration: BoxDecoration(
            color: isSelected ? AppColors.primary : (isToday ? AppColors.primaryLight : null),
            borderRadius: BorderRadius.circular(10),
          ),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Text('$dayNum', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13, color: isSelected ? Colors.white : AppColors.textPrimary)),
              if (hasEvents)
                Container(
                  margin: const EdgeInsets.only(top: 2),
                  width: 5,
                  height: 5,
                  decoration: BoxDecoration(shape: BoxShape.circle, color: isSelected ? Colors.white : AppColors.primary),
                ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _selectedDayList(List<Listing> events) {
    if (_error != null) return Center(child: Text(_error!));
    if (events.isEmpty) {
      return const EmptyState(icon: Icons.event_busy_outlined, title: 'No events this day', subtitle: 'Pick another day on the calendar above, or check back later.');
    }
    return GridView.builder(
      padding: const EdgeInsets.fromLTRB(16, 4, 16, 16),
      gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(crossAxisCount: 2, mainAxisSpacing: 14, crossAxisSpacing: 14, mainAxisExtent: ListingCard.previewHeight),
      itemCount: events.length,
      itemBuilder: (context, i) {
        final item = events[i];
        return ListingCard(listing: item, width: double.infinity, onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => ListingDetailScreen(id: item.id))));
      },
    );
  }
}

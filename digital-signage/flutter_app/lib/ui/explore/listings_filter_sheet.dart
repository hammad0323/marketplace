import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../models/listing.dart';
import '../../models/location.dart';
import '../../models/lookup.dart';

/// The filter values a ListingsFilterSheet can produce. Which fields are
/// actually shown/used depends on the listing `type` the sheet was opened
/// for — see ListingsFilterSheet's field-visibility getters.
class ListingsFilterValues {
  final Country? country;
  final StateProvince? state;
  final City? city;
  final Gender? gender;
  final AgeGroup? ageGroup;
  final ListingCategory? category;
  final String? day;
  final DateTime? date;
  final DateTimeRange? dateRange;

  const ListingsFilterValues(
      {this.country,
      this.state,
      this.city,
      this.gender,
      this.ageGroup,
      this.category,
      this.day,
      this.date,
      this.dateRange});

  bool get isEmpty =>
      country == null &&
      state == null &&
      city == null &&
      gender == null &&
      ageGroup == null &&
      category == null &&
      day == null &&
      date == null &&
      dateRange == null;
}

String formatFilterDate(DateTime d) =>
    '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

/// Filters for Programs/Services/Events browsing (master prompt-adjacent
/// request): City always; Gender/Age Group/Days only for Programs; a
/// category dropdown ("Programs"/"Services") for those two types; Date or
/// a date range for all three.
class ListingsFilterSheet extends StatefulWidget {
  final String type; // 'program' | 'service' | 'event'
  final ListingsFilterValues initial;
  final void Function(ListingsFilterValues) onApply;

  const ListingsFilterSheet(
      {super.key,
      required this.type,
      required this.initial,
      required this.onApply});

  @override
  State<ListingsFilterSheet> createState() => _ListingsFilterSheetState();
}

class _ListingsFilterSheetState extends State<ListingsFilterSheet> {
  List<Country> _countries = [];
  List<StateProvince> _states = [];
  List<City> _cities = [];
  List<ListingCategory> _categories = [];
  List<Gender> _genders = [];
  List<AgeGroup> _ageGroups = [];

  late Country? _country = widget.initial.country;
  late StateProvince? _state = widget.initial.state;
  late City? _city = widget.initial.city;
  late Gender? _gender = widget.initial.gender;
  late AgeGroup? _ageGroup = widget.initial.ageGroup;
  late ListingCategory? _category = widget.initial.category;
  late String? _day = widget.initial.day;
  late DateTime? _date = widget.initial.date;
  late DateTimeRange? _dateRange = widget.initial.dateRange;

  static const _weekdays = [
    'Sunday',
    'Monday',
    'Tuesday',
    'Wednesday',
    'Thursday',
    'Friday',
    'Saturday'
  ];

  bool get _showDemographicsAndDays => widget.type == 'program';
  bool get _showCategory =>
      widget.type == 'program' || widget.type == 'service';
  String get _categoryLabel =>
      widget.type == 'program' ? 'Programs' : 'Services';

  @override
  void initState() {
    super.initState();
    _init();
  }

  Future<void> _init() async {
    try {
      final services = context.read<AppServices>();
      final countries = await services.locations.countries();
      if (!mounted) return;
      setState(() => _countries = countries);
      if (_country != null) {
        final states = await services.locations.states(_country!.id);
        if (mounted) setState(() => _states = states);
      }
      if (_state != null) {
        final cities = await services.locations.cities(_state!.id);
        if (mounted) setState(() => _cities = cities);
      }
      if (_showCategory) {
        final grandId = kGrandCategoryIds[widget.type];
        if (grandId != null) {
          final categories = await services.categories.categories(grandId);
          if (mounted) setState(() => _categories = categories);
        }
      }
      if (_showDemographicsAndDays) {
        final genders = await services.lookups.genders();
        final ageGroups = await services.lookups.ageGroups();
        if (mounted)
          setState(() {
            _genders = genders;
            _ageGroups = ageGroups;
          });
      }
    } catch (e) {
      if (mounted)
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(e.toString())));
    }
  }

  Future<void> _pickDate() async {
    final now = DateTime.now();
    final picked = await showDatePicker(
        context: context,
        initialDate: _date ?? now,
        firstDate: DateTime(now.year - 2),
        lastDate: DateTime(now.year + 3));
    if (picked != null)
      setState(() {
        _date = picked;
        _dateRange = null;
      });
  }

  Future<void> _pickDateRange() async {
    final now = DateTime.now();
    final picked = await showDateRangePicker(
        context: context,
        firstDate: DateTime(now.year - 2),
        lastDate: DateTime(now.year + 3),
        initialDateRange: _dateRange);
    if (picked != null)
      setState(() {
        _dateRange = picked;
        _date = null;
      });
  }

  void _clear() {
    setState(() {
      _country = null;
      _state = null;
      _city = null;
      _states = [];
      _cities = [];
      _gender = null;
      _ageGroup = null;
      _category = null;
      _day = null;
      _date = null;
      _dateRange = null;
    });
  }

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: Padding(
        padding: EdgeInsets.only(
            left: 20,
            right: 20,
            top: 20,
            bottom: 20 + MediaQuery.of(context).viewInsets.bottom),
        child: SingleChildScrollView(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              const Text('Filters',
                  style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
              const SizedBox(height: 16),
              const Text('City', style: TextStyle(fontWeight: FontWeight.w700)),
              const SizedBox(height: 8),
              DropdownButtonFormField<Country>(
                decoration: const InputDecoration(labelText: 'Country'),
                value: _country,
                items: [
                  for (final c in _countries)
                    DropdownMenuItem(value: c, child: Text(c.name))
                ],
                onChanged: (c) async {
                  setState(() {
                    _country = c;
                    _state = null;
                    _city = null;
                    _states = [];
                    _cities = [];
                  });
                  if (c == null) return;
                  try {
                    final states = await context
                        .read<AppServices>()
                        .locations
                        .states(c.id);
                    if (mounted) setState(() => _states = states);
                  } catch (e) {
                    if (mounted)
                      ScaffoldMessenger.of(context)
                          .showSnackBar(SnackBar(content: Text(e.toString())));
                  }
                },
              ),
              const SizedBox(height: 12),
              DropdownButtonFormField<StateProvince>(
                decoration:
                    const InputDecoration(labelText: 'State / Province'),
                value: _state,
                items: [
                  for (final s in _states)
                    DropdownMenuItem(value: s, child: Text(s.name))
                ],
                onChanged: _states.isEmpty
                    ? null
                    : (s) async {
                        setState(() {
                          _state = s;
                          _city = null;
                          _cities = [];
                        });
                        if (s == null) return;
                        try {
                          final cities = await context
                              .read<AppServices>()
                              .locations
                              .cities(s.id);
                          if (mounted) setState(() => _cities = cities);
                        } catch (e) {
                          if (mounted)
                            ScaffoldMessenger.of(context).showSnackBar(
                                SnackBar(content: Text(e.toString())));
                        }
                      },
              ),
              const SizedBox(height: 12),
              DropdownButtonFormField<City>(
                decoration: const InputDecoration(labelText: 'City'),
                value: _city,
                items: [
                  for (final c in _cities)
                    DropdownMenuItem(value: c, child: Text(c.name))
                ],
                onChanged:
                    _cities.isEmpty ? null : (c) => setState(() => _city = c),
              ),
              if (_showDemographicsAndDays) ...[
                const SizedBox(height: 16),
                const Text('Gender',
                    style: TextStyle(fontWeight: FontWeight.w700)),
                const SizedBox(height: 8),
                DropdownButtonFormField<Gender>(
                  decoration: const InputDecoration(labelText: 'Gender'),
                  value: _gender,
                  items: [
                    for (final g in _genders)
                      DropdownMenuItem(value: g, child: Text(g.name))
                  ],
                  onChanged: (g) => setState(() => _gender = g),
                ),
                const SizedBox(height: 16),
                const Text('Age Group',
                    style: TextStyle(fontWeight: FontWeight.w700)),
                const SizedBox(height: 8),
                DropdownButtonFormField<AgeGroup>(
                  decoration: const InputDecoration(labelText: 'Age Group'),
                  value: _ageGroup,
                  items: [
                    for (final a in _ageGroups)
                      DropdownMenuItem(value: a, child: Text(a.name))
                  ],
                  onChanged: (a) => setState(() => _ageGroup = a),
                ),
              ],
              if (_showCategory) ...[
                const SizedBox(height: 16),
                Text(_categoryLabel,
                    style: const TextStyle(fontWeight: FontWeight.w700)),
                const SizedBox(height: 8),
                DropdownButtonFormField<ListingCategory>(
                  decoration: InputDecoration(labelText: _categoryLabel),
                  value: _category,
                  items: [
                    for (final c in _categories)
                      DropdownMenuItem(value: c, child: Text(c.name))
                  ],
                  onChanged: (c) => setState(() => _category = c),
                ),
              ],
              if (_showDemographicsAndDays) ...[
                const SizedBox(height: 16),
                const Text('Days',
                    style: TextStyle(fontWeight: FontWeight.w700)),
                const SizedBox(height: 8),
                Wrap(spacing: 8, runSpacing: 8, children: [
                  for (final d in _weekdays)
                    ChoiceChip(
                        label: Text(d.substring(0, 3)),
                        selected: _day == d,
                        onSelected: (sel) =>
                            setState(() => _day = sel ? d : null)),
                ]),
              ],
              const SizedBox(height: 16),
              const Text('Date', style: TextStyle(fontWeight: FontWeight.w700)),
              const SizedBox(height: 8),
              Row(children: [
                Expanded(
                  child: OutlinedButton(
                    onPressed: _pickDate,
                    child: Text(
                        _date == null ? 'Date' : formatFilterDate(_date!),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis),
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: OutlinedButton(
                    onPressed: _pickDateRange,
                    child: Text(
                      _dateRange == null
                          ? 'Select date range'
                          : '${formatFilterDate(_dateRange!.start)} → ${formatFilterDate(_dateRange!.end)}',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                ),
              ]),
              const SizedBox(height: 20),
              Row(children: [
                Expanded(
                    child: OutlinedButton(
                        onPressed: _clear, child: const Text('Clear'))),
                const SizedBox(width: 12),
                Expanded(
                  child: FilledButton(
                    onPressed: () {
                      widget.onApply(ListingsFilterValues(
                        country: _country,
                        state: _state,
                        city: _city,
                        gender: _gender,
                        ageGroup: _ageGroup,
                        category: _category,
                        day: _day,
                        date: _date,
                        dateRange: _dateRange,
                      ));
                      Navigator.pop(context);
                    },
                    child: const Text('Apply'),
                  ),
                ),
              ]),
            ],
          ),
        ),
      ),
    );
  }
}

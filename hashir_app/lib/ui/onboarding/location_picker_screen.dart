import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../models/location.dart';
import '../../state/location_provider.dart';
import '../common/empty_state.dart';
import '../common/loading_view.dart';

/// Manual Country -> State -> City picker (master prompt §6/§8) — the
/// always-available alternative to GPS, and how the app resolves
/// nearby-content fallback (§22) when device location isn't used.
class LocationPickerScreen extends StatefulWidget {
  const LocationPickerScreen({super.key});

  @override
  State<LocationPickerScreen> createState() => _LocationPickerScreenState();
}

class _LocationPickerScreenState extends State<LocationPickerScreen> {
  List<Country> _countries = [];
  List<StateProvince> _states = [];
  List<City> _cities = [];
  Country? _country;
  StateProvince? _state;
  City? _city;
  bool _loading = true;
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _loadCountries();
  }

  Future<void> _loadCountries() async {
    setState(() { _loading = true; _error = null; });
    try {
      final countries = await context.read<AppServices>().locations.countries();
      if (mounted) setState(() => _countries = countries);
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _onCountryChanged(Country? c) async {
    setState(() { _country = c; _state = null; _city = null; _states = []; _cities = []; });
    if (c == null) return;
    try {
      final states = await context.read<AppServices>().locations.states(c.id);
      if (mounted) setState(() => _states = states);
    } catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
    }
  }

  Future<void> _onStateChanged(StateProvince? s) async {
    setState(() { _state = s; _city = null; _cities = []; });
    if (s == null) return;
    try {
      final cities = await context.read<AppServices>().locations.cities(s.id);
      if (mounted) setState(() => _cities = cities);
    } catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
    }
  }

  Future<void> _confirm() async {
    if (_country == null || _state == null || _city == null) return;
    setState(() => _saving = true);
    await context.read<LocationProvider>().setManual(
          countryId: _country!.id,
          stateId: _state!.id,
          cityId: _city!.id,
          label: '${_city!.name}, ${_state!.name}',
        );
    if (mounted) Navigator.of(context).pop();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Choose your location')),
      body: _loading
          ? const LoadingView()
          : _error != null
              ? ErrorRetryView(message: _error!, onRetry: _loadCountries)
              : Padding(
              padding: const EdgeInsets.all(20),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  DropdownButtonFormField<Country>(
                    decoration: const InputDecoration(labelText: 'Country'),
                    value: _country,
                    items: [for (final c in _countries) DropdownMenuItem(value: c, child: Text(c.name))],
                    onChanged: _onCountryChanged,
                  ),
                  const SizedBox(height: 16),
                  DropdownButtonFormField<StateProvince>(
                    decoration: const InputDecoration(labelText: 'State / Province'),
                    value: _state,
                    items: [for (final s in _states) DropdownMenuItem(value: s, child: Text(s.name))],
                    onChanged: _states.isEmpty ? null : _onStateChanged,
                  ),
                  const SizedBox(height: 16),
                  DropdownButtonFormField<City>(
                    decoration: const InputDecoration(labelText: 'City'),
                    value: _city,
                    items: [for (final c in _cities) DropdownMenuItem(value: c, child: Text(c.name))],
                    onChanged: _cities.isEmpty ? null : (c) => setState(() => _city = c),
                  ),
                  const Spacer(),
                  ElevatedButton(
                    onPressed: (_city == null || _saving) ? null : _confirm,
                    child: _saving ? const SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white)) : const Text('Confirm'),
                  ),
                ],
              ),
            ),
    );
  }
}

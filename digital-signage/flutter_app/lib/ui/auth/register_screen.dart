import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../models/mosque.dart';
import '../../state/auth_provider.dart';

/// Sign up (master prompt §25) — username/password/email/phone + account
/// type. A Mosque/Organization account links to an existing th_venue row
/// (search-and-pick below) rather than th_key_bodies — see
/// database/DB_MAPPING.md open question #2 for why.
class RegisterScreen extends StatefulWidget {
  const RegisterScreen({super.key});

  @override
  State<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends State<RegisterScreen> {
  final _usernameController = TextEditingController();
  final _emailController = TextEditingController();
  final _phoneController = TextEditingController();
  final _passwordController = TextEditingController();
  String _accountType = 'community';
  Mosque? _linkedVenue;
  bool _obscure = true;

  Future<void> _pickVenue() async {
    final picked = await showModalBottomSheet<Mosque>(
      context: context,
      isScrollControlled: true,
      builder: (_) => const _VenuePickerSheet(),
    );
    if (picked != null) setState(() => _linkedVenue = picked);
  }

  Future<void> _submit() async {
    if (_accountType != 'community' && _linkedVenue == null) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Select the mosque/organization this account manages.')));
      return;
    }
    final auth = context.read<AuthProvider>();
    final ok = await auth.register(
      username: _usernameController.text.trim(),
      password: _passwordController.text,
      email: _emailController.text.trim(),
      phoneNumber: _phoneController.text.trim().isEmpty ? null : _phoneController.text.trim(),
      accountType: _accountType,
      venueId: _linkedVenue?.venueId,
    );
    if (ok && mounted) Navigator.of(context).pop();
    if (!ok && mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(auth.error ?? 'Registration failed.')));
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    return Scaffold(
      appBar: AppBar(title: const Text('Create account')),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(24),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              TextField(controller: _usernameController, decoration: const InputDecoration(labelText: 'Username')),
              const SizedBox(height: 14),
              TextField(controller: _emailController, keyboardType: TextInputType.emailAddress, decoration: const InputDecoration(labelText: 'Email')),
              const SizedBox(height: 14),
              TextField(controller: _phoneController, keyboardType: TextInputType.phone, decoration: const InputDecoration(labelText: 'Phone number (optional)')),
              const SizedBox(height: 14),
              TextField(
                controller: _passwordController,
                obscureText: _obscure,
                decoration: InputDecoration(
                  labelText: 'Password',
                  suffixIcon: IconButton(icon: Icon(_obscure ? Icons.visibility_outlined : Icons.visibility_off_outlined), onPressed: () => setState(() => _obscure = !_obscure)),
                ),
              ),
              const SizedBox(height: 14),
              DropdownButtonFormField<String>(
                decoration: const InputDecoration(labelText: 'Account type'),
                value: _accountType,
                items: const [
                  DropdownMenuItem(value: 'community', child: Text('Community member')),
                  DropdownMenuItem(value: 'mosque', child: Text('Mosque')),
                  DropdownMenuItem(value: 'organization', child: Text('Organization')),
                ],
                onChanged: (v) => setState(() {
                  _accountType = v ?? 'community';
                  if (_accountType == 'community') _linkedVenue = null;
                }),
              ),
              if (_accountType != 'community') ...[
                const SizedBox(height: 14),
                OutlinedButton.icon(
                  onPressed: _pickVenue,
                  icon: const Icon(Icons.mosque_outlined, size: 18),
                  label: Text(_linkedVenue?.name ?? 'Select mosque/organization'),
                ),
              ],
              const SizedBox(height: 22),
              ElevatedButton(
                onPressed: auth.isSubmitting ? null : _submit,
                child: auth.isSubmitting ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white)) : const Text('Create account'),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _VenuePickerSheet extends StatefulWidget {
  const _VenuePickerSheet();

  @override
  State<_VenuePickerSheet> createState() => _VenuePickerSheetState();
}

class _VenuePickerSheetState extends State<_VenuePickerSheet> {
  List<Mosque> _results = [];
  bool _loading = false;

  Future<void> _search(String q) async {
    if (q.trim().length < 2) {
      setState(() => _results = []);
      return;
    }
    setState(() => _loading = true);
    try {
      final page = await context.read<AppServices>().mosques.list(q: q.trim());
      if (mounted) setState(() => _results = page.items);
    } catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: Padding(
        padding: EdgeInsets.only(bottom: MediaQuery.of(context).viewInsets.bottom),
        child: SizedBox(
          height: MediaQuery.of(context).size.height * 0.7,
          child: Column(
            children: [
              Padding(
                padding: const EdgeInsets.all(16),
                child: TextField(
                  autofocus: true,
                  onChanged: _search,
                  decoration: const InputDecoration(hintText: 'Search mosque or organization name', prefixIcon: Icon(Icons.search)),
                ),
              ),
              if (_loading) const LinearProgressIndicator(),
              Expanded(
                child: ListView.builder(
                  itemCount: _results.length,
                  itemBuilder: (context, i) {
                    final m = _results[i];
                    return ListTile(
                      leading: const CircleAvatar(backgroundColor: AppColors.primaryLight, child: Icon(Icons.mosque, color: AppColors.primary)),
                      title: Text(m.name),
                      subtitle: Text(m.locationLine),
                      onTap: () => Navigator.of(context).pop(m),
                    );
                  },
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

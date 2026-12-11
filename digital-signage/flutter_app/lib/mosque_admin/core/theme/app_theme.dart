import 'package:flutter/material.dart';

/// Clean, modern, minimal, premium — spec §34. No heavy gradients/shadows,
/// generous spacing, a single accent color pulled from The Hashir's green
/// brand identity.
class DisplayColors {
  DisplayColors._();

  static const primary = Color(0xFF015957); // The Hashir teal
  static const primaryDark = Color(0xFF01403E);
  static const background = Color(0xFFF5F7FA);
  static const surface = Color(0xFFFFFFFF);
  static const border = Color(0xFFE2E8F0);
  static const textPrimary = Color(0xFF1A202C);
  static const textMuted = Color(0xFF718096);
  static const danger = Color(0xFFB91C1C);
  static const warning = Color(0xFFB7791F);

  // Display-canvas defaults (dark, screen-friendly)
  static const canvasDark = Color(0xFF0B1B2B);
}

class DisplayTheme {
  DisplayTheme._();

  static ThemeData get light {
    final base = ThemeData(useMaterial3: true, colorSchemeSeed: DisplayColors.primary, brightness: Brightness.light);
    return base.copyWith(
      scaffoldBackgroundColor: DisplayColors.background,
      appBarTheme: const AppBarTheme(
        backgroundColor: DisplayColors.surface,
        foregroundColor: DisplayColors.textPrimary,
        elevation: 0,
        centerTitle: false,
      ),
      cardTheme: CardThemeData(
        color: DisplayColors.surface,
        elevation: 0,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(14),
          side: const BorderSide(color: DisplayColors.border),
        ),
      ),
      elevatedButtonTheme: ElevatedButtonThemeData(
        style: ElevatedButton.styleFrom(
          backgroundColor: DisplayColors.primary,
          foregroundColor: Colors.white,
          padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 14),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
          elevation: 0,
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          foregroundColor: DisplayColors.textPrimary,
          side: const BorderSide(color: DisplayColors.border),
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
        ),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: DisplayColors.surface,
        border: OutlineInputBorder(borderRadius: BorderRadius.circular(10), borderSide: const BorderSide(color: DisplayColors.border)),
        enabledBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(10), borderSide: const BorderSide(color: DisplayColors.border)),
        focusedBorder: OutlineInputBorder(borderRadius: BorderRadius.circular(10), borderSide: const BorderSide(color: DisplayColors.primary)),
        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
      ),
      textTheme: base.textTheme.apply(bodyColor: DisplayColors.textPrimary, displayColor: DisplayColors.textPrimary),
    );
  }
}

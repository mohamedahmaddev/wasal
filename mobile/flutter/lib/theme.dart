import 'dart:ui';

import 'package:flutter/material.dart';

/// Wasal palette: same purple accent as the website, dark glass by default
/// and a light "aurora" variant.
class WasalColors {
  static const accent = Color(0xFF7C5CFF);
  static const accentSoft = Color(0xFF22D3EE);
  static const rose = Color(0xFFFB7185);
  static const darkBg = Color(0xFF0B0A12);
  static const darkSurface = Color(0xFF171425);
  static const lightBg = Color(0xFFF5F3FF);
  static const lightSurface = Color(0xFFFFFFFF);
}

ThemeData wasalTheme(Brightness brightness, {String? fontFamily, List<String>? fontFamilyFallback}) {
  final dark = brightness == Brightness.dark;
  final scheme = ColorScheme.fromSeed(
    seedColor: WasalColors.accent,
    brightness: brightness,
  ).copyWith(
    primary: WasalColors.accent,
    secondary: WasalColors.accentSoft,
    surface: dark ? WasalColors.darkSurface : WasalColors.lightSurface,
  );

  var base = ThemeData(useMaterial3: true, colorScheme: scheme);
  if (fontFamily != null || fontFamilyFallback != null) {
    // Used by the golden tests so Arabic and Latin glyphs render with real fonts.
    base = base.copyWith(
      textTheme: base.textTheme.apply(fontFamily: fontFamily, fontFamilyFallback: fontFamilyFallback),
      primaryTextTheme: base.primaryTextTheme.apply(fontFamily: fontFamily, fontFamilyFallback: fontFamilyFallback),
    );
  }
  return base.copyWith(
    // Transparent so the aurora layer painted by the app builder shows through.
    scaffoldBackgroundColor: Colors.transparent,
    appBarTheme: AppBarTheme(
      backgroundColor: Colors.transparent,
      surfaceTintColor: Colors.transparent,
      elevation: 0,
      centerTitle: false,
      titleTextStyle: base.textTheme.titleLarge?.copyWith(
        fontWeight: FontWeight.w700,
        color: dark ? Colors.white : Colors.black87,
      ),
    ),
    cardTheme: CardThemeData(
      elevation: 0,
      color: dark ? Colors.white.withValues(alpha: 0.07) : Colors.white.withValues(alpha: 0.72),
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(20),
        side: BorderSide(
          color: dark ? Colors.white.withValues(alpha: 0.14) : Colors.white.withValues(alpha: 0.9),
        ),
      ),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: dark ? Colors.white.withValues(alpha: 0.06) : Colors.white,
      border: OutlineInputBorder(
        borderRadius: BorderRadius.circular(16),
        borderSide: BorderSide.none,
      ),
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        minimumSize: const Size.fromHeight(52),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
        textStyle: base.textTheme.labelLarge?.copyWith(fontSize: 16, fontWeight: FontWeight.w700),
      ),
    ),
    navigationBarTheme: NavigationBarThemeData(
      backgroundColor: dark ? WasalColors.darkSurface : Colors.white,
      indicatorColor: WasalColors.accent.withValues(alpha: 0.22),
      labelBehavior: NavigationDestinationLabelBehavior.onlyShowSelected,
    ),
    snackBarTheme: const SnackBarThemeData(behavior: SnackBarBehavior.floating),
  );
}

/// Soft aurora wash used behind the content.
class AuroraBackground extends StatelessWidget {
  const AuroraBackground({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    return DecoratedBox(
      decoration: BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: dark
              ? const [Color(0xFF0B0A12), Color(0xFF141026), Color(0xFF0B0A12)]
              : const [Color(0xFFF5F3FF), Color(0xFFEDE9FE), Color(0xFFF5F3FF)],
        ),
      ),
      child: Stack(
        children: [
          Positioned(
            top: -80,
            left: -60,
            child: _Blob(color: WasalColors.accent.withValues(alpha: dark ? 0.35 : 0.18), size: 260),
          ),
          Positioned(
            bottom: -100,
            right: -70,
            child: _Blob(color: WasalColors.accentSoft.withValues(alpha: dark ? 0.22 : 0.16), size: 300),
          ),
          child,
        ],
      ),
    );
  }
}

class _Blob extends StatelessWidget {
  const _Blob({required this.color, required this.size});

  final Color color;
  final double size;

  @override
  Widget build(BuildContext context) {
    return IgnorePointer(
      child: Container(
        width: size,
        height: size,
        decoration: BoxDecoration(
          shape: BoxShape.circle,
          gradient: RadialGradient(colors: [color, color.withValues(alpha: 0)]),
        ),
      ),
    );
  }
}


/// Frosted panel used by the app bar and the bottom navigation. The blur is
/// limited to these two fixed bars: a full-screen BackdropFilter on every card
/// is what makes glass UIs stutter on mid-range phones.
class GlassBar extends StatelessWidget {
  const GlassBar({super.key, required this.child, this.blur = 18});

  final Widget child;
  final double blur;

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    return ClipRect(
      child: BackdropFilter(
        filter: ImageFilter.blur(sigmaX: blur, sigmaY: blur),
        child: DecoratedBox(
          decoration: BoxDecoration(
            color: dark ? Colors.white.withValues(alpha: 0.06) : Colors.white.withValues(alpha: 0.55),
            border: Border(
              top: BorderSide(color: dark ? Colors.white.withValues(alpha: 0.12) : Colors.white, width: 0.6),
            ),
          ),
          child: child,
        ),
      ),
    );
  }
}

/// The app mark: the same icon as the launcher, drawn small next to the name.
class AppLogo extends StatelessWidget {
  const AppLogo({super.key, this.size = 28});

  final double size;

  @override
  Widget build(BuildContext context) {
    return ClipRRect(
      borderRadius: BorderRadius.circular(size * 0.28),
      child: Image.asset(
        'assets/logo.png',
        width: size,
        height: size,
        fit: BoxFit.cover,
        errorBuilder: (context, error, stack) => Container(
          width: size,
          height: size,
          decoration: const BoxDecoration(
            gradient: LinearGradient(colors: [WasalColors.accent, WasalColors.accentSoft]),
          ),
          child: Icon(Icons.forum_rounded, size: size * 0.6, color: Colors.white),
        ),
      ),
    );
  }
}

import 'dart:ui';

import 'package:flutter/material.dart';

/// Wasal palette: the same violet-to-pink brand as the website, a deeper night
/// background for the phone, and a light "aurora" variant for daylight.
class WasalColors {
  static const accent = Color(0xFF7C5CFF);
  static const accent2 = Color(0xFFC04CF0);
  static const pink = Color(0xFFF45BC0);
  static const accentSoft = Color(0xFF35D6E8);
  static const rose = Color(0xFFFB7185);
  static const mint = Color(0xFF34D399);
  static const darkBg = Color(0xFF07060E);
  static const darkSurface = Color(0xFF141221);
  static const lightBg = Color(0xFFF6F4FF);
  static const lightSurface = Color(0xFFFFFFFF);
}

/// Text and icon colour that follows the theme, so nothing stays white on the
/// light theme.
Color ink(BuildContext context, [double alpha = 1]) =>
    Theme.of(context).colorScheme.onSurface.withValues(alpha: alpha);

/// Fill and hairline for quiet chips on a glass card.
/// A blocked person's name is drawn ashen: present, but plainly not there.
/// Same rule as the website, so the two sides never disagree.
TextStyle? ashenIfGone(BuildContext context, bool gone, TextStyle? base) {
  if (!gone) {
    return base;
  }
  return (base ?? DefaultTextStyle.of(context).style)
      .copyWith(color: ink(context, 0.38));
}

Color glassFill(BuildContext context) => Theme.of(context).brightness == Brightness.dark
    ? Colors.white.withValues(alpha: 0.10)
    : Colors.black.withValues(alpha: 0.05);

Color glassLine(BuildContext context) => Theme.of(context).brightness == Brightness.dark
    ? Colors.white.withValues(alpha: 0.24)
    : Colors.black.withValues(alpha: 0.12);

/// Brand gradients, shared by buttons, the logo wordmark and active states.
class WasalGradients {
  static const brand = LinearGradient(
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
    colors: [WasalColors.accent, WasalColors.accent2, WasalColors.pink],
  );

  static const cool = LinearGradient(
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
    colors: [WasalColors.accent, WasalColors.accentSoft],
  );

  static const warm = LinearGradient(
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
    colors: [WasalColors.rose, WasalColors.pink],
  );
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

  // A tighter, more deliberate type scale than the Material default: bigger
  // names, calmer metadata, and a roomier body for Arabic.
  final text = base.textTheme.copyWith(
    titleLarge: const TextStyle(fontSize: 21, fontWeight: FontWeight.w800, height: 1.25),
    titleMedium: const TextStyle(fontSize: 16.5, fontWeight: FontWeight.w700, height: 1.3),
    titleSmall: const TextStyle(fontSize: 14.5, fontWeight: FontWeight.w700, height: 1.3),
    bodyLarge: const TextStyle(fontSize: 16, height: 1.55),
    bodyMedium: const TextStyle(fontSize: 15, height: 1.6),
    bodySmall: const TextStyle(fontSize: 12, height: 1.4),
    labelLarge: const TextStyle(fontSize: 14.5, fontWeight: FontWeight.w700),
    labelMedium: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600),
    labelSmall: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600, height: 1.2),
  ).apply(bodyColor: dark ? Colors.white.withValues(alpha: 0.94) : const Color(0xFF16121F));

  base = base.copyWith(textTheme: text);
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
      scrolledUnderElevation: 0,
      centerTitle: false,
      titleTextStyle: base.textTheme.titleLarge?.copyWith(
        fontWeight: FontWeight.w800,
        color: dark ? Colors.white : Colors.black87,
      ),
    ),
    cardTheme: CardThemeData(
      elevation: 0,
      margin: EdgeInsets.zero,
      color: dark ? Colors.white.withValues(alpha: 0.055) : Colors.white.withValues(alpha: 0.82),
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(24),
        side: BorderSide(color: dark ? Colors.white.withValues(alpha: 0.09) : Colors.white, width: 1),
      ),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: dark ? Colors.white.withValues(alpha: 0.05) : Colors.white,
      hintStyle: TextStyle(
        fontSize: 14.5,
        color: (dark ? Colors.white : Colors.black).withValues(alpha: 0.42),
      ),
      border: OutlineInputBorder(
        borderRadius: BorderRadius.circular(18),
        borderSide: BorderSide.none,
      ),
      enabledBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(18),
        borderSide: BorderSide(color: dark ? Colors.white.withValues(alpha: 0.07) : const Color(0x11000000)),
      ),
      focusedBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(18),
        borderSide: BorderSide(color: WasalColors.accent.withValues(alpha: 0.65), width: 1.4),
      ),
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        minimumSize: const Size.fromHeight(52),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18)),
        textStyle: base.textTheme.labelLarge?.copyWith(fontSize: 16, fontWeight: FontWeight.w700),
      ),
    ),
    navigationBarTheme: NavigationBarThemeData(
      backgroundColor: Colors.transparent,
      elevation: 0,
      indicatorColor: Colors.transparent,
      labelBehavior: NavigationDestinationLabelBehavior.alwaysHide,
    ),
    snackBarTheme: SnackBarThemeData(
      behavior: SnackBarBehavior.floating,
      backgroundColor: dark ? const Color(0xFF1E1B2E) : const Color(0xFF221E33),
      contentTextStyle: const TextStyle(fontSize: 14, color: Colors.white),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
      insetPadding: const EdgeInsets.fromLTRB(16, 0, 16, 96),
    ),
    dialogTheme: DialogThemeData(
      backgroundColor: dark ? const Color(0xFF16131F) : Colors.white,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(24)),
    ),
    bottomSheetTheme: BottomSheetThemeData(
      backgroundColor: dark ? const Color(0xFF131020) : Colors.white,
      showDragHandle: true,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
      ),
    ),
    dividerTheme: DividerThemeData(
      color: (dark ? Colors.white : Colors.black).withValues(alpha: 0.07),
      thickness: 1,
      space: 1,
    ),
  );
}

/// Soft aurora wash used behind the content: three tinted lights over a deep
/// night sky, mirroring the pastel wash the website paints.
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
              ? const [Color(0xFF07060E), Color(0xFF120E22), Color(0xFF08060F)]
              : const [Color(0xFFF7F4FF), Color(0xFFEDE7FF), Color(0xFFF7F4FF)],
        ),
      ),
      child: Stack(
        children: [
          Positioned(
            top: -120,
            left: -70,
            child: _Blob(color: WasalColors.accent.withValues(alpha: dark ? 0.42 : 0.20), size: 320),
          ),
          Positioned(
            top: 140,
            right: -110,
            child: _Blob(color: WasalColors.pink.withValues(alpha: dark ? 0.22 : 0.14), size: 300),
          ),
          Positioned(
            bottom: -140,
            right: -60,
            child: _Blob(color: WasalColors.accentSoft.withValues(alpha: dark ? 0.20 : 0.16), size: 340),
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
  const GlassBar({super.key, required this.child, this.blur = 18, this.rounded = false});

  final Widget child;
  final double blur;
  final bool rounded;

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    return ClipRRect(
      borderRadius: BorderRadius.circular(rounded ? 28 : 0),
      child: BackdropFilter(
        filter: ImageFilter.blur(sigmaX: blur, sigmaY: blur),
        child: DecoratedBox(
          decoration: BoxDecoration(
            color: dark ? const Color(0xFF12101D).withValues(alpha: 0.72) : Colors.white.withValues(alpha: 0.66),
            borderRadius: BorderRadius.circular(rounded ? 28 : 0),
            border: Border.all(
              color: dark ? Colors.white.withValues(alpha: 0.10) : Colors.white,
              width: 0.8,
            ),
          ),
          child: child,
        ),
      ),
    );
  }
}

/// A card with the app's glass treatment: a faint top-lit gradient, a hairline
/// border and a wide, very soft shadow. No backdrop blur, so scrolling stays at
/// 60fps on cheaper phones.
class GlassCard extends StatelessWidget {
  const GlassCard({
    super.key,
    required this.child,
    this.radius = 24,
    this.padding = EdgeInsets.zero,
    this.tint,
    this.onTap,
  });

  final Widget child;
  final double radius;
  final EdgeInsetsGeometry padding;
  final Color? tint;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    final card = DecoratedBox(
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(radius),
        gradient: LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: dark
              ? [
                  Colors.white.withValues(alpha: 0.085),
                  Colors.white.withValues(alpha: 0.035),
                ]
              : [Colors.white.withValues(alpha: 0.95), Colors.white.withValues(alpha: 0.78)],
        ),
        border: Border.all(
          color: dark ? Colors.white.withValues(alpha: 0.10) : Colors.white,
          width: 1,
        ),
        boxShadow: [
          BoxShadow(
            color: tint ?? (dark ? const Color(0xFF000000) : WasalColors.accent).withValues(alpha: dark ? 0.35 : 0.08),
            blurRadius: 26,
            offset: const Offset(0, 10),
          ),
        ],
      ),
      child: Padding(padding: padding, child: child),
    );

    if (onTap == null) return card;
    return Pressable(onTap: onTap!, radius: radius, child: card);
  }
}

/// Scales down slightly while pressed. Cheap (one transform) and it is what
/// makes a list of cards feel native rather than web-like.
class Pressable extends StatefulWidget {
  const Pressable({super.key, required this.child, required this.onTap, this.radius = 20, this.scale = 0.985});

  final Widget child;
  final VoidCallback onTap;
  final double radius;
  final double scale;

  @override
  State<Pressable> createState() => _PressableState();
}

class _PressableState extends State<Pressable> {
  bool _down = false;

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTapDown: (_) => setState(() => _down = true),
      onTapCancel: () => setState(() => _down = false),
      onTapUp: (_) => setState(() => _down = false),
      onTap: widget.onTap,
      child: AnimatedScale(
        scale: _down ? widget.scale : 1,
        duration: const Duration(milliseconds: 130),
        curve: Curves.easeOut,
        child: widget.child,
      ),
    );
  }
}

/// Round icon button with the glass treatment, used across the headers.
class GlassIconButton extends StatelessWidget {
  const GlassIconButton({super.key, required this.icon, required this.onPressed, this.tooltip, this.size = 40});

  final IconData icon;
  final VoidCallback? onPressed;
  final String? tooltip;
  final double size;

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    final button = Pressable(
      radius: size,
      onTap: onPressed ?? () {},
      child: Container(
        width: size,
        height: size,
        decoration: BoxDecoration(
          shape: BoxShape.circle,
          color: dark ? Colors.white.withValues(alpha: 0.07) : Colors.white.withValues(alpha: 0.9),
          border: Border.all(color: dark ? Colors.white.withValues(alpha: 0.10) : Colors.white),
        ),
        child: Icon(icon, size: size * 0.46, color: dark ? Colors.white.withValues(alpha: 0.9) : const Color(0xFF2A2440)),
      ),
    );
    return tooltip == null ? button : Tooltip(message: tooltip!, child: button);
  }
}

/// Loading placeholder that breathes instead of spinning.
class ShimmerBox extends StatefulWidget {
  const ShimmerBox({super.key, required this.height, this.width, this.radius = 14});

  final double height;
  final double? width;
  final double radius;

  @override
  State<ShimmerBox> createState() => _ShimmerBoxState();
}

class _ShimmerBoxState extends State<ShimmerBox> with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(vsync: this, duration: const Duration(milliseconds: 1100))..repeat(reverse: true);

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    return AnimatedBuilder(
      animation: _c,
      builder: (context, _) => Container(
        width: widget.width,
        height: widget.height,
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(widget.radius),
          color: (dark ? Colors.white : Colors.black).withValues(alpha: 0.04 + 0.05 * _c.value),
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
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(size * 0.30),
        boxShadow: [
          BoxShadow(color: WasalColors.accent.withValues(alpha: 0.45), blurRadius: size * 0.55, offset: Offset(0, size * 0.14)),
        ],
      ),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(size * 0.30),
        child: Image.asset(
          'assets/logo.png',
          width: size,
          height: size,
          fit: BoxFit.cover,
          errorBuilder: (context, error, stack) => Container(
            width: size,
            height: size,
            decoration: const BoxDecoration(gradient: WasalGradients.cool),
            child: Icon(Icons.forum_rounded, size: size * 0.6, color: Colors.white),
          ),
        ),
      ),
    );
  }
}

/// "وصال" in the brand gradient, used beside the mark in the header.
class Wordmark extends StatelessWidget {
  const Wordmark({super.key, this.size = 22});

  final double size;

  @override
  Widget build(BuildContext context) {
    return ShaderMask(
      blendMode: BlendMode.srcIn,
      shaderCallback: (rect) => WasalGradients.brand.createShader(rect),
      child: Text(
        'وصال',
        style: TextStyle(
          fontSize: size,
          fontWeight: FontWeight.w900,
          height: 1.1,
          color: Colors.white,
          letterSpacing: -0.2,
        ),
      ),
    );
  }
}

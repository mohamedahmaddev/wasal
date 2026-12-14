/// The version shown in settings. Kept here as one plain constant because
/// reading the bundle needs a plugin the app does not carry, and a number
/// typed straight into a screen drifted once already: the settings page said
/// 1.0.2 while the phone was running 1.0.3. `test/app_version_test.dart`
/// compares this with pubspec.yaml, so the two cannot part again.
const String appVersion = '1.0.4';

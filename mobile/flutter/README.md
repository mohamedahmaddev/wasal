# وصال — تطبيق الموبايل (Flutter)

الكود ده هو نفس كود التطبيق اللي بيتبني منه الـ APK المنشور على
`https://wasal-45zl.onrender.com/download/wasal-flutter.apk`.
اتحط هنا في الريبو كنسخة احتياطية مقروءة، ومحدَّث مع آخر شيب.

## إيه اللي جوه

| مسار | إيه فيه |
| --- | --- |
| `lib/screens/` | كل الشاشات: الفيد، الشات، المكالمات، الجروبات، الستوري، الإعدادات |
| `lib/calls/` | `call_manager.dart` — WebRTC، الرنين، الرد، الكاميرا |
| `lib/api/api_client.dart` | كل نداءات الـ API (`/api/v1/...`) |
| `lib/strings.dart` | القاموس العربي/الإنجليزي |
| `lib/theme.dart` | التصميم الزجاجي (التطبيق بس، مش الموقع) |
| `test/goldens/` | صور الشاشات اللي الاختبارات بتقارن بيها |
| `android/` | إعدادات أندرويد (minSdk 24، arm64) |

## البناء

```bash
flutter pub get
flutter test                                    # اختبارات الشاشات والصور
flutter test --update-goldens test/screens_test.dart   # لو غيّرت شكل شاشة
flutter build apk --release --no-tree-shake-icons --target-platform android-arm64
```

بعد البناء انسخ الـ APK على مسار التنزيل اللي الموقع بيخدمه:

```bash
cp build/app/outputs/flutter-apk/app-release.apk ../public/download/wasal-flutter.apk
```

الاختبارات بتحتاج خطوط Noto و خط أيقونات Material على الجهاز اللي بيشغّلها
(بيدوّر عليها في مسارات معروفة وبيتخطاها لو مش موجودة).

## ملاحظة

- التطبيق بيستخدم نفس الـ API بتاع الموقع، فأي ميزة جديدة لازم تتحط في الاتنين.
- التصميم الزجاجي والشعار للتطبيق بس. الموقع بستايله الحالي.
- الإشعارات (Push) لسه مش شغالة لحد ما مفتاح Firebase يوصل للسيرفر.

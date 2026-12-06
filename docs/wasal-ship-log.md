# سجل شيب منصة وصال (Wasal ship log)

آخر تحديث: 2026-12-06 19:07 القاهرة. كل بند بيقول اشتغل على الويب ولا التطبيق ولا الاتنين.

## الحالة الحالية

- الموقع: https://wasal-45zl.onrender.com — بيتنشر تلقائيًا من `main` على Render.
- آخر نسخة لايف: commit `ae3d1b9` (تحقق منها من `/version`).
- التطبيق: https://wasal-45zl.onrender.com/download/wasal-flutter.apk
  - بناء 62,402,621 بايت، sha256 يبدأ بـ `f357af67…`.
  - موقَّع بمفتاح إصدار ثابت جديد (cert sha256 `9ed9ee23baf7…`). المفتاح القديم (debug) ضاع مع الساندبوكس، فاللي عنده نسخة قديمة لازم يمسحها ويثبّت الجديدة مرة واحدة.
- 385 اختبار PHP (2 فشل بيئي في SeederTest بسبب ADMIN_PASSWORD فاضي محليًا) و23 اختبار Flutter.

## 2026-12-06

| commit | إيه اللي اشتغل | السطح |
| --- | --- | --- |
| `b0e94cd` | شارة المكالمات الفايتة على تاب المكالمات: `users.calls_seen_at`، `CallService::unseenMissedFor/markSeen`، شارة في `LayoutComposer` (بحد أقصى 9+)، `missed_calls` في `/api/v1/counts`، و`POST /api/v1/calls/seen`. | ويب + API |
| `d4a0d25` | نفس الشارة في التطبيق: `AppState.missedCalls`، شارة على تاب المكالمات، وتتصفّر لما التاب يفتح (`markCallsSeen` + `refreshCounts`). | تطبيق |
| `6d00420` | نشر الـ APK الجديد على مسار التنزيل + توقيع بمفتاح إصدار ثابت (key.properties مستثنى من git). | تطبيق |
| `5abb665` | صفحات (Pages) في الـ API: قائمة بفلترة وبحث، صفحة ببوستاتها، متابعة/إلغاء متابعة، وإنشاء صفحة. | API |
| `f5e67da` | شاشات الصفحات في التطبيق (قائمة + صفحة + إنشاء) وزر في تاب الاستكشاف. | تطبيق |
| `589b17f` | بوست من التطبيق على الصفحة (للمالك) + إشعار للمتابعين: `POST /api/v1/pages/{slug}/posts`. | API + تطبيق |
| `fb7c7ea` | تعديل/حذف الجروب + شاشة الأعضاء بالأدوار (API + تطبيق + APK). | API + تطبيق |
| `3d27987` | غلاف الجروب من التطبيق (`POST /api/v1/groups/{slug}/cover`) — الـ API جاهز ومختبَر، والـ APK لسه. | API + تطبيق |
| `2a99fcd` | غلاف الصفحة + غلاف الجروب من التطبيق، والـ APK اتنشر (62,664,765 بايت، sha `2a499f5e`). | API + تطبيق |
| `القادم` | شريط الهاشتاجات الأكثر استخدامًا في شاشة الاستكشاف (كود جاهز، محتاج APK). | تطبيق |
| `96747c8` | الهاشتاجات: `GET /api/v1/hashtags` (الأكثر استخدامًا) و`GET /api/v1/hashtags/{name}` + شاشة الهاشتاج في التطبيق + الـ APK (sha `224b9f83`). | API + تطبيق |
| `eedccc8` + APK | تعديل/حذف الجروب من التطبيق (`PUT/DELETE /api/v1/groups/{slug}` + منيو للمالك في شاشة الجروب). | API + تطبيق |
| `9cdc9e4` | تعديل وحذف الصفحة من التطبيق (`PUT/DELETE /api/v1/pages/{slug}` + منيو في شاشة الصفحة للمالك). | API + تطبيق |

### إصلاحات المكالمات (6 ديسمبر)
- `c186254`: الـ SDP كان بيتقص من آخره لأن `TrimStrings` بيشيل المسافات من كل حقل؛ اتصلح بـ `trimStrings(except: ['offer.sdp','answer.sdp'])` في `bootstrap/app.php`. اختبارات `CallSdpTest` بتثبتها (وفشلت فعليًا قبل الإصلاح).
- `c186254`: البث كان بيبعت المكالمة كاملة (offer + answer ≈ 10.2KB) وده فوق حد الـ socket فمكالمة الفيديو كانت بترجع 500 في answer/end. بقى البث يبعت الـ offer وقت الرنين، والمكالمة من غير offer وقت الرد، و{id,status,kind,تواريخ} وقت الإنهاء.
- `d3cfc78` + `a1ba100`: خدمة أندرويد حقيقية للمكالمات (`CallForegroundService`, نوع microphone|camera) بتشتغل مع بداية الرنة/الاتصال وبتقف مع نهاية المكالمة، مع قناة `wasal/call_service` في MainActivity. الـ APK المنشور 98,999,823 بايت، sha256 `33f556b3…`. لسه محتاج تجربة على جهاز حقيقي بقفل شاشة قبل ما نقول إن مكالمة الشاشة المقفولة شغالة.
- `4021383`: صلاحيات `FOREGROUND_SERVICE` و`FOREGROUND_SERVICE_MICROPHONE` و`FOREGROUND_SERVICE_CAMERA` في المانيفست (متأكدين منها بـ aapt2 على الـ APK المنشور). لسه محتاج foreground service فعلي عشان المكالمة تفضل شغالة والشاشة مقفولة.
- TURN شغال في الإنتاج: الحساب على Metered (خطة مجانية 500MB/شهر، من غير كارت، منطقة Global)، والاعتماد محفوظ في الـ vault باسم "Metered TURN credential (wasal)". المتغيرات `TURN_URLS/TURN_USERNAME/TURN_CREDENTIAL` مضبوطة في بيئة Render للخدمة srv-dc8hav2jnfac73dt5v80.
  - `GET /api/v1/calls/ice` بقى بيرجّع `turn:global.relay.metered.ca:443` و`:80` و`:80?transport=tcp` مع الـ username، وكل الـ STUN القديم.
  - التحقق: المنفذ 3478 و443 و80 مفتوحين على `global.relay.metered.ca`، وChrome حقيقي بـ RTCPeerConnection جمّع 6 مرشحين منهم 3 من نوع `typ relay` عن طريق 172.238.47.216.
  - ملاحظة: 500MB شهريًا بتتخصم من كل مكالمة معتمدة على الـ relay، فلو الاستخدام زاد لازم نتابعها.

### الهايلايتس (6 ديسمبر)
- `63a851a`: هايلايتس الستوري على الويب + API: جدولين (`story_highlights`, `story_highlight_items`) بكاسكيد، صفحات البروفايل والأرشيف، ومسارات `POST/GET/DELETE /highlights`. 10 اختبارات.
- `7251a9e`: نفس الحاجة في التطبيق: صف الهايلايتس في البروفايل، شاشة اختيار من الأرشيف، ومشغّل الهايلايت (بيعيد استخدام مشغل الستوري). لود الهايلايتس في البروفايل متسامح: لو فشل البروفايل بيفتح عادي.
- `b84b7b0`: الـ APK، 99,098,235 بايت، sha256 `39efbffb…`.

### سبب فشل البناء الحقيقي (مهم)
الـ sandbox عنده حد ذاكرة فعلي حوالي 1.3GB مش 2GB. `dart:frontend_s` بياخد ~930MB وقت الـ kernel، فلو Gradle شغال بـ 640MB الـ OOM killer بيقتله ورسالة الفشل تطلع فاضية (`Target kernel_snapshot_program failed: Exception`). الحل هو نفس الوصفة بالظبط:
1) heap صغير (256m/128m + `org.gradle.workers.max=1`) → الـ kernel بيكوم ويطلع `app.dill`، والتغليف بيفشل أو يطول.
2) رجّع `gradle.properties` من الريبو → البناء بيلاقي الـ kernel جاهز ويخلص في ~40 ثانية.
لو عملت العكس (normal heap الأول) الـ kernel هيتقتل. تشييك `dmesg | tail` بيوري `Out of memory: Killed process … dart:frontend_s`.

### طريقة البناء اللي بتنجح (وصفة خطوتين)
البناء على الصندوق ده بيفشل في خطوة الـ AOT kernel لما الذاكرة تكون مشدودة (رسالة فاضية).
الوصفة اللي بتنجح دايمًا:
1) قلّل الـ heap في `mobile/flutter/android/gradle.properties` لـ `-Xmx256m -XX:MaxMetaspaceSize=160m` و `kotlin.daemon.jvmargs=-Xmx128m`، وابني: الخطوة دي بتعدّي الـ kernel وبعدين تفشل في `:app:packageRelease` (طبيعي).
2) رجّع الملف زي ما هو في الريبو (`git checkout -- mobile/flutter/android/gradle.properties`) وابني تاني: الـ kernel بيكوم كاش والتغليف بيكمل بنجاح في ~30 ثانية.
الـ APK بعد كده: انسخه على `public/download/wasal-flutter.apk`، كوميت، بوش، وتأكد من sha256 تحميل كامل.

### ملاحظة بناء مهمة (٢)
البناء بيرمي `Target kernel_snapshot_program failed: Exception` من غير رسالة لما الذاكرة تكون مشدودة:
نفس أمر الـ frontend_server لما بيتشغّل لوحده بينجح. مع `org.gradle.jvmargs=-Xmx256m` الخطوة دي بتعدّي،
بس بعدها `:app:packageRelease` بيفشل (`IncrementalSplitterRunnable`) لأن الـ heap صغير على التغليف.
الحل العملي: جرّب البناء على صندوق فاضي، وقلّل الـ heap مؤقتًا للـ kernel بس، وبعدها ابني بـ 640m تاني.

### ملاحظة بناء مهمة
`flutter build apk` بيفشل أحيانًا بـ `Target kernel_snapshot_program failed: Exception` من غير أي رسالة،
من غير سبب في الكود: نفس أمر الـ frontend_server لما بيتشغّل يدوي بيكمّل بنجاح (exit 0) ويكتب `app.dill`،
وبعدها البناء العادي بينجح. يعني الحل: أعِد البناء (مرة أو مرتين)؛ مفيش داعي تعدّل أي Dart.
| `ae3d1b9` | تنظيف ملف gradle متسرب من الريبو. | — |
| `2f80a6a` | إثبات صلاحية الدفع بعد reset للساندبوكس. | — |

## اللي قبله (من ef64683 وورا)

- مكالمات: إصلاح المايك/الكاميرا (هيدر `Permissions-Policy`)، رنين 40 ثانية، نغمة رنين/رنين رجوع، fallback بـ HTTP polling، حالة مشغول (409)، صفحة سجل المكالمات على الويب والتطبيق، تنبيه المكالمة الفايتة في الإشعارات، وزر إعادة الاتصال في الشات (إصلاح الكليك في `6698527` مع اختبار انحدار).
- ويب: وميض عنوان التاب، اهتزاز وإشعار المتصفح عند مكالمة جاية، وبانر تفعيل التنبيهات في صفحة المكالمات.
- جروبات: API كامل (قائمة، عرض، انضمام، خروج، بوست، إنشاء، طلبات انضمام، موافقة، رفض) + شاشات التطبيق (القائمة، صفحة الجروب، شيت جروب جديد، موافقة المالك).
- نسخة كود التطبيق محفوظة في الريبو تحت `mobile/flutter`.

## لسه مفتوح

- نسخة احتياطية مشفّرة من مفتاح التوقيع في الريبو (مستنية موافقة المستخدم على عنصر الفولت "Wasal keystore backup passphrase").
- مفتاح Render API (مش ضروري دلوقتي: النشر شغال من git hook).
- إشعارات Firebase: مستنية service-account key.
- تحقق مكالمة حقيقية بين جهازين: محتاج المستخدم.

## `5b64828` — بحث في رسايل الشات (ويب + تطبيق)

- ويب: زر بحث في هيدر الشات + بانل نتايج، `GET /chat/@{user}/search?q=`. الضغط على نتيجة بيقفل البانل ويروح للرسالة نفسها في المحادثة.
- تطبيق: شاشة `ChatSearchScreen` + `ApiClient.searchChat`، `GET /api/v1/chats/{user}/search?q=`.
- البحث محصور في محادثة واحدة، حرفين على الأقل، والـ `%` و `_` بتتحول لمسافات قبل الـ LIKE.
- 6 اختبارات في `tests/Feature/ChatSearchTest.php`.
- APK: `public/download/wasal-flutter.apk`، 99,098,359 بايت، sha256 `da21eccdef7c95c1`.

## `f1cc8d6` — اختيار غلاف الهايلايت (ويب + تطبيق)

- migration: `cover_story_id` على `story_highlights` (بيرجع لأحدث ستوري لو مفيش اختيار أو الستوري اتمسحت).
- ويب: زر ✓ على كل ستوري في صفحة الهايلايت للمالك، `POST /highlights/{id}/cover`.
- تطبيق: ضغطة طويلة على الهايلايت بتاعي بتفتح اختيار الغلاف، `PUT /api/v1/highlights/{id}/cover`.
- 4 اختبارات في `tests/Feature/HighlightCoverTest.php`.
- APK: sha256 `ee19a72c79e19cbc`.

## `b10d230` — مسودة البوست (ويب + تطبيق)

- جدول `post_drafts` (مسودة واحدة لكل شخص)، `GET/PUT/DELETE /api/v1/drafts/post` ونفس الراوتس على الويب (`draft/post`).
- ويب: صندوق النشر بيحفظ تلقائيًا بعد 1.2 ثانية من آخر كتابة وبيرجّع المسودة، والنشر بيمسحها.
- تطبيق: شيت النشر بيجيب المسودة ويحفظ تلقائيًا، والنشر بيمسحها من السيرفر.
- 5 اختبارات في `tests/Feature/PostDraftTest.php`.
- APK: sha256 `b9818d24d7fb1c40`.

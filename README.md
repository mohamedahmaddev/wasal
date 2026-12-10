# وصال (Wasal)

منصة تواصل اجتماعي مبنية بـ **Laravel 13** و **PHP 8.3+**، ومعاها تطبيق أندرويد بـ **Flutter**.

## المميزات

- تسجيل حساب وتسجيل دخول (بالإيميل أو اسم المستخدم) مع Cloudflare Turnstile ومسألة حسابية ضد البوتات
- بروفايل شخصي: صورة، كوفر، نبذة، هايلايتس، وقايمة زوار البروفايل
- بوستات نصية أو بصور، مع لايكات وتعليقات وريبوست، وتعديل البوست بسجل تعديلات، وحفظ البوستات
- استفتاءات (poll) جوه البوست، ومنشن بالأسماء، وهاشتاجات #عربي و #English بلينكات وصفحة لكل هاشتاج
- فيد فيه اللي بتتابعهم + صفحة استكشاف + بحث في الناس والبوستات والهاشتاجات
- ستوريات بتختفي بعد 24 ساعة، مع أرشيف خاص بيك، وهايلايتس، وقايمة «أصحاب قريبين»
- رسايل خاصة: صور، ردود، بحث جوه المحادثة، كتم وتثبيت وأرشفة المحادثة، مؤشر كتابة، وعداد غير المقروء
- مكالمات صوت وفيديو بين المستخدمين
- جروبات: أعضاء، طلبات انضمام، دعوة أصحاب، وبوستات جوه الجروب
- صفحات (pages) لأي جهة أو مشروع
- مناسبات: إنشاء وتعديل وحذف، انضمام، دعوة أصحاب، عدّ تنازلي، مشاركة، وتنبيه قبل الميعاد
- إشعارات: الجرس بفلاتر (كل حاجة / مناسبات)، وتفضيلات لكل نوع، وبوش على الموبايل عن طريق Firebase
- بلوك وإبلاغ عن المستخدمين، ولوحة أدمن (إحصائيات، مستخدمين، بوستات، بلاغات، إعدادات البوش)
- إعدادات خصوصية (مين يشوف الستوري ومين يبعت رسايل) و«اخرج من كل الأجهزة»
- واجهة عربي/إنجليزي بتتبدل RTL/LTR، والموقع والتطبيق بتوقيت القاهرة
- API كامل تحت `/api/v1` بيستخدمه تطبيق أندرويد (Flutter) الموجود في `mobile/flutter`

## التشغيل بأمر واحد (Docker)

```bash
docker compose up --build
```

وافتح: http://localhost:8000

أول تشغيل بيعمل migrate ويزوّد 3 مستخدمين تجريبيين ببوستات (باسورد كلهم: `password`):
`sara@wasal.test` / `ahmed@wasal.test` / `mona@wasal.test`

## التشغيل بدون Docker

محتاج PHP 8.5 و Composer:

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

## بنية المشروع

| المكان | الوظيفة |
|---|---|
| `app/Models` | User, Post, Comment, Like + العلاقات (follows) |
| `app/Http/Controllers` | الفيد، البوستات، اللايكات، التعليقات، الفولو، البروفايل، الإشعارات، البحث |
| `app/Notifications` | إشعارات النشاط (database channel) |
| `resources/views` | Blade بواجهة عربية RTL وTailwind |
| `routes/web.php` | كل الراوتس |

الداتابيز: SQLite (افتراضي، سهل التشغيل) — ممكن تتغير لـ MySQL من `.env`.

## تخزين المرفقات (صور وتسجيلات صوتية)

المرفقات بتتخزن في مكان واحد بيتحدد بمتغير واحد في `.env`:

```env
# database: المرفقات جوّه الداتابيز نفسها (الافتراضي — مناسب للاستضافة المجانية
# اللي مالهاش ديسك ثابت، زي Render، فالمرفقات مبتضيعش مع كل deploy)
MEDIA_DRIVER=database

# disk: المرفقات على ديسك السيرفر في storage/app/public
MEDIA_DRIVER=disk
```

- الصور بتتصغّر أوتوماتيك لأقصى ضلع 1600px وإعادة ترميز JPEG/WebP بجودة 82 قبل التخزين،
  فصورة موبايل 4 ميجا بتتحول عادةً لمئات الكيلوبايت.
- حدود الرفع: صورة 5 ميجا، تسجيل صوتي 10 ميجا.
- المرفقات المخزنة في الداتابيز بتتقدّم من `GET /media/{id}` بهيدر
  `Cache-Control: public, max-age=31536000, immutable` و`ETag` (فالمتصفح بيحمّلها مرة واحدة).
- لو غيّرت من `database` لـ `disk` (أو العكس) الملفات القديمة بتفضل شغالة في مكانها؛
  لنقل اللي على الديسك للداتابيز شغّل:

```bash
php artisan media:import          # ينقل الملفات ويسيب الأصل على الديسك
php artisan media:import --prune  # ينقل الملفات ويمسح الأصل بعد النجاح
```

## النشر على سيرفر خاص أو Hostinger (VPS)

1. **المتطلبات:** PHP 8.3+ (8.5 مستحسن) مع `pdo_mysql`/`pdo_pgsql`، `mbstring`، `gd`، `zip`، `xml`،
   Composer، وNginx أو Apache. المجلد العام (document root) لازم يبقى `public/`.
2. **الكود والإعدادات:**
   ```bash
   git clone <repo> wasal && cd wasal
   composer install --no-dev --optimize-autoloader
   cp .env.example .env
   php artisan key:generate
   ```
   في `.env` اضبط `APP_URL`، بيانات الداتابيز، و`APP_ENV=production` و`APP_DEBUG=false`.
   على سيرفر عادي سيب `MEDIA_DRIVER=disk`.
3. **الداتابيز والمرفقات:**
   ```bash
   php artisan migrate --force
   php artisan storage:link      # يعمل symlink من public/storage لـ storage/app/public
   chmod -R ug+rwx storage bootstrap/cache
   chown -R www-data:www-data storage bootstrap/cache   # أو مستخدم الـweb server
   ```
   لو الـsymlink ممنوع على استضافتك، بديل: خلّي `MEDIA_DRIVER=database`.
4. **الكاش بعد كل نشر:**
   ```bash
   php artisan config:cache && php artisan view:cache
   ```
   (وقبلها `php artisan optimize:clear` لو كنت غيّرت `.env`.)
   **ما تشغّلش `route:cache`**: فيه راوتس معمولة بـclosure في `routes/web.php` والأمر بيفشل معاها.
5. **Queue worker** — الإشعارات بتتسجل في الداتابيز مباشرة، لكن لو شغّلت jobs/إشعارات بالإيميل
   لازم worker شغال دايماً:
   ```bash
   php artisan queue:work --tries=3 --timeout=90
   ```
   على Hostinger استخدم **Supervisor** أو cron كل دقيقة:
   `* * * * * cd /home/USER/wasal && php artisan queue:work --stop-when-empty >> /dev/null 2>&1`
6. **Reverb (WebSocket)** — لو عايز الشات لحظي حقيقي بدل الـpolling:
   ```bash
   php artisan reverb:start --host=0.0.0.0 --port=8080
   ```
   وافتح البورت 8080 (أو مرّره من Nginx كـWebSocket proxy على `/app`)، واضبط
   `REVERB_APP_ID` و`REVERB_APP_KEY` و`REVERB_APP_SECRET` و`REVERB_HOST` و`REVERB_PORT` في `.env`،
   وشغّل الـworker اللي فوق (Reverb محتاج queue worker معاه).
7. **شهادة SSL** من Hostinger/Let's Encrypt، وخلّي `APP_URL` بـ`https://`.
8. **مفتاح التطبيق (APP_KEY) وبيانات البوش:** بيانات Firebase (service account + refresh token)
   متخزنة مشفّرة في جدول `push_credentials` وبتتظبط من `/admin/push`، والتشفير مربوط بـ`APP_KEY`.
   لو نقلت الموقع لمكان جديد: انسخ نفس `APP_KEY` من الاستضافة القديمة، أو ولّد واحد جديد
   وأدخل بيانات Firebase تاني مرة من `/admin/push`.
9. **Turnstile على دومين جديد:** مفاتيح Turnstile مرتبطة بالدومين في لوحة Cloudflare، فلازم
   تضيف الدومين الجديد للـwidget، وإلا الفورم بيرجع لمفاتيح الاختبار اللي بتعدّي أي حد
   (المسألة الحسابية وميدلوير البوتات لسه شغالين).
10. **مين اللي شغّال فعلًا:** `GET /version` بيرجّع الكوميت الحالي. على Render بيقراه من
    `RENDER_GIT_COMMIT`، وعلى أي استضافة تانية حط `APP_COMMIT` أو سيبه فاضي وهو بيقراه من `.git`.
11. **مفيش cron؟ مش مشكلة:** الأعمال المستحقة (تنبيهات المناسبات وغيرها) بتتنفذ من أول طلب
    صفحة عن طريق `app/Http/Middleware/RunDueWork.php`. ولو فيه cron متاح، الأفضل:
    `* * * * * cd /home/USER/wasal && php artisan schedule:run`
    و`*/5 * * * * cd /home/USER/wasal && php artisan queue:work --stop-when-empty --max-time=50`.
    **الترحيلات (migrations) على الجدول:** `routes/console.php` فيه `migrate --force` كل دقيقة،
    فالبوش اللي معاه ترحيل جديد بيلحقه الجدول لوحده في أول دقيقة بعد النشر من غير ما حد يفتح
    شل. الأمر idempotent: لو مفيش حاجة مستنية بيعمل استعلام واحد ويخرج. `GET /health` بيرجّع
    عدد الترحيلات المستنية، فلو رجع أكبر من صفر يبقى الـcron واقف.

## بناء التطبيق على استضافة معينة

التطبيق بياخد عنوان الـ API وقت البناء من `WASAL_API` (القيمة الافتراضية هي استضافة Render القديمة)،
فلو الموقع اتنقل لدومين جديد، أعِد بناء الـ APK بالعنوان الجديد:

```bash
cd mobile/flutter
flutter build apk --release --dart-define=WASAL_API=https://<الدومين-الجديد>/api/v1
```

ملف الـ APK اللي بيتنزّل من صفحة `/mobile` بيتحط على GitHub Release (مش جوه الريبو ولا على السيرفر)،
عشان الملف الكبير مياكلش باندويث الاستضافة.

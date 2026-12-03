# وصال (Wasal)

منصة تواصل اجتماعي مبنية بـ **Laravel 13** و **PHP 8.5**.

## المميزات

- تسجيل حساب وتسجيل دخول (بالإيميل أو اسم المستخدم)
- بروفايل شخصي: صورة، اسم مستخدم، نبذة
- بوستات نصية مع إمكانية إرفاق صورة
- لايكات وتعليقات
- متابعة (فولو/أنفولو) وقوائم المتابِعين
- فيد (تايم لاين) فيه بوستات اللي بتتابعهم + صفحة استكشاف
- بحث عن المستخدمين
- ستوريات بتختفي بعد 24 ساعة + أرشيف خاص بيك للستوريات المنتهية
- رسايل خاصة (شات) بين المستخدمين مع عداد غير المقروء وصور
- هاشتاجات #عربي و #English بلينكات وصفحة لكل هاشتاج
- ريبوست (إعادة نشر) للبوستات
- بلوك وإبلاغ (report) عن المستخدمين
- إعدادات خصوصية: مين يشوف الستوري ومين يبعت رسايل (الكل / المتابعين / محدش)
- لوحة أدمن: إحصائيات، إدارة المستخدمين والبوستات، مراجعة البلاغات (أول حساب يتسجل بيبقى أدمن)
- إشعارات (لايك، تعليق، متابعة جديدة، ريبوست)
- واجهة عربي/إنجليزي بتتبدل RTL/LTR على حسب اللغة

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
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   ```
   (وقبلها `php artisan optimize:clear` لو كنت غيّرت `.env`.)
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

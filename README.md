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
- ستوريات بتختفي بعد 24 ساعة
- رسايل خاصة (شات) بين المستخدمين مع عداد غير المقروء
- إشعارات (لايك، تعليق، متابعة جديدة)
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

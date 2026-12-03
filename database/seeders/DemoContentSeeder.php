<?php

namespace Database\Seeders;

use App\Models\Comment;
use App\Models\Hashtag;
use App\Models\Message;
use App\Models\Post;
use App\Models\Report;
use App\Models\Story;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * A small, repeatable set of demo accounts and content so the site is never
 * empty after a restart. Every step is idempotent: running it twice changes
 * nothing. Demo accounts get random passwords, so nobody can log in as them.
 */
class DemoContentSeeder extends Seeder
{
    /** @var array<int, array{name: string, username: string, email: string, bio: string}> */
    private const PEOPLE = [
        ['name' => 'سارة أحمد', 'username' => 'sara_ahmed', 'email' => 'sara@wasal.test', 'bio' => 'بحب القراية والقهوة ☕'],
        ['name' => 'أحمد علي', 'username' => 'ahmed_ali', 'email' => 'ahmed@wasal.test', 'bio' => 'مهندس سوفتوير 👨‍💻'],
        ['name' => 'منى حسن', 'username' => 'mona_hassan', 'email' => 'mona@wasal.test', 'bio' => 'مصورة فوتوغرافية 📷'],
        ['name' => 'يوسف كمال', 'username' => 'youssef_kamal', 'email' => 'youssef@wasal.test', 'bio' => 'بجري كل صباح 🏃'],
        // alaa has a real password kept in the vault for the live site, so the
        // seeder must never rewrite it: 'own_password' keeps DEMO_PASSWORD away.
        ['name' => 'الاء اسماعيل', 'username' => 'alaa_ismail', 'email' => 'alaa@wasal.test', 'bio' => 'بحب الرسم والموضة 🎨', 'own_password' => true],
    ];

    public function run(): void
    {
        // DEMO_PASSWORD gives the demo accounts a password that survives a
        // restart: the free instance wipes SQLite and reseeds, so a random one
        // would lock the demo users out on every deploy.
        $demoPassword = (string) env('DEMO_PASSWORD', '');

        $people = collect(self::PEOPLE)->map(function (array $person) use ($demoPassword) {
            $managed = $demoPassword !== '' && ! ($person['own_password'] ?? false);

            $user = User::firstOrCreate(
                ['email' => $person['email']],
                [
                    'name' => $person['name'],
                    'username' => $person['username'],
                    'bio' => $person['bio'],
                    'password' => Hash::make($managed ? $demoPassword : Str::random(40)),
                    'email_verified_at' => now(),
                ],
            );

            if ($managed && ! Hash::check($demoPassword, $user->password)) {
                $user->password = Hash::make($demoPassword);
                $user->save();
            }

            return $user;
        });

        [$sara, $ahmed, $mona, $youssef] = $people->all();

        $posts = [
            [$sara, 'أول بوست ليا على وصال! المكان شكله حلو 👌'],
            [$ahmed, 'حد جرب لارافيل 13؟ الإصدار الجديد تحفة 🔥 #laravel13'],
            [$mona, 'صباح الخير على الناس الحلوة 🌅'],
            [$youssef, 'جري الصبح في الزقازيق أحلى حاجة #رياضة'],
            [$people->last(), 'أهلاً بيا على وصال ✨'],
            [$sara, 'قهوة وكتاب ومفيش حاجة تانية ☕ #قراية'],
        ];

        foreach ($posts as [$author, $body]) {
            $post = Post::firstOrCreate(['user_id' => $author->id, 'body' => $body]);

            $tagIds = collect(Post::extractHashtags($body))
                ->map(fn (string $tag) => Hashtag::firstOrCreate(['name' => $tag])->id);

            $post->hashtags()->syncWithoutDetaching($tagIds);
        }

        $firstPost = Post::firstWhere('user_id', $sara->id);

        if ($firstPost) {
            Comment::firstOrCreate(
                ['post_id' => $firstPost->id, 'user_id' => $ahmed->id, 'body' => 'نورتي وصال 🌟'],
            );
            $firstPost->likes()->firstOrCreate(['user_id' => $ahmed->id]);
            $firstPost->likes()->firstOrCreate(['user_id' => $mona->id]);
        }

        $follows = [[$sara, [$ahmed, $mona]], [$ahmed, [$sara]], [$mona, [$sara, $ahmed]], [$youssef, [$sara]]];

        foreach ($follows as [$follower, $targets]) {
            foreach ($targets as $target) {
                $follower->following()->syncWithoutDetaching([$target->id]);
            }
        }

        Story::firstOrCreate(['user_id' => $mona->id, 'body' => 'ستوري تجريبية ✨']);

        Message::firstOrCreate([
            'sender_id' => $sara->id,
            'receiver_id' => $ahmed->id,
            'body' => 'إزيك يا أحمد، جربت الإصدار الجديد؟',
        ]);

        Report::firstOrCreate([
            'reporter_id' => $mona->id,
            'reported_id' => $youssef->id,
            'reason' => 'بلاغ تجريبي للاختبار',
        ]);

        // A couple of conversations with the admin account, so the chat page and
        // the conversation list have something in them on a fresh install.
        $admin = User::where('username', 'mohamed')->first();

        if ($admin) {
            $thread = [
                [$sara, $admin, 'أهلاً محمد، جربت الموقع الجديد؟', 55],
                [$admin, $sara, 'أهلاً سارة، جربته وتمام جدًا 👌', 50],
                [$sara, $admin, 'الشات بيوصل لحظي فعلًا، جامد', 45],
                [$admin, $sara, 'لو في أي حاجة مش عاجباكي قوليلي', 40],
                [$ahmed, $admin, 'مبروك على الإطلاق يا هندسة 🎉', 30],
            ];

            foreach ($thread as [$from, $to, $body, $minutesAgo]) {
                Message::firstOrCreate(
                    ['sender_id' => $from->id, 'receiver_id' => $to->id, 'body' => $body],
                    ['created_at' => now()->subMinutes($minutesAgo), 'updated_at' => now()->subMinutes($minutesAgo)],
                );
            }
        }
    }
}

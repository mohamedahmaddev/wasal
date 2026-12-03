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
    ];

    public function run(): void
    {
        // DEMO_PASSWORD gives the demo accounts a password that survives a
        // restart: the free instance wipes SQLite and reseeds, so a random one
        // would lock the demo users out on every deploy.
        $demoPassword = (string) env('DEMO_PASSWORD', '');

        $people = collect(self::PEOPLE)->map(function (array $person) use ($demoPassword) {
            $user = User::firstOrCreate(
                ['email' => $person['email']],
                [
                    'name' => $person['name'],
                    'username' => $person['username'],
                    'bio' => $person['bio'],
                    'password' => Hash::make($demoPassword !== '' ? $demoPassword : Str::random(40)),
                    'email_verified_at' => now(),
                ],
            );

            if ($demoPassword !== '' && ! Hash::check($demoPassword, $user->password)) {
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
    }
}

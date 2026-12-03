<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Demo content only on a fresh database, so the feed isn't empty on first run.
        if (User::count() > 0) {
            return;
        }

        $password = Hash::make('password');

        $sara = User::create(['name' => 'سارة أحمد', 'username' => 'sara_ahmed', 'email' => 'sara@wasal.test', 'password' => $password, 'bio' => 'بحب القراية والقهوة ☕']);
        $ahmed = User::create(['name' => 'أحمد علي', 'username' => 'ahmed_ali', 'email' => 'ahmed@wasal.test', 'password' => $password, 'bio' => 'مهندس سوفتوير 👨‍💻']);
        $mona = User::create(['name' => 'منى حسن', 'username' => 'mona_hassan', 'email' => 'mona@wasal.test', 'password' => $password, 'bio' => 'مصورة فوتوغرافية 📷']);

        $sara->posts()->create(['body' => "أول بوست ليا على وصال! المكان شكله حلو 👌"]);
        $ahmed->posts()->create(['body' => "حد جرب لارافيل 13؟ الإصدار الجديد تحفة 🔥"]);
        $mona->posts()->create(['body' => "صباح الخير على الناس الحلوة 🌅"]);

        $sara->following()->attach([$ahmed->id, $mona->id]);
        $ahmed->following()->attach($sara->id);
        $mona->following()->attach([$sara->id, $ahmed->id]);
    }
}

<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Episode;
use App\Models\Movie;
use App\Support\Slug;
use Illuminate\Database\Seeder;

/** Demo content for local development only: php artisan db:seed --class=DemoSeeder */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $cats = Category::query()->get()->keyBy('name');
        $titles = [
            ['ليالي المدينة', 'series', 'مسلسلات تونسية', 2025, 'HD', 8.1],
            ['الطريق إلى قرطاج', 'movie', 'أفلام عربية', 2024, 'FHD', 7.4],
            ['ظل البحر', 'movie', 'أفلام عربية', 2023, 'HD', 6.9],
            ['حكايات رمضان', 'series', 'رمضان', 2025, 'FHD', 7.8],
            ['The Silent Harbor', 'movie', 'أفلام أجنبية', 2024, '4K', 7.2],
            ['Northern Lights', 'movie', 'أفلام أجنبية', 2022, 'FHD', 6.5],
            ['سهرة الجمعة', 'show', 'برامج تلفزيونية', 2025, 'HD', 6.8],
            ['أسرار الصحراء', 'movie', 'أفلام وثائقية', 2021, 'FHD', 8.4],
            ['مغامرات ياسين', 'series', 'كرتون وأنيميشن', 2023, 'HD', 7.0],
            ['قلب من حديد', 'series', 'مسلسلات تركية', 2024, 'HD', 7.6],
            ['بيت العائلة', 'series', 'مسلسلات عربية', 2024, 'HD', 7.1],
            ['المدينة العتيقة', 'movie', 'أفلام وثائقية', 2020, 'HD', 7.9],
        ];

        foreach ($titles as $i => [$title, $type, $cat, $year, $quality, $rating]) {
            $movie = Movie::query()->firstOrCreate(['slug' => Slug::make($title)], [
                'title' => $title,
                'type' => $type,
                'year' => $year,
                'quality' => $quality,
                'rating' => $rating,
                'duration' => $type === 'movie' ? 95 + $i * 3 : null,
                'language' => 'العربية',
                'country' => 'تونس',
                'excerpt' => "قصة {$title}: عمل درامي مشوق يأخذك في رحلة مليئة بالأحداث والمفاجآت.",
                'description' => "<p>تدور أحداث <strong>{$title}</strong> حول مجموعة من الشخصيات التي تتقاطع مصائرها في ظروف غير متوقعة. هذا نص تجريبي للعرض فقط.</p>",
                'is_published' => true,
                'is_featured' => $i < 4,
                'published_at' => now()->subDays($i),
                'views' => random_int(50, 5000),
            ]);
            if (isset($cats[$cat])) {
                $movie->categories()->syncWithoutDetaching([$cats[$cat]->id]);
            }
            if ($type !== 'movie') {
                for ($n = 1; $n <= 8; $n++) {
                    Episode::query()->firstOrCreate(['movie_id' => $movie->id, 'slug' => 'episode-'.$n], [
                        'season' => 1, 'number' => $n, 'duration' => 40, 'is_published' => true,
                    ]);
                }
            }
        }
    }
}

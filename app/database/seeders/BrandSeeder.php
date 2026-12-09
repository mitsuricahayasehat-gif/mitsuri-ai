<?php

namespace Database\Seeders;

use App\Models\Brand;
use Illuminate\Database\Seeder;

class BrandSeeder extends Seeder
{
    public function run(): void
    {
        Brand::firstOrCreate(
            ['slug' => 'mitsuri'],
            [
                'name' => 'Mitsuri Family Massage & Reflexology',
                'description' => 'Family massage dan reflexology dengan konsep Jepang di Gading Serpong.',

                'logo_path' => 'images/branding/mitsuri-logo.png',

                'primary_color' => '#70263E',
                'secondary_color' => '#F4DCE4',
                'accent_color' => '#C5A059',

                'website' => 'https://mitsurifamilymassage.com',
                'phone' => '081901881919',
                'whatsapp' => '6281901881919',

                'address' => 'Ruko Hampton Avenue Blok A19, Gading Serpong, Tangerang',

                'instagram_username' => 'mitsuriwellness',

                'brand_voice' => 'Ramah, profesional, menenangkan, elegan, natural dan Gen Z friendly.',

                'target_audience' => 'Keluarga, pasangan, pekerja kantoran, komunitas olahraga dan pelanggan wellness di Gading Serpong, BSD dan Alam Sutera.',

                'content_guidelines' => implode("\n", [
                    'Gunakan bahasa Indonesia yang natural.',
                    'Pertahankan identitas visual Jepang.',
                    'Gunakan logo resmi Mitsuri tanpa mengubah desain.',
                    'Hindari konten vulgar dan kesan sensual.',
                    'Fokus pada family massage dan wellness.',
                    'Hindari klaim kesehatan berlebihan.',
                    'Gunakan informasi harga dan promo yang valid.',
                    'Gunakan CTA booking jika relevan.',
                    'Seluruh konten wajib mendapatkan approval manual sebelum dipublikasikan.',
                ]),

                'timezone' => 'Asia/Jakarta',
                'language' => 'id',

                'settings' => [
                    'approval_required' => true,
                    'auto_publish_enabled' => false,

                    'default_platforms' => [
                        'instagram',
                        'threads',
                    ],

                    'image_dimensions' => [
                        'instagram_feed' => [
                            'width' => 1080,
                            'height' => 1350,
                        ],
                        'instagram_story' => [
                            'width' => 1080,
                            'height' => 1920,
                        ],
                        'instagram_square' => [
                            'width' => 1080,
                            'height' => 1080,
                        ],
                        'threads' => [
                            'width' => 1080,
                            'height' => 1350,
                        ],
                    ],
                ],

                'is_active' => true,
            ]
        );
    }
}

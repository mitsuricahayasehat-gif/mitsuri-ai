<?php

namespace App\Filament\Resources\ContentPlans\Schemas;

use App\Models\Brand;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Closure;

class ContentPlanForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Content Planner')
                ->tabs([
                    Tab::make('Informasi')
                        ->schema([
                            Select::make('brand_id')
                                ->label('Brand')
                                ->relationship('brand', 'name')
                                ->default(fn () => Brand::where('slug', 'mitsuri')->value('id'))
                                ->searchable()
                                ->preload()
                                ->required(),

                            TextInput::make('name')
                                ->label('Nama Content Plan')
                                ->placeholder('Mitsuri Desember 2026')
                                ->required()
                                ->maxLength(255)
                                ->live(onBlur: true)
                                ->afterStateUpdated(
                                    fn (Set $set, ?string $state) =>
                                        $set('slug', Str::slug($state ?? ''))
                                ),

                            TextInput::make('slug')
                                ->label('Slug')
                                ->required()
                                ->maxLength(255)
                                ->unique(
                                    table: 'content_plans',
                                    column: 'slug',
                                    ignoreRecord: true,
                                    modifyRuleUsing: fn ($rule, Get $get) =>
                                        $rule->where('brand_id', $get('brand_id'))
                                ),

                            Textarea::make('description')
                                ->label('Deskripsi')
                                ->rows(3)
                                ->columnSpanFull(),

                            Textarea::make('objective')
                                ->label('Tujuan Marketing')
                                ->placeholder('Meningkatkan awareness dan booking Mitsuri')
                                ->rows(3)
                                ->columnSpanFull(),
                        ])
                        ->columns(2),

                    Tab::make('Periode & Platform')
                        ->schema([
                            DatePicker::make('start_date')
                                ->label('Tanggal Mulai')
                                ->native(false)
                                ->required(),

                            DatePicker::make('end_date')
                                ->label('Tanggal Berakhir')
                                ->native(false)
                                ->afterOrEqual('start_date')
                                ->required(),

                            CheckboxList::make('platforms')
                                ->label('Platform Konten')
                                ->options([
                                    'instagram_feed' => 'Instagram Feed',
                                    'instagram_story' => 'Instagram Story',
                                    'instagram_reels' => 'Instagram Reels',
                                    'threads' => 'Threads',
                                ])
                                ->default([
                                    'instagram_feed',
                                    'instagram_story',
                                    'instagram_reels',
                                    'threads',
                                ])
                                ->columns(2)
                                ->required()
                                ->columnSpanFull(),
                        ])
                        ->columns(2),

                    Tab::make('Content Mix')
                        ->schema([
                            TextInput::make('content_mix.promotion')
                                ->label('Promotion (%)')
                                ->numeric()
                                ->integer()
                                ->minValue(0)
                                ->maxValue(100)
                                ->default(35)
                                ->required()
                                ->live(onBlur: true),

                            TextInput::make('content_mix.education')
                                ->label('Education (%)')
                                ->numeric()
                                ->integer()
                                ->minValue(0)
                                ->maxValue(100)
                                ->default(25)
                                ->required()
                                ->live(onBlur: true),

                            TextInput::make('content_mix.brand_awareness')
                                ->label('Brand Awareness (%)')
                                ->numeric()
                                ->integer()
                                ->minValue(0)
                                ->maxValue(100)
                                ->default(20)
                                ->required()
                                ->live(onBlur: true),

                            TextInput::make('content_mix.engagement')
                                ->label('Engagement (%)')
                                ->numeric()
                                ->integer()
                                ->minValue(0)
                                ->maxValue(100)
                                ->default(10)
                                ->required()
                                ->live(onBlur: true),

                            TextInput::make('content_mix.testimonial')
                                ->label('Testimonial (%)')
                                ->numeric()
                                ->integer()
                                ->minValue(0)
                                ->maxValue(100)
                                ->default(10)
                                ->required()
                                ->live(onBlur: true),

                            \Filament\Forms\Components\Placeholder::make('content_mix_total')
                                ->label('Total Content Mix')
                                ->content(function (Get $get): string {
                                    $total = 0;

                                    foreach ([
                                        'promotion',
                                        'education',
                                        'brand_awareness',
                                        'engagement',
                                        'testimonial',
                                    ] as $key) {
                                        $total += (int) $get("content_mix.$key");
                                    }

                                    return "{$total}% / 100%";
                                })
                                ->columnSpanFull(),
                        ])
                        ->columns(2),

                    Tab::make('Posting Frequency')
                        ->schema([
                            TextInput::make('posting_frequency.instagram_feed')
                                ->label('Instagram Feed / Minggu')
                                ->numeric()
                                ->integer()
                                ->minValue(0)
                                ->default(7)
                                ->required(),

                            TextInput::make('posting_frequency.instagram_story')
                                ->label('Instagram Story / Minggu')
                                ->numeric()
                                ->integer()
                                ->minValue(0)
                                ->default(14)
                                ->required(),

                            TextInput::make('posting_frequency.instagram_reels')
                                ->label('Instagram Reels / Minggu')
                                ->numeric()
                                ->integer()
                                ->minValue(0)
                                ->default(3)
                                ->required(),

                            TextInput::make('posting_frequency.threads')
                                ->label('Threads / Minggu')
                                ->numeric()
                                ->integer()
                                ->minValue(0)
                                ->default(7)
                                ->required(),
                        ])
                        ->columns(2),

                    Tab::make('AI Settings')
                        ->schema([
                            Textarea::make('target_audience')
                                ->label('Target Audience')
                                ->placeholder('Pekerja kantoran, keluarga, dan masyarakat Gading Serpong')
                                ->rows(3)
                                ->columnSpanFull(),

                            Textarea::make('ai_instructions')
                                ->label('AI Instructions')
                                ->placeholder('Gunakan bahasa Indonesia yang natural, profesional, dan menarik.')
                                ->rows(6)
                                ->columnSpanFull(),

                            Select::make('language')
                                ->label('Bahasa')
                                ->options([
                                    'id' => 'Bahasa Indonesia',
                                    'en' => 'English',
                                ])
                                ->default('id')
                                ->required(),

                            Select::make('timezone')
                                ->label('Timezone')
                                ->options([
                                    'Asia/Jakarta' => 'Asia/Jakarta (WIB)',
                                ])
                                ->default('Asia/Jakarta')
                                ->required(),

                            Select::make('status')
                                ->label('Status Content Plan')
                                ->options([
                                    'draft' => 'Draft',
                                    'active' => 'Active',
                                    'paused' => 'Paused',
                                    'completed' => 'Completed',
                                    'cancelled' => 'Cancelled',
                                ])
                                ->default('draft')
                                ->required()
                                ->helperText(
                                    'Status Active tidak berarti konten otomatis dipublikasikan.'
                                ),
                        ])
                        ->columns(2),
                ])
                ->columnSpanFull(),
        ]);
    }
}

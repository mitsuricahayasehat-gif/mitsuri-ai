<?php

namespace App\Filament\Resources\Contents\Schemas;

use App\Models\Brand;
use App\Models\Campaign;
use App\Models\ContentPlan;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\CheckboxList;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class ContentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Content Management')
                ->tabs([
                    Tab::make('Informasi Konten')
                        ->schema([
                            Select::make('brand_id')
                                ->label('Brand')
                                ->relationship('brand', 'name')
                                ->default(fn () => Brand::where('slug', 'mitsuri')->value('id'))
                                ->required()
                                ->searchable()
                                ->preload()
                                ->live(),

                            TextInput::make('title')
                                ->label('Judul Konten')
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
                                    table: 'contents',
                                    column: 'slug',
                                    ignoreRecord: true,
                                    modifyRuleUsing: fn ($rule, Get $get) =>
                                        $rule->where('brand_id', $get('brand_id'))
                                ),

                            Select::make('status')
                                ->label('Status Konten')
                                ->options([
                                    'draft' => 'Draft',
                                    'in_review' => 'Menunggu Review',
                                    'approved' => 'Approved',
                                    'scheduled' => 'Scheduled',
                                    'published' => 'Published',
                                    'rejected' => 'Rejected',
                                ])
                                ->default('draft')
                                ->disabled()
                                ->dehydrated(false)
                                ->helperText(
                                    'Status akan dikelola oleh sistem approval, bukan diubah manual.'
                                ),
                        ])
                        ->columns(2),

                    Tab::make('Strategi Konten')
                        ->schema([
                            Select::make('content_plan_id')
                                ->label('Content Plan')
                                ->options(fn (Get $get) =>
                                    ContentPlan::query()
                                        ->where('brand_id', $get('brand_id'))
                                        ->pluck('name', 'id')
                                        ->all()
                                )
                                ->searchable()
                                ->nullable(),

                            Select::make('campaign_id')
                                ->label('Campaign')
                                ->options(fn (Get $get) =>
                                    Campaign::query()
                                        ->where('brand_id', $get('brand_id'))
                                        ->pluck('name', 'id')
                                        ->all()
                                )
                                ->searchable()
                                ->nullable(),

                            Select::make('content_type')
                                ->label('Kategori Konten')
                                ->options([
                                    'promotion' => 'Promotion',
                                    'education' => 'Education',
                                    'brand_awareness' => 'Brand Awareness',
                                    'engagement' => 'Engagement',
                                    'testimonial' => 'Testimonial',
                                ])
                                ->default('education')
                                ->required(),

                            Select::make('format')
                                ->label('Format Konten')
                                ->options([
                                    'image' => 'Single Image',
                                    'carousel' => 'Carousel',
                                    'video' => 'Video',
                                    'reels' => 'Reels',
                                    'story' => 'Story',
                                    'text' => 'Text Only',
                                ])
                                ->default('image')
                                ->required(),
                        ])
                        ->columns(2),

                    Tab::make('Platform & Jadwal')
                        ->schema([
                            CheckboxList::make('target_platforms')
                                ->label('Target Platform')
                                ->options([
                                    'instagram_feed' => 'Instagram Feed',
                                    'instagram_story' => 'Instagram Story',
                                    'instagram_reels' => 'Instagram Reels',
                                    'threads' => 'Threads',
                                ])
                                ->columns(2)
                                ->required()
                                ->columnSpanFull(),

                            DatePicker::make('planned_date')
                                ->label('Tanggal Rencana')
                                ->native(false)
                                ->helperText(
                                    'Tanggal rencana bukan jadwal publikasi otomatis.'
                                ),
                        ])
                        ->columns(2),

                    Tab::make('AI Brief')
                        ->schema([
                            Textarea::make('brief')
                                ->label('Brief Konten')
                                ->rows(5)
                                ->placeholder(
                                    'Jelaskan ide konten, pesan utama, dan gaya visual.'
                                )
                                ->columnSpanFull(),

                            Textarea::make('objective')
                                ->label('Tujuan Konten')
                                ->rows(3)
                                ->columnSpanFull(),

                            Textarea::make('target_audience')
                                ->label('Target Audience')
                                ->rows(3)
                                ->columnSpanFull(),
                        ]),
                ])
                ->columnSpanFull(),
        ]);
    }
}

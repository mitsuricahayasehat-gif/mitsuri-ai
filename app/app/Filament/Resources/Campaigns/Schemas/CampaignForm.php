<?php

namespace App\Filament\Resources\Campaigns\Schemas;
use Filament\Forms\Components\TimePicker;

use App\Models\Brand;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\CheckboxList;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;

class CampaignForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Pengaturan Campaign')
                    ->tabs([

                        Tab::make('Informasi Campaign')
                            ->schema([
                                Select::make('brand_id')
                                    ->label('Brand')
                                    ->relationship('brand', 'name')
                                    ->searchable()
                                    ->preload()
                                    ->default(fn () => Brand::where('slug', 'mitsuri')->value('id'))
                                    ->required(),

                                TextInput::make('name')
                                    ->label('Nama Campaign')
                                    ->required()
                                    ->maxLength(255)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(
                                        function (Set $set, ?string $state, string $operation) {
                                            if ($operation === 'create') {
                                                $set('slug', Str::slug($state ?? ''));
                                            }
                                        }
                                    ),

                                TextInput::make('slug')
                                    ->label('Slug')
                                    ->required()
                                    ->maxLength(255)
                                    ->alphaDash()
                                    ->unique(
                                        ignoreRecord: true,
                                        modifyRuleUsing: fn (Unique $rule, Get $get) =>
                                            $rule->where('brand_id', $get('brand_id'))
                                    ),

                                Select::make('campaign_type')
                                    ->label('Jenis Campaign')
                                    ->options([
                                        'promotion' => 'Promosi',
                                        'seasonal' => 'Musiman',
                                        'branding' => 'Branding',
                                        'education' => 'Edukasi',
                                        'engagement' => 'Engagement',
                                    ])
                                    ->default('promotion')
                                    ->required(),

                                Textarea::make('description')
                                    ->label('Deskripsi Campaign')
                                    ->rows(4)
                                    ->columnSpanFull(),

                                Select::make('status')
                                    ->label('Status Campaign')
                                    ->options([
                                        'draft' => 'Draft',
                                        'active' => 'Aktif',
                                        'paused' => 'Dijeda',
                                        'completed' => 'Selesai',
                                        'cancelled' => 'Dibatalkan',
                                    ])
                                    ->default('draft')
                                    ->required()
                                    ->helperText('Status aktif tidak berarti konten otomatis dipublikasikan.'),
                            ])
                            ->columns(2),

                        Tab::make('Detail Promosi')
                            ->schema([
                                Textarea::make('promotion_details')
                                    ->label('Detail Penawaran')
                                    ->placeholder('Contoh: Diskon 50% untuk orang kedua.')
                                    ->rows(6)
                                    ->columnSpanFull(),

                                Textarea::make('terms_conditions')
                                    ->label('Syarat dan Ketentuan')
                                    ->placeholder('Tuliskan treatment, hari, jam, pengecualian dan ketentuan promo.')
                                    ->rows(8)
                                    ->columnSpanFull()
                                    ->helperText('AI tidak boleh membuat ketentuan promo di luar informasi yang diberikan.'),
                            ]),

Tab::make('Periode & Jadwal')
    ->schema([
        DatePicker::make('start_date')
            ->label('Tanggal Mulai')
            ->native(false),

        DatePicker::make('end_date')
            ->label('Tanggal Berakhir')
            ->native(false)
            ->afterOrEqual('start_date'),

        Select::make('schedule_type')
            ->label('Tipe Jadwal Promo')
            ->options([
                'daily' => 'Setiap hari sepanjang hari',
                'days' => 'Hari tertentu sepanjang hari',
                'custom' => 'Hari dan jam tertentu',
            ])
            ->required()
            ->live()
            ->columnSpanFull(),

        CheckboxList::make('active_days')
            ->label('Hari Berlakunya Promo')
            ->options([
                1 => 'Senin',
                2 => 'Selasa',
                3 => 'Rabu',
                4 => 'Kamis',
                5 => 'Jumat',
                6 => 'Sabtu',
                7 => 'Minggu',
            ])
            ->columns(4)
            ->required(fn (Get $get): bool =>
                in_array($get('schedule_type'), ['days', 'custom'], true)
            )
            ->visible(fn (Get $get): bool =>
                in_array($get('schedule_type'), ['days', 'custom'], true)
            )
            ->columnSpanFull(),

        TimePicker::make('start_time')
            ->label('Jam Mulai')
            ->seconds(false)
            ->native(false)
            ->required(fn (Get $get): bool =>
                $get('schedule_type') === 'custom'
            )
            ->visible(fn (Get $get): bool =>
                $get('schedule_type') === 'custom'
            ),

        TimePicker::make('end_time')
            ->label('Jam Berakhir')
            ->seconds(false)
            ->native(false)
            ->after('start_time')
            ->required(fn (Get $get): bool =>
                $get('schedule_type') === 'custom'
            )
            ->visible(fn (Get $get): bool =>
                $get('schedule_type') === 'custom'
            )
            ->helperText('Menggunakan waktu Indonesia Barat (WIB).'),
    ])
    ->columns(2),









                        Tab::make('AI Marketing Settings')
                            ->schema([
                                Textarea::make('objective')
                                    ->label('Tujuan Campaign')
                                    ->placeholder('Contoh: Meningkatkan jumlah booking pada weekday.')
                                    ->rows(4)
                                    ->columnSpanFull(),

                                Textarea::make('target_audience')
                                    ->label('Target Audience')
                                    ->placeholder('Contoh: Keluarga, pasangan, pekerja kantoran dan Gen Z.')
                                    ->rows(4)
                                    ->columnSpanFull(),

                                Textarea::make('call_to_action')
                                    ->label('Call to Action (CTA)')
                                    ->default('Booking sekarang via WhatsApp 081901881919')
                                    ->rows(3)
                                    ->columnSpanFull(),
                            ]),

                        Tab::make('Platform & Budget')
                            ->schema([
                                CheckboxList::make('platforms')
                                    ->label('Platform Publikasi')
                                    ->options([
                                        'instagram' => 'Instagram',
                                        'threads' => 'Threads',
                                    ])
                                    ->default(['instagram', 'threads'])
                                    ->columns(2)
                                    ->columnSpanFull(),

                                TextInput::make('budget')
                                    ->label('Anggaran Marketing')
                                    ->numeric()
                                    ->minValue(0)
                                    ->maxValue(9999999999999.99)
                                    ->step(0.01)
                                    ->helperText('Opsional. Isi sesuai mata uang yang dipilih.'),

                                Select::make('currency')
                                    ->label('Mata Uang')
                                    ->options([
                                        'IDR' => 'Rupiah (IDR)',
                                        'USD' => 'US Dollar (USD)',
                                    ])
                                    ->default('IDR')
                                    ->required(),
                            ])
                            ->columns(2),

                    ])
                    ->columnSpanFull(),
            ]);
    }
}

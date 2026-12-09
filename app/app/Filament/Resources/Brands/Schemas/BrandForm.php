<?php

namespace App\Filament\Resources\Brands\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;

class BrandForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Pengaturan Brand')
                    ->tabs([

                        // TAB 1 - UMUM
                        Tab::make('Umum')
                            ->schema([
                                TextInput::make('name')
                                    ->label('Nama Brand')
                                    ->required()
                                    ->maxLength(255),

                                TextInput::make('slug')
                                    ->label('Slug')
                                    ->required()
                                    ->unique(ignoreRecord: true)
                                    ->maxLength(255),

                                Textarea::make('description')
                                    ->label('Deskripsi Brand')
                                    ->rows(4)
                                    ->columnSpanFull(),

                                Select::make('timezone')
                                    ->label('Zona Waktu')
                                    ->options([
                                        'Asia/Jakarta' => 'WIB - Jakarta',
                                        'Asia/Makassar' => 'WITA',
                                        'Asia/Jayapura' => 'WIT',
                                    ])
                                    ->default('Asia/Jakarta')
                                    ->required(),

                                Select::make('language')
                                    ->label('Bahasa Konten')
                                    ->options([
                                        'id' => 'Indonesia',
                                        'en' => 'English',
                                    ])
                                    ->default('id')
                                    ->required(),

                                Toggle::make('is_active')
                                    ->label('Brand Aktif')
                                    ->default(true),
                            ])
                            ->columns(2),

                        // TAB 2 - IDENTITAS VISUAL
                        Tab::make('Identitas Visual')
                            ->schema([
                                ImageEntry::make('logo_preview')
                                    ->label('Logo Resmi')
                                    ->state(fn ($record) =>
                                        $record?->logo_path
                                            ? asset($record->logo_path)
                                            : null
                                    )
                                    ->imageHeight(150)
                                    ->columnSpanFull(),

                                TextInput::make('logo_path')
                                    ->label('Lokasi File Logo')
                                    ->disabled()
                                    ->dehydrated(false)
                                    ->helperText(
                                        'Logo resmi dijaga tanpa perubahan desain.'
                                    )
                                    ->columnSpanFull(),

                                ColorPicker::make('primary_color')
                                    ->label('Warna Utama'),

                                ColorPicker::make('secondary_color')
                                    ->label('Warna Sekunder'),

                                ColorPicker::make('accent_color')
                                    ->label('Warna Aksen'),
                            ])
                            ->columns(3),

                        // TAB 3 - KONTAK
                        Tab::make('Kontak')
                            ->schema([
                                TextInput::make('website')
                                    ->label('Website')
                                    ->url()
                                    ->maxLength(255),

                                TextInput::make('email')
                                    ->label('Alamat Email')
                                    ->email()
                                    ->maxLength(255),

                                TextInput::make('phone')
                                    ->label('Nomor Telepon')
                                    ->tel()
                                    ->maxLength(30),

                                TextInput::make('whatsapp')
                                    ->label('Nomor WhatsApp')
                                    ->tel()
                                    ->maxLength(30)
                                    ->helperText(
                                        'Gunakan kode negara, contoh 62819...'
                                    ),

                                Textarea::make('address')
                                    ->label('Alamat Lengkap')
                                    ->rows(3)
                                    ->columnSpanFull(),
                            ])
                            ->columns(2),

                        // TAB 4 - SOCIAL MEDIA
                        Tab::make('Social Media')
                            ->schema([
                                TextInput::make('instagram_username')
                                    ->label('Instagram Username')
                                    ->prefix('@')
                                    ->maxLength(255),

                                TextInput::make('threads_username')
                                    ->label('Threads Username')
                                    ->prefix('@')
                                    ->maxLength(255),
                            ])
                            ->columns(2),

                        // TAB 5 - AI SETTINGS
                        Tab::make('AI Settings')
                            ->schema([
                                Textarea::make('brand_voice')
                                    ->label('Gaya Bahasa Brand')
                                    ->rows(4)
                                    ->columnSpanFull(),

                                Textarea::make('target_audience')
                                    ->label('Target Audience')
                                    ->rows(4)
                                    ->columnSpanFull(),

                                Textarea::make('content_guidelines')
                                    ->label('Pedoman Pembuatan Konten AI')
                                    ->rows(12)
                                    ->helperText(
                                        'Aturan yang nantinya digunakan AI saat menghasilkan konten.'
                                    )
                                    ->columnSpanFull(),
                            ]),

                        // TAB 6 - MEDIA & APPROVAL
                        Tab::make('Media & Approval')
                            ->schema([
                                TextEntry::make('media_feed')
                                    ->label('Instagram Feed')
                                    ->state('1080 x 1350 px'),

                                TextEntry::make('media_story')
                                    ->label('Instagram Story')
                                    ->state('1080 x 1920 px'),

                                TextEntry::make('media_square')
                                    ->label('Instagram Square')
                                    ->state('1080 x 1080 px'),

                                TextEntry::make('media_threads')
                                    ->label('Threads')
                                    ->state('1080 x 1350 px'),

                                TextEntry::make('approval_status')
                                    ->label('Manual Approval')
                                    ->state('Wajib')
                                    ->badge()
                                    ->color('success'),

                                TextEntry::make('publishing_status')
                                    ->label('Auto Publishing')
                                    ->state('Belum diaktifkan')
                                    ->badge()
                                    ->color('warning'),
                            ])
                            ->columns(2),

                    ])
                    ->columnSpanFull(),
            ]);
    }
}

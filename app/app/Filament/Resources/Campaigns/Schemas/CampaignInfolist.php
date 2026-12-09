<?php

namespace App\Filament\Resources\Campaigns\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;

class CampaignInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Detail Campaign')
                    ->tabs([

                        Tab::make('Informasi Campaign')
                            ->schema([
                                TextEntry::make('brand.name')
                                    ->label('Brand'),

                                TextEntry::make('name')
                                    ->label('Nama Campaign')
                                    ->weight('bold'),

                                TextEntry::make('slug')
                                    ->label('Slug'),

                                TextEntry::make('campaign_type')
                                    ->label('Jenis Campaign')
                                    ->badge()
                                    ->formatStateUsing(fn ($state) => match ($state) {
                                        'promotion' => 'Promosi',
                                        'seasonal' => 'Musiman',
                                        'branding' => 'Branding',
                                        'education' => 'Edukasi',
                                        'engagement' => 'Engagement',
                                        default => ucfirst((string) $state),
                                    })
                                    ->color('info'),

                                TextEntry::make('description')
                                    ->label('Deskripsi Campaign')
                                    ->placeholder('Belum diisi')
                                    ->columnSpanFull(),

                                TextEntry::make('status')
                                    ->label('Status Campaign')
                                    ->badge()
                                    ->formatStateUsing(fn ($state) => match ($state) {
                                        'draft' => 'Draft',
                                        'active' => 'Aktif',
                                        'paused' => 'Dijeda',
                                        'completed' => 'Selesai',
                                        'cancelled' => 'Dibatalkan',
                                        default => ucfirst((string) $state),
                                    })
                                    ->color(fn ($state) => match ($state) {
                                        'active' => 'success',
                                        'paused' => 'warning',
                                        'completed' => 'info',
                                        'cancelled' => 'danger',
                                        default => 'gray',
                                    }),
                            ])
                            ->columns(2),

                        Tab::make('Detail Promosi')
                            ->schema([
                                TextEntry::make('promotion_details')
                                    ->label('Detail Penawaran')
                                    ->placeholder('Belum diisi')
                                    ->columnSpanFull(),

                                TextEntry::make('terms_conditions')
                                    ->label('Syarat dan Ketentuan')
                                    ->placeholder('Belum diisi')
                                    ->columnSpanFull(),
                            ]),

                        Tab::make('Periode & Jadwal')
    ->schema([
        TextEntry::make('start_date')
            ->label('Tanggal Mulai')
            ->date('d M Y')
            ->placeholder('Belum diatur'),

        TextEntry::make('end_date')
            ->label('Tanggal Berakhir')
            ->date('d M Y')
            ->placeholder('Belum diatur'),

        TextEntry::make('schedule_type')
            ->label('Tipe Jadwal Promo')
            ->formatStateUsing(fn ($state) => match ($state) {
                'daily' => 'Setiap hari sepanjang hari',
                'days' => 'Hari tertentu sepanjang hari',
                'custom' => 'Hari dan jam tertentu',
                default => 'Belum diatur',
            })
            ->placeholder('Belum diatur')
            ->columnSpanFull(),

        TextEntry::make('active_days')
            ->label('Hari Berlakunya Promo')
            ->formatStateUsing(fn ($state) => match ((int) $state) {
                1 => 'Senin',
                2 => 'Selasa',
                3 => 'Rabu',
                4 => 'Kamis',
                5 => 'Jumat',
                6 => 'Sabtu',
                7 => 'Minggu',
                default => 'Tidak valid',
            })
            ->badge()
            ->visible(fn ($record) =>
                in_array($record->schedule_type, ['days', 'custom'], true)
            )
            ->columnSpanFull(),

        TextEntry::make('start_time')
            ->label('Jam Mulai (WIB)')
            ->formatStateUsing(fn ($state) => substr((string) $state, 0, 5))
            ->visible(fn ($record) => $record->schedule_type === 'custom'),

        TextEntry::make('end_time')
            ->label('Jam Berakhir (WIB)')
            ->formatStateUsing(fn ($state) => substr((string) $state, 0, 5))
            ->visible(fn ($record) => $record->schedule_type === 'custom'),
    ])
    ->columns(2),

                        Tab::make('AI Marketing Settings')
                            ->schema([
                                TextEntry::make('objective')
                                    ->label('Tujuan Campaign')
                                    ->placeholder('Belum diisi')
                                    ->columnSpanFull(),

                                TextEntry::make('target_audience')
                                    ->label('Target Audience')
                                    ->placeholder('Belum diisi')
                                    ->columnSpanFull(),

                                TextEntry::make('call_to_action')
                                    ->label('Call to Action (CTA)')
                                    ->placeholder('Belum diisi')
                                    ->columnSpanFull(),
                            ]),

                        Tab::make('Platform & Budget')
                            ->schema([
                                TextEntry::make('platforms')
                                    ->label('Platform Publikasi')
                                    ->badge()
                                    ->formatStateUsing(fn ($state) => match ($state) {
                                        'instagram' => 'Instagram',
                                        'threads' => 'Threads',
                                        default => ucfirst((string) $state),
                                    })
                                    ->placeholder('Belum dipilih')
                                    ->columnSpanFull(),

                                TextEntry::make('budget')
                                    ->label('Anggaran Marketing')
                                    ->numeric(decimalPlaces: 2)
                                    ->placeholder('Belum diatur'),

                                TextEntry::make('currency')
                                    ->label('Mata Uang')
                                    ->badge(),

                                TextEntry::make('created_at')
                                    ->label('Tanggal Dibuat')
                                    ->dateTime('d M Y H:i'),

                                TextEntry::make('updated_at')
                                    ->label('Terakhir Diubah')
                                    ->dateTime('d M Y H:i'),
                            ])
                            ->columns(2),

                    ])
                    ->columnSpanFull(),
            ]);
    }
}

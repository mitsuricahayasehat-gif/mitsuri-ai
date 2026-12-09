<?php

namespace App\Filament\Resources\ContentPlans\Schemas;

use App\Models\ContentPlan;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ContentPlanInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Content Plan')
                ->schema([
                    TextEntry::make('brand.name')->label('Brand'),
                    TextEntry::make('name')->label('Nama Content Plan'),
                    TextEntry::make('slug')->label('Slug'),
                    TextEntry::make('status')
                        ->label('Status')
                        ->badge()
                        ->color(fn ($state) => match ($state) {
                            'active' => 'success',
                            'draft' => 'gray',
                            'paused' => 'warning',
                            'completed' => 'info',
                            default => 'danger',
                        }),
                    TextEntry::make('description')
                        ->label('Deskripsi')
                        ->placeholder('-')
                        ->columnSpanFull(),
                    TextEntry::make('objective')
                        ->label('Tujuan Marketing')
                        ->placeholder('-')
                        ->columnSpanFull(),
                ])
                ->columns(2),

            Section::make('Periode & Platform')
                ->schema([
                    TextEntry::make('start_date')
                        ->label('Tanggal Mulai')
                        ->date('d M Y'),
                    TextEntry::make('end_date')
                        ->label('Tanggal Berakhir')
                        ->date('d M Y'),
                    TextEntry::make('platforms')
                        ->label('Platform')
                        ->formatStateUsing(fn ($state) => match ($state) {
                            'instagram_feed' => 'Instagram Feed',
                            'instagram_story' => 'Instagram Story',
                            'instagram_reels' => 'Instagram Reels',
                            'threads' => 'Threads',
                            default => (string) $state,
                        })
                        ->badge()
                        ->columnSpanFull(),
                ])
                ->columns(2),

            Section::make('Content Mix Strategy')
                ->schema([
                    TextEntry::make('content_mix')
                        ->label('Komposisi Konten')
                        ->state(function (ContentPlan $record): string {
                            $mix = $record->content_mix ?? [];

                            $labels = [
                                'promotion' => 'Promosi',
                                'education' => 'Edukasi',
                                'brand_awareness' => 'Brand Awareness',
                                'engagement' => 'Engagement',
                                'testimonial' => 'Testimonial',
                            ];

                            $lines = [];

                            foreach ($labels as $key => $label) {
                                $lines[] = $label . ': ' .
                                    ($mix[$key] ?? 0) . '%';
                            }

                            $lines[] = 'Total: ' . array_sum(
                                array_map('intval', $mix)
                            ) . '%';

                            return implode("\n", $lines);
                        })
                        ->columnSpanFull(),
                ]),

            Section::make('Posting Frequency')
                ->schema([
                    TextEntry::make('posting_frequency')
                        ->label('Target Posting per Minggu')
                        ->state(function (ContentPlan $record): string {
                            $frequency = $record->posting_frequency ?? [];

                            $labels = [
                                'instagram_feed' => 'Instagram Feed',
                                'instagram_story' => 'Instagram Story',
                                'instagram_reels' => 'Instagram Reels',
                                'threads' => 'Threads',
                            ];

                            $lines = [];

                            foreach ($labels as $key => $label) {
                                $lines[] = $label . ': ' .
                                    ($frequency[$key] ?? 0) . ' posting';
                            }

                            return implode("\n", $lines);
                        })
                        ->columnSpanFull(),
                ]),

            Section::make('AI Settings')
                ->schema([
                    TextEntry::make('target_audience')
                        ->label('Target Audience')
                        ->placeholder('-')
                        ->columnSpanFull(),
                    TextEntry::make('ai_instructions')
                        ->label('AI Instructions')
                        ->placeholder('-')
                        ->columnSpanFull(),
                    TextEntry::make('language')->label('Bahasa'),
                    TextEntry::make('timezone')->label('Timezone'),
                ])
                ->columns(2),

            Section::make('Audit')
                ->schema([
                    TextEntry::make('created_at')
                        ->label('Dibuat')
                        ->dateTime('d M Y H:i'),
                    TextEntry::make('updated_at')
                        ->label('Terakhir Diubah')
                        ->dateTime('d M Y H:i'),
                ])
                ->columns(2),
        ]);
    }
}

<?php

namespace App\Filament\Resources\ContentVersions\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ContentVersionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $platformSection = function (string $platform, string $label): Section {
            return Section::make($label)
                ->schema([
                    TextEntry::make("platform_overrides.{$platform}.headline")
                        ->label("Headline")
                        ->placeholder("-"),

                    TextEntry::make("platform_overrides.{$platform}.caption")
                        ->label("Caption")
                        ->placeholder("-")
                        ->columnSpanFull(),

                    TextEntry::make("platform_overrides.{$platform}.script")
                        ->label("Script")
                        ->placeholder("-")
                        ->columnSpanFull(),

                    TextEntry::make("platform_overrides.{$platform}.visual_brief")
                        ->label("Visual Brief")
                        ->placeholder("-")
                        ->columnSpanFull(),

                    TextEntry::make("platform_overrides.{$platform}.call_to_action")
                        ->label("Call To Action")
                        ->placeholder("-"),

                    TextEntry::make("platform_overrides.{$platform}.hashtags")
                        ->label("Hashtags")
                        ->formatStateUsing(
                            fn ($state): string => is_array($state)
                                ? implode(" ", $state)
                                : (string) ($state ?? "")
                        )
                        ->placeholder("-")
                        ->columnSpanFull(),
                ])
                ->columns(2)
                ->collapsible();
        };

        return $schema->components([
            Section::make("Informasi Versi")
                ->schema([
                    TextEntry::make("content.title")
                        ->label("Content"),

                    TextEntry::make("version_number")
                        ->label("Version")
                        ->badge(),

                    TextEntry::make("source")
                        ->label("Sumber")
                        ->badge(),

                    TextEntry::make("language")
                        ->label("Bahasa"),

                    TextEntry::make("created_at")
                        ->label("Dibuat")
                        ->dateTime("d M Y H:i"),
                ])
                ->columns(2),

            Section::make("Materi Konten Utama")
                ->schema([
                    TextEntry::make("headline")
                        ->label("Headline")
                        ->placeholder("-"),

                    TextEntry::make("caption")
                        ->label("Caption")
                        ->placeholder("-")
                        ->columnSpanFull(),

                    TextEntry::make("script")
                        ->label("Video Script")
                        ->placeholder("-")
                        ->columnSpanFull(),

                    TextEntry::make("visual_brief")
                        ->label("Visual Brief")
                        ->placeholder("-")
                        ->columnSpanFull(),

                    TextEntry::make("call_to_action")
                        ->label("Call To Action")
                        ->placeholder("-")
                        ->columnSpanFull(),
                ])
                ->columns(2),

            $platformSection("threads", "Platform: Threads"),
            $platformSection("instagram_feed", "Platform: Instagram Feed"),
            $platformSection("instagram_reels", "Platform: Instagram Reels"),
            $platformSection("instagram_story", "Platform: Instagram Story"),
        ]);
    }
}

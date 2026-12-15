<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Filament\Resources\Users\Tables\UsersTable;
use App\Models\User;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class UserInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Group::make([
                    Section::make()
                        ->schema([
                            Flex::make([
                                ImageEntry::make('avatar')
                                    ->hiddenLabel()
                                    ->disk('public')
                                    ->circular()
                                    ->imageSize(80)
                                    ->defaultImageUrl(fn (User $record): string => UsersTable::initialsAvatar($record))
                                    ->grow(false),
                                Group::make([
                                    TextEntry::make('full_name')
                                        ->hiddenLabel()
                                        ->size('lg')
                                        ->weight('bold'),
                                    TextEntry::make('email')
                                        ->hiddenLabel()
                                        ->icon(Heroicon::OutlinedEnvelope)
                                        ->copyable(),
                                    TextEntry::make('roles.name')
                                        ->hiddenLabel()
                                        ->badge()
                                        ->color(fn (string $state): string => UsersTable::roleColor($state))
                                        ->placeholder('Usuario de la app'),
                                ]),
                                IconEntry::make('is_active')
                                    ->hiddenLabel()
                                    ->boolean()
                                    ->tooltip(fn (User $record): string => $record->is_active ? 'Cuenta activa' : 'Cuenta desactivada')
                                    ->grow(false),
                            ])
                                ->from('sm'),
                        ]),

                    Section::make('Actividad en EcoIses')
                        ->icon(Heroicon::OutlinedChartBar)
                        ->schema([
                            TextEntry::make('observations_count')
                                ->label('Observaciones')
                                ->state(fn (User $record): int => $record->observations()->count())
                                ->numeric(),
                            TextEntry::make('enrollments_count')
                                ->label('Contenidos iniciados')
                                ->state(fn (User $record): int => $record->enrollments()->count())
                                ->numeric(),
                            TextEntry::make('certificates_count')
                                ->label('Certificados')
                                ->state(fn (User $record): int => $record->certificates()->count())
                                ->numeric(),
                            TextEntry::make('achievements_count')
                                ->label('Logros')
                                ->state(fn (User $record): int => $record->achievements()->count())
                                ->numeric(),
                        ])
                        ->columns(['default' => 2, 'md' => 4]),

                    Section::make('Biografía')
                        ->icon(Heroicon::OutlinedUser)
                        ->schema([
                            TextEntry::make('bio')
                                ->hiddenLabel()
                                ->html()
                                ->placeholder('Sin biografía.'),
                        ])
                        ->collapsible(),
                ])
                    ->columnSpan(['lg' => 2]),

                Group::make([
                    Section::make('Gamificación')
                        ->icon(Heroicon::OutlinedTrophy)
                        ->schema([
                            TextEntry::make('total_score')->label('Puntos')->numeric()->badge()->color('success'),
                            TextEntry::make('level')->label('Nivel')->numeric(),
                            TextEntry::make('experience_points')->label('Experiencia')->numeric(),
                        ])
                        ->columns(3),

                    Section::make('Cuenta')
                        ->icon(Heroicon::OutlinedShieldCheck)
                        ->schema([
                            TextEntry::make('email_verified_at')
                                ->label('Correo verificado')
                                ->dateTime('d/m/Y')
                                ->placeholder('Sin verificar'),
                            IconEntry::make('google_id')
                                ->label('Acceso con Google')
                                ->state(fn (User $record): bool => filled($record->google_id))
                                ->boolean(),
                            TextEntry::make('created_at')
                                ->label('Registrado')
                                ->dateTime('d/m/Y'),
                            TextEntry::make('last_activity_at')
                                ->label('Última actividad')
                                ->since()
                                ->placeholder('Sin actividad'),
                        ])
                        ->columns(2),
                ])
                    ->columnSpan(['lg' => 1]),
            ]);
    }
}

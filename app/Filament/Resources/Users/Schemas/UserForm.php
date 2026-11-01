<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\User;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Group::make([
                    Section::make('Información personal')
                        ->icon(Heroicon::OutlinedUser)
                        ->schema([
                            TextInput::make('full_name')
                                ->label('Nombre completo')
                                ->required()
                                ->maxLength(100),
                            TextInput::make('email')
                                ->label('Correo electrónico')
                                ->email()
                                ->required()
                                ->unique(ignoreRecord: true)
                                ->maxLength(255),
                            TextInput::make('password')
                                ->label('Contraseña')
                                ->password()
                                ->revealable()
                                ->required(fn (string $operation): bool => $operation === 'create')
                                ->dehydrated(fn ($state) => filled($state))
                                ->minLength(8)
                                ->maxLength(255)
                                ->helperText(fn (string $operation): string => $operation === 'create'
                                    ? 'Mínimo 8 caracteres.'
                                    : 'Déjala en blanco para mantener la actual.')
                                ->columnSpanFull(),
                            RichEditor::make('bio')
                                ->label('Biografía')
                                ->toolbarButtons(['bold', 'italic', 'link', 'bulletList', 'undo', 'redo'])
                                ->columnSpanFull(),
                        ])
                        ->columns(2),

                    Section::make('Gamificación')
                        ->description('Se calcula sola con la actividad del usuario.')
                        ->icon(Heroicon::OutlinedTrophy)
                        ->schema([
                            TextInput::make('total_score')->label('Puntos')->numeric()->disabled()->dehydrated(false),
                            TextInput::make('level')->label('Nivel')->numeric()->disabled()->dehydrated(false),
                            TextInput::make('experience_points')->label('Experiencia')->numeric()->disabled()->dehydrated(false),
                        ])
                        ->columns(3)
                        ->collapsible()
                        ->collapsed()
                        // Solo tiene sentido para las personas que usan la app, no para el equipo.
                        ->hidden(fn (?User $record): bool => $record === null
                            || $record->hasAnyRole(['super_admin', 'panel_user', 'educador', 'editor', 'moderador'])),
                ])
                    ->columnSpan(['lg' => 2]),

                Group::make([
                    Section::make('Foto de perfil')
                        ->icon(Heroicon::OutlinedPhoto)
                        ->schema([
                            FileUpload::make('avatar')
                                ->hiddenLabel()
                                ->image()
                                ->avatar()
                                ->imageEditor()
                                ->circleCropper()
                                ->disk('public')
                                ->directory('avatars')
                                ->visibility('public')
                                ->maxSize(2048)
                                ->helperText('Máximo 2 MB.')
                                ->alignCenter(),
                        ]),

                    Section::make('Acceso')
                        ->icon(Heroicon::OutlinedShieldCheck)
                        ->schema([
                            Select::make('roles')
                                ->label('Roles')
                                ->relationship('roles', 'name')
                                ->multiple()
                                ->preload()
                                ->searchable()
                                ->required(),
                            Toggle::make('is_active')
                                ->label('Cuenta activa')
                                ->default(true)
                                ->required()
                                // Evita que alguien se bloquee a sí mismo el acceso al panel.
                                ->disabled(fn (?User $record): bool => $record?->is(auth()->user()) ?? false)
                                ->helperText(fn (?User $record): ?string => $record?->is(auth()->user())
                                    ? 'No puedes desactivar tu propia cuenta.'
                                    : null),
                        ]),
                ])
                    ->columnSpan(['lg' => 1]),
            ]);
    }
}

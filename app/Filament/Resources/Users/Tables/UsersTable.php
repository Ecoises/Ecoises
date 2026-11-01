<?php

namespace App\Filament\Resources\Users\Tables;

use App\Models\User;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('avatar')
                    ->label('')
                    ->circular()
                    ->disk('public')
                    ->imageSize(40)
                    ->defaultImageUrl(fn (User $record): string => self::initialsAvatar($record)),

                TextColumn::make('full_name')
                    ->label('Usuario')
                    ->description(fn (User $record): string => $record->email)
                    ->searchable(['full_name', 'email'])
                    ->sortable(),

                TextColumn::make('roles.name')
                    ->label('Rol')
                    ->badge()
                    ->color(fn (string $state): string => self::roleColor($state))
                    ->placeholder('Usuario de la app'),

                IconColumn::make('is_active')
                    ->label('Activo')
                    ->boolean()
                    ->alignCenter(),

                TextColumn::make('total_score')
                    ->label('Puntos')
                    ->numeric()
                    ->sortable()
                    ->alignEnd(),

                TextColumn::make('level')
                    ->label('Nivel')
                    ->numeric()
                    ->sortable()
                    ->badge()
                    ->color('success')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('last_activity_at')
                    ->label('Última actividad')
                    ->since()
                    ->sortable()
                    ->placeholder('Sin actividad')
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->label('Registro')
                    ->dateTime('d/m/Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('roles')
                    ->label('Rol')
                    ->relationship('roles', 'name')
                    ->multiple()
                    ->preload(),
                TernaryFilter::make('is_active')
                    ->label('Estado')
                    ->placeholder('Todos')
                    ->trueLabel('Activos')
                    ->falseLabel('Inactivos'),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make([
                    EditAction::make(),
                    DeleteAction::make()
                        ->hidden(fn (User $record): bool => $record->is(auth()->user())),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    // Nadie puede borrar su propia cuenta desde una acción masiva.
                    DeleteBulkAction::make()
                        ->using(fn (Collection $records) => $records
                            ->reject(fn (User $record): bool => $record->is(auth()->user()))
                            ->each->delete()),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    /** Avatar con iniciales generado en el servidor, sin servicios externos. */
    public static function initialsAvatar(User $record): string
    {
        $initials = Str::of($record->full_name ?: $record->email)
            ->explode(' ')
            ->filter()
            ->take(2)
            ->map(fn (string $part): string => Str::upper(Str::substr($part, 0, 1)))
            ->join('');

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64">'
            .'<rect width="64" height="64" fill="#ecfccb"/>'
            .'<text x="50%" y="50%" dy=".35em" text-anchor="middle" font-family="Inter, sans-serif" font-size="26" font-weight="600" fill="#4d7c0f">'
            .e($initials)
            .'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    public static function roleColor(string $role): string
    {
        return match ($role) {
            'super_admin' => 'danger',
            'editor' => 'warning',
            'educador' => 'success',
            'moderador' => 'info',
            default => 'gray',
        };
    }
}

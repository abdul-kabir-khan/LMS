<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Filament\Resources\Applications\Schemas;

use App\Modules\Admissions\Models\Application;
use Filament\Infolists\Components\TextEntry;

class ApplicationInfolist
{
    public static function configure(\Filament\Schemas\Schema $schema): \Filament\Schemas\Schema
    {
        return $schema->columns(1)->schema([
            TextEntry::make('id')->label('ID'),
        ]);
    }
}


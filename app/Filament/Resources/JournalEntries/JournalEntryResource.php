<?php

namespace App\Filament\Resources\JournalEntries;

use App\Enums\JournalEntryStatus;
use App\Enums\TeamRole;
use App\Enums\UserType;
use App\Filament\Concerns\HasRoleAccess;
use App\Filament\Resources\JournalEntries\Pages\CreateJournalEntry;
use App\Filament\Resources\JournalEntries\Pages\EditJournalEntry;
use App\Filament\Resources\JournalEntries\Pages\ListJournalEntries;
use App\Filament\Resources\JournalEntries\Pages\ViewJournalEntry;
use App\Filament\Resources\JournalEntries\Schemas\JournalEntryForm;
use App\Filament\Resources\JournalEntries\Schemas\JournalEntryInfolist;
use App\Filament\Resources\JournalEntries\Tables\JournalEntriesTable;
use App\Models\JournalEntry;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class JournalEntryResource extends Resource
{
    use HasRoleAccess;

    protected static ?string $model = JournalEntry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentDuplicate;

    protected static ?string $recordTitleAttribute = 'entry_number';

    protected static function allowedRoles(): array
    {
        return [UserType::USER, UserType::MERCHANT, UserType::ADMIN];
    }

    protected static function allowedTeamRoles(): array
    {
        return [TeamRole::OWNER, TeamRole::ADMIN];
    }

    protected static function requiresShopStaff(): bool
    {
        return true;
    }

    /** Posted or void entries are immutable — use the void/reversal workflow. */
    public static function canEdit(Model $record): bool
    {
        return $record instanceof JournalEntry
            && $record->status === JournalEntryStatus::DRAFT
            && parent::canEdit($record);
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof JournalEntry
            && $record->status === JournalEntryStatus::DRAFT
            && parent::canDelete($record);
    }

    public static function getNavigationLabel(): string
    {
        return 'القيود اليومية';
    }

    public static function getModelLabel(): string
    {
        return 'قيد يومي';
    }

    public static function getPluralModelLabel(): string
    {
        return 'القيود اليومية';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'المحاسبة';
    }

    public static function getNavigationSort(): ?int
    {
        return 2;
    }

    public static function form(Schema $schema): Schema
    {
        return JournalEntryForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return JournalEntryInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return JournalEntriesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJournalEntries::route('/'),
            'create' => CreateJournalEntry::route('/create'),
            'view' => ViewJournalEntry::route('/{record}'),
            'edit' => EditJournalEntry::route('/{record}/edit'),
        ];
    }
}

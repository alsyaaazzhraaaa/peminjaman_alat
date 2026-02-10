<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\PeminjamanResource\Pages;
use App\Models\Alat;
use App\Models\Peminjaman;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use UnitEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Schemas\Components\Grid;
use Filament\Support\Enums\TextSize;

class PeminjamanResource extends Resource
{
    protected static ?string $model = Peminjaman::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|UnitEnum|null $navigationGroup = 'Transaksi';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'Peminjaman';

    protected static ?string $pluralModelLabel = 'Peminjaman';

    public static function getSlug(?\Filament\Panel $panel = null): string
    {
        return 'peminjamans';
    }



    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();


        if (auth()->user()->isPeminjam()) {
            $query->where('id_user', auth()->id());
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Peminjaman')
                    ->description('Detail peminjam dan waktu peminjaman.')
                    ->schema([
                        Select::make('id_user')
                            ->label('Peminjam')
                            ->options(User::where('role', 'peminjam')->pluck('nama', 'id'))
                            ->required()
                            ->searchable()
                            ->default(fn() => auth()->user()->isPeminjam() ? auth()->id() : null)
                            ->disabled(fn() => auth()->user()->isPeminjam())
                            ->prefixIcon('heroicon-o-user'),
                        DatePicker::make('tanggal_pinjam')
                            ->label('Tanggal Pinjam')
                            ->required()
                            ->default(now())
                            ->prefixIcon('heroicon-o-calendar'),
                        DatePicker::make('tanggal_kembali_rencana')
                            ->label('Tanggal Kembali (Rencana)')
                            ->required()
                            ->after('tanggal_pinjam')
                            ->prefixIcon('heroicon-o-calendar-days'),
                        Select::make('status')
                            ->options([
                                'menunggu' => 'Menunggu',
                                'disetujui' => 'Disetujui',
                                'ditolak' => 'Ditolak',
                                'dikembalikan' => 'Dikembalikan',
                            ])
                            ->default('menunggu')
                            ->disabled()
                            ->dehydrated()
                            ->prefixIcon('heroicon-o-information-circle'),
                    ])->columns(2),

                Section::make('Detail Alat yang Dipinjam')
                    ->description('Daftar alat yang akan dipinjam.')
                    ->schema([
                        Repeater::make('detailPeminjaman')
                            ->relationship()
                            ->schema([
                                Select::make('id_alat')
                                    ->label('Alat')
                                    ->options(
                                        Alat::where('status', 'tersedia')
                                            ->where('jumlah', '>', 0)
                                            ->get()
                                            ->mapWithKeys(fn($alat) => [
                                                $alat->id => "{$alat->nama_alat} (Stok: {$alat->jumlah})"
                                            ])
                                    )
                                    ->required()
                                    ->searchable()
                                    ->reactive()
                                    ->distinct()
                                    ->columnSpan(2)
                                    ->prefixIcon('heroicon-o-wrench'),
                                TextInput::make('jumlah_pinjam')
                                    ->label('Jumlah')
                                    ->numeric()
                                    ->required()
                                    ->default(1)
                                    ->minValue(1)
                                    ->maxValue(fn(Get $get) => Alat::find($get('id_alat'))?->jumlah ?? 1)
                                    ->columnSpan(1)
                                    ->prefixIcon('heroicon-o-calculator'),
                            ])
                            ->columns(3)
                            ->defaultItems(1)
                            ->addActionLabel('Tambah Alat')
                            ->reorderable(false)
                            ->required()
                            ->minItems(1),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Status Peminjaman')
                    ->schema([
                        Grid::make(4)
                            ->schema([
                                TextEntry::make('status')
                                    ->label('Status Terkini')
                                    ->badge()
                                    ->color(fn(string $state): string => match ($state) {
                                        'menunggu' => 'warning',
                                        'disetujui' => 'success',
                                        'ditolak' => 'danger',
                                        'dikembalikan' => 'info',
                                        default => 'gray',
                                    })
                                    ->size(TextSize::Large),
                                TextEntry::make('user.nama')
                                    ->label('Peminjam')
                                    ->icon('heroicon-o-user'),
                                TextEntry::make('tanggal_pinjam')
                                    ->label('Tgl Pinjam')
                                    ->date('d F Y')
                                    ->icon('heroicon-o-calendar'),
                                TextEntry::make('tanggal_kembali_rencana')
                                    ->label('Rencana Kembali')
                                    ->date('d F Y')
                                    ->icon('heroicon-o-calendar-days'),
                            ]),
                    ]),

                Section::make('Daftar Alat Dipinjam')
                    ->schema([
                        RepeatableEntry::make('detailPeminjaman')
                            ->label('')
                            ->schema([
                                Grid::make(3)
                                    ->schema([
                                        TextEntry::make('alat.nama_alat')
                                            ->label('Alat')
                                            ->weight('bold')
                                            ->icon('heroicon-o-wrench'),
                                        TextEntry::make('jumlah_pinjam')
                                            ->label('Jumlah')
                                            ->badge(),
                                        TextEntry::make('alat.kondisi')
                                            ->label('Kondisi Alat'),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),
                Tables\Columns\TextColumn::make('user.nama')
                    ->label('Peminjam')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('tanggal_pinjam')
                    ->label('Tgl Pinjam')
                    ->date('d M Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('tanggal_kembali_rencana')
                    ->label('Tgl Kembali (Rencana)')
                    ->date('d M Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn(string $state): string => match ($state) {
                        'menunggu' => 'warning',
                        'disetujui' => 'success',
                        'ditolak' => 'danger',
                        'dikembalikan' => 'info',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('approver.nama')
                    ->label('Disetujui Oleh')
                    ->default('-'),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'menunggu' => 'Menunggu',
                        'disetujui' => 'Disetujui',
                        'ditolak' => 'Ditolak',
                        'dikembalikan' => 'Dikembalikan',
                    ]),
                Tables\Filters\SelectFilter::make('id_user')
                    ->label('Peminjam')
                    ->options(User::where('role', 'peminjam')->pluck('nama', 'id')),
            ])
            ->actions([
                ViewAction::make(),
                EditAction::make()
                    ->visible(fn(Peminjaman $record): bool => $record->isPending()),


                Action::make('setujui')
                    ->label('Setujui')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Setujui Peminjaman')
                    ->modalDescription('Apakah Anda yakin ingin menyetujui peminjaman ini? Stok alat akan berkurang secara otomatis.')
                    ->visible(fn(Peminjaman $record): bool => $record->isPending() && auth()->user()->isStaff())
                    ->action(function (Peminjaman $record) {

                        foreach ($record->detailPeminjaman as $detail) {
                            if ($detail->alat->jumlah < $detail->jumlah_pinjam) {
                                Notification::make()
                                    ->title('Stok tidak mencukupi')
                                    ->body("Stok {$detail->alat->nama_alat} tidak mencukupi (tersedia: {$detail->alat->jumlah}, diminta: {$detail->jumlah_pinjam})")
                                    ->danger()
                                    ->send();
                                return;
                            }
                        }

                        $record->approve(auth()->id());

                        Notification::make()
                            ->title('Peminjaman Disetujui')
                            ->body('Peminjaman berhasil disetujui dan stok telah dikurangi.')
                            ->success()
                            ->send();
                    }),


                Action::make('tolak')
                    ->label('Tolak')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Tolak Peminjaman')
                    ->modalDescription('Apakah Anda yakin ingin menolak peminjaman ini?')
                    ->visible(fn(Peminjaman $record): bool => $record->isPending() && auth()->user()->isStaff())
                    ->action(function (Peminjaman $record) {
                        $record->reject();

                        Notification::make()
                            ->title('Peminjaman Ditolak')
                            ->body('Peminjaman berhasil ditolak.')
                            ->warning()
                            ->send();
                    }),


                Action::make('kembalikan')
                    ->label('Kembalikan')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('info')
                    ->visible(fn(Peminjaman $record): bool => $record->isApproved())
                    ->form([
                        DatePicker::make('tanggal_kembali')
                            ->label('Tanggal Kembali')
                            ->required()
                            ->default(now()),
                        TextInput::make('kondisi_kembali')
                            ->label('Kondisi Alat saat Dikembalikan')
                            ->required()
                            ->default('Baik'),
                        Placeholder::make('info_denda')
                            ->label('Informasi Denda')
                            ->content(fn(Peminjaman $record) => "Jika terlambat, denda Rp 5.000/hari. Rencana kembali: " . \Carbon\Carbon::parse($record->tanggal_kembali_rencana)->format('d M Y')),
                    ])
                    ->action(function (Peminjaman $record, array $data) {
                        $pengembalian = $record->returnItems(
                            $data['tanggal_kembali'],
                            $data['kondisi_kembali']
                        );

                        if ($pengembalian) {
                            $message = 'Pengembalian berhasil dicatat.';
                            if ($pengembalian->denda > 0) {
                                $message .= " Denda: Rp " . number_format($pengembalian->denda, 0, ',', '.');
                            }

                            Notification::make()
                                ->title('Pengembalian Berhasil')
                                ->body($message)
                                ->success()
                                ->send();
                        }
                    }),

                DeleteAction::make()
                    ->visible(fn(Peminjaman $record): bool => $record->isPending()),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getRelations(): array
    {
        return [

        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPeminjamans::route('/'),
            'create' => Pages\CreatePeminjaman::route('/create'),
            'view' => Pages\ViewPeminjaman::route('/{record}'),
            'edit' => Pages\EditPeminjaman::route('/{record}/edit'),
        ];
    }
}

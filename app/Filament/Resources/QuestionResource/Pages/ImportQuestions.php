<?php

namespace App\Filament\Resources\QuestionResource\Pages;

use App\Filament\Resources\QuestionResource;
use App\Services\QuestionImporter;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Upload CSV/XLSX -> validate -> preview with per-row errors -> import valid rows. */
class ImportQuestions extends Page
{
    protected static string $resource = QuestionResource::class;

    protected string $view = 'filament.pages.import-questions';

    protected static ?string $title = 'Import questions';

    public ?array $data = [];

    /** @var array<int, array> validated rows for the preview */
    public array $preview = [];

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            FileUpload::make('file')
                ->label('CSV or Excel file (.csv, .xlsx)')
                ->disk('local')->directory('imports')
                ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                ->maxSize(10240)
                ->required(),
        ])->statePath('data');
    }

    public function validateFile(QuestionImporter $importer): void
    {
        $state = $this->form->getState();
        $file = is_array($state['file']) ? reset($state['file']) : $state['file'];
        $path = $file instanceof TemporaryUploadedFile ? $file->getRealPath() : Storage::disk('local')->path($file);
        $ext = $file instanceof TemporaryUploadedFile ? $file->getClientOriginalExtension() : pathinfo($file, PATHINFO_EXTENSION);

        try {
            $rows = $importer->read($path, $ext);
        } catch (\Throwable $e) {
            Notification::make()->danger()->title('Could not read the file')->body($e->getMessage())->send();

            return;
        }
        $this->preview = $importer->validate($rows);
        $valid = collect($this->preview)->where('errors', [])->count();
        Notification::make()->title('Checked '.count($this->preview).' rows')
            ->body($valid.' ready to import, '.(count($this->preview) - $valid).' with errors.')
            ->{$valid ? 'success' : 'warning'}()->send();
    }

    public function importValid(QuestionImporter $importer): void
    {
        $n = $importer->import($this->preview, auth()->id());
        $this->preview = [];
        $this->form->fill();
        Notification::make()->success()->title("Imported $n questions")->send();
        $this->redirect(QuestionResource::getUrl('index'));
    }

    public function downloadTemplate(): StreamedResponse
    {
        return response()->streamDownload(fn () => print (QuestionImporter::templateCsv()), 'raynuc-questions-template.csv');
    }

    public function getValidCount(): int
    {
        return collect($this->preview)->where('errors', [])->count();
    }
}

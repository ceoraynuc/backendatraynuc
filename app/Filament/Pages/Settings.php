<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AdminOnly;
use App\Models\Setting;
use App\Services\Ai\AiManager;
use BackedEnum;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Throwable;
use UnitEnum;

/** Site settings: Raynuc AI provider, manual payment accounts, contact details. Stored in the settings table. */
class Settings extends Page
{
    use AdminOnly;

    protected string $view = 'filament.pages.settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Raynuc AI';

    protected static ?string $navigationLabel = 'AI & site settings';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'AI & site settings';

    public ?array $data = [];

    /** setting key => form path */
    private const MAP = [
        'ai.enabled' => 'ai_enabled',
        'ai.driver' => 'ai_driver',
        'ai.model' => 'ai_model',
        'payments.jazzcash' => 'pay_jazzcash',
        'payments.easypaisa' => 'pay_easypaisa',
        'payments.bank_transfer' => 'pay_bank_transfer',
        'site.name' => 'site_name',
        'site.contact_email' => 'site_contact_email',
        'site.whatsapp' => 'site_whatsapp',
        'site.socials' => 'site_socials',
    ];

    public function mount(): void
    {
        $state = [];
        foreach (self::MAP as $key => $path) {
            $state[$path] = Setting::get($key);
        }
        $state['ai_enabled'] ??= true;
        $state['ai_driver'] ??= config('raynuc.ai.driver');
        $this->form->fill($state);
    }

    public function form(Schema $schema): Schema
    {
        $account = fn (string $name) => KeyValue::make($name)->keyLabel('Field')->valueLabel('Value')
            ->default(['title' => '', 'account_name' => '', 'number' => '', 'instructions' => ''])->addable(false)->deletable(false);

        return $schema->statePath('data')->components([
            Section::make('Raynuc AI')->description('Open-weight models only. API keys and base URLs live in .env (AI_BASE_URL, AI_API_KEY, OLLAMA_BASE_URL).')->columns(3)->schema([
                Toggle::make('ai_enabled')->label('AI enabled')->inline(false),
                Select::make('ai_driver')->options(AiManager::DRIVERS)->required(),
                TextInput::make('ai_model')->label('Model override')
                    ->placeholder(fn () => 'default: '.config('raynuc.ai.openai_compatible.model').' / '.config('raynuc.ai.ollama.model'))
                    ->helperText('e.g. llama-3.1-8b-instant (Groq), qwen2.5:7b-instruct (Ollama)'),
                Text::make('Raynuc never receives the answer key or explanation while a mock or event is in progress, and “Explain” is refused until the student submits. Daily request limits are set per plan in Plans & pricing.')->columnSpanFull(),
            ]),
            Section::make('Manual payment accounts')->description('Shown to students on the billing page. Leave empty to hide a method.')->columns(3)->schema([
                $account('pay_jazzcash')->label('JazzCash'),
                $account('pay_easypaisa')->label('Easypaisa'),
                $account('pay_bank_transfer')->label('Bank transfer'),
            ]),
            Section::make('Site')->columns(3)->schema([
                TextInput::make('site_name'),
                TextInput::make('site_contact_email')->email(),
                TextInput::make('site_whatsapp'),
                KeyValue::make('site_socials')->keyLabel('Network')->valueLabel('URL')->columnSpanFull(),
            ]),
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        foreach (self::MAP as $key => $path) {
            $value = $state[$path] ?? null;
            if (is_array($value) && count(array_filter($value)) === 0) {
                $value = null;
            }
            Setting::put($key, $value);
        }
        Notification::make()->success()->title('Settings saved')->send();
    }

    public function testAi(AiManager $ai): void
    {
        $this->save();
        try {
            $res = $ai->driver()->chat([
                ['role' => 'system', 'content' => 'Reply in one short sentence.'],
                ['role' => 'user', 'content' => 'Say hello to an entry-test student.'],
            ], ['max_tokens' => 60]);
            Notification::make()->success()->title('AI is working ('.$ai->driverName().')')->body($res->content)->send();
        } catch (Throwable $e) {
            Notification::make()->danger()->title('AI test failed')->body($e->getMessage())->send();
        }
    }
}

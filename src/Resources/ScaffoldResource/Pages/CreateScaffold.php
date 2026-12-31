<?php

namespace Emmanpbarrameda\FilamentScaffold2\Resources\ScaffoldResource\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Support\Exceptions\Halt;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Emmanpbarrameda\FilamentScaffold2\Actions\GenerateScaffold;
use Emmanpbarrameda\FilamentScaffold2\Actions\PreviewScaffold;
use Emmanpbarrameda\FilamentScaffold2\Models\Scaffold;
use Emmanpbarrameda\FilamentScaffold2\Resources\ScaffoldResource;
use Emmanpbarrameda\FilamentScaffold2\Support\Naming;
use Emmanpbarrameda\FilamentScaffold2\Support\ScaffoldNotifier;
use Emmanpbarrameda\FilamentScaffold2\Support\ScaffoldSpec;
use Emmanpbarrameda\FilamentScaffold2\Support\ScaffoldSpecGuide;
use InvalidArgumentException;
use Throwable;

/******
 * ! src/Resources/ScaffoldResource/Pages/CreateScaffold.php
 * ? detector: Filament Scaffold 2
 * ? detector: Scaffold Manager page (Create, Preview, JSON buttons)
 * - The index route of ScaffoldResource
 * - A CreateRecord page that never saves a record: "Create Scaffold" runs GenerateScaffold
 * ******/
class CreateScaffold extends CreateRecord
{
    protected static string $resource = ScaffoldResource::class;

    public static bool $formActionsAreSticky = true;

    // One scaffold per submit ("Create & create another" is removed)
    protected static bool $canCreateAnother = false;

    // No DB transaction: the scaffold runs migrate and a separate Shield process,
    // which must not be wrapped in this request's transaction
    protected ?bool $hasDatabaseTransactions = false;

    // Preview of the current form, cached for one request (see formPreview())
    protected ?array $formPreview = null;

    /******
     * ! MARK: CREATE (RUNS THE SCAFFOLD)
     * ? detector: Scaffold pipeline (writes the files and runs the commands)
     * ? detector: Scaffold notifications (toast, database, terminal)
     * - On failure, files created before the error are kept; Halt keeps the form open
     * ******/
    protected function handleRecordCreation(array $data): Model
    {
        try {
            GenerateScaffold::handle($data);
        } catch (Throwable $e) {
            Log::error('[filament-scaffold2] Scaffold generation failed', ['exception' => $e]);

            ScaffoldNotifier::notify(
                Notification::make()
                    ->danger()
                    ->persistent()
                    ->title('Scaffold failed')
                    ->body($e->getMessage() . ' Files created before the error were kept; check storage/logs for details.')
            );
            throw new Halt;
        }

        /******
         * ? detector: Scaffold placeholder model (no table)
         * ******/
        return new Scaffold;
    }

    /******
     * ! MARK: PAGE BEHAVIOR
     * ******/
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /******
     * ! MARK: CREATE = PREVIEW + CONFIRM
     * ? detector: Scaffold preview (dry run)
     * - Create Scaffold opens the preview in a slide-over; "Yes, create scaffold" under it runs
     *   the scaffold. So the confirm shows exactly what will be written
     * - The form is validated first, so field errors show on the form and the panel stays closed
     * - The preview reads the raw form state and runs the same server-side validation; on an
     *   error the panel shows it and the Yes button is hidden
     * ******/
    protected function getCreateFormAction(): Action
    {
        return Action::make('create')
            ->label('Create Scaffold')
            ->modalHeading('Create this scaffold?')
            ->modalDescription('Everything Create Scaffold will do with the current form. Nothing is written until you click "Yes, create scaffold".')
            ->modalWidth('5xl')
            ->slideOver()
            ->mountUsing(fn() => $this->form->validate())
            ->modalContent(fn() => PreviewScaffold::render($this->formPreview()))
            ->modalSubmitActionLabel('Yes, create scaffold')
            ->modalSubmitAction(fn(Action $action) => $action->hidden($this->formPreview()['error'] !== null))
            ->modalCancelActionLabel('Cancel')
            ->action(fn() => $this->create())
            ->keyBindings(['mod+s']);
    }

    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction(),
            $this->getCopyJsonFormAction(),
            $this->getLoadJsonFormAction(),
            $this->getCancelFormAction(),
        ];
    }

    // Built once per request: the panel content and the Yes button both need it
    protected function formPreview(): array
    {
        return $this->formPreview ??= PreviewScaffold::build($this->rawFormState());
    }

    /******
     * ! MARK: JSON SPEC (COPY AS JSON / LOAD JSON)
     * ? detector: Scaffold JSON spec (JSON <-> form data)
     * - The same JSON format as `php artisan scaffold2:make`, so a form can be saved, given to an AI
     *   to edit, run from the terminal, or loaded back here
     * ******/
    protected function getCopyJsonFormAction(): Action
    {
        return Action::make('copyJson')
            ->label('Copy as JSON')
            ->color('gray')
            ->icon('heroicon-o-code-bracket')
            ->modalHeading('Scaffold JSON')
            ->modalDescription(new HtmlString('The current form as a spec. Run it with <code>php artisan scaffold2:make file.json</code>, give it to an AI to edit, or paste it back with Load JSON.'))
            ->modalWidth('3xl')
            ->slideOver()
            ->modalContent(fn() => $this->renderSpecJson(ScaffoldSpec::fromFormData($this->rawFormState())))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close');
    }

    protected function getLoadJsonFormAction(): Action
    {
        return Action::make('loadJson')
            ->label('Load JSON')
            ->color('gray')
            ->icon('heroicon-o-arrow-up-tray')
            ->modalHeading('Load a scaffold JSON')
            ->modalDescription('Paste a spec (from Copy as JSON, scaffold2:example or an AI). It replaces the whole form; nothing is created until you click Create Scaffold.')
            ->modalWidth('3xl')
            ->slideOver()
            ->modalSubmitActionLabel('Load into the form')
            ->schema([
                /******
                 * ? detector: Scaffold spec guide (format reference + AI prompt)
                 * ******/
                Section::make('Prompt for an AI')
                    ->description('Copy it, describe your table where it says "My table", and send it to an AI (ChatGPT, Claude, Gemini). Paste its answer below.')
                    ->icon('heroicon-o-sparkles')
                    ->collapsible()
                    ->collapsed()
                    ->compact()
                    ->schema([
                        Text::make(fn() => $this->renderCopyBox(ScaffoldSpecGuide::aiPrompt())),
                    ]),

                Textarea::make('json')
                    ->label('JSON')
                    ->required()
                    ->rows(16)
                    ->extraInputAttributes(['style' => 'font-family: ui-monospace, monospace; font-size: 0.8rem;'])
                    // The shape is checked here, so a bad spec shows its error under the field
                    ->rule(fn() => function (string $attribute, $value, \Closure $fail) {
                        try {
                            ScaffoldSpec::toFormData(ScaffoldSpec::decode((string) $value));
                        } catch (InvalidArgumentException $e) {
                            $fail($e->getMessage());
                        }
                    }),
            ])
            ->action(function (array $data) {
                $state = ScaffoldSpec::toFormData(ScaffoldSpec::decode($data['json']));
                $state['Resource'] = Naming::expectedResourceLabel(Naming::getFileName($state['Model']));

                // fill() replaces the whole form state; the repeater gives each row a new key
                $this->form->fill($state);

                Notification::make()
                    ->success()
                    ->title('JSON loaded')
                    ->body('Check the form, then click Create Scaffold to see what will be created.')
                    ->send();
            });
    }

    protected function rawFormState(): array
    {
        $state = $this->form->getRawState();

        return $state instanceof Arrayable ? $state->toArray() : $state;
    }

    protected function renderSpecJson(array $spec): HtmlString
    {
        $fileName = (preg_match('/^[A-Za-z0-9_]+$/', $spec['table']) ? $spec['table'] : 'scaffold') . '.json';

        return $this->renderCopyBox(ScaffoldSpec::encode($spec), $fileName);
    }

    /******
     * - Text in a <pre> with a Copy button, and a Download button when a file name is given
     * - Copy uses the Clipboard API, which browsers allow only on https or localhost;
     *   anywhere else it falls back to selecting the text
     * ******/
    protected function renderCopyBox(string $text, ?string $fileName = null): HtmlString
    {
        $button = 'display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.35rem 0.75rem; border-radius: 0.5rem; font-size: 0.8rem; font-weight: 600; border: 1px solid rgba(127, 127, 127, 0.35); cursor: pointer;';

        return new HtmlString(
            '<div x-data="{ copied: false, copy() {'
            . ' const text = this.$refs.json.textContent;'
            . ' const done = () => { this.copied = true; setTimeout(() => this.copied = false, 2000); };'
            . ' if (window.isSecureContext && navigator.clipboard) { navigator.clipboard.writeText(text).then(done); return; }'
            . ' const range = document.createRange(); range.selectNodeContents(this.$refs.json);'
            . ' const selection = window.getSelection(); selection.removeAllRanges(); selection.addRange(range);'
            . ' if (document.execCommand(\'copy\')) { done(); }'
            . ' } }" style="display: flex; flex-direction: column; gap: 0.75rem;">'
            . '<div style="display: flex; gap: 0.5rem;">'
            . '<button type="button" x-on:click="copy()" style="' . $button . '"><span x-text="copied ? \'Copied!\' : \'Copy\'">Copy</span></button>'
            . ($fileName === null ? '' : '<a href="data:application/json;charset=utf-8,' . rawurlencode($text) . '" download="' . e($fileName) . '" style="' . $button . ' text-decoration: none;">Download ' . e($fileName) . '</a>')
            . '</div>'
            . '<pre x-ref="json" style="margin: 0; padding: 0.75rem 1rem; border-radius: 0.5rem; background: rgba(127, 127, 127, 0.12); overflow: auto; max-height: 60vh; font-size: 0.75rem; line-height: 1.5; white-space: pre-wrap;">'
            . e($text) . '</pre></div>'
        );
    }

    // GenerateScaffold sends its own notifications, so the default "Created" toast is off
    protected function getCreatedNotification(): ?Notification
    {
        return null;
    }
}
